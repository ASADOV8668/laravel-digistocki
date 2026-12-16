@props(['unreadChats' => 0])

@if (config('features.glass_bottom_nav'))
    <x-bottom-nav-glass :unread-chats="$unreadChats" />
@else
    <x-bottom-nav-legacy :unread-chats="$unreadChats" />
@endif
