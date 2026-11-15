<?php

namespace Tests\Feature;

use App\Mail\AccountRecoveryMail;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Auth\AccountLinks;
use App\Services\ShopAdministration;
use App\Support\PlanEligibility;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class InvitationSecurityTest extends TestCase
{
    use LazilyRefreshDatabase;

    /** @return array{Tenant,User,User,string} */
    private function invitation(): array
    {
        $shop = Tenant::factory()->create();
        $owner = User::factory()->owner()->create(['tenant_id' => $shop->id]);
        Mail::fake();
        $this->withinTenant($shop, fn () => app(ShopAdministration::class)->invite($owner, $shop, ['name' => 'Invited', 'email' => 'invited@example.test', 'role' => 'cashier']));
        $staff = User::query()->where('email', 'invited@example.test')->sole();

        return [$shop, $owner, $staff, $this->token()];
    }

    private function token(): string
    {
        parse_str(parse_url(Mail::sent(AccountRecoveryMail::class)->last()->resetUrl, PHP_URL_FRAGMENT), $fragment);

        return $fragment['token'];
    }

    #[TestWith(['expired'])]
    #[TestWith(['wrong-token'])]
    #[TestWith(['wrong-purpose'])]
    #[TestWith(['wrong-email'])]
    #[TestWith(['wrong-role'])]
    #[TestWith(['wrong-shop'])]
    #[TestWith(['wrong-version'])]
    #[TestWith(['cancelled'])]
    #[TestWith(['failed'])]
    #[TestWith(['suspended'])]
    #[TestWith(['disabled-sender'])]
    public function test_invitation_rejects_invalid_bindings_and_lifecycle(string $case): void
    {
        [$shop,$owner,$staff,$token] = $this->invitation();
        $email = $staff->email;
        $before = $staff->password;
        if ($case === 'expired') {
            DB::table('staff_invitations')->where('user_id', $staff->id)->update(['expires_at' => now()]);
        }
        if ($case === 'wrong-token') {
            $token = str_repeat('a', 64);
        }
        if ($case === 'wrong-purpose') {
            DB::table('account_links')->where('user_id', $staff->id)->update(['purpose' => 'reset']);
        }
        if ($case === 'wrong-email') {
            $email = 'other@example.test';
        }
        if ($case === 'wrong-role') {
            DB::table('account_links')->where('user_id', $staff->id)->update(['role' => 'owner']);
        }
        if ($case === 'wrong-shop') {
            DB::table('account_links')->where('user_id', $staff->id)->update(['tenant_id' => Tenant::factory()->create()->id]);
        }
        if ($case === 'wrong-version') {
            DB::table('account_links')->where('user_id', $staff->id)->increment('session_version');
        }
        if ($case === 'cancelled') {
            $this->withinTenant($shop, fn () => app(ShopAdministration::class)->invitation($owner, $shop, $staff, 'cancel'));
        }
        if ($case === 'failed') {
            DB::table('account_links')->where('user_id', $staff->id)->update(['delivery_status' => 'failed']);
        }
        if ($case === 'suspended') {
            $shop->update(['status' => 'suspended']);
        }
        if ($case === 'disabled-sender') {
            $owner->forceFill(['is_active' => false])->save();
        }
        $this->assertFalse(app(AccountLinks::class)->consumeInvitation($email, $token, 'Staff-Password-123'));
        $this->assertFalse($staff->fresh()->is_active);
        $this->assertSame($before, $staff->fresh()->password);
        Mail::assertSent(AccountRecoveryMail::class, 1);
    }

    public function test_resend_rotates_credentials_and_acceptance_consumes_only_once(): void
    {
        $this->freezeTime();
        [$shop,$owner,$staff,$old] = $this->invitation();
        $this->travel(61)->seconds();
        $this->withinTenant($shop, fn () => app(ShopAdministration::class)->invitation($owner, $shop, $staff, 'resend'));
        $new = $this->token();
        $this->assertNotSame($old, $new);
        $links = app(AccountLinks::class);
        $this->assertFalse($links->consumeInvitation($staff->email, $old, 'Staff-Password-123'));
        $this->assertTrue($links->consumeInvitation($staff->email, $new, 'Staff-Password-123'));
        $this->assertFalse($links->consumeInvitation($staff->email, $new, 'Staff-Password-123'));
        $this->assertTrue(Hash::check('Staff-Password-123', $staff->fresh()->password));
        $this->assertFalse($staff->fresh()->hasVerifiedEmail());
        $this->assertDatabaseCount('account_links', 0);
        Mail::assertSent(AccountRecoveryMail::class, 2);
    }

    public function test_cancellation_and_expiry_release_capacity_without_creating_usable_accounts(): void
    {
        [$shop,$owner,$staff] = $this->invitation();
        $plans = app(PlanEligibility::class);
        $this->assertSame(2, $plans->staffCount($shop));
        $this->withinTenant($shop, fn () => app(ShopAdministration::class)->invitation($owner, $shop, $staff, 'cancel'));
        $this->assertSame(1, $plans->staffCount($shop));
        $this->withinTenant($shop, fn () => app(ShopAdministration::class)->invitation($owner, $shop, $staff, 'cancel'));
        $this->assertFalse($staff->fresh()->is_active);
        $this->travel(61)->seconds();
        $this->withinTenant($shop, fn () => app(ShopAdministration::class)->invitation($owner, $shop, $staff, 'resend'));
        $this->assertSame(2, $plans->staffCount($shop));
        $this->travel(61)->minutes();
        $this->assertSame(1, $plans->staffCount($shop));
        Mail::assertSent(AccountRecoveryMail::class, 2);
    }

    public function test_delivery_failure_preserves_reserved_capacity_and_disabled_account(): void
    {
        $shop = Tenant::factory()->create();
        $owner = User::factory()->owner()->create(['tenant_id' => $shop->id]);
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('synthetic mail failure'));
        $this->withinTenant($shop, fn () => app(ShopAdministration::class)->invite($owner, $shop, ['name' => 'Invited', 'email' => 'failed@example.test', 'role' => 'cashier']));
        $this->assertSame('failed', DB::table('account_links')->where('purpose', 'invite')->value('delivery_status'));
        $this->assertDatabaseHas('users', ['email' => 'failed@example.test', 'is_active' => false]);
        $this->assertSame(2, app(PlanEligibility::class)->staffCount($shop));
    }

    public function test_uncommitted_invitation_never_sends_mail_or_reserves_permanent_capacity(): void
    {
        $shop = Tenant::factory()->create();
        $owner = User::factory()->owner()->create(['tenant_id' => $shop->id]);
        Mail::fake();
        DB::beginTransaction();
        $this->withinTenant($shop, fn () => app(ShopAdministration::class)->invite($owner, $shop, ['name' => 'Invited', 'email' => 'rollback@example.test', 'role' => 'cashier']));
        Mail::assertNothingSent();
        DB::rollBack();
        $this->assertDatabaseMissing('users', ['email' => 'rollback@example.test']);
        $this->assertDatabaseCount('staff_invitations', 0);
        Mail::assertNothingSent();
    }
}
