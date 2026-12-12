<?php

namespace Tests\Feature;

use App\Services\TotpService;
use Tests\TestCase;

class TotpServiceTest extends TestCase
{
    public function test_totp_matches_rfc_sha1_vector_and_rejects_invalid_codes(): void
    {
        $service = app(TotpService::class);
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

        $this->assertTrue($service->verify($secret, '287082', 59));
        $this->assertFalse($service->verify($secret, '287083', 59));
        $this->assertFalse($service->verify($secret, '28A082', 59));
    }

    public function test_two_factor_is_required_for_super_admin_invoice_and_customer_roles(): void
    {
        config(['admin.two_factor_required' => true]);
        $service = app(TotpService::class);

        $this->assertTrue($service->requiredForRole('super_admin'));
        $this->assertTrue($service->requiredForRole('chief_accountant'));
        $this->assertTrue($service->requiredForRole('sales_executive'));
        $this->assertFalse($service->requiredForRole('inventory_manager'));
    }

    public function test_development_setting_can_disable_two_factor_requirement(): void
    {
        config(['admin.two_factor_required' => false]);
        $service = app(TotpService::class);

        $this->assertFalse($service->requiredForRole('super_admin'));
        $this->assertFalse($service->requiredForRole('chief_accountant'));
    }
}
