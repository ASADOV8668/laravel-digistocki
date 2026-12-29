<?php

namespace App\Notifications;

use App\Models\StoreChannelPost;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class StoreChannelPostPublished extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public StoreChannelPost $post) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'type' => 'store_channel_post',
            'channel_id' => $this->post->store_channel_id,
            'post_id' => $this->post->id,
            'title' => 'پست تازه در کانال '.$this->post->channel->name,
            'body' => mb_substr((string) $this->post->body, 0, 180),
            'url' => route('channels.show', $this->post->channel->slug),
        ];
    }
}
