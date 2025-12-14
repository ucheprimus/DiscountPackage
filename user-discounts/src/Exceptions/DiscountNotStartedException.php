<?php

namespace Owner\UserDiscounts\Exceptions;

class DiscountNotStartedException extends DiscountException
{
    public function __construct(string $message = "Discount has not started yet", int $code = 400, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}