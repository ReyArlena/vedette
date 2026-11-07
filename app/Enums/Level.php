<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Event severity levels as sent by Sentry SDKs.
 */
enum Level: string implements HasColor, HasLabel
{
    case Debug = 'debug';
    case Info = 'info';
    case Warning = 'warning';
    case Error = 'error';
    case Fatal = 'fatal';

    /**
     * Map an SDK supplied level to a known case. SDKs may send "warn" or
     * "critical", and unknown values fall back to error.
     */
    public static function fromSdk(?string $level): self
    {
        return match (strtolower((string) $level)) {
            'debug' => self::Debug,
            'info', 'log' => self::Info,
            'warning', 'warn' => self::Warning,
            'fatal', 'critical' => self::Fatal,
            default => self::Error,
        };
    }

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Debug => 'gray',
            self::Info => 'info',
            self::Warning => 'warning',
            self::Error => 'danger',
            self::Fatal => 'danger',
        };
    }
}
