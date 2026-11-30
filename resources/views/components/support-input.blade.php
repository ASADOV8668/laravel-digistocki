@props(['name', 'label', 'value' => null, 'multiline' => false])
<label class="block space-y-1">
    <span class="block text-sm font-bold">{{ $label }}</span>
    @if ($multiline)
        <textarea name="{{ $name }}" {{ $attributes->class(['w-full rounded-lg border-slate-300 bg-white dark:border-slate-600 dark:bg-slate-800']) }}>{{ old($name, $value) }}</textarea>
    @else
        <input name="{{ $name }}" @if ($attributes->get('type') !== 'file') value="{{ old($name, $value) }}" @endif
            {{ $attributes->class(['w-full rounded-lg border-slate-300 bg-white dark:border-slate-600 dark:bg-slate-800']) }}>
    @endif
</label>
