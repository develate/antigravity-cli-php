<?php

declare(strict_types=1);

namespace Develate\AntigravityCli\Value;

enum ResultStatus: string
{
    case Success = 'SUCCESS';
    case Error = 'ERROR';
    case Cancelled = 'CANCELLED';
    case Interrupted = 'INTERRUPTED';
    case Invalid = 'INVALID';
    case Waiting = 'WAITING';
    case Running = 'RUNNING';
    case Unknown = 'UNKNOWN';

    public static function parse(?string $value): self
    {
        $status = strtoupper((string) $value);

        return $status === 'CANCELED' ? self::Cancelled : (self::tryFrom($status) ?? self::Unknown);
    }

    public function isSuccess(): bool
    {
        return $this === self::Success;
    }
}
