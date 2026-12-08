<?php

namespace Tests\Feature;

use App\Services\SchoolPortalLink;
use Tests\TestCase;

final class SchoolPortalLinkTest extends TestCase
{
    public function test_production_link_requires_matching_host_and_release(): void
    {
        config([
            'app.url'=>'https://school-a.example.be',
            'portal_tenancy.enabled'=>true,
            'portal_tenancy.local_demo'=>false,
            'portal_tenancy.hosts_json'=>'{"school-a.example.be":1,"school-b.example.be":2}',
        ]);
        self::assertSame('https://school-a.example.be/',SchoolPortalLink::forSchool(1,'School A',null));
        self::assertNull(SchoolPortalLink::forSchool(2,'School B','school-b.example.be'));
        self::assertNull(SchoolPortalLink::forSchool(2,'School B','school-a.example.be'));
        config(['portal_tenancy.hosts_json'=>'{"school-a.example.be":2}']);
        self::assertNull(SchoolPortalLink::forSchool(1,'School A',null));
    }

    public function test_demo_flag_does_not_make_test_links_in_nonlocal_environment(): void
    {
        config(['app.url'=>'http://lvs-a.test:8001','portal_tenancy.local_demo'=>true,
            'portal_tenancy.enabled'=>true,'portal_tenancy.hosts_json'=>'{"lvs-a.test":1,"lvs-b.test":2}']);
        self::assertNull(SchoolPortalLink::forSchool(1,'Testschool A',null));
        self::assertNull(SchoolPortalLink::forSchool(2,'Testschool B','lvs-b.test'));
    }
}
