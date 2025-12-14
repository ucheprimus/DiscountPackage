<?php

namespace Owner\UserDiscounts\Exceptions;

class DiscountNotActiveException extends DiscountException
{
    public function __construct(string $message = "Discount is not active", int $code = 400, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}