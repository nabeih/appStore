@props([
    'amount' => 0,
    'direction' => 'neutral',
    'label' => null,
    'currency' => '₪',
])
@php
    $direction = in_array($direction, ['in', 'out', 'neutral'], true) ? $direction : 'neutral';
    $text = $direction === 'in' ? 'لنا · وارد' : ($direction === 'out' ? 'علينا · صادر' : 'تحويل/تسوية');
    $color = $direction === 'in' ? '#16803c' : ($direction === 'out' ? '#b42318' : '#667085');
    $arrow = $direction === 'in' ? '↓' : ($direction === 'out' ? '↑' : '↔');
@endphp
<span {{ $attributes->merge(['class' => 'money-flow money-flow-'.$direction, 'style' => 'color:'.$color.';']) }}>
    <span aria-hidden="true" style="font-size:1.15em;font-weight:800">{{ $arrow }}</span>
    @if($label)<span>{{ $label }}</span>@else<span>{{ $text }}</span>@endif
    <bdi>{{ \App\Support\Sales\Money::format((int) $amount) }} {{ $currency }}</bdi>
</span>
