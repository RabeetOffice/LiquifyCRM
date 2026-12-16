<?php

declare(strict_types=1);

namespace App\Modules\Mail\Actions;

use App\Modules\Auth\Models\User;
use App\Modules\Brands\Models\Brand;
use App\Modules\Core\Notifications\AppNotification;
use App\Modules\Core\Support\Audit;
use App\Modules\Core\Support\CurrentBrand;
use App\Modules\Leads\Models\Lead;
use App\Modules\Mail\Models\EmailMessage;
use App\Modules\Mail\Models\EmailThread;
use App\Modules\Mail\Models\MailAccount;
use App\Modules\Mail\Support\Gmail;
use App\Modules\Mail\Support\GmailApi;
use App\Modules\Mail\Support\GmailMessage;
use App\Modules\Mail\Support\GmailUnavailable;
use App\Modules\Mail\Support\SafeEmailHtml;
use App\Modules\Sales\Models\Client;
use App\Modules\Sales\Support\ClientCare;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Phase 2 of Gmail (docs/GMAIL_PLAN.md): reads what is new in one person's Gmail since the last time and keeps
 * the emails to or from a lead's or a client's address in a brand the person works in, or in a conversation
 * LiquifyCRM already keeps. Nothing else of the mailbox is copied. The first time, the last 30 days are read.
 *
 * A new email from them marks the thread unread, puts the lead's "heard from" forward (an archived lead comes
 * back), writes "Email received" on the timeline and rings the bell of the mailbox's owner.
 */
final class SyncMailbox
{
    /** How far back the first read goes. */
    public const FIRST_DAYS = 30;

    /** Messages looked at in one run, so a busy mailbox never holds up the minute. */
    private const PER_RUN = 150;

    /** History pages read in one run (200 changes each). */
    private const MAX_PAGES = 10;

    /** @return int how many emails were kept */
    public function handle(MailAccount $account): int
    {
        if (! Gmail::reads($account)) {
            return 0;
        }

        $lock = Cache::lock('mail-sync:'.$account->getKey(), 120);

        if (! $lock->get()) {
            return 0;
        }

        try {
            $kept = $this->run($account);
            $account->forceFill(['synced_at' => now(), 'last_error' => null])->save();

            return $kept;
        } catch (GmailUnavailable $refused) {
            $account->forceFill(['last_error' => mb_substr($refused->getMessage(), 0, 300)])->save();
            Log::info('Gmail sync stopped', ['account' => $account->getKey(), 'reason' => $refused->getMessage()]);

            return 0;
        } finally {
            $lock->release();
        }
    }

    private function run(MailAccount $account): int
    {
        if ($account->history_id === null) {
            return $this->start($account, self::FIRST_DAYS);
        }

        $ids = [];
        $page = null;
        $pages = 0;
        $latest = $account->history_id;
        $lastRecord = null;

        do {
            $answer = GmailApi::history($account, $account->history_id, $page);

            // Gmail keeps about a week of history: start again from now, with the last week read once.
            if ($answer === null) {
                return $this->start($account, 7);
            }

            foreach ($answer['history'] ?? [] as $change) {
                $lastRecord = isset($change['id']) ? (string) $change['id'] : $lastRecord;

                foreach ((array) ($change['messagesAdded'] ?? []) as $added) {
                    $id = data_get($added, 'message.id');

                    if (is_string($id)) {
                        $ids[$id] = true;
                    }
                }
            }

            // historyId is where the mailbox stands now, not the end of this page.
            $latest = (string) ($answer['historyId'] ?? $latest);
            $page = $answer['nextPageToken'] ?? null;
        } while (is_string($page) && ++$pages < self::MAX_PAGES);

        // A busy mailbox (or one that waited) is worked through over several minutes: the ids already looked at
        // are remembered, and history_id moves on only once every one of them was looked at, so none is lost.
        $seenKey = 'mail-sync-seen:'.$account->getKey().':'.$account->history_id;
        /** @var list<string> $seen */
        $seen = Cache::get($seenKey, []);
        $waiting = array_values(array_diff(array_keys($ids), $seen));
        $now = array_slice($waiting, 0, self::PER_RUN);

        $kept = $this->take($account, $now, notify: true);

        if (count($waiting) > count($now)) {
            Cache::put($seenKey, [...$seen, ...$now], now()->addDay());

            return $kept;
        }

        Cache::forget($seenKey);
        // More pages than one run reads: go on from the last change read; else from where the mailbox stands.
        $account->forceFill(['history_id' => is_string($page) && $lastRecord !== null ? $lastRecord : $latest])->save();

        return $kept;
    }

    /** From now on, with the last days read once (no bell for those). */
    private function start(MailAccount $account, int $days): int
    {
        $profile = GmailApi::profile($account);
        $ids = array_map(fn (array $message): string => $message['id'], GmailApi::messages($account, 'newer_than:'.$days.'d -in:spam -in:trash -in:drafts', self::PER_RUN)['messages'] ?? []);
        $kept = $this->take($account, $ids, notify: false);

        $account->forceFill(['history_id' => (string) ($profile['historyId'] ?? '')])->save();

        return $kept;
    }

    /** @param  list<string>  $ids */
    private function take(MailAccount $account, array $ids, bool $notify): int
    {
        $ids = array_slice($ids, 0, self::PER_RUN);

        if ($ids === []) {
            return 0;
        }

        // Already kept (sent from here, or read before).
        $known = EmailMessage::query()->acrossBrands()
            ->whereIn('gmail_message_id', $ids)
            ->whereHas('thread', fn ($thread) => $thread->acrossBrands()->where('mailbox', $account->address))
            ->pluck('gmail_message_id')
            ->all();

        $brands = $this->brandsOf($account->user);
        $kept = 0;

        foreach (array_diff($ids, $known) as $id) {
            try {
                $kept += $this->one($account, $id, $brands, $notify) ? 1 : 0;
            } catch (GmailUnavailable $refused) {
                // Gmail itself refused (slow down, signed out): the run stops and is tried again next minute.
                throw $refused;
            } catch (Throwable $broken) {
                // One odd email never stops the mailbox: it is skipped and reported.
                report($broken);
            }
        }

        return $kept;
    }

    /** @param  list<int>  $brands */
    private function one(MailAccount $account, string $id, array $brands, bool $notify): bool
    {
        $head = GmailApi::message($account, $id, 'metadata', ['From', 'To', 'Cc', 'Subject']);

        if ($head === null) {
            return false;
        }

        $email = GmailMessage::from($head);

        if ($email->isJunk()) {
            return false;
        }

        $about = $this->about($account, $email, $brands);

        if ($about === null) {
            return false;
        }

        $full = GmailApi::message($account, $id);

        return $full !== null && $this->keep($account, GmailMessage::from($full), $about, $notify);
    }

    /**
     * The conversation it belongs to: a thread already kept, else the lead (an open one first) or the client
     * whose address is on it, in a brand the mailbox's owner works in.
     *
     * @param  list<int>  $brands
     * @return array{thread: ?EmailThread, lead: ?Lead, client: ?Client}|null
     */
    private function about(MailAccount $account, GmailMessage $email, array $brands): ?array
    {
        $thread = EmailThread::query()->acrossBrands()->where('mailbox', $account->address)->where('gmail_thread_id', $email->threadId)->first();

        if ($thread !== null) {
            return ['thread' => $thread, 'lead' => null, 'client' => null];
        }

        $others = array_values(array_filter($email->everyone(), fn (string $address): bool => $address !== '' && $address !== mb_strtolower($account->address)));

        if ($others === [] || $brands === []) {
            return null;
        }

        // A colleague's address is never a lead's, whatever a test lead says.
        $team = User::query()->whereIn('email', $others)->pluck('email')->map(fn ($address): string => mb_strtolower((string) $address))->all();
        $others = array_values(array_diff($others, $team, MailAccount::query()->pluck('address')->map(fn ($address): string => mb_strtolower((string) $address))->all()));

        if ($others === []) {
            return null;
        }

        $lead = Lead::query()->acrossBrands()
            ->whereIn('brand_id', $brands)
            ->whereIn('email', $others)
            ->orderByRaw('case when status_id in (select id from lead_statuses where is_won = 0 and is_lost = 0) then 0 else 1 end')
            ->latest('last_activity_at')
            ->first();

        if ($lead !== null) {
            // The lead became a client and this mailbox is not front sales working it (the Upsell team, say): the
            // email is the client's only, so front sales never reads what the Upsell side writes (CLAUDE.md).
            $clientId = ClientCare::ready() ? $lead->getAttribute('client_id') : null;

            if ($clientId !== null && ! $this->works($account->user, $lead)) {
                $client = Client::query()->acrossBrands()->find($clientId);

                return $client !== null ? ['thread' => null, 'lead' => null, 'client' => $client] : null;
            }

            return ['thread' => null, 'lead' => $lead, 'client' => null];
        }

        $client = ClientCare::ready() ? Client::query()->acrossBrands()->whereIn('brand_id', $brands)->whereIn('email', $others)->latest('last_sale_at')->first() : null;

        return $client !== null ? ['thread' => null, 'lead' => null, 'client' => $client] : null;
    }

    /** @param  array{thread: ?EmailThread, lead: ?Lead, client: ?Client}  $about */
    private function keep(MailAccount $account, GmailMessage $email, array $about, bool $notify): bool
    {
        $outgoing = $email->sender() === mb_strtolower($account->address);
        $sentAt = $email->sentAt ?? now()->toImmutable();

        try {
            $saved = $this->store($account, $email, $about, $outgoing, $sentAt);
        } catch (UniqueConstraintViolationException) {
            // Kept at the same moment by another run or by a send: once is enough.
            return false;
        }

        if ($saved === null) {
            return false;
        }

        $this->after($account, $saved['thread'], $saved['message'], $outgoing, $notify);

        return true;
    }

    /**
     * @param  array{thread: ?EmailThread, lead: ?Lead, client: ?Client}  $about
     * @return array{thread: EmailThread, message: EmailMessage}|null
     */
    private function store(MailAccount $account, GmailMessage $email, array $about, bool $outgoing, CarbonImmutable $sentAt): ?array
    {
        return DB::transaction(function () use ($account, $email, $about, $outgoing, $sentAt): ?array {
            $thread = $about['thread'] ?? new EmailThread;

            if (! $thread->exists) {
                $lead = $about['lead'];
                $client = $about['client'];
                $clientId = $lead !== null && ClientCare::ready() ? $lead->getAttribute('client_id') : $client?->getKey();

                $thread->fill([
                    'brand_id' => (int) ($lead->brand_id ?? $client->brand_id ?? 0),
                    'user_id' => $account->user_id,
                    'mailbox' => $account->address,
                    'gmail_thread_id' => $email->threadId,
                    'lead_id' => $lead?->getKey(),
                    'client_id' => $clientId !== null ? (int) $clientId : null,
                    'subject' => $email->subject() !== '' ? $email->subject() : null,
                ]);
            }

            // Two runs at once could both get here: the unique index decides.
            if (EmailMessage::query()->acrossBrands()->where('gmail_message_id', $email->id)->whereHas('thread', fn ($query) => $query->acrossBrands()->where('mailbox', $account->address))->exists()) {
                return null;
            }

            $thread->last_message_at = $thread->last_message_at === null || $sentAt->greaterThan($thread->last_message_at) ? $sentAt : $thread->last_message_at;

            if (! $outgoing) {
                $thread->unread = true;
                $thread->last_inbound_at = $thread->last_inbound_at === null || $sentAt->greaterThan($thread->last_inbound_at) ? $sentAt : $thread->last_inbound_at;
            }

            $thread->save();

            $message = EmailMessage::query()->create([
                'brand_id' => $thread->brand_id,
                'email_thread_id' => $thread->getKey(),
                'gmail_message_id' => $email->id,
                'message_id_header' => $email->messageIdHeader(),
                'direction' => $outgoing ? EmailMessage::OUT : EmailMessage::IN,
                'from_address' => mb_substr($email->sender(), 0, 190),
                'to' => $email->to(),
                'cc' => $email->cc() !== [] ? $email->cc() : null,
                'subject' => $email->subject() !== '' ? $email->subject() : null,
                'snippet' => $email->snippet() !== '' ? $email->snippet() : null,
                'body_text' => $email->bodyText(),
                'body_html' => ($html = SafeEmailHtml::clean($email->html)) !== '' ? $html : null,
                'attachments' => $email->attachments !== [] ? $email->attachments : null,
                'sent_by' => $outgoing ? $account->user_id : null,
                'sent_at' => $sentAt,
            ]);

            return ['thread' => $thread, 'message' => $message];
        });
    }

    /** What a new email moves: the lead's "heard from", its timeline, and the owner's bell. */
    private function after(MailAccount $account, EmailThread $thread, EmailMessage $message, bool $outgoing, bool $notify): void
    {
        $brand = Brand::query()->find($thread->brand_id);

        if ($brand === null) {
            return;
        }

        app(CurrentBrand::class)->within($brand, function () use ($account, $thread, $message, $outgoing, $notify, $brand): void {
            $lead = $thread->lead_id !== null ? Lead::query()->find($thread->lead_id) : null;
            $client = $lead === null && $thread->client_id !== null && ClientCare::ready() ? Client::query()->find($thread->client_id) : null;
            $about = $lead ?? $client;

            if ($about === null) {
                return;
            }

            if ($outgoing) {
                $lead?->touchActivity();
                Audit::log('mail.sent', $about, ['thread_id' => $thread->getKey(), 'subject' => mb_substr((string) $message->subject, 0, 140), 'from_gmail' => true], 'Email sent from Gmail', brand: (int) $brand->getKey(), causer: $account->user, logName: $lead !== null ? 'leads' : 'sales');

                return;
            }

            $lead?->heardFrom();
            Audit::log('mail.received', $about, ['thread_id' => $thread->getKey(), 'subject' => mb_substr((string) $message->subject, 0, 140)], 'Email received', brand: (int) $brand->getKey(), logName: $lead !== null ? 'leads' : 'sales');

            $user = $account->user;

            if (! $notify) {
                return;
            }

            // A link only when it would open for them.
            $url = match (true) {
                $lead !== null && $user->can('view', $lead) => route('brand.leads.show', ['brand' => $brand->slug, 'lead' => $lead, 'tab' => 'emails']),
                $client !== null && $user->can('view', $client) => route('brand.clients.show', ['brand' => $brand->slug, 'client' => $client, 'tab' => 'emails']),
                default => null,
            };

            $user->notify(new AppNotification(
                'New email from '.$about->name,
                mb_substr(trim(($message->subject ?? '').' · '.($message->snippet ?? ''), ' ·'), 0, 160),
                'info',
                $url,
                icon: 'heroicon-o-envelope',
                actionLabel: 'Read it',
            ));
        });
    }

    /** Whether this person works the lead (their own, their team's as its Manager, an Admin), inside its brand. */
    private function works(User $user, Lead $lead): bool
    {
        $brand = Brand::query()->find($lead->brand_id);

        return $brand !== null && (bool) app(CurrentBrand::class)->within($brand, fn (): bool => Lead::query()->workedBy($user)->whereKey($lead->getKey())->exists());
    }

    /**
     * The brands whose leads and clients this person's email can be about: every brand for an Admin, else the
     * brands they are an active member of.
     *
     * @return list<int>
     */
    private function brandsOf(User $user): array
    {
        if ($user->isGlobalAdmin()) {
            return Brand::query()->pluck('id')->map(fn ($id): int => (int) $id)->all();
        }

        return $user->brands()->wherePivot('status', 'active')->pluck('brands.id')->map(fn ($id): int => (int) $id)->all();
    }
}
