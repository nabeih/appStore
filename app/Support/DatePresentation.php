<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Support\Carbon;

class DatePresentation
{
    public static function format(mixed $value, bool $withTime = false): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        $date = $value instanceof DateTimeInterface ? Carbon::instance($value) : Carbon::parse($value);

        return $date->format($withTime ? 'd/m/Y H:i' : 'd/m/Y');
    }

    public static function fromIsoString(string $value): ?string
    {
        if (! preg_match('/\A(\d{4})[-\/](\d{2})[-\/](\d{2})(?:[ T](\d{2}):(\d{2})(?::\d{2})?)?\z/', $value, $matches)) {
            return null;
        }

        if (! checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])) {
            return null;
        }

        $date = sprintf('%s-%s-%s', $matches[1], $matches[2], $matches[3]);

        return isset($matches[4]) ? self::format($date.' '.$matches[4].':'.$matches[5], true) : self::format($date);
    }
}
