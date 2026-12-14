<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    public function test_user_can_update_profile(): void
    {
        $user = $this->executive();

        $this->actingAs($user)->get('/profile')->assertOk();

        $this->actingAs($user)->put('/profile', [
            'name' => 'Ravi Kumar',
            'email' => 'Ravi@Example.com',
            'phone' => '9876543210',
        ])->assertRedirect('/profile')->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('Ravi Kumar', $user->name);
        $this->assertSame('ravi@example.com', $user->email);
    }

    public function test_password_change_needs_current_password(): void
    {
        $user = $this->executive();

        $this->actingAs($user)->put('/profile/password', [
            'current_password' => 'wrong',
            'password' => 'newpass123',
            'password_confirmation' => 'newpass123',
        ])->assertSessionHasErrorsIn('password', 'current_password');

        $this->actingAs($user)->put('/profile/password', [
            'current_password' => 'password1',
            'password' => 'newpass123',
            'password_confirmation' => 'newpass123',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('newpass123', $user->fresh()->password));
    }
}
