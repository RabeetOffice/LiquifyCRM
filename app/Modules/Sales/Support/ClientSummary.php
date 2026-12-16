<?php

declare(strict_types=1);

namespace App\Modules\Sales\Support;

use App\Modules\Activity\Models\Activity;
use App\Modules\Auth\Models\User;
use App\Modules\Core\Support\Ai\Ai;
use App\Modules\Core\Support\Ai\AiUnavailable;
use App\Modules\Core\Support\Ai\ContactMask;
use App\Modules\Leads\Models\Lead;
use App\Modules\Leads\Support\LeadSummary;
use App\Modules\Sales\Models\Client;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * A client in one paragraph and a few points (user request, 16 Dec 2026), written by the assistant from the
 * journey the client page shows the viewer. As `LeadSummary`: never a contact, never a person's name
 * (`ContactMask`), never money (amounts, payments, sales lines) and never the client's saved text, which holds
 * passwords. The money sits beside the summary on the page, read from the sales themselves.
 */
final class ClientSummary
{
    private const LINES = 30;

    /** The same material asked twice (another click, a refresh) is answered from the cache. */
    private const KEEP_HOURS = 12;

    /**
     * @param  array{steps: list<array{key: string, label: string, at: mixed, detail: string, done: bool}>, counts: array<string, int>, timeline: Collection<int, Activity>, source: ?Lead}  $journey
     * @param  Collection<int, Lead>  $leads
     * @return array{intro: string, points: list<string>}
     *
     * @throws AiUnavailable with words for the person who asked
     */
    public static function of(Client $client, array $journey, Collection $leads, User $by): array
    {
        $names = [$client->name];

        foreach ($leads as $lead) {
            $names[] = $lead->name;
            $names[] = (string) $lead->getAttribute('profile_name');
        }

        $mask = new ContactMask(array_values(array_filter($names)));
        $text = self::material($journey, $leads, $mask, $by);

        $answer = Cache::remember('client-summary:'.$client->getKey().':'.$by->getKey().':'.md5($text), now()->addHours(self::KEEP_HOURS), fn (): string => Ai::ask(
            'Summarise this client for a colleague. Write in English. First one plain sentence on who they are and where things stand. Then at most six short lines, each starting with "- ": where they came from and what they wanted, how it went step by step with the dates, what the team did (emails, chats, calls, follow-ups), and what should happen next. Say only what is written below and never mention money.'.LeadSummary::KEEP,
            $text,
            $by,
            420,
        ));

        return self::split(mb_substr(trim($mask->show($answer)), 0, 2400));
    }

    /**
     * The journey as text, contacts hidden.
     *
     * @param  array{steps: list<array{key: string, label: string, at: mixed, detail: string, done: bool}>, counts: array<string, int>, timeline: Collection<int, Activity>, source: ?Lead}  $journey
     * @param  Collection<int, Lead>  $leads
     */
    public static function material(array $journey, Collection $leads, ContactMask $mask, ?User $readBy = null): string
    {
        $steps = collect($journey['steps'])->map(fn (array $step): string => '- '.$step['label'].': '.($step['at'] !== null ? $step['at']->format('j M Y').', ' : '').$step['detail']);
        $parts = ["The client's steps:\n".$mask->hide($steps->implode("\n"))];

        $counts = $journey['counts'];
        $parts[] = 'What the team did: '.$counts['emails'].' emails sent, '.$counts['messagesOut'].' chat replies to '.$counts['messagesIn'].' messages from them, '.$counts['calls'].' voice calls, '.$counts['followUpsDone'].' follow-ups done and '.$counts['followUpsOpen'].' open, '.$counts['notes'].' notes, '.$counts['moves'].' stage changes.';

        // The latest enquiries in full (what they asked for, notes, open follow-ups, the chat), at most two.
        foreach ($leads->sortByDesc('created_at')->take(2) as $lead) {
            $parts[] = "An enquiry:\n".implode("\n", LeadSummary::material($lead, $mask, $readBy));
        }

        // The rest of the story from the timeline, oldest first; sales lines carry amounts and stay out.
        $lines = $journey['timeline']
            ->reject(fn (Activity $line): bool => str_starts_with((string) $line->event, 'sales.') || str_starts_with((string) $line->event, 'clients.note'))
            ->take(self::LINES)
            ->reverse()
            ->map(fn (Activity $line): string => '- '.$line->created_at?->format('j M Y').': '.self::line($line));

        if ($lines->isNotEmpty()) {
            $parts[] = "What happened, oldest first:\n".$mask->hide($lines->implode("\n"));
        }

        return mb_substr(implode("\n\n", $parts), 0, 9000);
    }

    private static function line(Activity $line): string
    {
        $text = (string) $line->description;

        if ($line->event === 'mail.sent' && filled($line->properties['subject'] ?? null)) {
            $text .= ': "'.mb_substr((string) $line->properties['subject'], 0, 120).'"';
        }

        return mb_substr($text, 0, 200);
    }

    /**
     * The answer as its first sentence and its points.
     *
     * @return array{intro: string, points: list<string>}
     */
    public static function split(string $answer): array
    {
        $intro = [];
        $points = [];

        foreach (preg_split('/\R/u', $answer) ?: [] as $row) {
            $row = trim($row);

            if ($row === '') {
                continue;
            }

            if (preg_match('/^[-*•]\s*(.+)$/u', $row, $match) === 1) {
                $points[] = trim($match[1]);
            } elseif ($points === []) {
                $intro[] = $row;
            } else {
                $points[] = $row;
            }
        }

        return ['intro' => implode(' ', $intro), 'points' => array_slice($points, 0, 8)];
    }
}
