<?php

namespace App\Enums;

enum ReportStatus: string
{
    case Open = 'open';
    case Reviewed = 'reviewed';
    case ActedOn = 'acted_on';

    public function label(): string
    {
        return match ($this) {
            self::Open => __('Open'),
            self::Reviewed => __('Reviewed'),
            self::ActedOn => __('Acted on'),
        };
    }

    /**
     * Reports only move forward: an open one can be marked reviewed or acted on, a reviewed one acted on.
     *
     * @return list<self>
     */
    public function nextStatuses(): array
    {
        return match ($this) {
            self::Open => [self::Reviewed, self::ActedOn],
            self::Reviewed => [self::ActedOn],
            self::ActedOn => [],
        };
    }

    public function canMoveTo(self $next): bool
    {
        return in_array($next, $this->nextStatuses(), true);
    }
}
