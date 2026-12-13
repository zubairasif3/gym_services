<?php

namespace App\Services\GoogleCalendar;

use RuntimeException;

class GoogleCalendarException extends RuntimeException
{
    public function __construct(
        string $message,
        public int $status = 0,
    ) {
        parent::__construct($message);
    }

    public function isGone(): bool
    {
        return $this->status === 410;
    }
}
