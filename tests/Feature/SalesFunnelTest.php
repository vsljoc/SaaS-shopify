<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Platform\FunnelPages;
use App\Services\SalesCart;
use App\Services\SalesSite;
use App\Site\PageSlugs;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\MakesBilling;
use Tests\TestCase;

/** From the sales page to the payment: a cart without an account, and the choice that survives signing up. */
final class SalesFunnelTest extends TestCase
{
    use MakesBilling;

    private const HOST = 'http://127.0.0.1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeBilling();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_pages_open_without_an_account_and_take_no_address_from_customers(): void
    {
        $this->addon(['name' => 'We set up your store', 'feature_key' => null, 'amount' => null, 'repeats' => false, 'monthly_minor' => null, 'annual_minor' => null, 'once_minor' => 499900]);
        config(['platform_billing.free' => ['products.count' => 20], 'platform_billing.free_tools' => []]);
        foreach ([FunnelPages::SALES, FunnelPages::SERVICES, FunnelPages::PRICING] as $slug) {
            $html = $this->get(self::HOST.'/'.$slug)->assertOk()->getContent();
            preg_match_all('#images/marketing/([a-z0-9-]+\.jpg)#', $html, $found);
            foreach ($found[1] as $file) {
                $this->assertFileExists(public_path('images/marketing/'.$file));
            }
            $this->assertFalse(PageSlugs::isReserved($slug), $slug);
            $this->assertContains($slug, app(SalesSite::class)->addresses());
        }
        $this->get(self::HOST.'/'.FunnelPages::PRICING)->assertSee('/cart?plan='.$this->pro, false)->assertSee('₹500')->assertSee('20 products')->assertSee('Compare everything');
        $this->get(self::HOST.'/'.FunnelPages::SERVICES)->assertSee('We set up your store')->assertSee('₹4,999');
        // A customer's store keeps its own cart.
        $this->assertNotSame('sales.cart', app('router')->getRoutes()->match(\Illuminate\Http\Request::create('http://shop.example.test/cart'))->getName());
    }

    public function test_the_cart_counts_and_never_trusts_the_visitor(): void
    {
        $id = $this->addon();
        $this->get(self::HOST.'/cart')->assertOk()->assertSee('Your cart is empty');
        $this->get(self::HOST.'/checkout')->assertRedirect(self::HOST.'/cart');
        $this->get(self::HOST.'/cart?plan='.$this->pro.'&interval=annual')->assertRedirect(self::HOST.'/cart');
        $this->get(self::HOST.'/cart')->assertOk()->assertSee('Pro plan, 1 year')->assertSee('₹15,000')->assertHeader('Cache-Control');
        $each = (int) DB::table('billing_addons')->where('id', $id)->value('monthly_minor');
        $this->post(self::HOST.'/cart', ['plan' => $this->pro, 'interval' => 'monthly', 'addons' => [$id => 2]])->assertRedirect(self::HOST.'/cart');
        $cart = app(SalesCart::class)->read($this->asked());
        $this->assertSame(150000 + 2 * $each, $cart['total']);
        $this->post(self::HOST.'/cart', ['plan' => $this->pro, 'interval' => 'weekly'])->assertSessionHasErrors('interval');
        // Gone from the shelf: gone from the cart.
        DB::table('billing_plans')->where('id', $this->pro)->update(['active' => false]);
        $this->app->forgetInstance(SalesCart::class);
        $this->get(self::HOST.'/cart')->assertSee('Your cart is empty');
        $this->get(self::HOST.'/cart?plan='.$this->pro)->assertSessionHas('status');
        $this->post(self::HOST.'/cart', ['empty' => 1])->assertRedirect(self::HOST.'/cart');
    }

    public function test_an_add_on_brings_the_recommended_plan_along(): void
    {
        DB::table('billing_plans')->where('id', $this->pro)->update(['highlighted' => true]);
        $id = $this->addon();
        $this->get(self::HOST.'/cart?addon='.$id)->assertRedirect(self::HOST.'/cart');
        $cart = app(SalesCart::class)->read($this->asked());
        $this->assertSame($this->pro, $cart['plan']->id);
        $this->assertSame([$id => 1], $cart['addons']);
    }

    public function test_the_choice_survives_signing_up_even_in_another_browser(): void
    {
        Notification::fake();
        $id = $this->addon();
        $this->post(self::HOST.'/cart', ['plan' => $this->basic, 'interval' => 'annual', 'addons' => [$id => 2], 'checkout' => 1])->assertRedirect(self::HOST.'/checkout');
        $this->get(self::HOST.'/checkout')->assertOk()->assertSee('Create account and go on')->assertSee('Basic plan, 1 year');
        $user = User::create(['name' => 'New', 'email' => 'new@example.test', 'password' => 'password', 'role' => 'customer_owner']);
        app(SalesCart::class)->keep($this->asked(), $user);

        $this->flushSession();
        $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $to = $this->actingAs($user)->get($link)->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('/billing/checkout?', $to);
        $this->assertStringContainsString($this->basic, $to);
        $this->get($to)->assertOk()->assertSee('value="'.$this->basic.'" checked', false)->assertSee('value="annual" checked', false)->assertSee('max="5" value="2"', false);
        // Somebody with an account skips the sign-up.
        $this->get(self::HOST.'/checkout')->assertRedirect($to);
    }

    private function asked(): \Illuminate\Http\Request
    {
        $r = \Illuminate\Http\Request::create(self::HOST.'/cart');
        $r->setLaravelSession(app('session.store'));

        return $r;
    }
}
