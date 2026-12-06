<?php

namespace App\Services;

use App\Models\User;
use App\Support\MobileNumber;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class BaleBot
{
    public function enabled(): bool
    {
        return filled(config('services.bale.token'))
            && preg_match('/\A[a-f0-9]{64}\z/', (string) config('services.bale.webhook_secret')) === 1;
    }

    public function allowsSender(string $sender): bool
    {
        return $sender !== '' && in_array($sender, $this->adminAccounts(), true);
    }

    public function allowsAdmin(?User $user): bool
    {
        return $this->senderForAdmin($user) !== null;
    }

    public function senderForAdmin(?User $user): ?string
    {
        if (! $user?->isAdmin() || ! $user->is_active) {
            return null;
        }

        $mobile = MobileNumber::normalize($user->mobile);

        return $mobile !== null ? ($this->adminAccounts()[$mobile] ?? null) : null;
    }

    /** @return array<string, string> */
    private function adminAccounts(): array
    {
        $primary = config('services.bale.admin_mobile').':'.config('services.bale.admin_user_id');
        $entries = explode(',', $primary.','.config('services.bale.additional_admins', ''));
        $accounts = [];

        foreach ($entries as $entry) {
            [$mobile, $sender] = array_pad(explode(':', $entry, 2), 2, '');
            $mobile = MobileNumber::normalize($mobile);
            $sender = trim($sender);
            if ($mobile !== null && preg_match('/\A09[0-9]{9}\z/', $mobile)
                && preg_match('/\A[0-9]{1,20}\z/', $sender)
                && ! isset($accounts[$mobile]) && ! in_array($sender, $accounts, true)) {
                $accounts[$mobile] = $sender;
            }
        }

        return $accounts;
    }

    public function send(string $chatId, string $text, array $buttons = [], ?string $messageId = null): bool
    {
        $payload = ['chat_id' => $chatId, 'text' => $text];
        if ($buttons !== []) {
            $payload['reply_markup'] = ['inline_keyboard' => $buttons];
        }

        if ($messageId !== null && $this->call('editMessageText', $payload + ['message_id' => $messageId])) {
            return true;
        }

        return $this->call('sendMessage', $payload);
    }

    public function call(string $method, array $payload): bool
    {
        $token = config('services.bale.token');

        try {
            $response = Http::connectTimeout(3)->timeout(8)
                ->withOptions(['allow_redirects' => false])
                ->post("https://tapi.bale.ai/bot{$token}/{$method}", $payload);

            return $response->successful() && $response->json('ok') === true;
        } catch (ConnectionException) {
            return false;
        }
    }
}
