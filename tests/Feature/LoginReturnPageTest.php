<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginReturnPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_returns_to_the_page_they_came_from(): void
    {
        $this->loginFrom(url('/movies?genre=1'))->assertRedirect(url('/movies?genre=1'));
    }

    public function test_outside_addresses_are_ignored(): void
    {
        foreach (['https://trang-la.example/x', '//trang-la.example', url('/').'.trang-la.example/x', url('/').'@trang-la.example/', 'javascript:alert(1)'] as $target) {
            $this->loginFrom($target)->assertRedirect(route('home'));
            auth()->logout();
            $this->flushSession();
        }
    }

    private function loginFrom(string $target)
    {
        $user = User::factory()->create(['password' => bcrypt('matkhau123')]);
        $user->forceFill(['is_active' => true])->save();
        $this->get(route('login', ['redirect' => $target]))->assertOk();

        return $this->post(route('login'), ['email' => $user->email, 'password' => 'matkhau123']);
    }
}
