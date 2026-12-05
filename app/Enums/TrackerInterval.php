<?php

namespace App\Enums;

enum TrackerInterval: int
{
    case OneHour = 1;
    case ThreeHours = 3;
    case SixHours = 6;
    case TwelveHours = 12;

    /**
     * Human readable label shown in the UI.
     */
    public function label(): string
    {
        return "{$this->value} saatte bir";
    }

    /**
     * Intervals allowed for the given minimum interval of a plan.
     *
     * @return list<self>
     */
    public static function allowedFor(int $minIntervalHours): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $interval): bool => $interval->value >= $minIntervalHours,
        ));
    }
}
