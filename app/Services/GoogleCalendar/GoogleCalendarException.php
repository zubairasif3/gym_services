<?php

namespace App\Services\GoogleCalendar;

use RuntimeException;

class GoogleCalendarException extends RuntimeException
{
    public function __construct(
        string $message,
        public int $status = 0,
        public ?string $errorCode = null,
    ) {
        parent::__construct($message);
    }

    public function isGone(): bool
    {
        return $this->status === 410;
    }

    public function isAuthError(): bool
    {
        if (in_array($this->status, [401, 403], true)) {
            return true;
        }

        $code = strtolower((string) $this->errorCode);
        $message = strtolower($this->getMessage());

        return $code === 'invalid_grant'
            || str_contains($message, 'invalid_grant')
            || $code === 'unauthorized'
            || str_contains($message, 'invalid credentials');
    }
}
