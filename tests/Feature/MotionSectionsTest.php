<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Site\Sections\RenderContext;
use App\Site\Sections\Registry;
use App\Site\Sections\Renderer;
use App\Site\Sections\SectionValidator;
use App\Site\SiteRenderContextFactory;
use Tests\TestCase;

/**
 * Motion and full-bleed options (design/notes/BUILDER.md §5, "Motion"): the slideshow section,
 * carousel layouts, the full-screen hero, picture banner parallax, header on scroll and feature
 * links. They are plain settings, so the tests check what the validator keeps and what renders.
 */
class MotionSectionsTest extends TestCase
{
    private function ctx(string $kind = 'dynamic_website'): RenderContext
    {
        $site = new Tenant;
        $site->site_type = $kind;
        $site->platform_host = 'demo.localhost';
        $site->store_name = 'Demo';
        $template = $kind === 'ecommerce' ? 'ecommerce-modern-store' : 'dynamic-business-professional';

        return app(SiteRenderContextFactory::class)->forDemo($site, ['template_key' => $template, '_home' => '/t/preview']);
    }

    private function section(string $type, array $settings, array $blocks = [], string $kind = 'dynamic_website'): array
    {
        $section = app(Registry::class)->make($type);
        $section['settings'] = array_replace($section['settings'], $settings);
        if ($blocks !== []) {
            $section['blocks'] = $blocks;
        }

        return app(SectionValidator::class)->page([$section], $kind)[0];
    }

    private function render(array $section, string $kind = 'dynamic_website'): string
    {
        return app(Renderer::class)->render([$section], $this->ctx($kind));
    }

    private function slide(string $heading): array
    {
        return ['type' => 'slide', 'settings' => ['image' => 'demo:mug-ink', 'eyebrow' => 'New', 'heading' => $heading, 'text' => 'Words', 'button_label' => 'Discover', 'button_link' => ['kind' => 'url', 'page' => null, 'url' => '#models']]];
    }

    public function test_a_slideshow_is_clamped_and_renders_controls_only_for_two_or_more_slides(): void
    {
        $show = $this->section('slideshow', ['autoplay' => 40, 'transition' => 'spin', 'height' => 'huge'], [$this->slide('First'), $this->slide('Second')]);
        $this->assertSame(12, $show['settings']['autoplay']);
        $this->assertSame('fade', $show['settings']['transition']);
        $this->assertSame('full', $show['settings']['height']);

        $html = $this->render($show);
        $this->assertStringContainsString('data-sf-slideshow data-autoplay="12" data-sf-bleed', $html);
        $this->assertSame(2, substr_count($html, 'data-sf-slide>'));
        $this->assertStringContainsString('aria-roledescription="carousel"', $html);
        $this->assertStringContainsString('data-sf-pause', $html);
        $this->assertStringContainsString('<h1 class="display">First</h1>', $html);
        $this->assertStringContainsString('<h2 class="display">Second</h2>', $html);
        $this->assertStringContainsString('href="#models"', $html);

        $one = $this->render($this->section('slideshow', ['autoplay' => 6], [$this->slide('Only')]));
        $this->assertStringContainsString('data-autoplay="0"', $one);
        $this->assertStringNotContainsString('sf-slideshow__controls', $one);

        $still = $this->render($this->section('slideshow', ['autoplay' => 0], [$this->slide('A'), $this->slide('B')]));
        $this->assertStringContainsString('sf-slideshow__controls', $still);
        $this->assertStringNotContainsString('data-sf-pause', $still);
    }

    public function test_a_full_screen_hero_needs_the_overlay_layout_and_a_picture(): void
    {
        $full = $this->render($this->section('hero', ['layout' => 'overlay', 'image' => 'demo:mug-ink', 'full_screen' => true, 'zoom' => true]));
        $this->assertStringContainsString('sf-hero--full', $full);
        $this->assertStringContainsString('sf-zoom', $full);
        $this->assertStringContainsString('data-sf-bleed', $full);

        $split = $this->render($this->section('hero', ['layout' => 'split', 'image' => 'demo:mug-ink', 'full_screen' => true]));
        $this->assertStringNotContainsString('sf-hero--full', $split);
        $this->assertStringNotContainsString('data-sf-bleed', $split);

        $plain = $this->render($this->section('hero', ['layout' => 'overlay']));
        $this->assertStringNotContainsString('data-sf-bleed', $plain);
        $this->assertStringNotContainsString('sf-zoom', $plain);
    }

    public function test_projects_and_gallery_render_as_a_centred_carousel(): void
    {
        $projects = $this->render($this->section('projects', ['layout' => 'carousel', 'heading' => 'The range']));
        $this->assertStringContainsString('data-sf-carousel', $projects);
        $this->assertStringContainsString('aria-label="The range"', $projects);
        $this->assertStringContainsString('sf-carousel__slide is-active', $projects);
        $this->assertStringContainsString('sf-carousel__nav', $projects);
        $this->assertStringNotContainsString('class="sf-work ', $projects);

        $gallery = $this->render($this->section('gallery', ['layout' => 'carousel']));
        $this->assertStringContainsString('sf-carousel--gallery', $gallery);
        $this->assertStringNotContainsString('class="sf-gallery ', $gallery);

        $grid = $this->render($this->section('gallery', ['layout' => 'grid']));
        $this->assertStringNotContainsString('data-sf-carousel', $grid);
    }

    public function test_a_banner_can_bleed_fill_the_screen_and_drift(): void
    {
        $html = $this->render($this->section('image-banner', ['image' => 'demo:mug-ink', 'height' => 'full', 'full_width' => true, 'parallax' => true, 'heading' => 'Big']));
        $this->assertStringContainsString('sf-banner--full', $html);
        $this->assertStringContainsString('sf-banner--bleed', $html);
        $this->assertStringContainsString('data-sf-bleed', $html);
        $this->assertStringContainsString('data-sf-parallax', $html);

        $plain = $this->render($this->section('image-banner', ['image' => 'demo:mug-ink', 'heading' => 'Small']));
        $this->assertStringNotContainsString('data-sf-parallax', $plain);
        $this->assertStringNotContainsString('sf-banner--bleed', $plain);
    }

    public function test_feature_items_with_a_link_become_links(): void
    {
        $html = $this->render($this->section('features', [], [
            ['type' => 'feature', 'settings' => ['title' => 'Book a test drive', 'text' => '', 'image' => null, 'link' => ['kind' => 'url', 'page' => null, 'url' => '#contact']]],
            ['type' => 'feature', 'settings' => ['title' => 'Plain point', 'text' => '', 'image' => null]],
        ]));
        $this->assertStringContainsString('<a href="#contact"><span>Book a test drive</span>', $html);
        $this->assertStringContainsString('sf-feature--link', $html);
        $this->assertStringContainsString('<h3 class="sf-feature__title">Plain point</h3>', $html);
    }

    public function test_the_header_carries_its_scroll_behaviour(): void
    {
        $validator = app(SectionValidator::class);
        $renderer = app(Renderer::class);
        $ctx = $this->ctx();

        $header = $validator->global('header', ['settings' => ['brand' => 'Corsa', 'sticky' => true, 'hide_on_scroll' => true, 'transparent' => true]], 'dynamic_website');
        $html = $renderer->global('header', $header, $ctx);
        $this->assertStringContainsString('data-sf-autohide', $html);
        $this->assertStringContainsString('data-sf-over', $html);

        // Hiding needs a header that stays at the top; the defaults keep the old behaviour.
        $static = $validator->global('header', ['settings' => ['brand' => 'Corsa', 'sticky' => false, 'hide_on_scroll' => true]], 'dynamic_website');
        $this->assertStringNotContainsString('data-sf-autohide', $renderer->global('header', $static, $ctx));
        $plain = $validator->global('header', ['settings' => ['brand' => 'Corsa']], 'dynamic_website');
        $html = $renderer->global('header', $plain, $ctx);
        $this->assertStringNotContainsString('data-sf-over', $html);
        $this->assertStringNotContainsString('data-sf-autohide', $html);
    }
    public function test_a_showcase_puts_words_beside_pictures_that_take_turns(): void
    {
        $pic = fn (string $caption) => ['type' => 'picture', 'settings' => ['image' => 'demo:mug-ink', 'caption' => $caption]];
        $show = $this->section('showcase', ['heading' => 'Train with us', 'body' => '<ul><li>Daily plan</li></ul>', 'autoplay' => 30, 'button_label' => 'Join', 'button_link' => ['kind' => 'url', 'page' => null, 'url' => '#join'], 'background' => 'accent'], [$pic('One'), $pic('Two'), $pic('Three')]);
        $this->assertSame(12, $show['settings']['autoplay']);

        $html = $this->render($show);
        $this->assertStringContainsString('data-sf-slideshow data-autoplay="12"', $html);
        $this->assertSame(3, substr_count($html, 'data-sf-slide>'));
        $this->assertSame(3, substr_count($html, 'data-sf-go='));
        $this->assertStringContainsString('aria-label="Pause the pictures"', $html);
        $this->assertStringContainsString('sf-checks', $html);
        $this->assertStringContainsString('--panel:color-mix(in srgb, var(--accent) 16%, var(--canvas))', $html);
        $this->assertStringContainsString('href="#join"', $html);
        $this->assertStringNotContainsString('data-sf-bleed', $html);

        $one = $this->render($this->section('showcase', [], [$pic('Only')]));
        $this->assertStringContainsString('data-autoplay="0"', $one);
        $this->assertStringNotContainsString('sf-showcase__controls', $one);
    }

    public function test_heading_links_picture_shapes_and_the_spotlight_layout(): void
    {
        $link = ['kind' => 'url', 'page' => null, 'url' => '#all'];
        $projects = $this->render($this->section('projects', ['heading' => 'Programs', 'link_label' => 'View all programs', 'link' => $link, 'ratio' => 'tall', 'show_count' => false]));
        $this->assertStringContainsString('class="sf-head__link" href="#all"', $projects);
        $this->assertStringContainsString('sf-work__media sf-ratio--tall', $projects);

        $three = $this->render($this->section('projects', ['layout' => 'grid', 'columns' => '3']));
        $this->assertStringContainsString('sf-work--cols-3', $three);
        $this->assertStringNotContainsString('sf-work--cols-', $this->render($this->section('projects', ['layout' => 'horizontal', 'columns' => '3'])));

        // A label without a working link shows nothing; an unknown shape falls back to the template's.
        $bare = $this->render($this->section('projects', ['heading' => 'Programs', 'link_label' => 'View all', 'ratio' => 'oval']));
        $this->assertStringNotContainsString('sf-head__link', $bare);
        $this->assertStringNotContainsString('sf-ratio--', $bare);

        $item = fn (string $title) => ['type' => 'feature', 'settings' => ['title' => $title, 'text' => '', 'image' => 'demo:mug-ink', 'link' => $link]];
        $spot = $this->render($this->section('features', ['layout' => 'spotlight', 'ratio' => 'portrait', 'link_label' => 'More recipes', 'link' => $link], [$item('Lead'), $item('Second'), $item('Third')]));
        $this->assertStringContainsString('sf-features--spotlight', $spot);
        $this->assertSame(1, substr_count($spot, 'sf-feature__media sf-ratio--portrait'), 'Only the lead item takes the shape; the list keeps small squares.');
        $this->assertStringContainsString('More recipes', $spot);

        $gallery = $this->render($this->section('gallery', ['heading' => 'Merch', 'link_label' => 'Visit store', 'link' => $link]));
        $this->assertStringContainsString('class="sf-head__link"', $gallery);
    }

    public function test_a_hero_picture_can_float(): void
    {
        $html = $this->render($this->section('hero', ['layout' => 'split', 'image' => 'demo:mug-ink', 'float' => true]));
        $this->assertStringContainsString('sf-float', $html);
        $this->assertStringNotContainsString('sf-float', $this->render($this->section('hero', ['layout' => 'text', 'float' => true])));
        $this->assertStringNotContainsString('sf-float', $this->render($this->section('hero', ['layout' => 'split', 'image' => 'demo:mug-ink'])));
    }
}
