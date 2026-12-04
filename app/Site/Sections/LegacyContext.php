<?php

declare(strict_types=1);

namespace App\Site\Sections;

use App\Models\Tenant;

/**
 * Bridge for storefront views that still pass the old one-page content array ($site, $content,
 * $template) instead of a RenderContext: builds an in-memory theme (announcement, header, footer
 * and anchor menus) from that content so the layout draws every page with the same section views.
 * Nothing is stored. Remove once every storefront controller passes $ctx.
 */
final class LegacyContext
{
    /** Negative ids never reach MediaLookup (only positive ids are resolved from the database). */
    private const LOGO = -1;

    public static function make(Tenant $site, array $content, array $template, bool $preview = false, bool $demo = false): RenderContext
    {
        $isStore = $site->site_type === SectionType::KIND_STORE;
        $key = (string) ($template['style'] ?? $template['key'] ?? '');
        $brand = (string) ($content['brand_name'] ?? $site->store_name ?? '');
        // Live pages link to the home page's anchors; previews and demos stay on the page they show.
        $home = $preview || $demo ? '' : url('/');
        $showContact = (bool) ($content['show_contact'] ?? true);
        $isBusiness = $key === 'dynamic-business-professional';

        $menu = self::menu($site, $content, $template, $home);

        $media = [];
        $logo = null;
        if (filled($content['logo_path'] ?? null)) {
            $media[self::LOGO] = ['url' => global_asset('storage/'.$content['logo_path']), 'srcset' => '', 'alt' => $brand, 'width' => null, 'height' => null];
            $logo = self::LOGO;
        }

        $theme = [
            'template_key' => $key,
            'accent_token' => (string) ($content['accent_token'] ?? 'template'),
            'sections' => [
                'announcement' => self::section('announcement', [
                    'enabled' => in_array('announcement', $template['blocks'] ?? [], true)
                        && (bool) ($content['show_announcement'] ?? true) && filled($content['announcement_text'] ?? null),
                    'text' => (string) ($content['announcement_text'] ?? ''),
                    'link' => self::none(),
                ]),
                'header' => self::section('header', [
                    'logo' => $logo,
                    'logo_height' => 40,
                    'brand' => $brand,
                    'layout' => ($content['header_style'] ?? 'classic') === 'centered' ? 'centered' : 'classic',
                    'sticky' => true,
                    'show_menu' => (bool) ($content['show_sidebar'] ?? true),
                    'cta_label' => $isBusiness && $showContact ? 'Start a project' : '',
                    'cta_link' => self::url($home.'#contact'),
                    'search_link' => $isStore ? self::url($home.'#shop-search') : self::none(),
                ]),
                'footer' => self::section('footer', [
                    'heading' => $brand,
                    'text' => (string) ($content['footer_text'] ?? ''),
                    'email' => '',
                    'phone' => '',
                    'show_menu' => true,
                    'fine_print' => '',
                ]),
            ],
            'menus' => ['header' => $menu, 'footer' => $menu],
            'seo' => ['title' => $brand, 'description' => (string) ($content['intro'] ?? '')],
            '_home' => $home !== '' ? $home : '#main',
        ];

        return new RenderContext(
            site: $site,
            template: $template,
            theme: $theme,
            preview: $preview,
            demo: $demo,
            media: $media,
        );
    }

    /**
     * The one-page menu of an old site: Shop or Work, About (Approach on the business template) and
     * Contact, as links to the home page's anchors. Also useful for themes built from old content.
     *
     * @return list<array{id: string, label: string, link: array, children: list<array>}>
     */
    public static function menu(Tenant $site, array $content, array $template, string $home = ''): array
    {
        $isStore = $site->site_type === SectionType::KIND_STORE;
        $menu = [self::item($isStore ? 'Shop' : 'Work', $home.($isStore ? '#shop' : '#work'))];
        if ((bool) ($content['show_about'] ?? true)) {
            $menu[] = self::item(($template['style'] ?? $template['key'] ?? '') === 'dynamic-business-professional' ? 'Approach' : 'About', $home.'#about');
        }
        if ((bool) ($content['show_contact'] ?? true)) {
            $menu[] = self::item('Contact', $home.'#contact');
        }

        return $menu;
    }

    private static function section(string $type, array $settings): array
    {
        return ['id' => $type, 'type' => $type, 'hidden' => false, 'settings' => $settings, 'blocks' => []];
    }

    private static function item(string $label, string $url): array
    {
        return ['id' => 'm'.substr(md5($label), 0, 8), 'label' => $label, 'link' => self::url($url), 'children' => []];
    }

    private static function url(string $url): array
    {
        return ['kind' => 'url', 'page' => null, 'url' => $url];
    }

    private static function none(): array
    {
        return ['kind' => 'none', 'page' => null, 'url' => null];
    }
}
