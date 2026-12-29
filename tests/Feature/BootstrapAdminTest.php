<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BootstrapAdminTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['tenancy.database.central_connection' => 'sqlite']);
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('guest');
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamps();
        });
    }

    public function test_creates_first_verified_admin_with_hashed_password(): void
    {
        $this->artisan('platform:bootstrap-admin', ['email' => 'Owner@studio.dev'])
            ->expectsQuestion('Administrator name', 'Owner')
            ->expectsQuestion('Password (at least 16 characters)', 'a-long-test-password')
            ->expectsQuestion('Confirm password', 'a-long-test-password')
            ->expectsConfirmation('Create this verified super administrator?', 'yes')
            ->assertSuccessful();

        $user = User::firstOrFail();
        $this->assertSame('owner@studio.dev', $user->email);
        $this->assertTrue($user->isSuperAdmin());
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertTrue(Hash::check('a-long-test-password', $user->password));
    }

    public function test_never_promotes_existing_email_or_creates_another_admin(): void
    {
        $user = User::create(['name' => 'Existing', 'email' => 'existing@studio.dev', 'password' => 'test-password', 'role' => 'guest']);
        $this->artisan('platform:bootstrap-admin', ['email' => $user->email])->assertFailed();
        $this->assertSame('guest', $user->fresh()->role);
        $user->update(['role' => 'super_admin']);
        $this->artisan('platform:bootstrap-admin', ['email' => 'new@studio.dev'])->assertFailed();
        $this->assertSame(1, User::count());
    }

    public function test_rejects_mismatched_password_without_creating_account(): void
    {
        $this->artisan('platform:bootstrap-admin', ['email' => 'owner@studio.dev'])
            ->expectsQuestion('Administrator name', 'Owner')
            ->expectsQuestion('Password (at least 16 characters)', 'a-long-test-password')
            ->expectsQuestion('Confirm password', 'different-password')
            ->assertFailed();
        $this->assertSame(0, User::count());
    }

    public function test_confirmation_is_required(): void
    {
        $this->artisan('platform:bootstrap-admin', ['email' => 'owner@studio.dev'])
            ->expectsQuestion('Administrator name', 'Owner')
            ->expectsQuestion('Password (at least 16 characters)', 'a-long-test-password')
            ->expectsQuestion('Confirm password', 'a-long-test-password')
            ->expectsConfirmation('Create this verified super administrator?', 'no')
            ->assertFailed();
        $this->assertSame(0, User::count());
    }
}
