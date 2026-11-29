<?php

namespace Tests\Feature;

use App\Models\User;
use App\UserRole;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserModelSecurityTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_safe_fields_fill_while_authorization_and_verification_fields_do_not(): void
    {
        $user = new User;
        $user->forceFill(['role' => UserRole::Cashier->value, 'tenant_id' => null]);
        $user->fill([
            'name' => 'Profile name', 'username' => 'profile', 'email' => 'profile@example.test', 'phone' => '+251911111111',
            'password' => 'Strong-Password-123', 'tenant_id' => 999, 'role' => 'super_admin',
            'permissions_json' => ['allow' => '*'], 'email_verified_at' => now(), 'is_otp_verified' => true, 'is_active' => true, 'session_version' => 999, 'last_login_at' => now(),
        ]);

        $this->assertSame('Profile name', $user->name);
        $this->assertSame('profile', $user->username);
        $this->assertSame('profile@example.test', $user->email);
        $this->assertSame('+251911111111', $user->phone);
        $this->assertSame(UserRole::Cashier->value, $user->role);
        $this->assertNull($user->tenant_id);
        $this->assertNull($user->permissions_json);
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->is_otp_verified);
        $this->assertNull($user->getAttribute('is_active'));
        $this->assertNull($user->getAttribute('session_version'));
        $this->assertNull($user->last_login_at);
        $this->assertTrue(Hash::check('Strong-Password-123', $user->getAuthPassword()));
    }

    public function test_stored_authentication_casts_and_relationship_remain_usable_without_secret_serialization(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['permissions_json' => ['schema_version' => 1, 'denied' => []]])->save();
        $fresh = $user->fresh();

        $this->assertTrue(Hash::check('password', $fresh->getAuthPassword()));
        $this->assertSame((int) $fresh->tenant_id, (int) $fresh->tenant->id);
        $this->assertTrue($fresh->is_otp_verified);
        $this->assertInstanceOf(CarbonInterface::class, $fresh->email_verified_at);
        $this->assertSame(['schema_version' => 1, 'denied' => []], $fresh->permissions_json);
        $this->assertArrayNotHasKey('password', $fresh->toArray());
        $this->assertArrayNotHasKey('remember_token', $fresh->toArray());
        $this->assertStringNotContainsString($fresh->getAuthPassword(), $fresh->toJson());
        $this->assertStringNotContainsString($fresh->remember_token, $fresh->toJson());
    }
}
