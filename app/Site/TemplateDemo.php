<?php

declare(strict_types=1);

namespace App\Site;

use App\Services\StorefrontContext;
use App\Site\Projects\ProjectLinks;
use App\Site\Sections\RenderContext;

/**
 * Sample content for /templates/{key}/preview. Each template gets its own invented brand, drawn
 * from the flat demo art in public/images/demo, so a visitor sees the layout the way a real owner
 * would fill it. Nothing here is stored; contact addresses use the reserved .example domain.
 */
final class TemplateDemo
{
    /**
     * Sample products for a demo: the released template's own samples (snapshotted from its
     * workspace) or the built-in samples of its style.
     *
     * @return list<object>
     */
    public static function products(RenderContext $ctx): array
    {
        $samples = $ctx->template['samples']['products'] ?? null;
        if (! is_array($samples) || $samples === []) {
            return self::for(self::styleOf($ctx))['products'];
        }
        $out = [];
        foreach (array_values($samples) as $i => $sample) {
            if (! is_array($sample)) {
                continue;
            }
            $image = $ctx->image($sample['image'] ?? null);
            $out[] = (object) [
                'id' => $i + 1, 'slug' => 'sample-'.($i + 1),
                'name' => (string) ($sample['name'] ?? ''), 'description' => (string) ($sample['description'] ?? ''),
                'price_minor' => (int) ($sample['price_minor'] ?? 0),
                'compare_at_minor' => isset($sample['compare_at_minor']) ? (int) $sample['compare_at_minor'] : null,
                'stock_quantity' => (int) ($sample['stock_quantity'] ?? 0),
                'image_path' => null, 'image_url' => $image['url'] ?? null,
            ];
        }

        return $out;
    }

    /** @return list<object> */
    public static function projects(RenderContext $ctx): array
    {
        $samples = $ctx->template['samples']['projects'] ?? null;
        if (! is_array($samples) || $samples === []) {
            return self::for(self::styleOf($ctx))['projects'];
        }
        $out = [];
        $count = count($samples);
        foreach (array_values($samples) as $i => $sample) {
            if (! is_array($sample)) {
                continue;
            }
            $image = $ctx->image($sample['image'] ?? null);
            $out[] = (object) [
                'id' => $count - $i, 'slug' => 'sample-'.($count - $i),
                'title' => (string) ($sample['title'] ?? ''), 'summary' => (string) ($sample['summary'] ?? ''), 'body' => (string) ($sample['body'] ?? ''),
                'image_path' => null, 'image_url' => $image['url'] ?? null,
            ];
        }

        return $out;
    }

    /**
     * What sites.project-detail needs to show one sample project in a template demo, or null when
     * the template has no such sample.
     *
     * @param list<array{id: int|string, sections: array}> $pages the preset's pages, home first
     */
    public static function projectPage(RenderContext $ctx, array $pages, string $slug): ?array
    {
        $all = collect(self::projects($ctx))->values();
        $at = $all->search(fn (object $p): bool => $p->slug === $slug);
        if ($at === false) {
            return null;
        }
        $project = $all[$at];
        $others = $all->reject(fn (object $p): bool => $p->slug === $slug)->values();

        return [
            'ctx' => $ctx, 'site' => $ctx->site, 'template' => $ctx->template,
            'content' => StorefrontContext::contentFromTheme($ctx->theme, (string) $ctx->site->store_name),
            'project' => $project,
            'nextProject' => $all[$at + 1] ?? $others->first(),
            'moreProjects' => $others->take(2),
            'links' => ProjectLinks::for($ctx, array_map(static fn (array $p): array => ['id' => (int) $p['id'], 'sections' => $p['sections'] ?? []], $pages), (string) $project->title),
        ];
    }

    private static function styleOf(RenderContext $ctx): string
    {
        return (string) ($ctx->template['style'] ?? $ctx->template['key'] ?? '');
    }

    /** @return array{content: array<string, mixed>, products: list<object>, projects: list<object>} */
    public static function for(string $key): array
    {
        $demo = match ($key) {
            'ecommerce-modern-store' => self::modernStore(),
            'ecommerce-editorial-boutique' => self::editorialBoutique(),
            'dynamic-business-professional' => self::businessProfessional(),
            default => self::creativePortfolio(),
        };
        $demo['content'] += [
            'template_key' => $key, 'accent_token' => 'template', 'show_about' => true,
            'show_announcement' => true, 'show_contact' => true, 'show_sidebar' => true,
            'card_layout' => 'grid', 'image_fit' => 'cover', 'header_style' => 'classic',
            'hero_height' => 440, 'hero_focus_x' => 50, 'hero_focus_y' => 50, 'card_icon' => 'arrow',
            'announcement_text' => '', 'footer_text' => '',
        ];

        return $demo;
    }

    private static function art(string $name): string
    {
        return asset('images/demo/'.$name.'.svg');
    }

    private static function product(int $id, string $name, string $art, int $priceMinor, int $stock, string $description): object
    {
        return (object) [
            'id' => $id, 'slug' => 'sample-'.$id, 'name' => $name, 'description' => $description,
            'price_minor' => $priceMinor, 'stock_quantity' => $stock, 'image_path' => null, 'image_url' => self::art($art),
        ];
    }

    private static function project(int $id, string $title, ?string $art, string $summary): object
    {
        return (object) [
            'id' => $id, 'slug' => 'sample-'.$id, 'title' => $title, 'summary' => $summary, 'body' => '',
            'image_path' => null, 'image_url' => $art ? self::art($art) : null,
        ];
    }

    private static function modernStore(): array
    {
        return [
            'content' => [
                'brand_name' => 'Kora Ceramics',
                'headline' => 'Thrown by hand, glazed in small batches.',
                'intro' => 'Stoneware bowls, cups and vases for the everyday table, made in our Pune studio and shipped across India.',
                'about' => "Kora is a two-person studio in Pune. Every piece is thrown on the wheel, trimmed by hand and fired twice in our own kiln, so no two glazes come out quite the same.\n\nWe make in small batches of forty to sixty pieces. When a batch sells out, the next one is usually ready within three weeks.",
                'contact_email' => 'hello@kora.example',
                'announcement_text' => 'Free delivery on orders over ₹1,500 · Dispatched from Pune in 2 days',
                'footer_text' => 'Handmade stoneware from Pune.',
                'hero_image_url' => self::art('bowl-sage'),
            ],
            'products' => [
                self::product(1, 'Ink mug', 'mug-ink', 89000, 18, 'A 300 ml mug in our deep ink glaze.'),
                self::product(2, 'Sand bud vase', 'vase-sand', 145000, 2, 'A 14 cm bud vase in a raw sand glaze.'),
                self::product(3, 'Clay dinner plate', 'plate-clay', 110000, 24, 'A 27 cm plate with a terracotta rim.'),
                self::product(4, 'Stone pouring jug', 'jug-stone', 198000, 6, 'A one-litre jug with a pulled spout.'),
                self::product(5, 'Sage serving bowl', 'bowl-sage', 240000, 9, 'A wide 28 cm serving bowl in sage celadon.'),
                self::product(6, 'Stacking cups, set of 3', 'cups-stack', 165000, 0, 'Three 180 ml cups that nest into one another.'),
                self::product(7, 'Ink espresso cup', 'mug-ink', 62000, 14, 'A 90 ml cup for one short coffee.'),
                self::product(8, 'Tall sand vase', 'vase-sand', 225000, 7, 'A 30 cm vase for branches and dried stems.'),
            ],
            'projects' => [],
        ];
    }

    private static function editorialBoutique(): array
    {
        return [
            'content' => [
                'brand_name' => 'Maison Lune',
                'headline' => 'Cloth and paper, made slowly.',
                'intro' => 'Block-printed linens and handmade paper goods from our Jaipur workshop, printed in small runs and sent across India.',
                'about' => "Maison Lune is a two-person label in Jaipur. We print cotton by hand with carved wooden blocks and plant dyes, and bind notebooks from rag paper made a few streets away in Sanganer.\n\nEach run is small, usually thirty to fifty pieces. The madder reds shift a little from batch to batch and the paper keeps its deckled edge, so no two sets are quite alike.\n\nWe sell only what we print ourselves. When a run sells out, the next one is usually ready within four weeks.",
                'contact_email' => 'hello@maisonlune.example',
                'announcement_text' => 'New this month: madder-printed napkins and a moon print on cotton rag paper',
                'footer_text' => 'Block-printed cloth and handmade paper from Jaipur.',
                'header_style' => 'centered',
                'card_icon' => 'none',
                'hero_height' => 620,
                'hero_image_url' => self::art('cloth-fold'),
            ],
            'products' => [
                self::product(1, 'Madder napkins, set of 4', 'cloth-fold', 145000, 6, 'Hand-hemmed cotton, block-printed by hand in madder red with a small crescent repeat.'),
                self::product(2, 'Sanganer notebook pair', 'paper-diptych', 78000, 20, 'Two A5 notebooks of cotton rag paper, sewn by hand and left with the deckled edge.'),
                self::product(3, 'Moon print, A3', 'poster-type', 120000, 2, 'A two-colour screen print of a harvest moon on heavy rag paper, signed and numbered.'),
                self::product(4, 'Window-check throw', 'studio-window', 480000, 8, 'A handloom cotton throw in indigo and sky blue, woven in a wide window check.'),
                self::product(5, 'Madder table runner', 'cloth-fold', 235000, 0, 'The crescent repeat on a long runner for a six-seater table, 35 by 180 cm.'),
                self::product(6, 'Deckle-edge card set', 'paper-diptych', 54000, 25, 'Eight folded cards with envelopes, each printed with a single crescent.'),
            ],
            'projects' => [],
        ];
    }

    private static function businessProfessional(): array
    {
        return [
            'content' => [
                'brand_name' => 'Northline Studio',
                'headline' => 'Homes and offices, built to last.',
                'intro' => 'Northline is an architecture and interiors practice in Bengaluru. We design new homes, small workplaces and careful restorations, and stay on site until handover.',
                'about' => "We take on six to eight projects a year, so a partner leads each one from the first site visit to handover.\n\nBefore drawing anything we spend a day on site, measuring, photographing and watching how the place is used. The brief we write from that day becomes the checklist for the whole project.\n\nArchitecture and interiors are drawn as one set. Joinery, lighting and furniture are decided alongside the structure, not added at the end.\n\nDuring construction we visit every week and sign off each stage with the contractor, so decisions are made in person and written down.",
                'contact_email' => 'studio@northline.example',
                'footer_text' => 'Architecture and interiors, Bengaluru.',
                'card_layout' => 'featured',
                'hero_image_url' => self::art('studio-window'),
            ],
            'products' => [],
            'projects' => [
                self::project(3, 'Twin houses, Whitefield', 'paper-diptych', 'Two family homes on one plot, sharing a garden wall, a rainwater tank and a single site team.'),
                self::project(2, 'Bungalow restoration, Malleswaram', 'cloth-fold', 'A 1940s bungalow repaired room by room, keeping the Mangalore tile roof and the red oxide floors.'),
                self::project(1, 'Studio office, HSR Layout', 'poster-type', 'A forty-seat office for a design firm, fitted out in eleven weeks while the building stayed in use.'),
            ],
        ];
    }

    private static function creativePortfolio(): array
    {
        return [
            'content' => [
                'brand_name' => 'Ishaan Verma',
                'headline' => 'Letters, drawn slowly.',
                'intro' => 'Ishaan Verma is an independent illustrator and type designer in Kochi, drawing typefaces, book covers and posters for publishers, festivals and small brands.',
                'about' => "I started drawing letters from the shop signs in Kochi, copying the painted Malayalam and Latin on the walk to school. The habit became a practice.\n\nMost of my work now sits between illustration and type: a display face for a festival, a set of covers for a poetry list, a pattern that ends up printed on cloth.\n\nI take on a small number of commissions each year and see each one through from the first sketch to the final files.",
                'contact_email' => 'hi@ishaanverma.example',
                'footer_text' => 'Illustration and type, Kochi.',
                'card_icon' => 'none',
            ],
            'products' => [],
            'projects' => [
                self::project(4, 'Monsoon Display', 'poster-type', 'A condensed display typeface and a poster series for a Kochi music festival, drawn in five weights.'),
                self::project(3, 'Paper Moons', 'paper-diptych', 'Cover drawings for a pair of poetry collections, printed in two colours on uncoated stock.'),
                self::project(2, 'Lune repeat', 'cloth-fold', 'A crescent pattern for a textile label, cut into wooden blocks and printed on cotton in madder red.'),
                self::project(1, 'Kora boxes', 'cups-stack', 'Packaging for a ceramics studio, one line drawing per glaze, printed in a single ink on brown board.'),
            ],
        ];
    }
}
