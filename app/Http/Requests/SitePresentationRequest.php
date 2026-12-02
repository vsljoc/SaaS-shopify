<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Tenant;
use App\Site\TemplateRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SitePresentationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $site = Tenant::query()->find($this->route('tenantId'));
        return $site !== null && $this->user()?->can('manage', $site) === true;
    }

    public function rules(): array
    {
        return [
            'template_key' => ['required', 'string', 'max:80'],
            'brand_name' => ['required', 'string', 'max:80'],
            'headline' => ['required', 'string', 'max:140'],
            'intro' => ['required', 'string', 'max:360'],
            'about' => ['required', 'string', 'max:1200'],
            'contact_email' => ['required', 'email', 'max:254'],
            'accent_token' => ['required', Rule::in(['template', ...array_keys(TemplateRegistry::ACCENTS)])],
            'show_about' => ['required', 'boolean'],
            'show_announcement' => ['sometimes', 'boolean'],
            'show_contact' => ['sometimes', 'boolean'],
            'show_sidebar' => ['sometimes', 'boolean'],
            'card_layout' => ['sometimes', Rule::in(['grid', 'horizontal', 'featured'])],
            'image_fit' => ['sometimes', Rule::in(['cover', 'contain'])],
            'header_style' => ['sometimes', Rule::in(['classic', 'centered'])],
            'hero_height' => ['sometimes', 'integer', 'min:280', 'max:700'],
            'hero_focus_x' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'hero_focus_y' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'card_icon' => ['sometimes', Rule::in(['arrow', 'plus', 'none'])],
            'block_order' => ['sometimes', 'string', 'max:300'],
            'announcement_text' => ['nullable', 'string', 'max:140'],
            'footer_text' => ['nullable', 'string', 'max:180'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'hero_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }
}
