<?php

namespace Owner\UserDiscounts\Exceptions;

class UsageLimitReachedException extends DiscountException
{
    public function __construct(string $message = "Usage limit reached", int $code = 400, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}