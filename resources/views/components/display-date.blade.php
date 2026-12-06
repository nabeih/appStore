@props(['value' => null, 'withTime' => false])
{{ \App\Support\DatePresentation::format($value, $withTime) }}
