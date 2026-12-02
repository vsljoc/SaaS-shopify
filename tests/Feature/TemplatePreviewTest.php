<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class TemplatePreviewTest extends TestCase
{
    public function test_verified_owner_can_preview_each_category_without_creating_a_site(): void
    {
        $this->actingAs(User::factory()->make(['role' => 'customer_owner']));

        $this->get(route('templates.preview', ['key' => 'ecommerce-modern-store']))
            ->assertOk()->assertSee('Every detail, considered.');
        $this->get(route('templates.preview', ['key' => 'dynamic-creative-portfolio']))
            ->assertOk()->assertSee('Ideas made tangible.');
        $this->get(route('templates.preview', ['key' => 'unknown-template']))->assertNotFound();
    }
}
