<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Site\Leads\LeadForm;
use App\Site\Sections\RenderContext;
use App\Site\Sections\Registry;
use App\Site\Sections\Renderer;
use App\Site\Sections\SectionValidator;
use App\Site\SiteRenderContextFactory;
use Tests\TestCase;

/**
 * Sections added for the restaurant, hotel and portfolio templates (design/notes/BUILDER.md,
 * "Category options"): the menu with prices, dates and timeline, the project index and the second
 * list of choices on a form.
 */
class CategorySectionsTest extends TestCase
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

    private function dish(string $part, string $name, array $extra = []): array
    {
        return ['type' => 'dish', 'settings' => ['part' => $part, 'name' => $name, 'price' => '₹300'] + $extra];
    }

    public function test_menu_groups_dishes_marks_them_and_offers_menus(): void
    {
        $html = $this->render($this->section('menu-board', ['heading' => 'Menu', 'framed' => true], [
            $this->dish('Starters', 'Beetroot chop', ['diet' => 'veg', 'menus' => 'Lunch, Dinner', 'label' => 'New']),
            $this->dish('Mains', 'Mutton curry', ['diet' => 'nonveg', 'menus' => 'Dinner']),
            $this->dish('starters', 'Papad', ['diet' => 'none']),
        ]), $this->ctx());
        $this->assertSame(2, substr_count($html, 'data-menu-part'), 'the same part in other capitals is one part');
        $this->assertLessThan(strpos($html, 'Mutton curry'), strpos($html, 'Papad'), 'dishes stand with their part');
        $this->assertStringContainsString('data-menus="lunch dinner"', $html);
        $this->assertStringContainsString('data-menu="dinner">Dinner</button>', $html);
        $this->assertStringContainsString('role="img" aria-label="Non-vegetarian"', $html, 'the mark is read aloud');
        $this->assertStringContainsString('is-framed', $html);
        $this->assertStringNotContainsString('Contains egg', $html, 'only marks in use are explained');

        $one = $this->render($this->section('menu-board', [], [$this->dish('', 'Tea', ['menus' => 'Lunch'])]), $this->ctx());
        $this->assertStringNotContainsString('data-sf-menu=', $one, 'one menu needs no buttons');
    }

    public function test_menu_words_are_escaped_and_edited_in_place(): void
    {
        $section = $this->section('menu-board', [], [$this->dish('B', 'One'), $this->dish('A', 'Two'), $this->dish('B', '<script>x</script>Three')]);
        $this->assertStringNotContainsString('<script>x', $this->render($section, $this->ctx()));
        $html = $this->render($section, $this->ctx(editing: true));
        foreach (['0' => 'One', '1' => 'Two', '2' => 'Three'] as $i => $name) {
            $this->assertMatchesRegularExpression('/data-field="blocks\.'.$i.'\.name">[^<]*'.$name.'</', $html, 'a regrouped dish keeps its own block in the editor');
        }
    }

    public function test_dates_as_lines_and_as_a_journey(): void
    {
        $entries = [
            ['type' => 'entry', 'settings' => ['date' => '6:10 am', 'title' => 'First tea', 'tag' => 'Included', 'image' => 'demo:mug']],
            ['type' => 'entry', 'settings' => ['date' => '9 pm', 'title' => 'Bonfire', 'link' => $this->url('/#fire')]],
        ];
        $lines = $this->render($this->section('dates-list', ['heading' => 'A day'], $entries), $this->ctx());
        $this->assertStringContainsString('sf-dates--lines', $lines);
        $this->assertStringNotContainsString('sf-date__media', $lines);
        $journey = $this->render($this->section('dates-list', ['layout' => 'journey'], $entries), $this->ctx());
        $this->assertSame(1, substr_count($journey, 'sf-date__media'));
        $this->assertStringContainsString('6:10 am', $journey);
        $this->assertStringContainsString('#fire"', $journey);
        $this->assertStringNotContainsString('sf-sec-dates-list', $this->render($this->section('dates-list', [], []), $this->ctx()));
    }

    public function test_projects_as_an_index_of_large_titles(): void
    {
        $html = $this->render($this->section('projects', ['layout' => 'index']), app(SiteRenderContextFactory::class)->forDemo(
            tap(new Tenant, fn ($t) => $t->forceFill(['site_type' => 'dynamic_website', 'platform_host' => 'demo.localhost', 'store_name' => 'Demo'])),
            ['template_key' => 'dynamic-creative-portfolio', '_home' => '/'],
        ));
        $this->assertStringContainsString('data-sf-index', $html);
        $this->assertStringContainsString('sf-index__pic', $html);
        $this->assertStringNotContainsString('class="sf-work ', $html);
    }

    public function test_a_form_takes_a_second_list_of_choices(): void
    {
        $html = $this->render($this->section('contact', ['form' => true, 'form_choices' => "7 pm\n9 pm", 'form_choice_label' => 'Time', 'form_choices2' => "2 guests\n4 guests", 'form_choice2_label' => 'Guests']), $this->ctx());
        $this->assertStringContainsString('name="service"', $html);
        $this->assertStringContainsString('name="option"', $html);
        $this->assertStringContainsString('>4 guests</option>', $html);

        $form = new LeadForm('contact', 'Table', ['name' => 'required'], null, 'Thanks', choices: ['7 pm'], choiceLabel: 'Time', choices2: ['2 guests'], choice2Label: 'Guests');
        $this->assertSame(['Time' => '7 pm', 'Guests' => '2 guests'], $form->extras(['service' => '7 pm', 'option' => '2 guests']));
        $this->assertSame([], $form->extras(['option' => '50 guests']));
        $this->assertArrayHasKey('option', $form->rules());
        $same = new LeadForm('contact', 'T', [], null, '', choices: ['A'], choiceLabel: 'Pick', choices2: ['B'], choice2Label: 'Pick');
        $this->assertSame(['Pick' => 'A', 'Pick (2)' => 'B'], $same->extras(['service' => 'A', 'option' => 'B']));
    }
}
