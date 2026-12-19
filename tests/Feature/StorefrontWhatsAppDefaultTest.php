<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontWhatsAppDefaultTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_store_form_defaults_whatsapp_to_account_mobile(): void
    {
        $user = User::factory()->create(['mobile' => '09123456789']);

        $this->actingAs($user)->get(route('storefront.edit'))
            ->assertOk()
            ->assertSee('value="989123456789"', false);
    }
}
