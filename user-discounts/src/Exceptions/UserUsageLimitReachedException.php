<?php

namespace Owner\UserDiscounts\Exceptions;

class UserUsageLimitReachedException extends UsageLimitReachedException
{
    public function __construct(string $message = "User usage limit reached", int $code = 400, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}