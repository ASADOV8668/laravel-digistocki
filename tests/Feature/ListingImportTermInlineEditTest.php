<?php

namespace Tests\Feature;

use App\Models\ListingImportTerm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListingImportTermInlineEditTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_a_term_without_a_redirect(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $term = ListingImportTerm::create(['emoji' => 'old', 'meaning' => 'قدیمی']);

        $this->actingAs($admin)->patchJson(route('admin.listing-imports.terms.update', $term), [
            'emoji' => 'new',
            'meaning' => 'جدید',
            'target' => '',
            'candidate_lines' => "آبی\nسفید",
        ])->assertOk()->assertJsonPath('term.emoji', 'new')
            ->assertJsonPath('term.meaning', 'جدید')
            ->assertJsonPath('term.candidates', ['آبی', 'سفید']);

        $this->assertDatabaseHas('listing_import_terms', ['id' => $term->id, 'emoji' => 'new', 'meaning' => 'جدید']);
    }

    public function test_duplicate_term_returns_validation_errors_without_changing_the_row(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        ListingImportTerm::create(['emoji' => 'existing', 'meaning' => 'اول']);
        $term = ListingImportTerm::create(['emoji' => 'other', 'meaning' => 'دوم']);

        $this->actingAs($admin)->patchJson(route('admin.listing-imports.terms.update', $term), [
            'emoji' => 'existing', 'meaning' => 'دوم',
        ])->assertUnprocessable()->assertJsonValidationErrors('emoji');

        $this->assertSame('other', $term->fresh()->emoji);
    }
}
