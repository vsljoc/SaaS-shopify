<?php

declare(strict_types=1);

namespace App\Site;

final class TemplateRegistry
{
    /**
     * Contrast-checked accent presets. Each value is dark enough for white
     * button/label text (WCAG AA). 'template' keeps the template's own accent.
     */
    public const ACCENTS = [
        'forest' => '#075b50',
        'navy' => '#194c71',
        'plum' => '#623044',
        'teal' => '#0f6b6b',
        'sunset' => '#a23b1e',
        'berry' => '#7b1e52',
        'slate' => '#37474f',
    ];

    private const TEMPLATES = [
        'ecommerce-modern-store' => [
            'category' => 'ecommerce', 'name' => 'Modern Store', 'version' => '1.0.0',
            'description' => 'A crisp, product-first storefront.',
            'theme' => ['canvas' => '#f7f9f7', 'ink' => '#182623', 'accent' => '#075b50', 'surface' => '#ffffff', 'display' => 'system-ui'],
            'blocks' => ['announcement', 'hero', 'collection', 'story', 'contact'],
            'fonts' => 'https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap',
            'thumbnail' => 'images/templates/ecommerce-modern-store.png',
        ],
        'ecommerce-editorial-boutique' => [
            'category' => 'ecommerce', 'name' => 'Editorial Boutique', 'version' => '1.0.0',
            'description' => 'An editorial setting for a focused collection.',
            'theme' => ['canvas' => '#faf6f1', 'ink' => '#302423', 'accent' => '#623044', 'surface' => '#fffdf9', 'display' => 'Georgia'],
            'blocks' => ['announcement', 'hero', 'story', 'collection', 'contact'],
            'fonts' => 'https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,400;0,9..144,500;0,9..144,600;1,9..144,400&family=Instrument+Sans:wght@400;500;600;700&display=swap',
            'thumbnail' => 'images/templates/ecommerce-editorial-boutique.png',
        ],
        'dynamic-business-professional' => [
            'category' => 'dynamic_website', 'name' => 'Business Professional', 'version' => '1.0.0',
            'description' => 'A direct, service-led business website.',
            'theme' => ['canvas' => '#f4f7fa', 'ink' => '#182b3b', 'accent' => '#194c71', 'surface' => '#ffffff', 'display' => 'system-ui'],
            'blocks' => ['hero', 'proof', 'services', 'projects', 'story', 'contact'],
            'fonts' => 'https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap',
            'thumbnail' => 'images/templates/dynamic-business-professional.png',
        ],
        'dynamic-creative-portfolio' => [
            'category' => 'dynamic_website', 'name' => 'Creative Portfolio', 'version' => '1.0.0',
            'description' => 'A typographic showcase for creative work.',
            'theme' => ['canvas' => '#f8f5ed', 'ink' => '#25221f', 'accent' => '#493e77', 'surface' => '#fffdf8', 'display' => 'Georgia'],
            'blocks' => ['hero', 'portfolio', 'story', 'services', 'contact'],
            'fonts' => 'https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Instrument+Sans:wght@400;500;600;700&display=swap',
            'thumbnail' => 'images/templates/dynamic-creative-portfolio.png',
        ],
    ];

    public function allFor(string $category): array
    {
        return array_filter(self::TEMPLATES, static fn (array $template): bool => $template['category'] === $category);
    }

    public function get(string $key, string $category): ?array
    {
        $template = self::TEMPLATES[$key] ?? null;
        return $template && $template['category'] === $category ? ['key' => $key, ...$template] : null;
    }

    public function forContent(array $content, string $category): ?array
    {
        $template = $this->get($content['template_key'] ?? '', $category);
        if (! $template) {
            return null;
        }
        $token = $content['accent_token'] ?? 'template';
        $template['theme']['accent'] = self::ACCENTS[$token] ?? $template['theme']['accent'];
        return $template;
    }
}
