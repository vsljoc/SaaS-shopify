<?php

declare(strict_types=1);

namespace Tests\Feature\Calendar;

use App\Models\User;
use App\Services\GoogleApp;
use App\Services\TwoStepSignIn;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

/** Continue with Google, and the page where the platform owner sets it up. */
final class GoogleSignInTest extends CalendarTestCase
{
    private const ID = '123-abc.apps.googleusercontent.com';

    private array $me = ['sub' => 'g-1', 'email' => 'New@Example.test', 'email_verified' => true, 'name' => 'Nia New'];

    private bool $refuses = false;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::table('users', function (Blueprint $t): void {
            $t->string('remember_token')->nullable();
            $t->timestamp('suspended_at')->nullable();
            $t->text('two_step_secret')->nullable();
            $t->text('two_step_codes')->nullable();
            $t->timestamp('two_step_on_at')->nullable();
            $t->unsignedBigInteger('two_step_slot')->nullable();
        });
        Http::fake(['oauth2.googleapis.com/*' => fn () => $this->refuses ? Http::response(['error' => 'invalid_client'], 401) : Http::response(['access_token' => 'access']), 'openidconnect.googleapis.com/*' => fn () => Http::response($this->me)]);
        app(GoogleApp::class)->save(self::ID, 'test-secret', true, $this->owner->id);
    }

    private function signIn(): TestResponse
    {
        $go = $this->get('/auth/google');
        parse_str((string) parse_url((string) $go->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->assertSame([self::ID, 'openid email profile', route('auth.google.callback')], [$q['client_id'], $q['scope'], $q['redirect_uri']]);

        return $this->get('/auth/google/callback?'.http_build_query(['code' => 'abc', 'state' => $q['state']]));
    }

    public function test_somebody_new_gets_an_account_that_needs_no_mail_and_comes_back_to_it(): void
    {
        $this->get('/auth/login')->assertOk()->assertSee('Continue with Google');
        $this->get('/auth/register')->assertOk()->assertSee('Continue with Google');
        $this->signIn()->assertRedirect('/dashboard');
        $user = User::query()->where('google_id', 'g-1')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['new@example.test', 'Nia New', 'customer_owner', true], [$user->email, $user->name, $user->role, $user->hasVerifiedEmail()]);
        auth()->logout();
        // Another address at Google later is still the same person.
        $this->me['email'] = 'changed@example.test';
        $this->signIn()->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertSame(2, User::query()->count());
    }

    public function test_an_account_with_this_address_is_used_and_keeps_its_password(): void
    {
        $this->me['email'] = 'ASHA@example.test';
        $this->signIn()->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($this->owner);
        $this->assertTrue(Hash::check('password', $this->owner->refresh()->password));
        auth()->logout();
        $this->me['sub'] = 'g-2';
        $this->signIn()->assertSessionHasErrors('google');
        $this->assertGuest();
    }

    public function test_a_stranger_who_took_the_address_first_is_locked_out(): void
    {
        $this->owner->forceFill(['email_verified_at' => null])->save();
        $this->me['email'] = 'asha@example.test';
        $this->signIn()->assertRedirect('/dashboard');
        $this->assertFalse(Hash::check('password', $this->owner->refresh()->password));
        $this->assertTrue($this->owner->hasVerifiedEmail());
    }

    public function test_two_steps_locked_accounts_and_unconfirmed_addresses_still_count(): void
    {
        $this->me['email'] = 'asha@example.test';
        $this->owner->forceFill(['two_step_secret' => encrypt('SECRET'), 'two_step_on_at' => now()])->save();
        $this->signIn()->assertRedirect(route('auth.two-step'))->assertSessionHas(TwoStepSignIn::PENDING);
        $this->assertGuest();
        $this->owner->forceFill(['two_step_on_at' => null, 'suspended_at' => now()])->save();
        $this->signIn()->assertSessionHasErrors('google');
        $this->assertGuest();
        $this->me = ['sub' => 'g-9', 'email' => 'other@example.test', 'email_verified' => false];
        $this->signIn()->assertSessionHasErrors('google');
        $this->get('/auth/google/callback?code=abc&state=forged')->assertSessionHasErrors('google');
        $this->assertSame(1, User::query()->count());
    }

    public function test_only_the_platform_owner_sets_it_up_and_the_secret_stays_hidden(): void
    {
        $this->actingAs($this->owner)->get('/platform/google')->assertForbidden();
        $root = $this->user('Root', 'root@example.test');
        $root->forceFill(['role' => 'super_admin'])->save();
        $this->actingAs($root)->get('/platform/google')->assertOk()->assertSee(self::ID)->assertSee(route('auth.google.callback'))->assertSee(route('calendar.connect.callback', 'google'))->assertDontSee('test-secret');
        $this->assertStringNotContainsString('test-secret', (string) DB::table('platform_settings')->where('key', GoogleApp::SETTING)->value('value'));
        $this->put('/platform/google', ['client_id' => 'nonsense', 'sign_in' => 1])->assertSessionHasErrors('client_id');
        $this->put('/platform/google', ['client_id' => '9-z.apps.googleusercontent.com', 'sign_in' => 1])->assertSessionHasErrors('client_secret');
        $this->put('/platform/google', ['client_id' => self::ID, 'client_secret' => '', 'sign_in' => 0])->assertSessionHasNoErrors();
        $this->assertSame('test-secret', app(GoogleApp::class)->keys()['secret']);
        // A secret that Google refuses is said at once and not saved; switching off still works.
        $this->refuses = true;
        $this->put('/platform/google', ['client_id' => self::ID, 'client_secret' => 'wrong-one', 'sign_in' => 1])->assertSessionHasErrors('client_secret');
        $this->put('/platform/google', ['client_id' => self::ID, 'client_secret' => '', 'sign_in' => 1])->assertSessionHasErrors('client_secret');
        $this->assertSame('test-secret', app(GoogleApp::class)->keys()['secret']);
        $this->put('/platform/google', ['client_id' => self::ID, 'client_secret' => '', 'sign_in' => 0])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get('/auth/login')->assertOk()->assertDontSee('Continue with Google');
        $this->get('/auth/google')->assertNotFound();
    }
}
