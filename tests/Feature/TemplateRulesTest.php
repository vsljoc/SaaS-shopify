<?php

namespace Tests\Feature;

use App\Site\NoAppViews;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Rules every template in the repo keeps (design/notes/TEMPLATES.md, section 7): no app banner, no
 * App Store or Google Play buttons, no words about an app. New templates are picked up by themselves.
 */
class TemplateRulesTest extends TestCase
{
    public static function files(): array
    {
        $root = dirname(__DIR__, 2).'/resources/';
        $files = [];
        foreach (glob($root.'template-packs/*/template.json') as $file) {
            $files[basename(dirname($file))] = [$file];
        }
        foreach (glob($root.'templates/*.json') as $file) {
            $files[basename($file, '.json')] = [$file];
        }

        return $files;
    }

    #[DataProvider('files')]
    public function test_a_template_shows_no_app_view(string $file): void
    {
        $document = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        if (isset($document['preset'])) {
            unset($document['preset']['assets']);
        }

        $this->assertNull(NoAppViews::find($document));
    }

    public static function appViews(): array
    {
        $link = static fn (string $url): array => ['kind' => 'url', 'page' => null, 'url' => $url];

        return [
            'app banner' => [['pages' => [['sections' => [['type' => 'app-banner', 'settings' => []]]]]]],
            'footer button' => [['theme' => ['sections' => ['footer' => ['settings' => ['app_ios' => $link('https://example.com/ios')]]]]]],
            'app store link' => [['settings' => ['button_link' => $link('https://apps.apple.com/in/app/x/id1')]]],
            'google play link' => [['settings' => ['button_link' => $link('https://play.google.com/store')]]],
            'words' => [['settings' => ['text' => 'Download the app for free.']]],
        ];
    }

    #[DataProvider('appViews')]
    public function test_an_app_view_is_found(array $preset): void
    {
        $this->assertNotNull(NoAppViews::find($preset));
    }

    public function test_ordinary_words_and_empty_footer_links_are_fine(): void
    {
        $this->assertNull(NoAppViews::find([
            'text' => 'Menus, delivery apps and cookbooks. Book an appointment. Message us on WhatsApp.',
            'app_ios' => ['kind' => 'none', 'page' => null, 'url' => null],
        ]));
    }
}
