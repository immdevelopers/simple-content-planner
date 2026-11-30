<?php

namespace App\Services;

use Carbon\CarbonImmutable;

final class IndonesianHolidays
{
    public function between(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $dates = [];
        for ($year = $start->year; $year <= $end->year; $year++) {
            foreach (config("calendar_holidays.years.{$year}", []) as $day => $name) {
                $date = "{$year}-{$day}";
                if ($date >= $start->toDateString() && $date <= $end->toDateString()) {
                    $dates[$date] = $name;
                }
            }
        }
        ksort($dates);

        return $dates;
    }
}
