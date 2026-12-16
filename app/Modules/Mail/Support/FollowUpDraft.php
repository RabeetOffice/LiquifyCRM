<?php

declare(strict_types=1);

namespace App\Modules\Mail\Support;

use App\Modules\Auth\Models\User;
use App\Modules\Brands\Models\Brand;
use App\Modules\Core\Support\Ai\Ai;
use App\Modules\Core\Support\Ai\AiUnavailable;
use App\Modules\Core\Support\Ai\ContactMask;
use App\Modules\Leads\Models\Lead;
use App\Modules\Leads\Support\LeadSummary;
use App\Modules\Leads\Support\ReachOut;
use App\Modules\Mail\Models\EmailMessage;
use App\Modules\Mail\Models\EmailThread;
use App\Modules\Sales\Models\Client;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Support\ClientCare;
use App\Modules\Sales\Support\ClientJourney;
use App\Modules\Sales\Support\ClientSummary;
use Illuminate\Support\Collection;

/**
 * "Write with AI" in the email sheet (user request, 16 Dec 2026): a follow-up email drafted from what is known of
 * the lead or client, for the person to read, change and send themselves. As every AI helper here: names and
 * contacts are hidden before anything leaves (`ContactMask`) and put back in the answer, no money and no saved
 * text are sent, and the AI never sends anything itself.
 */
final class FollowUpDraft
{
    /**
     * @return array{subject: string, body: string}
     *
     * @throws AiUnavailable with words for the person who asked
     */
    public static function for(Lead|Client $about, User $by, Brand $brand, ?EmailThread $replyTo = null): array
    {
        [$mask, $material] = $about instanceof Lead ? self::lead($about, $by) : self::client($about, $by);
        $last = $replyTo !== null ? self::lastFromThem($replyTo, $mask) : '';

        if ($last !== '') {
            $material .= "\n\nTheir last email, to answer now:\n".$last;
        }

        $answer = Ai::ask(
            'Write a short, warm '.($last !== '' ? 'reply to their last email' : 'follow-up email').' in English from '.self::firstName($by).' at '.$brand->name.' to the person below, to move things on from where they stand. '
            .'Plain text, no markdown. The first line is "Subject: " and the subject, then an empty line, then the email: a greeting with their name, two to four short paragraphs, '
            .'and the sender\'s first name at the end. Never invent prices, dates, offers or promises that are not written below.'.LeadSummary::KEEP,
            $material,
            $by,
            500,
        );

        return self::split(trim($mask->show($answer)));
    }

    /** The words of their latest email in the conversation, without the quoted part, contacts hidden. */
    private static function lastFromThem(EmailThread $thread, ContactMask $mask): string
    {
        $message = $thread->messages()->where('direction', EmailMessage::IN)->reorder()->latest('sent_at')->first();

        return $message === null ? '' : $mask->hide(mb_substr(GmailMessage::withoutQuote((string) $message->body_text), 0, 1500));
    }

    /** @return array{0: ContactMask, 1: string} */
    private static function lead(Lead $lead, User $by): array
    {
        $mask = LeadSummary::mask($lead);
        $parts = LeadSummary::material($lead, $mask, $by);
        $state = ReachOut::forLeads(new Collection([$lead]))[(int) $lead->getKey()] ?? null;

        if (ReachOut::enabled() && $state !== null && $state['reasons'] !== []) {
            $parts[] = 'Why we write now: '.implode('; ', array_column($state['reasons'], 'text')).'.';
        }

        return [$mask, "The person's name is ".$mask->hide($lead->name).".\n\n".implode("\n\n", $parts)];
    }

    /** @return array{0: ContactMask, 1: string} */
    private static function client(Client $client, User $by): array
    {
        $care = ClientCare::ready() && $by->can('care', $client);
        $leads = Lead::query()->visibleTo($by)->where('client_id', $client->getKey())->with(['status'])->latest('id')->get();
        $sales = Sale::query()->where('client_id', $client->getKey())->when(! $care, fn ($query) => $query->visibleTo($by))->oldest('closed_at')->get();
        $client->loadMissing(ClientCare::ready() ? ['department', 'owner'] : []);

        $mask = new ContactMask(array_values(array_filter([$client->name, ...$leads->pluck('name')->all()])));
        $material = ClientSummary::material(ClientJourney::of($client, $by, $care, $leads, $sales), $leads, $mask, $by);

        return [$mask, "The person's name is ".$mask->hide($client->name).". They are already a client.\n\n".$material];
    }

    /** @return array{subject: string, body: string} */
    public static function split(string $answer): array
    {
        $subject = '';
        $body = $answer;

        if (preg_match('/^\s*Subject:\s*(.+?)\s*(?:\R|$)(.*)$/su', $answer, $match) === 1) {
            $subject = trim($match[1]);
            $body = trim($match[2]);
        }

        return ['subject' => mb_substr($subject, 0, 200), 'body' => mb_substr($body, 0, 5000)];
    }

    private static function firstName(User $user): string
    {
        return (string) strtok(trim($user->name), ' ');
    }
}
