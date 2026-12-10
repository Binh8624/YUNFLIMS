<?php

namespace Tests\Unit;

use App\Models\User;
use PHPUnit\Framework\TestCase;

/**
 * Ma trận quyền hiện tại (App\Models\User::hasPermission).
 */
class StaffPermissionTest extends TestCase
{
    public function test_ticket_seller_sells_tickets_and_concessions_but_cannot_manage_system_data(): void
    {
        $seller = new User(['role' => User::ROLE_TICKET_SELLER]);

        $this->assertTrue($seller->hasPermission('sell_tickets'));
        $this->assertTrue($seller->hasPermission('manage_concessions'));
        $this->assertFalse($seller->hasPermission('manage_bookings'));
        $this->assertFalse($seller->hasPermission('manage_payments'));
        $this->assertFalse($seller->hasPermission('manage_cinema'));
        $this->assertFalse($seller->hasPermission('manage_users'));
        // Không xem được báo cáo doanh thu toàn rạp ở khu quản trị, chỉ báo cáo ca của mình.
        $this->assertFalse($seller->hasPermission('manage_reports'));
        $this->assertTrue($seller->hasPermission('staff_reports'));
        $this->assertTrue($seller->hasPermission('view_schedule'));
    }

    public function test_ticket_checker_only_checks_tickets(): void
    {
        $checker = new User(['role' => User::ROLE_TICKET_CHECKER]);

        $this->assertTrue($checker->hasPermission('check_tickets'));
        $this->assertFalse($checker->hasPermission('sell_tickets'));
        $this->assertFalse($checker->hasPermission('manage_concessions'));
        $this->assertFalse($checker->hasPermission('manage_bookings'));
        $this->assertFalse($checker->hasPermission('manage_reports'));
        $this->assertTrue($checker->hasPermission('staff_reports'));
    }

    public function test_legacy_admin_role_is_treated_as_super_admin(): void
    {
        $admin = new User(['role' => User::ROLE_ADMIN]);

        $this->assertTrue($admin->isAdminStaff());
        $this->assertTrue($admin->hasPermission('manage_users'));
        $this->assertTrue($admin->managesAllCinemas());
    }

    public function test_customer_has_no_staff_permission(): void
    {
        $customer = new User(['role' => User::ROLE_CUSTOMER]);

        $this->assertFalse($customer->isAdminStaff());
        $this->assertFalse($customer->hasPermission('access_admin'));
    }
}
