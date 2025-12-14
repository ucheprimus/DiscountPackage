<?php

namespace Owner\UserDiscounts\Exceptions;

class GlobalUsageLimitReachedException extends UsageLimitReachedException
{
    public function __construct(string $message = "Global usage limit reached", int $code = 400, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}