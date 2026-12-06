<?php

namespace Tests\Feature;

use App\Models\Support\Article;
use App\Models\Support\Category;
use App\Models\Support\Ticket;
use App\Models\User;
use Database\Seeders\SupportCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SupportCenterTest extends TestCase
{
    use RefreshDatabase;

    public function test_content_visibility_follows_category_ancestors_and_audience(): void
    {
        Storage::fake('local');
        $this->seed(SupportCategorySeeder::class);
        $root = Category::where('title', 'راهنمای فروشندگان')->firstOrFail();
        $category = Category::where('parent_id', $root->id)->firstOrFail();
        $admin = $this->admin();
        $data = [
            'category_id' => $root->id,
            'subcategory_id' => $category->id,
            'title' => 'راهنمای آزمایشی فروشگاه',
            'body' => "## متن آزمایشی\n\n| A | B |\n| - | - |\n| one | two |\n\n<script>alert(1)</script>",
            'audience' => 'both',
            'status' => 'draft',
            'position' => 1,
        ];
        $this->actingAs($admin)->get(route('admin.support.content.create', 'articles'))->assertOk();
        $this->post(route('admin.support.content.store', 'articles'), $data + [
            'attachment' => UploadedFile::fake()->createWithContent('guide.txt', 'Example guide'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $article = Article::firstOrFail();
        $this->assertSame($category->id, $article->category_id);
        $this->assertSame('draft', $article->status);
        $this->get(route('admin.support.articles.preview', $article))->assertOk()->assertSee('<table>', false)->assertDontSee('<script>alert(1)</script>', false);
        $this->get(route('admin.support.articles.file', [$article, 'attachment']))->assertOk()->assertDownload();
        $this->post(route('admin.support.content.store', 'faqs'), [
            'title' => 'سؤال آزمایشی فروشگاه', 'body' => 'توضیح آزمون', 'category_id' => $category->id,
            'active' => true, 'audience' => 'both', 'position' => 0,
        ])->assertSessionHasNoErrors();
        $publishedTitle = 'راهنمای ویرایش‌شده فروشگاه';
        $this->patch(route('admin.support.content.update', ['articles', $article->id]), array_replace($data, ['status' => 'published', 'title' => $publishedTitle]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('support_articles', ['id' => $article->id, 'title' => $publishedTitle, 'status' => 'published']);
        $this->assertDatabaseHas('support_audit_logs', ['target_id' => $article->id, 'action' => 'article_status', 'actor_id' => $admin->id]);
        $article->refresh();
        Article::create(['category_id' => $category->id, 'title' => 'راهنمای مرتبط', 'body' => 'متن', 'audience' => 'seller', 'status' => 'published', 'position' => 2]);
        Article::create(['category_id' => $category->id, 'title' => 'راهنمای پنهان', 'body' => 'متن', 'audience' => 'user', 'status' => 'published', 'position' => 3]);
        $this->delete(route('admin.support.content.destroy', ['categories', $category->id]))->assertSessionHasErrors('category');
        $this->patch(route('admin.support.content.update', ['categories', $root->id]), [
            'title' => $root->title, 'audience' => 'seller', 'position' => 0, 'active' => 1, 'parent_id' => $category->id,
        ])->assertSessionHasErrors('parent_id');

        $this->actingAs(User::factory()->create())->get(route('support.index'))->assertOk()->assertDontSee($article->title)->assertDontSee('سؤال آزمایشی فروشگاه');
        $this->get(route('support.articles.show', $article))->assertNotFound();
        $this->get(route('support.articles.file', [$article, 'attachment']))->assertNotFound();

        $seller = User::factory()->create();
        $seller->storefront()->create(['slug' => 'support-test-seller', 'name' => 'فروشگاه آزمایشی', 'approval_status' => 'approved']);
        $this->actingAs($seller)->get(route('support.index', ['category' => $root->id, 'q' => 'آزمایشی']))
            ->assertOk()->assertSee('زیردسته‌ها')->assertSee($category->title)->assertSee($article->title)->assertSee('سؤال آزمایشی فروشگاه');
        $this->get(route('support.articles.show', $article))->assertOk()->assertSee('راهنمای مرتبط')->assertDontSee('راهنمای پنهان');
        $this->get(route('support.articles.file', [$article, 'attachment']))->assertOk()->assertDownload();
        $this->post(route('support.articles.vote', $article), ['helpful' => 1])->assertSessionHasNoErrors();
        $this->post(route('support.articles.vote', $article), ['helpful' => 0])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('support_article_votes', 1);
        $this->assertDatabaseHas('support_article_votes', ['article_id' => $article->id, 'helpful' => false]);
        $this->assertSame(1, (int) $article->fresh()->views);
        $this->actingAs($admin)->get(route('admin.support.reports'))->assertOk()
            ->assertViewHas('articles', fn ($items) => (int) $items->first()->unhelpful === 1);
    }

    public function test_sellers_are_isolated_and_operator_can_only_work_on_assigned_tickets(): void
    {
        Storage::fake('local');
        $this->seed(SupportCategorySeeder::class);
        $category = Category::where('audience', 'both')->firstOrFail();
        $seller = User::factory()->create();
        $seller->storefront()->create(['slug' => 'first-support-seller', 'name' => 'فروشگاه اول', 'approval_status' => 'approved']);
        $other = User::factory()->create();
        $other->storefront()->create(['slug' => 'second-support-seller', 'name' => 'فروشگاه دوم', 'approval_status' => 'approved']);
        $operator = User::factory()->create();
        $admin = $this->admin();
        $payload = ['category_id' => $category->id, 'subject' => 'حساب', 'title' => 'تیکت اختصاصی فروشنده', 'body' => 'درخواست'];
        $this->actingAs($seller)->post(route('support.tickets.store'), $payload + [
            'attachment' => UploadedFile::fake()->createWithContent('invalid.php', 'Plain text with an invalid extension'),
        ])->assertSessionHasErrors('attachment');
        $this->post(route('support.tickets.store'), $payload + [
            'attachment' => UploadedFile::fake()->create('oversize.txt', 10241, 'text/plain'),
        ])->assertSessionHasErrors('attachment');
        $this->post(route('support.tickets.store'), $payload + [
            'attachment' => UploadedFile::fake()->createWithContent('owner.txt', 'Owner file'),
        ])->assertSessionHasNoErrors();
        $ticket = Ticket::firstOrFail();
        $file = $ticket->messages()->firstOrFail();
        $this->actingAs($other)->get(route('support.tickets.index'))->assertOk()->assertDontSee($ticket->title);
        $this->get(route('support.tickets.show', $ticket))->assertNotFound();
        $this->post(route('support.tickets.reply', $ticket), ['body' => 'پیام'])->assertNotFound();
        $this->get(route('support.tickets.file', [$ticket, $file->id]))->assertNotFound();
        $this->post(route('support.tickets.store'), array_replace($payload, ['title' => 'تیکت واگذارنشده']))->assertSessionHasNoErrors();
        $unassigned = Ticket::where('user_id', $other->id)->firstOrFail();

        $permission = route('admin.support.settings.operators.update', $operator);
        $this->actingAs($operator)->patch($permission, ['enabled' => 1])->assertForbidden();
        $this->actingAs($admin)->patch(route('admin.support.settings.operators.update', $other), ['enabled' => 1])->assertUnprocessable();
        $this->patch($permission, ['enabled' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('support_audit_logs', ['target_id' => $operator->id, 'action' => 'operator_access', 'actor_id' => $admin->id]);
        $this->patch(route('admin.support.tickets.update', $ticket), ['status' => 'in_progress', 'operator_id' => $operator->id])->assertSessionHasNoErrors();

        $this->actingAs($operator->fresh())->get(route('admin.support.tickets.index'))->assertOk()
            ->assertSee($ticket->title)->assertDontSee($unassigned->title);
        $this->get(route('admin.support.tickets.show', $unassigned))->assertNotFound();
        $this->get(route('admin.support.tickets.show', $ticket))->assertOk()->assertDontSee('name="operator_id"', false);
        $this->get(route('admin.support.tickets.file', [$ticket, $file->id]))->assertOk()->assertDownload();
        $this->get(route('admin.support.settings'))->assertForbidden();
        $this->patch(route('admin.support.tickets.update', $ticket), ['status' => 'pending', 'operator_id' => $admin->id])->assertForbidden();
        $this->patch(route('admin.support.tickets.update', $ticket), ['status' => 'pending'])->assertSessionHasNoErrors();
        $this->post(route('admin.support.tickets.reply', $ticket), ['body' => 'پاسخ اپراتور'])->assertSessionHasNoErrors();
        $this->actingAs($seller)->get(route('support.tickets.show', $ticket))->assertOk()->assertSee('پاسخ اپراتور');

        $this->actingAs($admin)->patch($permission, ['enabled' => 0])->assertSessionHasNoErrors();
        $this->actingAs($operator->fresh())->get(route('admin.support.tickets.show', $ticket))->assertForbidden();
    }

    public function test_ticket_files_and_internal_notes_are_private_and_reports_capture_public_responses(): void
    {
        Storage::fake('local');
        $this->seed(SupportCategorySeeder::class);
        $category = Category::where('audience', 'both')->firstOrFail();
        $subject = Category::where('parent_id', $category->id)->firstOrFail();
        $owner = User::factory()->create();
        $admin = $this->admin();
        $this->actingAs($owner)->get(route('support.tickets.create'))->assertOk();
        $this->post(route('support.tickets.store'), [
            'category_id' => $category->id, 'subject_id' => $subject->id, 'title' => 'درخواست آزمایشی',
            'body' => 'متن اولیه', 'attachment' => UploadedFile::fake()->createWithContent('sample.txt', 'Example text'),
        ])->assertSessionHasNoErrors();
        $ticket = Ticket::firstOrFail();
        $this->assertSame($subject->title, $ticket->subject);
        $file = $ticket->messages()->firstOrFail();
        $this->get(route('support.tickets.index'))->assertOk()->assertSee($ticket->reference);
        $this->get(route('support.tickets.show', $ticket))->assertOk()->assertSee('متن اولیه');
        $this->get(route('support.tickets.file', [$ticket, $file->id]))->assertOk()->assertDownload();
        $this->actingAs(User::factory()->create())->get(route('support.tickets.file', [$ticket, $file->id]))->assertNotFound();
        $this->get(route('admin.support.tickets.index'))->assertForbidden();

        $this->actingAs($admin)->post(route('admin.support.content.store', 'replies'), [
            'title' => 'پاسخ آماده آزمایشی', 'body' => 'متن پاسخ آماده', 'category_id' => $category->id,
        ])->assertSessionHasNoErrors();
        $this->get(route('admin.support.tickets.show', $ticket))->assertOk()->assertSee('پاسخ آماده آزمایشی');
        $this->patch(route('admin.support.tickets.update', $ticket), ['status' => 'in_progress', 'operator_id' => $admin->id])->assertSessionHasNoErrors();
        $this->post(route('admin.support.tickets.reply', $ticket), [
            'body' => 'یادداشت خصوصی آزمایشی', 'internal' => '1',
            'attachment' => UploadedFile::fake()->createWithContent('internal.txt', 'Internal note'),
        ])->assertSessionHasNoErrors();
        $note = $ticket->messages()->where('kind', 'note')->firstOrFail();
        $this->assertNull($ticket->fresh()->first_answered_at);
        $this->post(route('admin.support.tickets.reply', $ticket), ['body' => 'پاسخ آزمایشی'])->assertSessionHasNoErrors();
        $this->assertNotNull($ticket->fresh()->first_answered_at);
        $this->actingAs($owner)->post(route('support.tickets.reply', $ticket), ['body' => 'پیگیری صاحب تیکت'])->assertSessionHasNoErrors();
        $this->assertSame('pending', $ticket->fresh()->status);
        $this->actingAs($admin)->patch(route('admin.support.tickets.update', $ticket), ['status' => 'closed', 'operator_id' => $admin->id])->assertSessionHasNoErrors();
        $this->assertNotNull($ticket->fresh()->resolved_at);
        $this->get(route('admin.support.reports'))->assertOk()->assertViewHas('totals', fn ($totals) => $totals['closed'] === 1 && $totals['first_count'] === 1);

        $this->actingAs($owner)->get(route('support.tickets.show', $ticket))->assertOk()->assertSee('پاسخ آزمایشی')->assertDontSee('یادداشت خصوصی آزمایشی');
        $this->get(route('support.tickets.file', [$ticket, $note->id]))->assertNotFound();
        $this->post(route('support.tickets.reply', $ticket), ['body' => 'تلاش برای پاسخ'])->assertSessionHasErrors('body');

        $this->actingAs($admin)->get(route('admin.support.settings'))->assertOk();
        $this->patch(route('admin.support.settings.update'), ['support_tickets_enabled' => 0])->assertSessionHasNoErrors();
        $this->actingAs($owner)->get(route('support.tickets.create'))->assertForbidden();
        $this->get(route('support.tickets.show', $ticket))->assertOk();
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();

        return $admin;
    }
}
