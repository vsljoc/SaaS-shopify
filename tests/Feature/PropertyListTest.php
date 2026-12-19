<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Site\Leads\LeadForm;
use App\Site\Properties\PropertyFilter;
use App\Site\Sections\RenderContext;
use App\Site\Sections\Registry;
use App\Site\Sections\Renderer;
use App\Site\Sections\SectionValidator;
use App\Site\SiteRenderContextFactory;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The property list with its filters, and buttons that tell a form what they are about
 * (design/notes/BUILDER.md "Property list", design/notes/LEADS.md "What a message is about").
 */
class PropertyListTest extends TestCase
{
    private const VISIT = ['kind' => 'page', 'page' => 2, 'url' => null];

    private function ctx(array $query = [], bool $editing = false, bool $demo = false): RenderContext
    {
        $site = new Tenant;
        $site->site_type = 'dynamic_website';
        $site->platform_host = 'demo.localhost';
        $site->store_name = 'Demo';
        $theme = ['template_key' => 'dynamic-business-professional', '_home' => '/t/preview', '_pages' => ['' => '/t/preview', 'visit' => '/t/preview?page=visit']];

        return app(SiteRenderContextFactory::class)->make($site, $theme, [1 => '', 2 => $demo ? 't/preview?page=visit' : 'visit'], editing: $editing, demo: $demo, query: $query);
    }

    private function section(string $type, array $settings = [], ?array $blocks = null): array
    {
        $section = app(Registry::class)->make($type);
        $section['settings'] = array_replace($section['settings'], $settings);
        if ($blocks !== null) {
            $section['blocks'] = $blocks;
        }

        return app(SectionValidator::class)->page([$section], 'dynamic_website', [1, 2])[0];
    }

    private function render(array $section, RenderContext $ctx): string
    {
        return app(Renderer::class)->render([$section], $ctx);
    }

    private function homes(array $settings = []): array
    {
        $home = fn (string $title, string $deal, string $price, int $beds, array $more = []) => ['type' => 'property', 'settings' => compact('title', 'deal', 'price', 'beds') + $more + ['place' => 'Baner']];

        return $this->section('property-list', $settings + ['button_link' => self::VISIT, 'whatsapp' => '+91 98765 43210'], [
            $home('Garden flat', 'sale', '₹1.35 crore', 3),
            $home('Small flat', 'rent', '₹28,000 a month', 1, ['points' => "Lift\nParking"]),
            $home('Big house', 'sale', '₹4.2 crore', 5),
            $home('Gone flat', 'rent', '₹60,000 a month', 2, ['taken' => true, 'label' => 'Rented']),
            $home('Quiet plot', 'sale', 'Price on request', 0),
        ]);
    }

    /** Titles of the homes a visitor sees. */
    private function shown(string $html): array
    {
        preg_match_all('/<li class="sf-prop[ "]([^>]*)>.*?sf-prop__title[^>]*>([^<]+)</s', $html, $m, PREG_SET_ORDER);

        return array_values(array_map(fn ($r) => $r[2], array_filter($m, fn ($r) => ! str_ends_with(trim($r[1]), ' hidden'))));
    }

    public function test_prices_are_read_the_way_people_write_them(): void
    {
        foreach (['₹1.35 crore' => 13500000, '₹85 lakh' => 8500000, '₹ 1.2 Cr' => 12000000, '₹42,000 a month' => 42000, '45k' => 45000,
            '₹1,25,00,000' => 12500000, '₹1.2 – 1.5 crore' => 12000000, 'Price on request' => null, '' => null] as $price => $amount) {
            $this->assertSame($amount, PropertyFilter::amount((string) $price), (string) $price);
        }
        $this->assertSame(['₹1.5 crore', '₹75 lakh', '₹40,000'], array_map(PropertyFilter::say(...), [15000000, 7500000, 40000]));
    }

    public function test_the_address_filters_and_orders_the_list_without_script(): void
    {
        $list = fn (array $q) => $this->shown($this->render($this->homes(), $this->ctx($q)));
        $this->assertCount(5, $list([]));
        $this->assertSame(['Small flat', 'Gone flat'], $list(['deal' => 'rent']));
        $this->assertSame(['Garden flat', 'Quiet plot'], $list(['budget' => 'sale-20000000']), 'a budget implies its deal; no price stays in');
        $this->assertSame(['Small flat', 'Gone flat'], $list(['deal' => 'rent', 'budget' => 'sale-20000000']), 'a leftover budget of the other deal is ignored');
        $this->assertSame(['Big house'], $list(['beds' => '4']), 'four means four or more');
        $this->assertSame(['Small flat'], $list(['q' => 'baner LIFT']));
        $this->assertSame(['Big house', 'Garden flat', 'Quiet plot'], $list(['deal' => 'sale', 'sort' => 'high']));
        $this->assertCount(5, $list(['deal' => 'x', 'beds' => '99', 'budget' => 'sale-x', 'sort' => 'drop']));
        $none = $this->render($this->homes(), $this->ctx(['q' => 'castle']));
        $this->assertSame([], $this->shown($none));
        $this->assertMatchesRegularExpression('/data-sf-pempty\s*>/', $none, 'the empty line shows');
        $this->assertStringContainsString('href="/visit"', $none, 'and leads to the form');
        $this->assertCount(5, $this->shown($this->render($this->homes(), $this->ctx(['q' => 'castle'], editing: true))), 'the editor shows every card');
    }

    public function test_each_button_says_which_home_it_is_about(): void
    {
        $html = $this->render($this->homes(), $this->ctx());
        $this->assertStringContainsString('href="/visit?about=Garden%20flat%2C%20Baner"', $html);
        $this->assertStringContainsString('https://wa.me/919876543210?text=Hello%21%20Is%20this%20still%20available%3F%20Garden%20flat%2C%20Baner', $html);
        $this->assertStringNotContainsString('about=Gone', $html, 'a rented home has no buttons');
        $this->assertStringNotContainsString('text=Hello%21%20Is%20this%20still%20available%3F%20Gone', $html);
        $this->assertStringContainsString('href="/t/preview?page=visit&amp;about=Garden', $this->render($this->homes(), $this->ctx(demo: true)));
        $plain = $this->render($this->homes(['button_link' => null, 'whatsapp' => '']), $this->ctx());
        $this->assertStringNotContainsString('Book a visit', $plain, 'no page chosen: no dead button');
    }

    public function test_features_and_pictures_can_fill_in_a_form(): void
    {
        $html = $this->render($this->section('features', [], [['type' => 'feature', 'settings' => ['title' => 'Primary', 'link' => self::VISIT, 'button_label' => 'Apply', 'about' => 'Class 1 to 5']]]), $this->ctx());
        $this->assertStringContainsString('/visit?about=Class%201%20to%205"', $html);
        $html = $this->render($this->section('image-with-text', ['button_label' => 'Ask', 'button_link' => ['kind' => 'url', 'page' => null, 'url' => 'https://other.test/'], 'about' => 'X']), $this->ctx());
        $this->assertStringContainsString('href="https://other.test/"', $html, 'links that leave the site stay as they are');
    }

    public function test_a_form_picks_the_choice_or_carries_the_words(): void
    {
        $contact = $this->section('contact', ['form' => true, 'form_choices' => "Nursery\nClass 1 to 5", 'form_choice_label' => 'Class']);
        $picked = $this->render($contact, $this->ctx(['about' => 'class 1 TO 5']));
        $this->assertStringContainsString('<option value="Class 1 to 5" selected', $picked);
        $this->assertStringNotContainsString('name="about"', $picked, 'one answer, not two');
        $words = $this->render($contact, $this->ctx(['about' => '<b>Garden</b> "flat"']));
        $this->assertStringContainsString('name="about" value="Garden &quot;flat&quot;"', $words);
        $this->assertStringContainsString('data-sf-asked', $words);
        $this->assertStringNotContainsString('data-sf-about', $this->render($contact, $this->ctx()));

        $form = new LeadForm('contact', 'T', ['name' => 'required'], null, '', takesAbout: true);
        $this->assertSame([LeadForm::ABOUT => 'Garden flat'], $form->extras(['about' => " <i>Garden\n flat</i> "]));
        $this->assertSame(160, mb_strlen(LeadForm::about(Str::repeat('é', 300))));
        $this->assertSame([], (new LeadForm('signup', 'T', [], null, ''))->extras(['about' => 'x']), 'a sign-up form does not take it');
    }

    public function test_a_date_of_birth_can_be_picked(): void
    {
        $date = fn (array $more) => $this->render($this->section('contact', ['form' => true, 'form_date' => true] + $more), $this->ctx());
        $this->assertMatchesRegularExpression('/type="date"[^>]* min="/', $date([]));
        $this->assertDoesNotMatchRegularExpression('/type="date"[^>]* min="/', $date(['form_date_past' => true]));
    }

    public function test_demo_addresses_open_the_templates_own_pages(): void
    {
        $ctx = $this->ctx(demo: true);
        $this->assertSame('/t/preview?page=visit&about=A%20tour#ask', $ctx->siteHref('/visit?about=A%20tour#ask'));
        $this->assertSame('/t/preview?deal=rent#homes', $ctx->siteHref('/?deal=rent#homes'));
        $this->assertNull($ctx->siteHref('/nowhere'));
    }
}
