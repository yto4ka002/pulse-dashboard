<?php

namespace App;

use Carbon\CarbonInterface;

final class ReviewClock
{
    public const LIMIT = 24;

    public function describe(CarbonInterface $opened, CarbonInterface $now): array
    {
        $minutes = max(0, (int) $opened->diffInMinutes($now, false));
        $hours = intdiv($minutes, 60);

        return [
            'age' => $hours ? $hours.' ч '.($minutes % 60).' мин' : $minutes.' мин',
            'late' => $hours >= self::LIMIT,
        ];
    }
}
