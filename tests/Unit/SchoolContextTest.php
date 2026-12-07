<?php

namespace Tests\Unit;

use App\Services\SchoolContext;
use PHPUnit\Framework\TestCase;

final class SchoolContextTest extends TestCase
{
    public function test_hosts_are_explicit_and_never_fall_back(): void
    {
        $map='{"a.example.be":1,"b.example.be":2}';
        self::assertSame(1,SchoolContext::resolveHost('a.example.be',$map));
        self::assertSame(2,SchoolContext::resolveHost('B.EXAMPLE.BE.',$map));
        self::assertNull(SchoolContext::resolveHost('unknown.example.be',$map));
        self::assertNull(SchoolContext::resolveHost('a.example.be','{"a.example.be":"1"}'));
        self::assertNull(SchoolContext::resolveHost('a.example.be','bad json'));
        self::assertNull(SchoolContext::resolveHost('a.example.be','{"a.example.be":1,"A.EXAMPLE.BE":2}'));
        self::assertNull(SchoolContext::resolveHost('a.example.be','[1,2]'));
    }

    public function test_context_cannot_change_mid_request(): void
    {
        $context=new SchoolContext();
        $context->bind(2);
        self::assertSame(2,$context->current());
        $this->expectException(\LogicException::class);
        $context->bind(1);
    }
}
