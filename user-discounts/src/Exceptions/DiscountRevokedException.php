<?php

namespace Owner\UserDiscounts\Exceptions;

class DiscountRevokedException extends DiscountException
{
    public function __construct(string $message = "Discount has been revoked", int $code = 400, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}