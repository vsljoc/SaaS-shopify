<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Billing\FeatureCatalog;
use App\Models\BillingAddon;
use App\Models\BillingPlan;
use App\Models\User;
use App\Services\Billing\WalletBilling;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesBilling;
use Tests\TestCase;

/** What the platform owner does with plans and add-ons: on, off, edit, copy, delete. Who has one keeps what they bought. */
final class PlanShelfTest extends TestCase
{
    use MakesBilling;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeBilling();
        $this->admin = $this->boss();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** What the form sends. @param array<string, mixed> $with @param array<string, mixed> $features key => limit */
    private function form(array $with = [], array $features = ['products.count' => '100', 'storage.media_bytes' => '2 GB']): array
    {
        return $with + [
            'name' => 'Basic', 'active' => '1', 'highlighted' => '0', 'summary' => '',
            'amounts' => ['INR' => ['monthly' => '500', 'annual' => '5,000'], 'USD' => ['monthly' => '500', 'annual' => '5000']],
            'features' => array_map(static fn (string $key): array => ['key' => $key, 'enabled' => array_key_exists($key, $features) ? '1' : '0', 'limit' => $features[$key] ?? ''], FeatureCatalog::KEYS),
        ];
    }

    private function onSale(): array
    {
        return app(WalletBilling::class)->catalog()->pluck('name')->all();
    }

    public function test_only_the_platform_owner_gets_in(): void
    {
        $this->actingAs($this->owner);
        foreach ([['get', route('platform.plans.index')], ['get', route('platform.plans.edit', $this->basic)], ['put', route('platform.plans.update', $this->basic)], ['post', route('platform.plans.copy', $this->basic)],
            ['patch', route('platform.plans.active', $this->basic)], ['delete', route('platform.plans.destroy', $this->basic)], ['post', route('platform.plans.suggested')], ['get', route('platform.plans.addons.create')], ['post', route('platform.plans.addons.store')]] as [$do, $url]) {
            $this->{$do}($url)->assertForbidden();
        }
        $this->assertSame(['Basic', 'Pro'], $this->onSale());
    }

    public function test_the_forms_open_for_a_new_plan_and_for_one_on_sale_and_say_what_is_wrong(): void
    {
        $this->actingAs($this->admin)->get(route('platform.plans.create'))->assertOk()->assertSee('name="code"', false)->assertSee('name="amounts[INR][monthly]"', false);
        $this->get(route('platform.plans.edit', $this->basic))->assertOk()->assertSee('value="Basic"', false)->assertDontSee('name="code"', false);
        $this->followingRedirects()->from(route('platform.plans.edit', $this->basic))
            ->put(route('platform.plans.update', $this->basic), $this->form(['name' => ''], ['storage.media_bytes' => 'a lot']))
            ->assertOk()->assertSee('a lot')->assertSee('<a href="#name">Name</a>', false);
        $this->assertSame('Basic', BillingPlan::query()->whereKey($this->basic)->value('name'));
    }

    public function test_a_plan_is_switched_off_and_on_in_the_list(): void
    {
        $this->actingAs($this->admin)->get(route('platform.plans.index'))->assertOk()->assertSee('Basic')->assertSee('On sale')->assertSee('₹1,500');
        $this->patch(route('platform.plans.active', $this->basic), ['active' => '0'])->assertRedirect()->assertSessionHas('status', 'Basic is not sold any more. Who has it keeps it, and it still renews.');
        $this->assertSame(['Pro'], $this->onSale());
        $this->patch(route('platform.plans.active', $this->basic), ['active' => '1']);
        $this->assertSame(['Basic', 'Pro'], $this->onSale());
    }

    public function test_an_unused_plan_changes_in_place_and_a_bought_one_gets_a_new_version(): void
    {
        $this->actingAs($this->admin)->put(route('platform.plans.update', $this->basic), $this->form(['name' => 'Small', 'amounts' => ['INR' => ['monthly' => '399', 'annual' => '3990'], 'USD' => ['monthly' => '5', 'annual' => '50']]]))->assertSessionHasNoErrors();
        $plan = BillingPlan::query()->with(['prices', 'features'])->where('code', 'basic')->sole();
        $this->assertSame(['Small', 39900, 2 * 1024 ** 3], [$plan->name, $plan->priceFor('INR', 'monthly'), (int) $plan->features->firstWhere('feature_key', 'storage.media_bytes')->limit_quantity]);

        $this->fund(100000, hold: 0);
        $this->buy($this->basic)->assertOk();
        // Only words changed: no new version.
        $same = ['amounts' => ['INR' => ['monthly' => '399', 'annual' => '3990'], 'USD' => ['monthly' => '5', 'annual' => '50']]];
        $this->actingAs($this->admin)->put(route('platform.plans.update', $this->basic), $this->form(['name' => 'Tiny', 'highlighted' => '1'] + $same))->assertSessionHas('status', 'Tiny is saved.');
        $this->assertSame(1, BillingPlan::query()->where('code', 'basic')->count());

        // Another price: who has it keeps the old one, new buyers pay the new one.
        $this->put(route('platform.plans.update', $this->basic), $this->form(['name' => 'Tiny', 'amounts' => ['INR' => ['monthly' => '450', 'annual' => '4500'], 'USD' => ['monthly' => '6', 'annual' => '60']]], ['products.count' => '150']))
            ->assertSessionHas('status', 'Tiny is saved. Who has it already keeps the old price and limits; new buyers get these.');
        $this->assertSame([[1, false], [2, true]], BillingPlan::query()->where('code', 'basic')->orderBy('version')->get()->map(fn ($p) => [(int) $p->version, $p->active])->all());
        $this->assertSame([45000], app(WalletBilling::class)->catalog()->where('name', 'Tiny')->map(fn ($p) => $p->prices['monthly'])->values()->all());
        $this->assertSame(39900, app(WalletBilling::class)->nextPrice(app(WalletBilling::class)->current($this->workspace->id)));
        $this->get(route('platform.plans.index'))->assertSee('Before: ₹399 a month, 1 site has it');
    }

    public function test_a_copy_is_switched_off_and_a_plan_somebody_has_cannot_be_deleted(): void
    {
        $this->actingAs($this->admin)->post(route('platform.plans.copy', $this->basic))->assertRedirect();
        $this->post(route('platform.plans.copy', $this->basic));
        $copies = BillingPlan::query()->with(['prices', 'features'])->whereIn('code', ['basic-copy', 'basic-copy-2'])->get();
        $this->assertCount(2, $copies);
        $this->assertSame(['Basic (copy)', false, 50000, 2], [$copies[0]->name, $copies[0]->active, $copies[0]->priceFor('INR', 'monthly'), $copies[0]->features->count()]);
        $this->delete(route('platform.plans.destroy', $copies[0]->id))->assertSessionHas('status');
        $this->assertSame(1, BillingPlan::query()->where('code', 'like', 'basic-copy%')->count());

        $this->fund(100000, hold: 0);
        $this->buy($this->basic)->assertOk();
        $this->actingAs($this->admin)->delete(route('platform.plans.destroy', $this->basic))->assertSessionHasErrors(['plan' => '1 site has Basic now, so it cannot be deleted. Switch it off to stop selling it.']);

        // Once nobody has it, it goes out of sight, but its receipts still know its name. Its code is free again.
        Carbon::setTestNow(now()->addMonths(2));
        $this->delete(route('platform.plans.destroy', $this->basic))->assertSessionHas('status', 'Basic is deleted.');
        $this->get(route('platform.plans.index'))->assertDontSee('id="plan-'.$this->basic.'"', false);
        $this->get(route('platform.plans.edit', $this->basic))->assertNotFound();
        $this->assertSame(['Pro'], $this->onSale());
        $this->actingAs($this->owner)->get(route('billing.invoice', DB::table('billing_invoices')->value('id')))->assertOk()->assertSee('Basic');
        $this->actingAs($this->admin)->post(route('platform.plans.store'), $this->form(['code' => 'basic', 'category' => 'ecommerce']))->assertSessionHasNoErrors();
        $this->assertSame(2, (int) BillingPlan::query()->where('code', 'basic')->max('version'));
    }

    public function test_add_ons_are_made_changed_copied_switched_and_deleted(): void
    {
        $url = route('platform.plans.addons.store');
        $add = ['name' => '10 GB more', 'gives' => 'storage.media_bytes', 'amount' => '10 GB', 'monthly' => '249', 'annual' => '2490', 'most' => '5', 'category' => '', 'active' => '1'];
        $this->actingAs($this->admin)->get(route('platform.plans.addons.create'))->assertOk();
        $this->post($url, ['amount' => '', 'monthly' => '0'] + $add)->assertSessionHasErrors(['amount', 'monthly']);
        $this->post($url, ['gives' => 'seo.advanced'] + $add)->assertSessionHasErrors('gives');
        $this->post($url, $add)->assertSessionHasNoErrors();
        $this->post($url, $add)->assertSessionHasErrors('name');
        $addon = BillingAddon::query()->sole();
        $this->assertSame([10 * 1024 ** 3, 24900, 249000, true, true], [$addon->amount, $addon->monthly_minor, $addon->annual_minor, $addon->repeats, $addon->active]);
        $this->post($url, ['name' => 'Setup', 'gives' => 'service', 'pay' => 'once', 'once' => '4,999', 'most' => '1', 'active' => '0'])->assertSessionHasNoErrors();
        $this->assertSame([499900, null, false, null], BillingAddon::query()->where('name', 'Setup')->get()->map(fn ($a) => [$a->once_minor, $a->monthly_minor, $a->repeats, $a->feature_key])->first());

        $this->get(route('platform.plans.index'))->assertOk()->assertSee('10 GB more')->assertSee('₹4,999');
        $this->get(route('platform.plans.addons.edit', $addon->id))->assertOk()->assertSee('value="10 GB"', false);
        $this->fund(100000, hold: 0);
        $this->buy($this->basic, addons: [$addon->id => 1])->assertOk();
        $this->actingAs($this->admin)->put(route('platform.plans.addons.update', $addon->id), ['monthly' => '299'] + $add)->assertSessionHasNoErrors();
        $this->assertSame([29900, 24900], [$addon->refresh()->monthly_minor, (int) DB::table('billing_workspace_addons')->value('monthly_minor')]);
        $this->patch(route('platform.plans.addons.active', $addon->id), ['active' => '0']);
        $this->assertFalse($addon->refresh()->active);
        $this->post(route('platform.plans.addons.copy', $addon->id));
        $this->assertFalse(BillingAddon::query()->where('name', '10 GB more (copy)')->sole()->active);
        $this->post(route('platform.plans.addons.copy', $addon->id));
        $this->assertTrue(BillingAddon::query()->where('name', '10 GB more (copy 2)')->exists());
        $this->delete(route('platform.plans.addons.destroy', $addon->id))->assertSessionHasErrors('addon');
        Carbon::setTestNow(now()->addMonths(2));
        $this->delete(route('platform.plans.addons.destroy', $addon->id))->assertSessionHas('status');
        $this->assertNull(BillingAddon::query()->find($addon->id));
    }

    public function test_the_suggested_ones_come_switched_off_and_only_once(): void
    {
        $this->actingAs($this->admin)->post(route('platform.plans.suggested'))->assertSessionHas('status', '20 added, all switched off. Look at the prices, then switch on what you want to sell.');
        $this->assertSame(['Basic', 'Pro'], $this->onSale());
        $growth = BillingPlan::query()->with(['prices', 'features'])->where('code', 'store-growth')->sole();
        $this->assertSame([99900, 999000, true, count(FeatureCatalog::KEYS)], [$growth->priceFor('INR', 'monthly'), $growth->priceFor('INR', 'annual'), $growth->highlighted, $growth->features->count()]);
        $this->assertSame(8, BillingAddon::query()->where('active', false)->count());
        $this->assertSame(1000, BillingAddon::query()->where('feature_key', 'calendar.video')->value('amount'));
        $this->post(route('platform.plans.suggested'))->assertSessionHas('status', 'They are all there already.');
        $this->assertSame(14, BillingPlan::query()->count());
        $this->get(route('platform.plans.index'))->assertOk()->assertDontSee('suggested')->assertSee('Website Growth');
    }
}
