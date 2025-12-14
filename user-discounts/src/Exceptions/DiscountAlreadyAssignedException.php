<?php

namespace Owner\UserDiscounts\Exceptions;

class DiscountAlreadyAssignedException extends DiscountException
{
    public function __construct(string $message = "Discount already assigned to user", int $code = 400, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}