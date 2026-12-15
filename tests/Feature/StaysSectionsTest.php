<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Site\Sections\RenderContext;
use App\Site\Sections\Registry;
use App\Site\Sections\Renderer;
use App\Site\Sections\SectionValidator;
use App\Site\SiteRenderContextFactory;
use App\Site\Stays\StaySearch;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Stays options (design/notes/BUILDER.md, "Stays options"): the stay search panel and its query
 * contract (App\Site\Stays\StaySearch), the stay enquiry page section and its backend hook, trust
 * cards, the link directory, Features "cards" with a price line and the footer app buttons.
 */
class StaysSectionsTest extends TestCase
{
    private function ctx(array $query = [], bool $demo = false, bool $editing = false): RenderContext
    {
        $site = new Tenant;
        $site->site_type = 'dynamic_website';
        $site->platform_host = 'demo.localhost';
        $site->store_name = 'Demo';
        $theme = ['template_key' => 'dynamic-business-professional', '_home' => '/t/preview'];
        $factory = app(SiteRenderContextFactory::class);

        return $demo ? $factory->forDemo($site, $theme, [], $query) : $factory->make($site, $theme, [], editing: $editing, query: $query);
    }

    private function section(string $type, array $settings, ?array $blocks = null): array
    {
        $section = app(Registry::class)->make($type);
        $section['settings'] = array_replace($section['settings'], $settings);
        if ($blocks !== null) {
            $section['blocks'] = $blocks;
        }

        return app(SectionValidator::class)->page([$section], 'dynamic_website')[0];
    }

    private function render(array $section, RenderContext $ctx): string
    {
        return app(Renderer::class)->render([$section], $ctx);
    }

    private function url(string $url): array
    {
        return ['kind' => 'url', 'page' => null, 'url' => $url];
    }

    private function today(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-14', new DateTimeZone('Asia/Kolkata'));
    }

    public function test_a_stay_search_reads_clean_values_and_drops_bad_ones(): void
    {
        $search = StaySearch::fromQuery(['destination' => '  Goa  <b>beach</b> ', 'check_in' => '2026-12-20', 'check_out' => '2026-12-22', 'guests' => '3', 'rooms' => '2'], $this->today());
        $this->assertSame('Goa beach', $search->destination);
        $this->assertSame(2, $search->nights());
        $this->assertSame('20 Dec – 22 Dec 2026 · 2 nights', $search->datesLabel());
        $this->assertSame('3 guests, 2 rooms', $search->guestsLabel());
        $this->assertSame(['destination' => 'Goa beach', 'check_in' => '2026-12-20', 'check_out' => '2026-12-22', 'guests' => 3, 'rooms' => 2], $search->toQuery());
        $this->assertTrue($search->isSearch());

        $bad = StaySearch::fromQuery(['check_in' => '2026-12-01', 'check_out' => '2026-02-30', 'guests' => '99', 'rooms' => '50'], $this->today());
        $this->assertNull($bad->checkIn);
        $this->assertNull($bad->checkOut);
        $this->assertSame(20, $bad->guests);
        $this->assertSame(10, $bad->rooms);
        $this->assertFalse($bad->isSearch());

        $backwards = StaySearch::fromQuery(['check_in' => '2026-12-20', 'check_out' => '2026-12-19', 'guests' => '1', 'rooms' => '4'], $this->today());
        $this->assertNull($backwards->checkOut);
        $this->assertSame(1, $backwards->rooms, 'never more rooms than guests');
        $this->assertSame('From 20 Dec 2026', $backwards->datesLabel());
    }

    public function test_the_search_bar_sends_the_contract_fields_to_the_chosen_page(): void
    {
        $section = $this->section('stay-search', ['heading' => 'Compare stays', 'hints' => "Hotels in Goa with a pool\n\nVillas in Coorg", 'search_link' => $this->url('/enquiry')]);
        $html = $this->render($section, $this->ctx());
        $this->assertStringContainsString('action="/enquiry"', $html);
        foreach (StaySearch::FIELDS as $field) {
            $this->assertStringContainsString('name="'.$field.'"', $html);
        }
        $this->assertStringContainsString('data-sf-hints="[&quot;Hotels in Goa with a pool&quot;,&quot;Villas in Coorg&quot;]"', $html);
        $this->assertStringContainsString('sf-staysearch__dot', $html);

        $inert = $this->render($this->section('stay-search', ['heading' => 'Compare stays', 'show_dates' => false, 'show_guests' => false]), $this->ctx());
        $this->assertStringContainsString('data-sf-inert', $inert);
        $this->assertStringNotContainsString('name="check_in"', $inert);
        $this->assertStringContainsString('sf-staysearch__bar--simple', $inert);
    }

    public function test_the_enquiry_shows_the_search_with_email_and_whatsapp_messages(): void
    {
        $section = $this->section('stay-enquiry', ['email' => 'stay@example.com', 'whatsapp' => '+91 98765 43210', 'change_link' => $this->url('/'), 'form' => false]);
        $query = ['destination' => 'Jaipur', 'check_in' => now('Asia/Kolkata')->addDays(3)->format('Y-m-d'), 'check_out' => now('Asia/Kolkata')->addDays(5)->format('Y-m-d'), 'guests' => '2', 'rooms' => '1'];
        $html = $this->render($section, $this->ctx($query));
        $this->assertStringContainsString('<dd>Jaipur</dd>', $html);
        $this->assertStringContainsString('2 nights', $html);
        $this->assertStringContainsString('mailto:stay@example.com?subject=Stay%20enquiry%3A%20Jaipur', $html);
        $this->assertStringContainsString('https://wa.me/919876543210?text=', $html);
        $this->assertStringContainsString('href="/?destination=Jaipur', $html, 'change search keeps the values');
        $this->assertStringNotContainsString('<form', $html);

        $empty = $this->render($section, $this->ctx());
        $this->assertStringContainsString('Search for a place and dates to start an enquiry.', $empty);
        $this->assertStringNotContainsString('mailto:', $empty);

        $this->expectException(ValidationException::class);
        $this->section('stay-enquiry', ['whatsapp' => '123']);
    }

    public function test_with_the_form_on_a_searched_stay_gets_an_enquiry_form(): void
    {
        // Sending is covered by LeadsTest; here: what the form carries, and that it only sends on a live page.
        $section = $this->section('stay-enquiry', ['email' => 'stay@example.com']);
        $this->assertTrue($section['settings']['form'], 'new enquiry sections have the form on');
        $query = ['destination' => 'Goa', 'check_in' => now('Asia/Kolkata')->addDay()->format('Y-m-d')];

        $html = $this->render($section, $this->ctx($query));
        $this->assertStringContainsString('data-sf-lead-form', $html);
        $this->assertStringContainsString('name="_token"', $html);
        $this->assertStringContainsString('<input type="hidden" name="destination" value="Goa">', $html);
        $this->assertStringContainsString('name="email"', $html);
        $this->assertStringContainsString('name="website"', $html, 'the bot trap');
        $this->assertStringContainsString('Or ask directly', $html, 'email stays as the other way to ask');
        $this->assertMatchesRegularExpression('/data-sf-lead-form\s+data-sf-inert/', $html, 'not a live page: it sends nothing');

        $live = $this->render($section, $this->ctx($query)->withPage(7));
        $this->assertStringContainsString('action="/forms/7/'.$section['id'].'"', $live);
        $this->assertStringNotContainsString('data-sf-inert', $live);
        $this->assertStringContainsString('data-sf-inert', $this->render($section, $this->ctx($query, demo: true)->withPage(7)), 'template demos never post');

        $this->assertStringNotContainsString('<form', $this->render($section, $this->ctx()), 'nothing searched, nothing to ask about');
    }

    public function test_trust_cards_count_up_figures_with_digits(): void
    {
        $card = fn (string $figure, int $stars = 0) => ['type' => 'card', 'settings' => ['figure' => $figure, 'text' => 'Line', 'stars' => $stars]];
        $html = $this->render($this->section('trust-cards', [], [$card('4,10,000+'), $card('Guests love us', 4)]), $this->ctx());
        $this->assertStringContainsString('data-sf-count="4,10,000+"', $html);
        $this->assertSame(1, substr_count($html, 'data-sf-count'));
        $this->assertStringContainsString('aria-label="4 out of 5 stars"', $html);
        $this->assertSame(4, substr_count($html, 'class="is-on"'));

        $still = $this->render($this->section('trust-cards', ['count_up' => false], [$card('500+')]), $this->ctx());
        $this->assertStringNotContainsString('data-sf-count', $still);
    }

    public function test_the_link_directory_opens_entries_that_have_links(): void
    {
        $html = $this->render($this->section('link-list', ['heading' => 'Stays by destination', 'columns' => 4], [
            ['type' => 'entry', 'settings' => ['title' => 'Goa hotels', 'label_1' => 'North Goa', 'link_1' => $this->url('#north'), 'label_2' => 'No link', 'link_2' => null]],
            ['type' => 'entry', 'settings' => ['title' => 'Kerala hotels', 'link' => $this->url('#kerala')]],
            ['type' => 'entry', 'settings' => ['title' => 'Plain']],
        ]), $this->ctx());
        $this->assertSame(1, substr_count($html, '<details'));
        $this->assertStringContainsString('<a href="#north">North Goa</a>', $html);
        $this->assertStringNotContainsString('No link', $html);
        $this->assertStringContainsString('<a class="sf-linklist__plain" href="#kerala">', $html);
        $this->assertStringContainsString('--link-cols:4', $html);
    }

    public function test_feature_cards_show_a_price_line_and_scroll_with_arrows(): void
    {
        $item = fn (string $title, string $price) => ['type' => 'feature', 'settings' => ['title' => $title, 'text' => 'Two nights', 'price' => $price]];
        $html = $this->render($this->section('features', ['layout' => 'cards', 'picture_below' => true], [$item('Jaipur', 'from ₹5,338'), $item('Goa', '')]), $this->ctx());
        $this->assertStringContainsString('sf-strip--deals sf-deals--below', $html);
        $this->assertStringContainsString('data-sf-strip', $html);
        $this->assertSame(2, substr_count($html, 'sf-feature--deal'));
        $this->assertSame(1, substr_count($html, 'sf-feature__price'));
        $this->assertStringContainsString('from ₹5,338', $html);
    }

    public function test_the_footer_shows_app_buttons_only_when_linked(): void
    {
        $render = function (array $settings) {
            $section = app(SectionValidator::class)->global('footer', ['settings' => $settings, 'blocks' => []], 'dynamic_website');

            return app(Renderer::class)->global('footer', $section, $this->ctx());
        };
        $html = $render(['app_heading' => 'Get the app', 'app_ios' => $this->url('https://apps.example.com/ios')]);
        $this->assertStringContainsString('Get the app', $html);
        $this->assertStringContainsString('href="https://apps.example.com/ios"', $html);
        $this->assertStringNotContainsString('Google Play', $html);
        $this->assertStringNotContainsString('sf-apps', $render([]));
    }
}
