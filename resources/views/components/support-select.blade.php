@props(['name', 'label', 'options', 'value' => null, 'empty' => null])
<label class="block space-y-1">
    <span class="block text-sm font-bold">{{ $label }}</span>
    <select name="{{ $name }}" {{ $attributes->class(['w-full rounded-lg border-slate-300 bg-white dark:border-slate-600 dark:bg-slate-800']) }}>
        @if ($empty !== null)
            <option value="">{{ $empty }}</option>
        @endif
        @foreach ($options as $key => $text)
            <option value="{{ $key }}" @selected((string) $value === (string) $key)>{{ $text }}</option>
        @endforeach
    </select>
</label>
