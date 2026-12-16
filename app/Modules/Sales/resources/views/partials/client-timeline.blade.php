{{-- Everything that happened, the enquiries and the client together, newest first, a block per day.
     Expects $timeline (Collection of Activity), $client. --}}
@php
    use App\Modules\Core\Support\ViewerTime;

    $icons = [
        'leads.created' => 'heroicon-o-inbox-arrow-down',
        'leads.repeat_enquiry' => 'heroicon-o-arrow-path-rounded-square',
        'leads.form_joined' => 'heroicon-o-clipboard-document-list',
        'leads.chat_joined' => 'heroicon-o-chat-bubble-left-right',
        'leads.ad_tapped' => 'heroicon-o-megaphone',
        'leads.merged' => 'heroicon-o-arrows-pointing-in',
        'leads.assigned' => 'heroicon-o-user-plus',
        'leads.unassigned' => 'heroicon-o-user-minus',
        'leads.sent_to_department' => 'heroicon-o-arrow-right-circle',
        'leads.routed' => 'heroicon-o-arrow-right-circle',
        'leads.client_handed_over' => 'heroicon-o-arrows-right-left',
        'leads.status_changed' => 'heroicon-o-arrow-path',
        'leads.note_added' => 'heroicon-o-pencil-square',
        'leads.follow_up_scheduled' => 'heroicon-o-calendar-days',
        'leads.follow_up_moved' => 'heroicon-o-calendar-days',
        'leads.follow_up_done' => 'heroicon-o-check-circle',
        'leads.contact_from_chat' => 'heroicon-o-identification',
        'leads.archived' => 'heroicon-o-archive-box',
        'leads.unarchived' => 'heroicon-o-arrow-uturn-left',
        'mail.sent' => 'heroicon-o-envelope',
        'sales.recorded' => 'heroicon-o-trophy',
        'sales.upsell_recorded' => 'heroicon-o-arrow-trending-up',
        'sales.payment_recorded' => 'heroicon-o-banknotes',
        'sales.invoice_created' => 'heroicon-o-document-text',
        'clients.handed_over' => 'heroicon-o-arrows-right-left',
        'clients.assigned' => 'heroicon-o-user-plus',
        'clients.helper_added' => 'heroicon-o-user-group',
        'clients.helper_removed' => 'heroicon-o-user-minus',
        'clients.file_added' => 'heroicon-o-paper-clip',
        'clients.file_removed' => 'heroicon-o-paper-clip',
        'clients.note_added' => 'heroicon-o-key',
        'clients.note_updated' => 'heroicon-o-key',
        'clients.note_removed' => 'heroicon-o-key',
        'clients.details_updated' => 'heroicon-o-pencil',
        'clients.closed' => 'heroicon-o-lock-closed',
        'clients.reopened' => 'heroicon-o-lock-open',
    ];
    // The moments that move the story on stand out.
    $big = ['leads.created', 'sales.recorded', 'sales.upsell_recorded', 'clients.handed_over', 'leads.client_handed_over', 'clients.closed'];
    $days = $timeline->groupBy(fn ($entry): string => ViewerTime::local($entry->created_at)->format('Y-m-d'));
@endphp
@if ($timeline->isEmpty())
    <x-ui.empty title="Nothing on the timeline yet" description="Every step on this client and its enquiries shows here: messages, emails, stage moves, sales and payments." icon="heroicon-o-clock" />
@else
    <div class="lq-ctl">
        @foreach ($days as $day => $entries)
            @php($date = \Carbon\CarbonImmutable::parse($day))
            <section class="lq-ctl-day">
                <h3 class="lq-ctl-date">{{ $date->isToday() ? 'Today' : ($date->isYesterday() ? 'Yesterday' : $date->format('l, j M Y')) }}</h3>
                <ol class="lq-timeline">
                    @foreach ($entries as $entry)
                        <li class="lq-timeline-item" wire:key="ctl-{{ $entry->getKey() }}">
                            <span @class(['lq-timeline-dot', 'lq-timeline-dot-primary' => in_array($entry->event, $big, true)])>
                                @svg($icons[$entry->event] ?? 'heroicon-o-clock')
                            </span>
                            <div class="lq-timeline-body">
                                <div class="lq-timeline-title">{{ $entry->description }}</div>
                                @if ($entry->event === 'leads.note_added' && ! empty($entry->properties['excerpt']))
                                    <div class="lq-timeline-quote">{{ $entry->properties['excerpt'] }}</div>
                                @elseif (in_array($entry->event, ['leads.repeat_enquiry', 'leads.form_joined', 'leads.chat_joined', 'leads.merged'], true) && ! empty($entry->properties['message']))
                                    <div class="lq-timeline-quote">{{ str($entry->properties['message'])->limit(200) }}</div>
                                @elseif ($entry->event === 'mail.sent' && ! empty($entry->properties['subject']))
                                    <div class="lq-timeline-quote">{{ $entry->properties['subject'] }}</div>
                                @endif
                                <div class="lq-timeline-meta">
                                    {{ $entry->causer?->name ?? 'System' }} · {{ ViewerTime::local($entry->created_at)->format('H:i') }}
                                    · <span class="lq-ctl-on">{{ $entry->subject_type === $client->getMorphClass() ? 'Client' : 'Enquiry' }}</span>
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endforeach
    </div>
@endif
