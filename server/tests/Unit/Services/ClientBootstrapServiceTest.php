<?php

namespace Tests\Unit\Services;

use App\Services\ClientBootstrapService;
use PHPUnit\Framework\TestCase;

class ClientBootstrapServiceTest extends TestCase
{
    public function test_subscription_status_derivation(): void
    {
        $now = 1_700_000_000;
        $this->assertSame(['active', false],
            ClientBootstrapService::deriveSubscriptionStatus(false, 1, $now + 10, 100, 10, $now));
        $this->assertSame(['active', false],
            ClientBootstrapService::deriveSubscriptionStatus(false, 1, null, 100, 10, $now));
        $this->assertSame(['expired', false],
            ClientBootstrapService::deriveSubscriptionStatus(false, 1, $now - 1, 100, 10, $now));
        // Legacy expired_at = 0 counts as expired when a plan exists.
        $this->assertSame(['expired', false],
            ClientBootstrapService::deriveSubscriptionStatus(false, 1, 0, 100, 10, $now));
        $this->assertSame(['traffic_exhausted', true],
            ClientBootstrapService::deriveSubscriptionStatus(false, 1, $now + 10, 100, 100, $now));
        // transfer_enable <= 0 is unlimited quota, not exhausted.
        $this->assertSame(['no_plan', false],
            ClientBootstrapService::deriveSubscriptionStatus(false, null, null, 0, 0, $now));
        $this->assertSame(['active', false],
            ClientBootstrapService::deriveSubscriptionStatus(false, 1, $now + 10, 0, 999999, $now));
        $this->assertSame(['banned', false],
            ClientBootstrapService::deriveSubscriptionStatus(true, 1, $now + 10, 100, 10, $now));
    }

    public function test_region_parsing_prefers_field_then_tag_then_name(): void
    {
        $this->assertSame('SG', ClientBootstrapService::parseRegion('SG', ['region:JP'], '香港 01'));
        $this->assertSame('JP', ClientBootstrapService::parseRegion(null, ['region:JP'], '香港 01'));
        $this->assertSame('HK', ClientBootstrapService::parseRegion(null, [], '香港 01'));
        $this->assertSame('US', ClientBootstrapService::parseRegion(null, ['US West'], 'Node 1'));
        // Short codes must stand alone.
        $this->assertNull(ClientBootstrapService::parseRegion(null, [], 'BUSINESS Node'));
        $this->assertNull(ClientBootstrapService::parseRegion(null, [], 'Node 1'));
    }
}
