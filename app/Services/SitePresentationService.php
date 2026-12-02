<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Models\User;
use App\Repositories\SitePresentationRepository;
use App\Site\TemplateRegistry;
use Illuminate\Validation\ValidationException;

class SitePresentationService
{
    public function __construct(
        private readonly SitePresentationRepository $presentations,
        private readonly TemplateRegistry $templates,
    ) {}

    public function read(User $actor, Tenant $site): array
    {
        $this->authorize($actor, $site);
        return $this->presentations->read($site);
    }

    public function save(User $actor, Tenant $site, array $input): void
    {
        $this->authorize($actor, $site);
        $template = $this->templates->get($input['template_key'], $site->site_type);
        if (! $template) {
            throw ValidationException::withMessages(['template_key' => 'Choose a template for this site category.']);
        }
        $accent = $input['accent_token'] ?? 'template';
        if ($accent !== 'template' && ! array_key_exists($accent, TemplateRegistry::ACCENTS)) {
            throw ValidationException::withMessages(['accent_token' => 'Choose a supported color preset.']);
        }
        $previous = $this->presentations->read($site)['draft'] ?? [];
        $order = isset($input['block_order']) ? explode(',', $input['block_order']) : $template['blocks'];
        $expected = $template['blocks'];
        sort($order);
        sort($expected);
        if ($order !== $expected) {
            throw ValidationException::withMessages(['block_order' => 'Section order does not match this template.']);
        }
        $order = isset($input['block_order']) ? explode(',', $input['block_order']) : $template['blocks'];
        $this->presentations->saveDraft($site, [
            'template_key' => $template['key'], 'template_version' => $template['version'],
            'brand_name' => $input['brand_name'], 'headline' => $input['headline'],
            'intro' => $input['intro'], 'about' => $input['about'],
            'contact_email' => $input['contact_email'],
            'accent_token' => $accent,
            'show_about' => (bool) ($input['show_about'] ?? true),
            'show_announcement' => (bool) ($input['show_announcement'] ?? true),
            'show_contact' => (bool) ($input['show_contact'] ?? true),
            'show_sidebar' => (bool) ($input['show_sidebar'] ?? true),
            'card_layout' => $input['card_layout'] ?? 'grid',
            'image_fit' => $input['image_fit'] ?? 'cover',
            'header_style' => $input['header_style'] ?? 'classic',
            'hero_height' => (int) ($input['hero_height'] ?? 440),
            'hero_focus_x' => max(0, min(100, (int) ($input['hero_focus_x'] ?? 50))),
            'hero_focus_y' => max(0, min(100, (int) ($input['hero_focus_y'] ?? 50))),
            'card_icon' => $input['card_icon'] ?? 'arrow',
            'block_order' => $order,
            'announcement_text' => $input['announcement_text'] ?? '',
            'footer_text' => $input['footer_text'] ?? '',
            'logo_path' => $input['logo_path'] ?? ($previous['logo_path'] ?? null),
            'hero_image_path' => $input['hero_image_path'] ?? ($previous['hero_image_path'] ?? null),
        ]);
    }

    public function publish(User $actor, Tenant $site): void
    {
        $this->authorize($actor, $site);
        $draft = $this->presentations->read($site)['draft'] ?? null;
        if (! is_array($draft) || ! $this->templates->get($draft['template_key'] ?? '', $site->site_type)) {
            throw ValidationException::withMessages(['template_key' => 'Save a valid site design before publishing.']);
        }
        $this->presentations->publish($site);
    }

    private function authorize(User $actor, Tenant $site): void
    {
        abort_unless($actor->can('manage', $site), 404);
    }
}
