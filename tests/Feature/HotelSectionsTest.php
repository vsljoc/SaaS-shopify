<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Site\Fonts;
use App\Site\Sections\RenderContext;
use App\Site\Sections\Registry;
use App\Site\Sections\SectionStyle;
use App\Site\Sections\SectionValidator;
use App\Site\Sections\Types\Slideshow;
use App\Site\SiteRenderContextFactory;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Hotel options (design/notes/BUILDER.md, "Hotel options"): a background video on the slideshow's
 * first slide, lines on section headings (site style) and the Features cards layouts (overlap, slider,
 * carousel) with an optional button on each item.
 */
class HotelSectionsTest extends TestCase
{
    private function ctx(bool $editing = false): RenderContext
    {
        $site = new Tenant;
        $site->site_type = 'dynamic_website';
        $site->platform_host = 'demo.localhost';
        $site->store_name = 'Demo';
        $theme = ['template_key' => 'dynamic-business-professional', '_home' => '/t/preview'];
        $factory = app(SiteRenderContextFactory::class);

        return $editing ? $factory->make($site, $theme, editing: true) : $factory->forDemo($site, $theme);
    }

    private function section(string $type, array $settings, array $blocks = []): array
    {
        $section = app(Registry::class)->make($type);
        $section['settings'] = array_replace($section['settings'], $settings);
        if ($blocks !== []) {
            $section['blocks'] = $blocks;
        }

        return app(SectionValidator::class)->page([$section], 'dynamic_website')[0];
    }

    private function render(array $section, ?RenderContext $ctx = null): string
    {
        return view('sites.sections.'.$section['type'], [
            'section' => $section, 'settings' => $section['settings'], 'blocks' => $section['blocks'] ?? [],
            'data' => null, 'ctx' => $ctx ?? $this->ctx(), 'index' => 1,
        ])->render();
    }

    private function feature(string $title, array $over = []): array
    {
        return ['type' => 'feature', 'settings' => array_replace(['title' => $title, 'text' => 'Words', 'image' => null, 'link' => null, 'button_label' => ''], $over)];
    }

    public function test_the_slideshow_keeps_only_an_https_video_file(): void
    {
        $this->assertSame('https://cdn.example.com/lobby.mp4', Slideshow::videoUrl('https://cdn.example.com/lobby.mp4'));
        $this->assertSame('https://cdn.example.com/a.webm?v=2', Slideshow::videoUrl('https://cdn.example.com/a.webm?v=2'));
        $this->assertNull(Slideshow::videoUrl('http://cdn.example.com/lobby.mp4'));
        $this->assertNull(Slideshow::videoUrl('https://youtube.com/watch?v=x'));
        $this->assertNull(Slideshow::videoUrl('javascript:alert(1)//.mp4'));
        $this->assertNull(Slideshow::videoUrl(''));

        $this->expectException(ValidationException::class);
        $this->section('slideshow', ['video' => 'https://youtube.com/watch?v=x']);
    }

    public function test_the_video_sits_on_the_first_slide_but_not_in_the_editor(): void
    {
        $section = $this->section('slideshow', ['video' => 'https://cdn.example.com/lobby.mp4']);
        $html = $this->render($section);
        $this->assertSame(1, substr_count($html, 'data-sf-bgvideo="https://cdn.example.com/lobby.mp4"'));
        $this->assertStringContainsString('muted', $html);
        $this->assertStringNotContainsString(' src="https://cdn.example.com', $html);

        $this->assertStringNotContainsString('data-sf-bgvideo', $this->render($section, $this->ctx(true)));
        $this->assertStringNotContainsString('data-sf-bgvideo', $this->render($this->section('slideshow', [])));
    }

    public function test_the_site_style_keeps_a_heading_line(): void
    {
        [$style, $errors] = (new SectionStyle)->validateSite(['heading_line' => 'sides']);
        $this->assertSame([], $errors);
        $this->assertSame(['heading_line' => 'sides'], $style);
        $this->assertContains('sf-heads--sides', SectionStyle::siteAttributes($style)['classes']);

        [$style] = (new SectionStyle)->validateSite(['heading_line' => 'wavy']);
        $this->assertArrayNotHasKey('heading_line', $style);
    }

    public function test_features_overlap_cards_show_a_button_for_linked_items(): void
    {
        $section = $this->section('features', ['heading' => 'Stays', 'layout' => 'overlap'], [
            $this->feature('Garden suite', ['link' => ['kind' => 'url', 'page' => null, 'url' => '#rooms'], 'button_label' => 'Book now']),
            $this->feature('Courtyard room', ['link' => ['kind' => 'url', 'page' => null, 'url' => '#rooms']]),
            $this->feature('Spa'),
        ]);
        $html = $this->render($section);
        $this->assertStringContainsString('sf-features--overlap', $html);
        $this->assertSame(3, substr_count($html, 'class="sf-feature__card"'));
        $this->assertSame(1, substr_count($html, 'sf-feature__btn'));
        $this->assertStringContainsString('Book now', $html);
        $this->assertSame(1, substr_count($html, 'sf-feature--link'));
        $this->assertStringNotContainsString('data-sf-strip', $html);
    }

    public function test_features_slider_and_carousel_scroll_with_arrows(): void
    {
        $blocks = [$this->feature('One'), $this->feature('Two'), $this->feature('Three')];

        $slider = $this->render($this->section('features', ['layout' => 'slider'], $blocks));
        $this->assertStringContainsString('data-sf-strip', $slider);
        $this->assertStringContainsString('sf-strip__track', $slider);
        $this->assertStringContainsString('sf-carousel__nav', $slider);

        $carousel = $this->render($this->section('features', ['layout' => 'carousel'], $blocks));
        $this->assertStringContainsString('data-sf-carousel', $carousel);
        $this->assertSame(3, substr_count($carousel, 'sf-carousel__slide'));
        $this->assertSame(1, substr_count($carousel, 'is-active'));

        $plain = $this->render($this->section('features', ['layout' => 'columns'], $blocks));
        $this->assertStringNotContainsString('sf-feature__card', $plain);
        $this->assertStringNotContainsString('data-sf-carousel', $plain);
    }

    public function test_cinzel_is_a_display_font(): void
    {
        $this->assertTrue(Fonts::exists('cinzel'));
        $this->assertStringContainsString('Cinzel', (string) Fonts::stack('cinzel'));
    }
}
