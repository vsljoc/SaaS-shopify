<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\AccountPasswordReset;
use App\Models\User;
use App\Platform\SalesPages;
use App\Platform\ToolCatalog;
use App\Services\ToolSwitches;
use App\Site\PageSlugs;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Calendar\CalendarTestCase;

/** The platform's own public pages, and "Forgot your password?" of platform accounts. */
class PublicPagesTest extends CalendarTestCase
{
    private const HOST = 'http://127.0.0.1';

    protected function setUp(): void
    {
        parent::setUp();
        Schema::table('users', fn (Blueprint $t) => $t->rememberToken());
        Schema::create('password_reset_tokens', function (Blueprint $t) {
            $t->string('email')->primary();
            $t->string('token');
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity');
        });
    }

    public function test_every_page_opens_with_its_own_pictures_and_no_address_is_taken_from_customers(): void
    {
        $this->get(self::HOST.'/')->assertOk()->assertSee('Create your site')->assertSee('We are setting our plans');
        // Inventory starts switched off, so a new platform does not sell it yet.
        $this->get(self::HOST.'/inventory-management')->assertNotFound();
        $this->switchOn();
        foreach (SalesPages::tools() as $slug => $page) {
            $html = $this->get(self::HOST.'/'.$slug)->assertOk()->assertSee($page['h1'])->assertDontSee(':marketplace')->getContent();
            preg_match_all('#images/marketing/([a-z0-9-]+\.jpg)#', $html, $found);
            $this->assertNotEmpty($found[1]);
            foreach ($found[1] as $file) {
                $this->assertFileExists(public_path('images/marketing/'.$file));
            }
            $this->assertFalse(PageSlugs::isReserved($slug), $slug);
        }
        $this->assertFalse(PageSlugs::isReserved('about'));
        $this->get(self::HOST.'/about')->assertOk()->assertDontSee('The people behind it');
        config(['platform.company' => ['name' => 'Example Works', 'city' => 'Pune', 'story' => null, 'email' => 'hello@example.test']]);
        $this->get(self::HOST.'/about')->assertOk()->assertSee('Example Works in Pune.')->assertSee('hello@example.test');
        $this->get(self::HOST.'/no-such-page')->assertNotFound();
        $this->get(self::HOST.'/sitemap.xml')->assertOk()->assertSee('/online-booking<', false)->assertSee('/about<', false);
    }

    /** Every tool on but these. */
    private function switchOn(string ...$but): void
    {
        $all = array_keys(ToolCatalog::all());
        app(ToolSwitches::class)->save($all, array_values(array_diff($all, $but)), User::factory()->create(['role' => 'super_admin'])->id);
        $this->app->forgetInstance(ToolSwitches::class);
        app()->forgetScopedInstances();
    }

    public function test_a_switched_off_tool_is_not_sold(): void
    {
        $this->switchOn('calendar', 'ai');
        $this->get(self::HOST.'/website-builder')->assertOk()->assertDontSee('A site that answers and takes bookings');
        $this->get(self::HOST.'/online-booking')->assertNotFound();
        $this->get(self::HOST.'/')->assertOk()->assertDontSee('/online-booking', false);
        $this->get(self::HOST.'/sitemap.xml')->assertDontSee('/online-booking', false);
    }

    public function test_the_reset_link_works_once_and_signs_every_device_out(): void
    {
        Mail::fake();
        config(['session.driver' => 'database']);
        $user = User::factory()->create(['email' => 'owner@brand.test', 'role' => 'customer_owner']);
        DB::table('sessions')->insert(['id' => 'old-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);

        $this->get(self::HOST.'/auth/login')->assertOk()->assertSee('/auth/forgot-password', false);
        $this->get(self::HOST.'/auth/forgot-password')->assertOk();
        // An address without an account gets the same answer, and no email.
        $this->post(self::HOST.'/auth/forgot-password', ['email' => 'nobody@brand.test'])->assertRedirect(self::HOST.'/auth/forgot-password')->assertSessionHasNoErrors()->assertSessionHas('status');
        Mail::assertNothingSent();
        $this->post(self::HOST.'/auth/forgot-password', ['email' => ' Owner@Brand.test '])->assertSessionHasNoErrors()->assertSessionHas('status');
        $url = null;
        Mail::assertSent(AccountPasswordReset::class, function (AccountPasswordReset $mail) use (&$url): bool {
            $url = $mail->url;

            return $mail->hasTo('owner@brand.test') && str_contains($mail->render(), 'Choose a new password');
        });

        $this->get($url)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->assertSee('owner@brand.test');
        $token = basename((string) parse_url($url, PHP_URL_PATH));
        $form = ['token' => $token, 'email' => 'owner@brand.test', 'password' => 'Fresh-Start-9', 'password_confirmation' => 'Fresh-Start-9'];
        $this->post(self::HOST.'/auth/reset-password', ['password' => 'weak', 'password_confirmation' => 'weak'] + $form)->assertSessionHasErrors('password');
        $this->post(self::HOST.'/auth/reset-password', ['token' => str_repeat('a', 64)] + $form)->assertSessionHasErrors('link');
        $this->assertSame(1, DB::table('sessions')->where('id', 'old-device')->count());

        $this->post(self::HOST.'/auth/reset-password', $form)->assertRedirect(self::HOST.'/auth/login')->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('Fresh-Start-9', $user->fresh()->password));
        $this->assertSame(0, DB::table('sessions')->where('id', 'old-device')->count());
        $this->travel(2)->minutes();
        $this->post(self::HOST.'/auth/reset-password', $form)->assertSessionHasErrors('link');
    }
}
