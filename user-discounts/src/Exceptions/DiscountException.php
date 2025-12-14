<?php

namespace Owner\UserDiscounts\Exceptions;

use Exception;

class DiscountException extends Exception
{
    public function __construct(string $message = "", int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
    
    public function render($request)
    {
        if ($request->expectsJson()) {
            return response()->json([
                'error' => $this->getMessage(),
                'code' => $this->getCode(),
            ], 400);
        }
        
        return back()->withErrors([$this->getMessage()]);
    }
}