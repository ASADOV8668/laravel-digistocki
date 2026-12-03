<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use App\Models\User;
use App\Services\BaleAdminReport;
use App\Services\BaleBot;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

Schedule::command('listings:expire')->dailyAt('00:15')->withoutOverlapping();
Schedule::command('contact-otps:prune')->dailyAt('00:30')->withoutOverlapping();
Schedule::command('mobile-otps:prune')->dailyAt('00:35')->withoutOverlapping();
Schedule::command('chats:prune')->dailyAt('00:45')->withoutOverlapping();

Artisan::command('bale:register-webhook', function (BaleBot $bot) {
    $appUrl = config('services.bale.webhook_origin') ?: config('app.url');
    if (! $bot->enabled() || parse_url($appUrl, PHP_URL_SCHEME) !== 'https') {
        $this->error('Set Bale credentials and a public HTTPS app or webhook URL.');
        return 1;
    }
    $path = route('bale.webhook', ['secret' => config('services.bale.webhook_secret')], absolute: false);
    if (! $bot->call('setWebhook', ['url' => rtrim($appUrl, '/').$path])) {
        $this->error('Bale did not accept the webhook registration.');
        return 1;
    }
    $this->info('Bale webhook registered.');
    return 0;
})->purpose('Register the production webhook with Bale');

Artisan::command('bale:daily-report', function (BaleBot $bot, BaleAdminReport $report) {
    if (! $bot->enabled()) return 0;
    DB::table('bale_admin_connections')->whereNull('user_id')->where('code_expires_at', '<=', now())->delete();
    $failed = 0;
    foreach (DB::table('bale_admin_connections')->whereNotNull('user_id')->whereNotNull('verified_at')->cursor() as $connection) {
        $user = User::find($connection->user_id);
        if ($bot->senderForAdmin($user) === $connection->bale_user_id && ! $bot->send($connection->chat_id, $report->text())) $failed++;
    }
    return $failed > 0 ? 1 : 0;
})->purpose('Send a daily report to connected active administrators');

Schedule::command('bale:daily-report')->dailyAt('20:00')->timezone('Asia/Tehran')->withoutOverlapping();

Artisan::command('admin:grant-senior {user : Existing user ID}', function () {
    $user = \App\Models\User::query()->find($this->argument('user'));

    if (! $user || ! $user->is_active || ! $user->mobile) {
        $this->error('Choose an active existing account with a mobile number.');

        return 1;
    }

    if ($user->isSeniorAdmin()) {
        $this->info('This account is already a senior administrator.');

        return 0;
    }

    if (! $this->confirm("Grant senior administrator permissions to account #{$user->id} ({$user->name})?")) {
        return 1;
    }

    $user->forceFill(['role' => 'admin', 'is_senior_admin' => true])->save();
    $this->info('Senior administrator permissions granted.');

    return 0;
})->purpose('Grant senior administrator permissions to an existing account');
