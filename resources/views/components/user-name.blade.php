@props(['user'])
<span {{ $attributes->merge(['class' => 'block']) }}>{{ $user->personalDisplayName() ?: '—' }}</span>
