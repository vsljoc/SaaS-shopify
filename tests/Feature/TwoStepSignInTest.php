<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesBilling;
use Tests\TestCase;

/** Signing in with a second step, and the list of who changed what. */
final class TwoStepSignInTest extends TestCase
{
    use MakesBilling;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeBilling();
        (require database_path('migrations/2027_01_19_000001_add_two_step_and_audit_log.php'))->up();
        $this->withoutVite();
        $this->admin = $this->boss();
    }

    private function said(): array
    {
        return DB::table('audit_log')->orderBy('id')->pluck('summary')->all();
    }

    public function test_the_second_step_is_set_up_asked_for_and_turned_off(): void
    {
        $this->actingAs($this->admin);
        $this->post('/settings/two-step', ['password' => 'wrong'])->assertSessionHasErrors('password', null, 'twoStep');
        $this->post('/settings/two-step', ['password' => 'password'])->assertSessionHasNoErrors();
        $page = $this->get('/settings')->assertOk()->assertSee('<svg', false)->assertSee('Type the six numbers')->getContent();
        $this->assertSame(1, preg_match('/Type this key: <code>([A-Z2-7 ]+)</', $page, $m));
        $secret = str_replace(' ', '', $m[1]);
        $code = fn (): string => Totp::at($secret, intdiv(now()->getTimestamp(), 30));
        $this->put('/settings/two-step', ['code' => '000000'])->assertSessionHasErrors('code', null, 'twoStep');
        $codes = $this->put('/settings/two-step', ['code' => $code()])->assertSessionHasNoErrors()->getSession()->get('two_step_codes');
        $this->assertCount(10, $codes);
        $this->get('/settings')->assertSee($codes[0])->assertSee('10 of 10');
        $this->get('/settings')->assertDontSee($codes[0]);
        $stored = DB::table('users')->where('id', $this->admin->id)->first();
        $this->assertStringNotContainsString($secret, $stored->two_step_secret);
        $this->assertStringNotContainsString(str_replace('-', '', $codes[0]), $stored->two_step_codes);

        $this->post('/auth/logout');
        $this->assertGuest();
        $in = ['email' => 'boss@example.test', 'password' => 'password'];
        $this->post('/auth/login', ['password' => 'no'] + $in)->assertSessionHasErrors('email');
        $this->post('/auth/login', $in)->assertRedirect('/auth/two-step');
        $this->assertGuest();
        $this->get('/auth/two-step')->assertOk()->assertSee('Enter your code');
        // The code that turned it on can't be used a second time.
        $this->post('/auth/two-step', ['code' => $code()])->assertSessionHasErrors('code');
        $this->assertGuest();
        Carbon::setTestNow(now()->addMinute());
        $this->post('/auth/two-step', ['code' => $code()])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($this->admin);

        $this->post('/auth/logout');
        $this->post('/auth/login', $in);
        $this->post('/auth/two-step', ['code' => strtolower($codes[3])])->assertRedirect('/dashboard');
        $this->post('/auth/logout');
        $this->post('/auth/login', $in);
        $this->post('/auth/two-step', ['code' => $codes[3]])->assertSessionHasErrors('code');
        Carbon::setTestNow(now()->addMinutes(11));
        $this->post('/auth/two-step', ['code' => $code()])->assertRedirect('/auth/login');
        $this->assertGuest();

        $this->actingAs($this->admin->refresh());
        $this->delete('/settings/two-step', ['password' => 'no'])->assertSessionHasErrors('password', null, 'twoStep');
        $this->delete('/settings/two-step', ['password' => 'password'])->assertSessionHasNoErrors();
        $this->assertNull($this->admin->refresh()->two_step_secret);
        $said = $this->said();
        foreach (['Turned on two-step sign-in', 'Signed in', 'Signed out', 'Somebody typed a wrong password for this account', 'Signed in with a recovery code; 9 left', 'Turned off two-step sign-in'] as $line) {
            $this->assertContains($line, $said);
        }
    }

    public function test_guessing_is_stopped_for_the_account(): void
    {
        $secret = Totp::secret();
        app(\App\Services\TwoStepSignIn::class)->turnOn($this->admin, $secret, Totp::at($secret, intdiv(now()->getTimestamp(), 30)));
        foreach (range(1, 10) as $try) {
            try {
                app(\App\Services\TwoStepSignIn::class)->check($this->admin, '000000');
                $this->fail();
            } catch (\Illuminate\Validation\ValidationException) {
            }
        }
        $this->expectExceptionMessage('Too many wrong codes');
        app(\App\Services\TwoStepSignIn::class)->check($this->admin, Totp::at($secret, intdiv(now()->getTimestamp(), 30) + 1));
    }

    public function test_the_platform_screens_need_it_and_changes_are_listed(): void
    {
        $this->actingAs($this->admin);
        config(['platform.two_step_required' => true]);
        $this->get('/platform/activity')->assertRedirect(route('settings.edit').'#two-step');
        config(['platform.two_step_required' => false]);
        $this->put('/platform/tools', ['shown' => ['inventory'], 'on' => ['inventory']])->assertSessionHasNoErrors();
        $this->put('/platform/tools', ['shown' => ['nope']])->assertSessionHasErrors();
        $lines = DB::table('audit_log')->where('action', 'platform.tools.update')->get();
        $this->assertCount(1, $lines);
        $this->assertStringContainsString('Switched on: Inventory', $lines[0]->summary);
        $this->assertStringContainsString('boss@example.test', $lines[0]->who);
        $this->get('/platform/activity?q=INVENTORY')->assertOk()->assertSee('Switched on: Inventory');
        $this->get('/platform/activity?q=100%25')->assertOk()->assertSee('Nothing found');
        $this->actingAs($this->owner)->get('/platform/activity')->assertForbidden();
        Carbon::setTestNow(now()->addDays(400));
        $this->assertGreaterThan(0, app(\App\Services\AuditLog::class)->prune());
    }
}
