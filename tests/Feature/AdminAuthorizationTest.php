<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AdminAuthorizationTest extends TestCase
{
    public function test_guest_is_redirected_from_admin_dashboard(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }

    public function test_customer_cannot_access_admin_dashboard(): void
    {
        $customer = new User([
            'name' => 'Test Customer',
            'email' => 'customer@example.test',
            'role' => 'customer',
        ]);
        $customer->forceFill(['is_active' => true]);

        $this->actingAs($customer)
            ->get(route('admin.dashboard'))
            ->assertForbidden();
    }

    public function test_customer_cannot_access_admin_reports(): void
    {
        $customer = new User([
            'name' => 'Test Customer',
            'email' => 'customer@example.test',
            'role' => 'customer',
        ]);
        $customer->forceFill(['is_active' => true]);

        $this->actingAs($customer)
            ->get(route('admin.reports.index'))
            ->assertForbidden();
    }

    public function test_customer_cannot_access_admin_activity_logs(): void
    {
        $customer = new User([
            'name' => 'Test Customer',
            'email' => 'customer@example.test',
            'role' => 'customer',
        ]);
        $customer->forceFill(['is_active' => true]);

        $this->actingAs($customer)
            ->get(route('admin.activity-logs.index'))
            ->assertForbidden();
    }

    public function test_cinema_creation_and_deletion_routes_are_not_registered(): void
    {
        $this->assertFalse(Route::has('admin.cinemas.create'));
        $this->assertFalse(Route::has('admin.cinemas.store'));
        $this->assertFalse(Route::has('admin.cinemas.destroy'));
    }

    public function test_admin_payment_page_was_removed_for_every_role(): void
    {
        // Trang /admin/payments đã bỏ theo yêu cầu; không vai trò nào (kể cả bán vé) mở được.
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('admin.payments.index'));

        $seller = new User([
            'name' => 'Ticket Seller',
            'email' => 'seller@example.test',
            'role' => User::ROLE_TICKET_SELLER,
        ]);
        $seller->forceFill(['is_active' => true, 'cinema_id' => 1]);

        $this->actingAs($seller)->get('/admin/payments')->assertNotFound();
    }

    public function test_ticket_checker_cannot_access_the_point_of_sale(): void
    {
        $checker = new User([
            'name' => 'Ticket Checker',
            'email' => 'checker@example.test',
            'role' => User::ROLE_TICKET_CHECKER,
        ]);
        $checker->forceFill(['is_active' => true]);

        $this->actingAs($checker)
            ->get(route('staff.pos.index'))
            ->assertForbidden();
    }
}
