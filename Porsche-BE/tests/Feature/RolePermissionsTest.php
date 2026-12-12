<?php

namespace Tests\Feature;

use App\Support\Permissions;
use Tests\TestCase;

class RolePermissionsTest extends TestCase
{
    public function test_sales_manager_and_sales_executive_have_distinct_customer_order_permissions(): void
    {
        $this->assertTrue(Permissions::allows('sales_manager', 'customers', 'view_team'));
        $this->assertTrue(Permissions::allows('sales_manager', 'customers', 'assign'));
        $this->assertTrue(Permissions::allows('sales_manager', 'orders', 'approve_quotes'));
        $this->assertFalse(Permissions::allows('sales_executive', 'customers', 'view_team'));
        $this->assertTrue(Permissions::allows('sales_executive', 'customers', 'view_own'));
        $this->assertTrue(Permissions::allows('sales_executive', 'orders', 'view_own'));
    }

    public function test_inventory_staff_and_experts_do_not_have_invoice_or_account_access(): void
    {
        $this->assertFalse(Permissions::allows('inventory_manager', 'invoices'));
        $this->assertFalse(Permissions::allows('inventory_manager', 'accounts'));
        $this->assertSame([], Permissions::modulesForRole('expert'));
        $this->assertSame([], Permissions::modulesForRole('chuyen_gia'));
    }

    public function test_required_roles_are_explicit_in_the_permission_matrix(): void
    {
        $roles = Permissions::roleCodes();

        foreach ([
            'super_admin',
            'sales_manager',
            'sales_executive',
            'service_advisor',
            'inventory_manager',
            'chief_accountant',
            'expert',
        ] as $role) {
            $this->assertContains($role, $roles);
        }

        $this->assertSame(
            ['dashboard', 'customers', 'orders', 'invoices', 'inventory', 'appointments', 'test_drives', 'chat', 'staff', 'accounts'],
            array_keys(Permissions::MODULES)
        );
    }
}
