<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Site\Restaurants\RestaurantFilter;
use App\Site\Sections\RenderContext;
use App\Site\Sections\Registry;
use App\Site\Sections\Renderer;
use App\Site\Sections\SectionValidator;
use App\Site\SiteRenderContextFactory;
use Tests\TestCase;

/**
 * Food delivery options (design/notes/BUILDER.md, "Restaurant options"): the restaurant list and
 * its query contract (App\Site\Restaurants\RestaurantFilter), the app banner, the header location
 * and the announcement bar buttons.
 */
class RestaurantSectionsTest extends TestCase
{
    private function ctx(array $query = [], bool $editing = false): RenderContext
    {
        $site = new Tenant;
        $site->site_type = 'dynamic_website';
        $site->platform_host = 'demo.localhost';
        $site->store_name = 'Demo';
        $theme = ['template_key' => 'dynamic-business-professional', '_home' => '/t/preview'];

        return app(SiteRenderContextFactory::class)->make($site, $theme, [], editing: $editing, query: $query);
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

    private function global(string $type, array $settings): string
    {
        $section = app(SectionValidator::class)->global($type, ['settings' => $settings, 'blocks' => []], 'dynamic_website');

        return app(Renderer::class)->global($type, $section, $this->ctx());
    }

    private function hiddenCards(string $html): int
    {
        return preg_match_all('/data-order="\d+"\s+hidden/', $html);
    }

    private function restaurant(string $name, string $cuisines, string $rating = '', array $extra = []): array
    {
        return ['type' => 'restaurant', 'settings' => array_merge(['name' => $name, 'cuisines' => $cuisines, 'rating' => $rating], $extra)];
    }

    private function list(array $settings = []): array
    {
        return $this->section('restaurant-list', array_merge(['heading' => 'All restaurants'], $settings), [
            $this->restaurant('Spice Route', 'North Indian, Biryani', '4.5', ['tag_1' => '15% off', 'link' => $this->url('/spice-route')]),
            $this->restaurant('Dosa Street', 'South Indian', '4.8', ['note' => 'In-store price']),
            $this->restaurant('Momo Mountain', 'Momos, Chinese', '4.2', ['badge' => 'New']),
        ]);
    }

    public function test_the_filter_reads_clean_values_and_drops_unknown_ones(): void
    {
        $filter = RestaurantFilter::fromQuery(['cuisine' => 'North Indian', 'q' => '  <b>nihari</b>  house ', 'sort' => 'rating']);
        $this->assertSame('north-indian', $filter->cuisine);
        $this->assertSame('nihari house', $filter->q);
        $this->assertSame('rating', $filter->sort);
        $this->assertSame(['cuisine' => 'north-indian', 'q' => 'nihari house', 'sort' => 'rating'], $filter->toQuery());
        $this->assertTrue($filter->isFiltered());

        $plain = RestaurantFilter::fromQuery(['sort' => 'cheapest']);
        $this->assertSame('recommended', $plain->sort);
        $this->assertFalse($plain->isFiltered());
        $this->assertSame([], $plain->toQuery());
        $this->assertArrayHasKey('cuisine', RestaurantFilter::rules());
    }

    public function test_the_filter_matches_and_orders_a_backend_list(): void
    {
        $rows = [
            ['name' => 'A', 'cuisines' => ['biryani' => 'Biryani'], 'rating' => 4.1, 'tags' => []],
            ['name' => 'B', 'cuisines' => ['biryani' => 'Biryani', 'kebabs' => 'Kebabs'], 'rating' => 4.9, 'tags' => ['Free delivery']],
            ['name' => 'C', 'cuisines' => ['pizza' => 'Pizza'], 'rating' => 4.5, 'tags' => ['10% off']],
        ];
        $this->assertSame(['B', 'A'], array_column(RestaurantFilter::fromQuery(['cuisine' => 'biryani', 'sort' => 'rating'])->apply($rows), 'name'));
        $this->assertSame(['B', 'C', 'A'], array_column(RestaurantFilter::fromQuery(['sort' => 'offers'])->apply($rows), 'name'));
        $this->assertSame(['B'], array_column(RestaurantFilter::fromQuery(['q' => 'kebab'])->apply($rows), 'name'));
        $this->assertSame([], RestaurantFilter::fromQuery(['q' => 'sushi'])->apply($rows));
    }

    public function test_the_list_shows_cards_with_rating_tags_and_cuisine_buttons(): void
    {
        $html = $this->render($this->list(), $this->ctx());

        $this->assertStringContainsString('data-sf-restaurants', $html);
        $this->assertStringContainsString('href="/spice-route"', $html);
        $this->assertStringContainsString('4.5</b>', $html);
        $this->assertStringContainsString('15% off', $html);
        $this->assertStringContainsString('In-store price', $html);
        $this->assertStringContainsString('sf-rest__badge', $html);
        $this->assertStringContainsString('href="?cuisine=south-indian"', $html);
        $this->assertStringContainsString('data-sf-cuisine="momos"', $html);
        $this->assertSame(0, $this->hiddenCards($html));
    }

    public function test_the_address_filters_and_orders_the_list_without_script(): void
    {
        $html = $this->render($this->list(['show_sort' => true]), $this->ctx(['cuisine' => 'south-indian']));
        $this->assertSame(2, $this->hiddenCards($html));
        $this->assertMatchesRegularExpression('/class="sf-chip is-on" href="\?cuisine=south-indian"/', $html);
        $this->assertStringContainsString('name="cuisine" value="south-indian"', $html);

        $sorted = $this->render($this->list(['show_sort' => true]), $this->ctx(['sort' => 'rating']));
        $this->assertLessThan(strpos($sorted, 'Spice Route'), strpos($sorted, 'Dosa Street'));
        $this->assertStringContainsString('<option value="rating" selected', $sorted);

        $none = $this->render($this->list(), $this->ctx(['q' => 'sushi']));
        $this->assertSame(3, $this->hiddenCards($none));
        $this->assertDoesNotMatchRegularExpression('/data-sf-rempty\s+hidden/', $none);

        $editing = $this->render($this->list(), $this->ctx(['q' => 'sushi'], editing: true));
        $this->assertSame(0, $this->hiddenCards($editing));
    }

    public function test_the_app_banner_marks_its_words_and_hides_without_content(): void
    {
        $html = $this->render($this->section('app-banner', ['heading' => 'Deals in our mobile app', 'highlight' => 'mobile app',
            'app_ios' => $this->url('https://www.apple.com/app-store/'), 'app_android' => $this->url('https://play.google.com/store')]), $this->ctx());
        $this->assertStringContainsString('Deals in our <em>mobile app</em>', $html);
        $this->assertStringContainsString('App Store', $html);
        $this->assertStringContainsString('Google Play', $html);

        $empty = app(Registry::class)->make('app-banner');
        $empty['settings'] = array_replace($empty['settings'], ['heading' => '', 'highlight' => '']);
        $this->assertStringNotContainsString('sf-appbanner', $this->render($empty, $this->ctx()));
    }

    public function test_the_header_shows_a_location_and_the_bar_shows_buttons(): void
    {
        $header = $this->global('header', ['brand' => 'Khaana', 'location_label' => 'Karachi', 'location_link' => $this->url('/restaurants')]);
        $this->assertStringContainsString('sf-header__loc', $header);
        $this->assertStringContainsString('Karachi', $header);
        $this->assertStringContainsString('href="/restaurants"', $header);

        $bar = $this->global('announcement', ['enabled' => true, 'text' => '', 'button_label' => 'List your restaurant', 'button_link' => $this->url('/partners')]);
        $this->assertStringContainsString('sf-announce__btn', $bar);
        $this->assertStringContainsString('List your restaurant', $bar);

        $this->assertStringNotContainsString('sf-announce', $this->global('announcement', ['enabled' => true, 'text' => '']));
    }
}
