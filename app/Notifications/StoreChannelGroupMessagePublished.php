<?php

namespace App\Notifications;

use App\Models\StoreChannelGroupMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class StoreChannelGroupMessagePublished extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public StoreChannelGroupMessage $message) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $group = $this->message->group;
        $channel = $group->channel;

        return [
            'type' => 'store_channel_group_message',
            'channel_id' => $channel->id,
            'group_id' => $group->id,
            'message_id' => $this->message->id,
            'title' => 'پیام تازه در گروه '.$group->name,
            'body' => mb_substr((string) $this->message->body, 0, 180),
            'url' => route('channels.groups.show', $channel->slug),
        ];
    }
}
