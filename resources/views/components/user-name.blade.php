@props(['user'])
@php($parts = $user->personalNameParts())
<span {{ $attributes->merge(['class' => 'block']) }}>
    <span class="block">نام: {{ $parts['first_name'] ?: '—' }}</span>
    <span class="block">نام خانوادگی: {{ $parts['last_name'] ?: '—' }}</span>
</span>
