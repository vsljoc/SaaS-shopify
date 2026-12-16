<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Site\Catalogue\ProductCard;
use App\Site\Leads\LeadForm;
use App\Site\Sections\RenderContext;
use App\Site\Sections\Registry;
use App\Site\Sections\Renderer;
use App\Site\Sections\SectionStyle;
use App\Site\Sections\SectionValidator;
use App\Site\SiteRenderContextFactory;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Options added for the photography templates (design/notes/BUILDER.md, "Photography options"):
 * gallery layouts, lightbox and category buttons; split and floating headers; slide sublines and
 * numbered markers; testimonial layouts; signature, tagline and initial on picture with text;
 * feature cards with words over the picture, boxes and checklists; contact choices and a date;
 * the bento grid; the floating announcement; product card shapes and the featured label.
 */
class PhotoSectionsTest extends TestCase
{
    public function test_gallery_rows_strip_full_width_lightbox_and_categories(): void
    {
        $pic = fn (string $art, string $caption = '', string $category = '') => ['type' => 'image', 'settings' => ['image' => 'demo:'.$art, 'caption' => $caption, 'category' => $category]];
        $blocks = [$pic('bowl', 'Wedding day', 'Weddings'), $pic('vase', 'Studio portrait', 'Portraits'), $pic('mug', '', 'Weddings')];

        $html = $this->render($this->section('gallery', ['layout' => 'justified', 'row_height' => 300, 'full_width' => true, 'filters' => true, 'all_label' => 'Everything'], $blocks), $this->ctx());
        $this->assertStringContainsString('sf-gallery--justified', $html);
        $this->assertStringContainsString('style="--row: 300px"', $html);
        $this->assertStringContainsString('style="--r: 1"', $html, 'each picture keeps its shape');
        $this->assertStringContainsString('sf-gallery-full', $html);
        $this->assertSame(3, substr_count($html, 'class="sf-gallery__open"'), 'every picture opens full screen');
        $this->assertStringContainsString('data-caption="Wedding day"', $html);
        $this->assertStringContainsString('data-sf-lightbox', $html);
        $this->assertStringContainsString('data-sf-gfilter="', $html);
        $this->assertStringContainsString('>Everything</button>', $html);
        $this->assertSame(2, substr_count($html, 'data-cat="weddings"') - 1, 'two wedding pictures and their button');
        $this->assertStringContainsString('<button type="button" aria-pressed="false" data-cat="portraits">Portraits</button>', $html);

        // One category is no filter; the editor selects pictures instead of opening them.
        $one = $this->render($this->section('gallery', ['filters' => true], [$pic('bowl', '', 'Weddings')]), $this->ctx());
        $this->assertStringNotContainsString('data-sf-gfilter', $one);
        $editing = $this->render($this->section('gallery', ['layout' => 'strip', 'columns' => 5], $blocks), $this->ctx(editing: true));
        $this->assertStringNotContainsString('sf-gallery__open', $editing);
        $this->assertStringContainsString('data-sf-strip', $editing);
        $this->assertStringContainsString('--cols: 5', $editing);

        $this->render($this->section('gallery', [], array_fill(0, 30, $pic('bowl'))), $this->ctx());
        $this->expectException(ValidationException::class);
        $this->section('gallery', [], array_fill(0, 31, $pic('bowl')));
    }

    public function test_header_splits_the_menu_around_the_logo_and_can_float(): void
    {
        $theme = ['template_key' => 'dynamic-business-professional', '_home' => '/', 'menus' => ['header' => array_map(fn ($l) => ['label' => $l, 'link' => $this->url('/#'.strtolower($l)), 'children' => []], ['Home', 'About', 'Work', 'Pricing', 'Contact'])]];
        $html = $this->global('header', ['layout' => 'split', 'floating' => true, 'brand' => 'Studio'], $theme);
        $this->assertStringContainsString('sf-header--split', $html);
        $this->assertStringContainsString('sf-header--pill', $html);
        $start = strpos($html, 'sf-nav--start');
        $brand = strpos($html, 'class="sf-brand"');
        $end = strpos($html, 'sf-nav--end');
        $this->assertTrue($start < $brand && $brand < $end, 'half the menu, the logo, the other half');
        $left = substr($html, $start, $brand - $start);
        $this->assertStringContainsString('>Pricing</a>', substr($html, $end));
        $this->assertStringContainsString('>Work</a>', $left);
        $this->assertStringNotContainsString('>Pricing</a>', $left);
        $this->assertStringContainsString('aria-label="More"', $html);
    }

    public function test_slides_carry_a_small_line_and_numbered_markers(): void
    {
        $slide = fn (string $h, string $sub) => ['type' => 'slide', 'settings' => ['image' => 'demo:bowl', 'heading' => $h, 'subline' => $sub]];
        $html = $this->render($this->section('slideshow', ['pager' => 'numbers'], [$slide('Asha & Rohan', 'Lakeside Farm, Nashik'), $slide('Meera & Dev', 'Old Fort, Jaipur')]), $this->ctx());
        $this->assertStringContainsString('sf-slideshow--numbers', $html);
        $this->assertStringContainsString('<p class="sf-slide__subline">Lakeside Farm, Nashik</p>', $html);
        $this->assertStringContainsString('<span class="sf-slideshow__num" aria-hidden="true">02</span>', $html);
        $this->assertStringContainsString('sf-slideshow--dots', $this->render($this->section('slideshow', [], [$slide('A', ''), $slide('B', '')]), $this->ctx()));
    }

    public function test_testimonials_as_a_slider_a_rating_band_and_a_moving_strip(): void
    {
        $quote = fn (string $q, int $stars = 0) => ['type' => 'quote', 'settings' => ['quote' => $q, 'name' => 'Asha', 'role' => 'Pune', 'stars' => $stars]];
        $slider = $this->render($this->section('testimonials', ['layout' => 'slider', 'image' => 'demo:bowl', 'autoplay' => 5], [$quote('Lovely day', 5), $quote('Wonderful photos')]), $this->ctx());
        $this->assertStringContainsString('data-sf-slideshow data-autoplay="5"', $slider);
        $this->assertSame(2, substr_count($slider, 'data-sf-slide>'));
        $this->assertStringContainsString('sf-tslider__bg', $slider);
        $this->assertStringContainsString('aria-label="5 out of 5 stars"', $slider);
        $this->assertStringContainsString('data-sf-pause', $slider);

        // One quote cannot take turns: it shows as the rating band.
        $rating = $this->render($this->section('testimonials', ['layout' => 'slider', 'score' => '5.0', 'score_text' => 'on Google', 'score_link' => $this->url('https://example.com/reviews')], [$quote('Best photographer')]), $this->ctx());
        $this->assertStringContainsString('sf-quotes-sec--rating', $rating);
        $this->assertStringContainsString('<span>5.0</span>', $rating);
        $this->assertStringContainsString('href="https://example.com/reviews"', $rating);

        $marquee = $this->render($this->section('testimonials', ['layout' => 'marquee'], [$quote('One'), $quote('Two'), $quote('Three')]), $this->ctx());
        $this->assertSame(2, substr_count($marquee, 'class="sf-tmarquee__set"'), 'the loop shows the cards twice');
        $this->assertSame(1, substr_count($marquee, 'aria-hidden="true"><li>') + substr_count($marquee, 'role="list"  aria-hidden="true"'), 'the copy is hidden from screen readers');
    }

    public function test_picture_with_text_signature_tagline_and_initial(): void
    {
        $html = $this->render($this->section('image-with-text', ['heading' => 'Hi, I’m', 'signature' => 'Lindsay', 'signature_font' => 'dancing-script', 'tagline' => 'The beginning of a friendship', 'initial' => 'P']), $this->ctx());
        $this->assertStringContainsString('class="sf-signature" style="font-family: "Dancing Script", cursive"', html_entity_decode($html));
        $this->assertContains('dancing-script', Renderer::usedFonts(), 'the handwriting font is loaded on the page');
        $this->assertStringContainsString('<p class="sf-iwt__tagline">The beginning of a friendship</p>', $html);
        $this->assertStringContainsString('<span class="sf-iwt__initial" aria-hidden="true">P</span>', $html);
    }

    public function test_feature_cards_with_words_over_the_picture_boxes_and_checklists(): void
    {
        $item = fn (string $t) => ['type' => 'feature', 'settings' => ['title' => $t, 'subtitle' => 'Paris', 'text' => 'Two hours', 'points' => "Edited photos\n\n Online gallery ", 'image' => 'demo:bowl', 'link' => $this->url('/#book'), 'button_label' => 'Book', 'price' => 'from ₹9,999']];
        $overlay = $this->render($this->section('features', ['layout' => 'overlay', 'overlay_position' => 'top'], [$item('Couples'), $item('Family')]), $this->ctx());
        $this->assertStringContainsString('sf-features--over-top', $overlay);
        $this->assertSame(2, substr_count($overlay, 'class="sf-feature__over"'));
        $this->assertStringContainsString('<p class="sf-feature__sub">Paris</p>', $overlay);
        $this->assertSame(4, substr_count($overlay, '<li>Edited photos</li>') * 2, 'blank lines are not points');
        $this->assertSame(2, substr_count($overlay, '<li>Online gallery</li>'));
        $boxes = $this->render($this->section('features', ['layout' => 'boxes'], [$item('Photography')]), $this->ctx());
        $this->assertStringContainsString('sf-feature__bar', $boxes);
        $this->assertStringContainsString('class="sf-checks"', $boxes);
    }

    public function test_contact_forms_offer_choices_and_a_date(): void
    {
        $html = $this->render($this->section('contact', ['email' => 'hi@studio.test', 'form' => true, 'form_choices' => "Wedding\nPortraits\nWedding\n", 'form_choice_label' => 'Session', 'form_date' => true, 'form_date_label' => 'Event date']), $this->ctx());
        $this->assertStringContainsString('<select id="lf-', $html);
        $this->assertSame(1, substr_count($html, '>Wedding</option>'), 'repeated choices show once');
        $this->assertStringContainsString('type="date" name="date"', $html);
        $this->assertStringContainsString('Event date', $html);

        $form = new LeadForm('contact', 'Book', ['name' => 'required', 'email' => 'required'], null, 'Thanks', choices: LeadForm::choicesFrom("Wedding\nPortraits"), choiceLabel: 'Session', askDate: true, dateLabel: 'Event date');
        $this->assertSame(['Session' => 'Portraits', 'Event date' => '14 Feb 2027'], $form->extras(['service' => 'Portraits', 'date' => '2027-02-14']));
        $this->assertSame([], $form->extras(['service' => 'Something else', 'date' => '14/02/2027']), 'only offered choices and real dates are kept');
        $this->assertArrayHasKey('service', $form->rules());
        $this->assertArrayHasKey('date', $form->rules());
    }

    public function test_bento_tiles(): void
    {
        $tile = fn (string $kind, string $size, array $s) => ['type' => 'tile', 'settings' => $s + ['kind' => $kind, 'size' => $size]];
        $html = $this->render($this->section('bento', [], [
            $tile('price', 'tall', ['title' => 'Packages', 'price_from' => '₹9,999', 'price_to' => '₹1,00,000']),
            $tile('number', 'small', ['figure' => '1k+', 'title' => 'Reviews']),
            $tile('picture', 'wide', ['image' => 'demo:bowl', 'title' => 'Our studio']),
            $tile('accent', 'small', ['title' => 'Craft', 'button_label' => 'See work', 'link' => $this->url('/#work')]),
        ]), $this->ctx());
        $this->assertStringContainsString('sf-bento__tile--price sf-bento__tile--tall', $html);
        $this->assertStringContainsString('data-sf-count="1k+"', $html);
        $this->assertStringContainsString('<dd class="sf-bento__pill">₹9,999</dd>', $html);
        $this->assertStringContainsString('sf-bento__tile--picture sf-bento__tile--wide sf-on-media', $html);
        $this->assertStringContainsString('href="/#work"', $html);
    }

    public function test_the_announcement_can_float_and_be_closed(): void
    {
        $float = $this->global('announcement', ['enabled' => true, 'text' => '30% off this week', 'position' => 'float']);
        $this->assertStringContainsString('sf-announce--float', $float);
        $this->assertMatchesRegularExpression('/data-sf-note="[a-f0-9]{10}"/', $float);
        $this->assertStringContainsString('data-sf-note-close', $float);
        $top = $this->global('announcement', ['enabled' => true, 'text' => '30% off this week']);
        $this->assertStringNotContainsString('data-sf-note', $top);
    }

    public function test_product_card_shapes_and_the_featured_label(): void
    {
        [$site] = app(SectionStyle::class)->validateSite(['card_shape' => 'arch', 'featured_label' => ' <b>Top seller</b> ', 'card_badge' => 'sale']);
        $this->assertSame('arch', $site['card_shape']);
        $this->assertSame('Top seller', $site['featured_label']);
        $this->assertContains('sf-cards--arch', SectionStyle::siteAttributes($site)['classes']);
        [$bad] = app(SectionStyle::class)->validateSite(['card_shape' => 'blob']);
        $this->assertArrayNotHasKey('card_shape', $bad);

        $ctx = $this->ctx(theme: ['style' => $site], kind: 'ecommerce');
        $card = fn (bool $featured) => view('sites.catalogue.card', ['ctx' => $ctx, 'card' => ProductCard::make((object) ['name' => 'Portrait', 'description' => '', 'price_minor' => 900000, 'compare_at_minor' => 1200000, 'stock_quantity' => 3, 'featured' => $featured, 'image_url' => null], $ctx)])->render();
        $this->assertStringContainsString('sf-card__badge--label">Top seller</span>', $card(true), 'the label wins over the sale badge');
        $this->assertStringContainsString('<span class="sf-card__badge">Sale</span>', $card(false));
    }

    // ── helpers ────────────────────────────────────────────────────────────────────────────

    private function ctx(bool $editing = false, array $theme = [], string $kind = 'dynamic_website'): RenderContext
    {
        $site = new Tenant;
        $site->site_type = $kind;
        $site->platform_host = 'demo.localhost';
        $site->store_name = 'Demo';
        $theme += ['template_key' => $kind === 'ecommerce' ? 'ecommerce-modern-store' : 'dynamic-business-professional', '_home' => '/'];

        return app(SiteRenderContextFactory::class)->make($site, $theme, [], editing: $editing);
    }

    private function section(string $type, array $settings, ?array $blocks = null): array
    {
        $section = app(Registry::class)->make($type);
        $section['settings'] = array_replace($section['settings'], $settings);
        if ($blocks !== null) {
            $section['blocks'] = $blocks;
        }

        return SectionValidator::allowingAssets([], fn () => app(SectionValidator::class)->page([$section], 'dynamic_website'))[0];
    }

    private function render(array $section, RenderContext $ctx): string
    {
        return app(Renderer::class)->render([$section], $ctx);
    }

    private function global(string $type, array $settings, array $theme = []): string
    {
        $section = app(SectionValidator::class)->global($type, ['settings' => $settings, 'blocks' => []], 'dynamic_website');

        return app(Renderer::class)->global($type, $section, $this->ctx(theme: $theme));
    }

    private function url(string $url): array
    {
        return ['kind' => 'url', 'page' => null, 'url' => $url];
    }
}
