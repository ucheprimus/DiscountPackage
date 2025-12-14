<?php

namespace Owner\UserDiscounts\Exceptions;

class DiscountExpiredException extends DiscountException
{
    public function __construct(string $message = "Discount has expired", int $code = 400, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}