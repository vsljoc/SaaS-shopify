<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Site\Sections\RenderContext;
use App\Site\Sections\Registry;
use App\Site\Sections\Renderer;
use App\Site\Sections\SectionStyle;
use App\Site\Sections\SectionValidator;
use App\Site\Sections\Types\Countdown;
use App\Site\SiteRenderContextFactory;
use DateTimeImmutable;
use DateTimeZone;
use Tests\TestCase;

/**
 * Food store options (design/notes/BUILDER.md, "Food store"): the store bar header, round category
 * tiles, product card badge and quick add (site style), promo banners, the offer countdown and the
 * footer's columns layout with WhatsApp and back-to-top buttons.
 */
class FoodStoreSectionsTest extends TestCase
{
    private function ctx(string $kind = 'ecommerce', array $style = [], bool $demo = true): RenderContext
    {
        $site = new Tenant;
        $site->site_type = $kind;
        $site->platform_host = 'demo.localhost';
        $site->store_name = 'Demo';
        $template = $kind === 'ecommerce' ? 'ecommerce-modern-store' : 'dynamic-business-professional';
        $theme = ['template_key' => $template, '_home' => '/t/preview'] + ($style ? ['style' => $style] : []);
        $factory = app(SiteRenderContextFactory::class);

        return $demo ? $factory->forDemo($site, $theme) : $factory->make($site, $theme);
    }

    private function section(string $type, array $settings, array $blocks = [], string $kind = 'ecommerce'): array
    {
        $section = app(Registry::class)->make($type);
        $section['settings'] = array_replace($section['settings'], $settings);
        if ($blocks !== []) {
            $section['blocks'] = $blocks;
        }

        return app(SectionValidator::class)->page([$section], $kind)[0];
    }

    private function global(string $key, array $settings, array $blocks = [], string $kind = 'ecommerce', ?RenderContext $ctx = null): string
    {
        $section = app(SectionValidator::class)->global($key, ['settings' => $settings, 'blocks' => $blocks], $kind);

        return app(Renderer::class)->global($key, $section, $ctx ?? $this->ctx($kind));
    }

    private function link(string $url): array
    {
        return ['kind' => 'url', 'page' => null, 'url' => $url];
    }

    private function card(array $over = []): array
    {
        return array_replace([
            'name' => 'Paneer roll', 'url' => '/products/paneer-roll', 'image' => null, 'initial' => 'P', 'price' => '₹99', 'from' => false,
            'compare' => '₹150', 'off' => 34, 'stock' => 'in', 'stock_label' => 'In stock', 'dots' => [], 'dots_more' => 0, 'dot_name' => '',
            'dot_count' => 0, 'excerpt' => '', 'id' => 7, 'simple' => true,
        ], $over);
    }

    private function cardHtml(array $card, array $style, bool $demo = false): string
    {
        return view('sites.catalogue.card', ['card' => $card, 'ctx' => $this->ctx('ecommerce', $style, $demo)])->render();
    }

    public function test_the_site_style_keeps_the_card_badge_and_quick_add(): void
    {
        [$style, $errors] = (new SectionStyle)->validateSite(['card_badge' => 'off', 'quick_add' => true]);
        $this->assertSame([], $errors);
        $this->assertSame(['card_badge' => 'off', 'quick_add' => true], $style);
        $this->assertContains('sf-quick-add', SectionStyle::siteAttributes($style)['classes']);

        [$style] = (new SectionStyle)->validateSite(['card_badge' => 'flashy', 'quick_add' => 'yes']);
        $this->assertSame([], $style);
        $this->assertNotContains('sf-quick-add', SectionStyle::siteAttributes($style)['classes']);
    }

    public function test_a_card_on_sale_carries_the_chosen_badge(): void
    {
        $this->assertStringContainsString('<span class="sf-card__badge">Sale</span>', $this->cardHtml($this->card(), ['card_badge' => 'sale']));
        $this->assertStringContainsString('<span class="sf-card__badge">34% off</span>', $this->cardHtml($this->card(), ['card_badge' => 'off']));
        $this->assertStringContainsString('<span class="sf-card__badge">Hot pick</span>', $this->cardHtml($this->card(), ['card_badge' => 'hot']));
        // No MRP, sold out or no badge chosen: no badge.
        $this->assertStringNotContainsString('sf-card__badge', $this->cardHtml($this->card(['compare' => null, 'off' => null]), ['card_badge' => 'sale']));
        $this->assertStringNotContainsString('sf-card__badge', $this->cardHtml($this->card(['stock' => 'out', 'stock_label' => 'Sold out']), ['card_badge' => 'sale']));
        $this->assertStringNotContainsString('sf-card__badge', $this->cardHtml($this->card(), []));
    }

    public function test_quick_add_posts_simple_products_and_opens_the_others(): void
    {
        $simple = $this->cardHtml($this->card(), ['quick_add' => true]);
        $this->assertStringContainsString('class="sf-card__quick" method="POST"', $simple);
        $this->assertStringContainsString('name="product_id" value="7"', $simple);
        $this->assertStringContainsString('name="_token"', $simple);
        $this->assertStringContainsString('sf-card--quick', $simple);

        $options = $this->cardHtml($this->card(['simple' => false]), ['quick_add' => true]);
        $this->assertStringNotContainsString('sf-card__quick', $options);
        $this->assertStringContainsString('<a class="sf-card__add" href="/products/paneer-roll">Choose options', $options);

        // The gallery demo and sold-out products: a cue that goes nowhere, or nothing.
        $demo = $this->cardHtml($this->card(['id' => null, 'url' => null]), ['quick_add' => true], demo: true);
        $this->assertStringContainsString('<span class="sf-card__add" aria-hidden="true">', $demo);
        $this->assertStringNotContainsString('<form', $demo);
        $this->assertStringNotContainsString('sf-card__add', $this->cardHtml($this->card(['stock' => 'out']), ['quick_add' => true]));
        $this->assertStringNotContainsString('sf-card__add', $this->cardHtml($this->card(), []));
    }

    public function test_the_store_bar_header_has_search_a_coloured_bar_and_the_support_phone(): void
    {
        $html = $this->global('header', ['brand' => 'Tadka', 'layout' => 'storebar', 'search_hint' => 'Search dishes', 'support_label' => '24/7 support', 'support_phone' => '+91 90000 00000', 'bar_color' => 'ink']);
        $this->assertStringContainsString('sf-header--storebar', $html);
        $this->assertStringContainsString('data-sf-shrink', $html);
        $this->assertStringContainsString('class="sf-header__search" role="search"', $html);
        $this->assertStringContainsString('placeholder="Search dishes"', $html);
        $this->assertStringContainsString('name="q"', $html);
        $this->assertStringContainsString('sf-header__bar sf-section--ink', $html);
        $this->assertStringContainsString('href="tel:+919000000000"', $html);
        $this->assertStringContainsString('24/7 support', $html);

        // The other layouts, and websites, keep the plain header.
        $classic = $this->global('header', ['brand' => 'Tadka', 'support_phone' => '+91 90000 00000']);
        $this->assertStringNotContainsString('sf-header__search', $classic);
        $this->assertStringNotContainsString('sf-header__bar', $classic);
        $site = $this->global('header', ['brand' => 'Tadka', 'layout' => 'storebar'], [], 'dynamic_website');
        $this->assertStringNotContainsString('sf-header__search', $site);
    }

    public function test_round_category_tiles_in_a_row_become_a_strip_with_arrows(): void
    {
        $tiles = [['name' => 'Momos', 'url' => '/shop/momos', 'tagline' => '', 'image' => null, 'children' => []], ['name' => 'Rolls', 'url' => '/shop/rolls', 'tagline' => '', 'image' => null, 'children' => []]];
        $render = fn (array $settings) => view('sites.sections.category-tiles', [
            'section' => ['id' => 'cats'], 'settings' => $settings + ['heading' => 'Categories', 'text' => '', 'background' => '', 'show_children' => false],
            'blocks' => [], 'data' => ['tiles' => $tiles], 'ctx' => $this->ctx(), 'index' => 1,
        ])->render();

        $strip = $render(['layout' => 'row', 'shape' => 'round']);
        $this->assertStringContainsString('data-sf-strip', $strip);
        $this->assertStringContainsString('cat-tiles--round', $strip);
        $this->assertStringContainsString('aria-controls="cats-track"', $strip);

        $grid = $render(['layout' => 'grid', 'shape' => 'round']);
        $this->assertStringContainsString('cat-tiles--round', $grid);
        $this->assertStringNotContainsString('data-sf-strip', $grid);
        $this->assertStringNotContainsString('cat-tiles--round', $render(['layout' => 'row', 'shape' => 'auto']));
    }

    public function test_promo_banners_link_each_banner_and_stop_at_three(): void
    {
        $banner = fn (string $heading, string $url) => ['type' => 'banner', 'settings' => ['image' => 'demo:mug-ink', 'eyebrow' => 'Today', 'heading' => $heading, 'text' => '', 'button_label' => 'Order now', 'button_link' => $this->link($url), 'color' => '']];
        try {
            $this->section('promo-banners', [], [$banner('A', '#a'), $banner('B', '#b'), $banner('C', '#c'), $banner('D', '#d')]);
            $this->fail('A fourth banner should be refused.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertStringContainsString('up to 3', $e->getMessage());
        }
        $section = $this->section('promo-banners', ['heading' => 'Offers', 'overlay' => 30], [$banner('Thali', '#thali'), $banner('Combo', '#combo'), $banner('Juice', '#juice')]);

        $html = app(Renderer::class)->render([$section], $this->ctx());
        $this->assertStringContainsString('sf-promo--3', $html);
        $this->assertStringContainsString('<a href="#combo">Combo</a>', $html);
        $this->assertStringContainsString('--promo-shade:0.3', $html);
    }

    public function test_the_countdown_runs_to_the_end_of_the_week_or_a_set_date(): void
    {
        $type = new Countdown;
        $week = $type->data(['mode' => 'week', 'zone' => 'Asia/Kolkata'], [], $this->ctx());
        $end = (new DateTimeImmutable('@'.$week['end']))->setTimezone(new DateTimeZone('Asia/Kolkata'));
        $this->assertSame('Monday 00:00', $end->format('l H:i'));
        $this->assertSame(604800, $week['repeat']);
        $this->assertFalse($week['ended']);
        $this->assertGreaterThan(0, array_sum($week['left']));

        $past = $type->data(['mode' => 'date', 'ends_at' => '2020-01-31 18:00', 'zone' => 'UTC'], [], $this->ctx());
        $this->assertTrue($past['ended']);
        $this->assertSame(0, $past['repeat']);

        $this->assertArrayHasKey('ends_at', $type->validate(['mode' => 'date', 'ends_at' => '31/12/2026']));
        $this->assertArrayHasKey('ends_at', $type->validate(['mode' => 'date', 'ends_at' => '2026-02-31 10:00']));
        $this->assertSame([], $type->validate(['mode' => 'date', 'ends_at' => '2030-12-31 23:59']));
        $this->assertSame([], $type->validate(['mode' => 'week', 'ends_at' => '']));

        $html = app(Renderer::class)->render([$this->section('countdown', ['mode' => 'date', 'ends_at' => '2030-12-31 23:59', 'zone' => 'UTC'])], $this->ctx());
        $this->assertStringContainsString('data-sf-countdown', $html);
        $this->assertStringContainsString('data-repeat="0"', $html);
        $this->assertStringContainsString('Ends Tuesday 31 Dec, 11:59 pm.', $html);
        $ended = app(Renderer::class)->render([$this->section('countdown', ['mode' => 'date', 'ends_at' => '2020-01-31', 'ended_text' => 'All gone'])], $this->ctx());
        $this->assertStringContainsString('All gone', $ended);
        $this->assertStringNotContainsString('data-sf-countdown', $ended);
    }

    public function test_the_footer_columns_layout_and_its_floating_buttons(): void
    {
        $column = ['type' => 'column', 'settings' => ['heading' => 'Quick links', 'label_1' => 'Privacy', 'link_1' => $this->link('#privacy'), 'label_2' => 'No link', 'link_2' => null]];
        $social = ['type' => 'social', 'settings' => ['network' => 'instagram', 'link' => $this->link('https://instagram.com/tadka')]];
        $html = $this->global('footer', ['heading' => 'Tadka', 'layout' => 'columns', 'menu_heading' => 'Information', 'address' => 'Sector 4, Greater Noida', 'whatsapp' => '+91 90000 00000', 'whatsapp_message' => 'Hi, I want to order', 'back_to_top' => true], [$column, $social]);
        $this->assertStringContainsString('sf-foot--columns', $html);
        $this->assertStringContainsString('>Quick links</h2>', $html);
        $this->assertStringContainsString('<a href="#privacy">Privacy</a>', $html);
        $this->assertStringNotContainsString('No link', $html);
        $this->assertStringContainsString('aria-label="Instagram"', $html);
        $this->assertStringContainsString('Sector 4, Greater Noida', $html);
        $this->assertStringContainsString('href="https://wa.me/919000000000?text=Hi%2C%20I%20want%20to%20order"', $html);
        $this->assertStringContainsString('data-sf-to-top', $html);

        // The template layout keeps its markup; social blocks still list as links there.
        $plain = $this->global('footer', ['heading' => 'Tadka'], [$column, $social]);
        $this->assertStringNotContainsString('sf-foot--columns', $plain);
        $this->assertStringContainsString('>Instagram</a>', $plain);
        $this->assertStringNotContainsString('Quick links', $plain);
        $this->assertStringNotContainsString('sf-float-btns', $plain);

        $this->assertSame(['whatsapp' => 'Enter the WhatsApp number with its country code, like +91 98765 43210.'], (new \App\Site\Sections\Types\Footer)->validate(['whatsapp' => '12345']));
    }
}
