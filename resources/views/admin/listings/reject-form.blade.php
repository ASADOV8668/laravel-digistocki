@php
    $rejectErrors = $errors->getBag('reject_'.$listing->id);
    $oldReasons = $rejectErrors->any() && is_array(old('reason_ids')) ? old('reason_ids') : [];
    $dialogId = 'reject-listing-'.$listing->id;
@endphp
<dialog id="{{ $dialogId }}" x-data x-ref="dialog" aria-labelledby="{{ $dialogId }}-title"
    @if ($rejectErrors->any()) x-init="$nextTick(() => $el.showModal())" @endif
    @close="$refs.form.querySelectorAll('input[type=checkbox]').forEach(input => input.checked = false); $refs.form.elements.rejection_reason.value = ''"
    class="m-auto max-h-[90dvh] w-11/12 max-w-lg overflow-y-auto rounded-xl border border-slate-200 bg-white p-0 text-slate-900 shadow-xl backdrop:bg-slate-950/50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
    <form method="POST" action="{{ route('admin.listings.reject', $listing) }}" x-ref="form" class="space-y-4 p-4 sm:p-6">
        @csrf
        @method('PATCH')
        <input type="hidden" name="expected_status" value="{{ $listing->status->value }}">
        <div>
            <h2 id="{{ $dialogId }}-title" tabindex="-1" autofocus class="text-lg font-black">رد آگهی</h2>
            <p class="mt-1 break-words text-sm text-slate-600 dark:text-slate-300">{{ $listing->title }}</p>
        </div>
        @if ($rejectionReasons->isNotEmpty())
            <fieldset class="min-w-0">
                <legend class="mb-2 text-xs font-bold">دلایل آماده رد آگهی</legend>
                <div class="max-h-48 space-y-1 overflow-y-auto overscroll-contain pe-2">
                    @foreach ($rejectionReasons as $option)
                        <label class="flex min-h-8 cursor-pointer items-start gap-2 py-1 text-xs leading-5">
                            <input type="checkbox" name="reason_ids[]" value="{{ $option->id }}"
                                class="mt-0.5 shrink-0 rounded border-slate-300 text-error" @checked(in_array($option->id, $oldReasons))>
                            <span>{{ $option->title }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
        @endif
        <label class="block space-y-1 text-xs font-bold">
            <span>توضیحات مدیر</span>
            <textarea name="rejection_reason" minlength="5" maxlength="1000" rows="3" class="w-full rounded-lg border-slate-200 text-xs"
                placeholder="توضیح اختصاصی دربارهٔ این آگهی">{{ $rejectErrors->any() && is_string(old('rejection_reason')) ? old('rejection_reason') : '' }}</textarea>
        </label>
        @if ($rejectErrors->any())
            <ul role="alert" class="space-y-1 text-xs text-error">
                @foreach ($rejectErrors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        @endif
        <div class="flex flex-wrap gap-2">
            <button type="submit" class="rounded-lg bg-error px-4 py-2 text-sm font-bold text-white">ثبت و رد آگهی</button>
            <button type="button" @click="$el.closest('dialog').close()" class="rounded-lg border px-4 py-2 text-sm font-bold">انصراف</button>
        </div>
    </form>
</dialog>
