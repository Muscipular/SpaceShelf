<?php

namespace Tests\Unit;

use OGame\Support\NcNavigation;
use PHPUnit\Framework\TestCase;

class NcNavigationTest extends TestCase
{
    public function testOnlyKnownLocalPagesCanBeReturnDestinations(): void
    {
        foreach ([null, [], 'https://evil.example/nc', '//evil.example/nc', '/nc/api/state', '/nc/login', '/nc/../admin', "/nc\r\nLocation: https://evil.example"] as $value) {
            $this->assertSame('/nc', NcNavigation::safeReturn($value));
        }
        $this->assertSame('/nc/buildings?planet=42&group=facilities',
            NcNavigation::safeReturn('/nc/buildings?planet=42&group=facilities&action=delete#ignored'));
        $this->assertSame('/nc/research', NcNavigation::safeReturn('/nc/research?planet[]=42'));
        $this->assertSame('/nc', NcNavigation::safeReturn('/nc?planet=-1'));
    }
}
