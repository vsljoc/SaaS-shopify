<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Str;
use Tests\TestCase;

class TemplatePreviewTest extends TestCase
{
    public function test_verified_owner_can_preview_each_category_without_creating_a_site(): void
    {
        $this->actingAs(User::factory()->make(['role' => 'customer_owner']));

        // Each template has its own sample brand, labelled as sample content and kept out of search.
        $this->get(route('templates.preview', ['key' => 'ecommerce-modern-store']))
            ->assertOk()->assertSee('Thrown by hand, glazed in small batches.')
            ->assertSee('Preview with sample content')->assertSee('noindex,nofollow', false);
        $this->get(route('templates.preview', ['key' => 'ecommerce-editorial-boutique']))
            ->assertOk()->assertSee('Cloth and paper, made slowly.');
        $this->get(route('templates.preview', ['key' => 'dynamic-business-professional']))
            ->assertOk()->assertSee('Homes and offices, built to last.');
        $this->get(route('templates.preview', ['key' => 'dynamic-creative-portfolio']))
            ->assertOk()->assertSee('Letters, drawn slowly.')->assertSee('images/demo/poster-type.svg', false);
        $this->get(route('templates.preview', ['key' => 'unknown-template']))->assertNotFound();
    }

    public function test_ribbon_actions_fall_back_to_onboarding_without_a_managed_site(): void
    {
        $this->actingAs(User::factory()->make(['role' => 'customer_owner']));

        $this->get(route('templates.preview', ['key' => 'ecommerce-editorial-boutique']))
            ->assertOk()->assertSee('Back to templates')->assertSee('Use this template')
            ->assertSee(route('makecommerce', ['template' => 'ecommerce-editorial-boutique']), false);

        $this->get(route('templates.preview', ['key' => 'dynamic-creative-portfolio', 'from' => 'editor', 'site' => 'javascript:alert(1)']))
            ->assertOk()->assertSee('Back to templates');
    }
}
