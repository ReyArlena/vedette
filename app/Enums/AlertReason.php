<?php

namespace App\Enums;

/**
 * Why an issue alert email was sent.
 */
enum AlertReason: string
{
    case NewIssue = 'new';
    case Regression = 'regression';
    case Spike = 'spike';
    case StillOccurring = 'still_occurring';

    public function label(): string
    {
        return match ($this) {
            self::NewIssue => 'New issue',
            self::Regression => 'Regression',
            self::Spike => 'Spiking',
            self::StillOccurring => 'Still occurring',
        };
    }

    /**
     * Accent colour for the email heading.
     */
    public function color(): string
    {
        return match ($this) {
            self::NewIssue => '#dc2626',
            self::Regression => '#b45309',
            self::Spike => '#7c3aed',
            self::StillOccurring => '#2563eb',
        };
    }

    /**
     * Whether the email is flagged as high priority in mail clients.
     */
    public function isUrgent(): bool
    {
        return $this === self::Spike;
    }
}
