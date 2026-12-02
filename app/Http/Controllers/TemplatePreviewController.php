<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Site\TemplateRegistry;
use Illuminate\View\View;

class TemplatePreviewController extends Controller
{
    public function __invoke(string $key, TemplateRegistry $templates): View
    {
        $category = str_starts_with($key, 'ecommerce-') ? 'ecommerce' : 'dynamic_website';
        $template = $templates->get($key, $category);
        abort_unless($template, 404);
        $site = new Tenant();
        $site->site_type = $category;
        $site->platform_host = request()->getHost();
        $site->store_name = 'Example Studio';
        $content = [
            'brand_name' => 'Example Studio',
            'headline' => $category === 'ecommerce' ? 'Every detail, considered.' : 'Ideas made tangible.',
            'intro' => $category === 'ecommerce' ? 'A sample storefront to explore the layout before adding your own products.' : 'A sample website to explore the layout before adding your own projects.',
            'about' => 'This is a sample preview. Replace these words, images, and colors with your own content in the editor.',
            'contact_email' => 'hello@example.test',
            'show_about' => true,
        ];
        $products = collect([
            (object) ['slug' => 'sample-one', 'name' => 'Everyday piece', 'price_minor' => 249900, 'stock_quantity' => 8, 'image_path' => null],
            (object) ['slug' => 'sample-two', 'name' => 'Studio essential', 'price_minor' => 189900, 'stock_quantity' => 5, 'image_path' => null],
            (object) ['slug' => 'sample-three', 'name' => 'Limited edition', 'price_minor' => 329900, 'stock_quantity' => 3, 'image_path' => null],
        ]);
        $projects = collect([
            (object) ['slug' => 'sample-one', 'title' => 'Identity for tomorrow', 'summary' => 'A sample case study showing this template’s content layout.', 'image_path' => null],
            (object) ['slug' => 'sample-two', 'title' => 'Spaces that speak', 'summary' => 'Another sample project to illustrate the card arrangement.', 'image_path' => null],
        ]);
        return view('sites.public', [
            'site' => $site, 'content' => $content, 'template' => $template,
            'preview' => true, 'templateDemo' => true, 'products' => $products, 'projects' => $projects,
        ]);
    }
}
