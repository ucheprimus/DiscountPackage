<?php

namespace Owner\UserDiscounts\Tests\Unit;

use Owner\UserDiscounts\Tests\TestCase;

class SyntaxTest extends TestCase
{
    /** @test */
    public function discount_service_class_exists()
    {
        $this->assertTrue(class_exists(\Owner\UserDiscounts\Services\DiscountService::class));
    }
    
    /** @test */
    public function exception_classes_exist()
    {
        $this->assertTrue(class_exists(\Owner\UserDiscounts\Exceptions\DiscountException::class));
        $this->assertTrue(class_exists(\Owner\UserDiscounts\Exceptions\DiscountNotActiveException::class));
        $this->assertTrue(class_exists(\Owner\UserDiscounts\Exceptions\DiscountExpiredException::class));
        $this->assertTrue(class_exists(\Owner\UserDiscounts\Exceptions\UserUsageLimitReachedException::class));
    }
}