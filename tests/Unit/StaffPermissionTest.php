<?php

namespace Tests\Unit;

use App\Models\User;
use PHPUnit\Framework\TestCase;

class StaffPermissionTest extends TestCase
{
    public function test_ticket_seller_can_manage_bookings_but_cannot_check_tickets_or_view_reports(): void
    {
        $seller = new User(['role' => User::ROLE_TICKET_SELLER]);

        $this->assertTrue($seller->hasPermission('manage_bookings'));
        $this->assertTrue($seller->hasPermission('pos'));
        $this->assertFalse($seller->hasPermission('check_tickets'));
        $this->assertFalse($seller->hasPermission('manage_reports'));
    }

    public function test_ticket_checker_can_check_tickets_without_booking_or_report_access(): void
    {
        $checker = new User(['role' => User::ROLE_TICKET_CHECKER]);

        $this->assertTrue($checker->hasPermission('check_tickets'));
        $this->assertFalse($checker->hasPermission('pos'));
        $this->assertFalse($checker->hasPermission('manage_bookings'));
        $this->assertFalse($checker->hasPermission('manage_reports'));
    }
}
