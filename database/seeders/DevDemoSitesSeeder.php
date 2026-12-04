<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\SiteProduct;
use App\Models\SiteProject;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\SitePresentationRepository;
use App\Services\SitePresentationService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Modules\Tanent\Jobs\ProvisionTenant;
use Modules\Tanent\Services\TenantServiceInterface;
use RuntimeException;

/**
 * Local-only demo sites, one per template, owned by DEV_OWNER_EMAIL (run DevAccountsSeeder first):
 *   php artisan db:seed --class=DevDemoSitesSeeder
 * Safe to re-run: existing sites keep their records; content and catalogue are refreshed by slug.
 * Pictures are the flat drawings in public/images/demo, copied as each site's own uploads.
 */
class DevDemoSitesSeeder extends Seeder
{
    public function run(TenantServiceInterface $tenants, SitePresentationService $presentation, SitePresentationRepository $repository): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('DevDemoSitesSeeder runs only when APP_ENV=local.');
        }
        $owner = User::query()->where('email', strtolower((string) env('DEV_OWNER_EMAIL')))->first();
        if (! $owner) {
            throw new RuntimeException('Run DevAccountsSeeder first (DEV_OWNER_EMAIL not found).');
        }

        foreach ($this->sites() as $spec) {
            $site = $this->ensureSite($tenants, $owner, $spec);
            $hero = $this->copyArt($site, 'design', $spec['hero']);
            $presentation->save($owner, $site, array_replace($this->defaults(), $spec['content']) + [
                'template_key' => $spec['template'],
                'hero_image_path' => $hero,
            ]);
            $repository->publish($site);

            tenancy()->initialize($site);
            try {
                foreach ($spec['items'] as $item) {
                    $item['image_path'] = $this->copyArtCentral($site, $spec['type'] === 'ecommerce' ? 'products' : 'projects', $item['art'], $item['slug']);
                    unset($item['art']);
                    $model = $spec['type'] === 'ecommerce' ? SiteProduct::class : SiteProject::class;
                    $model::query()->updateOrCreate(['slug' => $item['slug']], $item + ['status' => 'published']);
                }
            } finally {
                tenancy()->end();
            }
            $this->command?->info("{$spec['name']}: ".$site->platform_host);
        }
    }

    private function ensureSite(TenantServiceInterface $tenants, User $owner, array $spec): Tenant
    {
        $site = Tenant::query()->where('slug', $spec['slug'])->first();
        if (! $site) {
            $site = $tenants->createTenant($owner, ['store_name' => $spec['name'], 'slug' => $spec['slug']], $spec['type']);
        }
        if ($site->status !== 'active') {
            (new ProvisionTenant($site->id))->handle();
        }

        return Tenant::query()->findOrFail($site->id);
    }

    private function copyArt(Tenant $site, string $folder, string $art): string
    {
        return $this->copyArtCentral($site, $folder, $art, $art);
    }

    /** Uploads live on the central public disk (see global_asset() in the storefront views). */
    private function copyArtCentral(Tenant $site, string $folder, string $art, string $name): string
    {
        $wasTenant = tenancy()->initialized;
        $tenant = tenancy()->tenant;
        if ($wasTenant) {
            tenancy()->end();
        }
        $path = "sites/{$site->id}/{$folder}/{$name}.svg";
        Storage::disk('public')->put($path, (string) file_get_contents(public_path("images/demo/{$art}.svg")));
        if ($wasTenant) {
            tenancy()->initialize($tenant);
        }

        return $path;
    }

    /** Editor defaults; each site's own content overrides them. */
    private function defaults(): array
    {
        return ['show_about' => true, 'show_announcement' => true, 'show_contact' => true, 'show_sidebar' => true,
            'card_layout' => 'grid', 'image_fit' => 'cover', 'header_style' => 'classic', 'hero_height' => 440,
            'hero_focus_x' => 50, 'hero_focus_y' => 50, 'card_icon' => 'arrow', 'accent_token' => 'template'];
    }

    private function sites(): array
    {

        return [
            [
                'slug' => 'kora', 'name' => 'Kora Ceramics', 'type' => 'ecommerce', 'template' => 'ecommerce-modern-store', 'hero' => 'bowl-sage',
                'content' => [
                    'brand_name' => 'Kora Ceramics',
                    'headline' => 'Thrown by hand, glazed in small batches.',
                    'intro' => 'Stoneware bowls, cups and vases for the everyday table, made in our Pune studio and shipped across India.',
                    'about' => "Kora is a two-person studio in Pune. Every piece is thrown on the wheel, trimmed by hand and fired twice in our own kiln, so no two glazes come out quite the same.\n\nWe make in batches of forty to sixty pieces. When a batch sells out, the next one is usually ready within three weeks.",
                    'contact_email' => 'hello@koraceramics.in',
                    'announcement_text' => 'Free delivery on orders over ₹1,500 · Dispatched from Pune in 2 days',
                    'footer_text' => 'Handmade stoneware from Pune. Prices include GST.',
                ],
                'items' => [
                    ['slug' => 'ink-mug', 'name' => 'Ink mug', 'art' => 'mug-ink', 'price_minor' => 89000, 'stock_quantity' => 18, 'description' => "A 300 ml mug in our deep ink glaze, with a thumb-rest handle.\n\nDishwasher and microwave safe."],
                    ['slug' => 'sand-bud-vase', 'name' => 'Sand bud vase', 'art' => 'vase-sand', 'price_minor' => 145000, 'stock_quantity' => 2, 'description' => 'A 14 cm bud vase in a raw sand glaze, unglazed at the foot. Holds water.'],
                    ['slug' => 'clay-dinner-plate', 'name' => 'Clay dinner plate', 'art' => 'plate-clay', 'price_minor' => 110000, 'stock_quantity' => 24, 'description' => 'A 27 cm plate with a terracotta rim and a soft white centre.'],
                    ['slug' => 'stone-pouring-jug', 'name' => 'Stone pouring jug', 'art' => 'jug-stone', 'price_minor' => 198000, 'stock_quantity' => 6, 'description' => 'A one-litre jug with a pulled spout that pours without dripping.'],
                    ['slug' => 'sage-serving-bowl', 'name' => 'Sage serving bowl', 'art' => 'bowl-sage', 'price_minor' => 240000, 'stock_quantity' => 9, 'description' => 'A wide 28 cm serving bowl in sage celadon.'],
                    ['slug' => 'stacking-cups-set-of-3', 'name' => 'Stacking cups, set of 3', 'art' => 'cups-stack', 'price_minor' => 165000, 'stock_quantity' => 0, 'description' => 'Three 180 ml cups in ink, sage and sand that nest into one another.'],
                ],
            ],
            [
                'slug' => 'maison-lune', 'name' => 'Maison Lune', 'type' => 'ecommerce', 'template' => 'ecommerce-editorial-boutique', 'hero' => 'cloth-fold',
                'content' => [
                    'header_style' => 'centered',
                    'brand_name' => 'Maison Lune',
                    'headline' => 'Quiet cloth and paper, made slowly.',
                    'intro' => 'Hand-block printed table linen and letterpress stationery from a small atelier in Jaipur.',
                    'about' => 'Maison Lune began with one printing table and a box of carved teak blocks. Today four printers and a binder make every piece by hand, in runs small enough that we know each order by name.',
                    'contact_email' => 'atelier@maisonlune.in',
                    'announcement_text' => 'New: the winter table linen collection',
                    'footer_text' => 'Printed and bound by hand in Jaipur.',
                ],
                'items' => [
                    ['slug' => 'plum-table-runner', 'name' => 'Plum table runner', 'art' => 'cloth-fold', 'price_minor' => 285000, 'stock_quantity' => 12, 'description' => 'A 2 m cotton runner, block printed in plum and folded by hand.'],
                    ['slug' => 'diptych-notebook', 'name' => 'Diptych notebook', 'art' => 'paper-diptych', 'price_minor' => 95000, 'stock_quantity' => 30, 'description' => 'A 96-page notebook with a letterpress cover in two colours.'],
                    ['slug' => 'sand-napkins-set-of-4', 'name' => 'Sand napkins, set of 4', 'art' => 'vase-sand', 'price_minor' => 160000, 'stock_quantity' => 3, 'description' => 'Four cotton napkins in a washed sand tone.'],
                ],
            ],
            [
                'slug' => 'northline', 'name' => 'Northline Studio', 'type' => 'dynamic_website', 'template' => 'dynamic-business-professional', 'hero' => 'studio-window',
                'content' => [
                    'brand_name' => 'Northline Studio',
                    'headline' => 'Homes and workplaces that are calm to be in.',
                    'intro' => 'Northline is an architecture and interiors practice in Bengaluru. We design new homes, renovations and small offices from first sketch to handover.',
                    'about' => 'We take on eight to ten projects a year so the two partners stay on every site. A project starts with a paid site visit and a written brief; you see drawings within three weeks and a fixed fee before any build starts.',
                    'contact_email' => 'studio@northline.in',
                    'footer_text' => 'Northline Studio · Indiranagar, Bengaluru',
                ],
                'items' => [
                    ['slug' => 'courtyard-house-whitefield', 'title' => 'Courtyard house, Whitefield', 'art' => 'studio-window', 'summary' => 'A four-bedroom family home built around a shaded central courtyard.', 'body' => "The clients wanted a house that stays cool without air conditioning for most of the year.\n\nWe set the rooms around a courtyard with a deep overhang, so every room gets light from two sides and air moves through the house in the afternoon."],
                    ['slug' => 'print-studio-office', 'title' => 'Office for a print studio', 'art' => 'paper-diptych', 'summary' => 'A 2,400 sq ft office with a press room, a quiet studio and a shared kitchen.', 'body' => 'The brief was a workplace where noisy presses and quiet design work could sit together. A glazed partition and a planted buffer keep the two apart.'],
                ],
            ],
            [
                'slug' => 'ishaan', 'name' => 'Ishaan Verma', 'type' => 'dynamic_website', 'template' => 'dynamic-creative-portfolio', 'hero' => 'poster-type',
                'content' => [
                    'brand_name' => 'Ishaan Verma',
                    'headline' => 'Illustration and letters for books and brands.',
                    'intro' => 'I am an independent illustrator and type designer in Delhi, drawing covers, posters and custom lettering.',
                    'about' => 'I have drawn covers for eleven publishers and lettering for restaurants, festivals and record labels. Most projects take four to six weeks from the first call.',
                    'contact_email' => 'hello@ishaanverma.in',
                    'footer_text' => 'Ishaan Verma · New Delhi',
                ],
                'items' => [
                    ['slug' => 'monsoon-festival-posters', 'title' => 'Monsoon festival posters', 'art' => 'poster-type', 'summary' => 'A series of six posters and the lettering for a music festival in Goa.', 'body' => 'Six posters, one for each night, drawn around a single sun motif that changes colour with the weather forecast for that day.'],
                    ['slug' => 'paper-house-book-cover', 'title' => 'Paper House, book cover', 'art' => 'paper-diptych', 'summary' => 'Cover illustration and title lettering for a debut novel.', 'body' => 'The cover splits into two rooms, one for each of the sisters the novel follows.'],
                    ['slug' => 'tea-shop-lettering', 'title' => 'Lettering for a tea shop', 'art' => 'cups-stack', 'summary' => 'Shop sign, menu and cup lettering for a tea room in Hauz Khas.', 'body' => 'A custom script for the sign, cut in brass, with a matching menu face.'],
                ],
            ],
        ];
    }
}
