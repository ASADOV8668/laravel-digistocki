<x-admin-layout :title="$definition['title']">
<x-slot name="header"><h1 class="text-xl font-black">{{ $definition['title'] }}</h1></x-slot>
<div class="space-y-5">
<div class="admin-card p-5 space-y-2 border border-amber-300"><strong>فرم و پیش‌نمایش مدیریتی — بدون اثر عملیاتی</strong><p>ذخیره فقط یک پیش‌نویس داخلی ایجاد می‌کند. پرداخت، تغییر موجودی، تخصیص بسته، محدودیت آگهی، رتبه‌بندی و ارسال اعلان انجام نمی‌شود. فعال‌سازی این بخش در کنترل اولویت‌ها فقط دسترسی به همین فرم را باز می‌کند.</p></div>
<nav class="flex flex-wrap gap-3" aria-label="بخش‌های پیش‌نمایش">
@foreach(config('admin-preview') as $key=>$item)
@if($item['module']===$definition['module'])<a class="underline" href="{{ route('admin.preview.index',$key) }}" @if($key===$section) aria-current="page" @endif>{{ $item['title'] }}</a>@endif
@endforeach
</nav>
@if(session('status'))<p role="status" class="admin-card p-4">{{ session('status') }}</p>@endif
@if($errors->any())<ul role="alert" class="p-4 text-red-700">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
<form method="POST" action="{{ route('admin.preview.save',$section) }}" class="admin-card p-5 space-y-4">
@csrf
@if($record)<input type="hidden" name="id" value="{{ $record->id }}"><input type="hidden" name="version" value="{{ $record->version }}">@endif
<h2 class="font-bold">{{ $record ? 'ویرایش پیش‌نویس' : 'پیش‌نویس جدید' }}</h2>
<label class="block">عنوان پیش‌نویس<input required maxlength="160" name="title" value="{{ old('title',$record->title ?? '') }}" class="public-input w-full mt-1"></label>
<div class="grid gap-4 md:grid-cols-2">
@foreach($definition['fields'] as $name=>$field)
@php($value=old('data.'.$name,$payload[$name] ?? ($field['type']==='color' ? '#2563eb' : '')))
<label class="block">{{ $field['label'] }}
@if($field['type']==='textarea')<textarea name="data[{{ $name }}]" rows="3" class="public-input w-full mt-1">{{ $value }}</textarea>
@elseif(in_array($field['type'],['select','store']))
<select name="data[{{ $name }}]" class="public-input w-full mt-1">
@if($field['type']==='store')<option value="">بدون فروشگاه مرجع</option>@foreach($stores as $store)<option value="{{ $store->id }}" @selected((string)$value===(string)$store->id)>{{ $store->name }}</option>@endforeach
@else @foreach($field['options'] as $option=>$label)<option value="{{ $option }}" @selected($value===$option)>{{ $label }}</option>@endforeach @endif
</select>
@else<input type="{{ $field['type'] }}" name="data[{{ $name }}]" value="{{ $value }}" step="{{ $field['step'] ?? '1' }}" @if($field['type']==='number') min="0" @endif class="public-input w-full mt-1">@endif
</label>
@endforeach
</div>
<label class="block">دلیل ثبت یا ویرایش<textarea required minlength="5" maxlength="1000" name="reason" class="public-input w-full mt-1">{{ old('reason') }}</textarea></label>
<button class="rounded-xl bg-primary px-5 py-2 text-white">ذخیره پیش‌نویس</button>
@if($record)<a href="{{ route('admin.preview.index',$section) }}" class="underline">پیش‌نویس جدید</a>@endif
</form>
<section class="admin-card p-5 space-y-4"><h2 class="font-bold">پیش‌نویس‌های ثبت‌شده</h2>
@forelse($rows as $row)
<details class="rounded-xl border p-4"><summary class="cursor-pointer">{{ $row->title }} — نسخه {{ $row->version }} — {{ \App\Support\PersianDate::format($row->updated_at) }}</summary>
<div class="mt-3 space-y-3"><p>شناسه پیش‌نویس: <span dir="ltr">{{ $row->reference }}</span></p>
<dl class="grid gap-3 md:grid-cols-2">@foreach(json_decode($row->payload,true) as $key=>$value)<div><dt class="font-bold">{{ $definition['fields'][$key]['label'] ?? $key }}</dt><dd class="whitespace-pre-wrap break-words">{{ $definition['fields'][$key]['options'][$value] ?? $value }}</dd></div>@endforeach</dl>
<a class="underline" href="{{ route('admin.preview.index',[$section,'edit'=>$row->id]) }}">ویرایش و مشاهده تاریخچه</a></div></details>
@empty<p>هنوز پیش‌نویسی ثبت نشده است.</p>@endforelse
{{ $rows->links() }}</section>
@if($record)<section class="admin-card p-5 space-y-3"><h2 class="font-bold">تاریخچه نسخه‌های پیش‌نویس</h2>@foreach($revisions as $revision)<details><summary>نسخه {{ $revision->version }} — {{ $revision->reason }}</summary><p>شناسه مدیر: {{ $revision->actor_id ?? 'حساب حذف‌شده' }} — {{ $revision->created_at }}</p><dl>@foreach(json_decode($revision->payload,true) as $key=>$value)<dt>{{ $definition['fields'][$key]['label'] ?? $key }}</dt><dd class="whitespace-pre-wrap">{{ $definition['fields'][$key]['options'][$value] ?? $value }}</dd>@endforeach</dl></details>@endforeach</section>@endif
</div>
</x-admin-layout>
