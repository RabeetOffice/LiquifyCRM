{{-- One tick sent, two ticks delivered, two blue ticks seen. `label` replaces the plain word ("Seen 14:32"). --}}
@props(['status', 'label' => null])
@php $label ??= $status->getLabel(); @endphp
<span {{ $attributes->class(['lq-receipt', 'lq-receipt-read' => $status->value === 'read']) }} data-receipt="{{ $status->value }}" role="img" aria-label="{{ $label }}" title="{{ $label }}"><x-heroicon-m-check />@if ($status->value !== 'sent')<x-heroicon-m-check />@endif</span>
