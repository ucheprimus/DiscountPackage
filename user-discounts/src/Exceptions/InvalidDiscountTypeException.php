<?php

namespace Owner\UserDiscounts\Exceptions;

class InvalidDiscountTypeException extends DiscountException
{
    public function __construct(string $message = "Invalid discount type", int $code = 400, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}