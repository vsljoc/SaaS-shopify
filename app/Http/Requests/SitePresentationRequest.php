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
            'remove_logo' => ['sometimes', 'boolean'],
            'remove_hero_image' => ['sometimes', 'boolean'],
        ];
    }

    /** Messages a shop owner can act on, in the editor's own words. */
    public function messages(): array
    {
        return [
            'template_key.required' => 'Choose a template.',
            'brand_name.required' => 'Write your brand name.',
            'brand_name.max' => 'Keep the brand name to 80 characters.',
            'headline.required' => 'Write a headline for your homepage.',
            'headline.max' => 'Keep the headline to 140 characters.',
            'intro.required' => 'Write a short introduction.',
            'intro.max' => 'Keep the introduction to 360 characters.',
            'about.required' => 'Write a few lines about your business.',
            'about.max' => 'Keep the about text to 1,200 characters.',
            'contact_email.required' => 'Enter the email address visitors should write to.',
            'contact_email.email' => 'Enter a full email address, like hello@yourbusiness.in.',
            'contact_email.max' => 'Keep the email address to 254 characters.',
            'accent_token.required' => 'Choose an accent colour.',
            'accent_token.in' => 'Choose one of the accent colours shown.',
            'announcement_text.max' => 'Keep the announcement to 140 characters.',
            'footer_text.max' => 'Keep the footer line to 180 characters.',
            'hero_height.*' => 'Choose a height between 280 and 700 px.',
            'hero_focus_x.*' => 'Choose a focal point inside the picture.',
            'hero_focus_y.*' => 'Choose a focal point inside the picture.',
            'logo.image' => 'Choose a JPG, PNG or WebP picture for the logo.',
            'logo.mimes' => 'Choose a JPG, PNG or WebP picture for the logo.',
            'logo.max' => 'Choose a logo that is 2 MB or smaller.',
            'hero_image.image' => 'Choose a JPG, PNG or WebP picture.',
            'hero_image.mimes' => 'Choose a JPG, PNG or WebP picture.',
            'hero_image.max' => 'Choose a picture that is 5 MB or smaller.',
            'logo.uploaded' => 'The logo did not upload. Try again with a file of 2 MB or less.',
            'hero_image.uploaded' => 'The picture did not upload. Try again with a file of 5 MB or less.',
        ];
    }

    public function attributes(): array
    {
        return [
            'brand_name' => 'brand name', 'headline' => 'homepage headline', 'intro' => 'short introduction',
            'about' => 'about text', 'contact_email' => 'contact email', 'accent_token' => 'accent colour',
            'announcement_text' => 'announcement', 'footer_text' => 'footer line', 'hero_image' => 'hero picture',
            'block_order' => 'section order',
        ];
    }
}
