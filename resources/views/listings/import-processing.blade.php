@php($title = $adminImport ? 'تست ایمپورت آگهی' : 'ایمپورت آگهی')
<x-dynamic-component :component="$adminImport ? 'admin-layout' : 'app-layout'" :title="$title">
<main class="px-4 py-8" dir="rtl">
    <section class="mx-auto max-w-2xl rounded-3xl border border-white/60 bg-white/75 p-8 text-center shadow-xl backdrop-blur-xl">
        <div class="mx-auto mb-4 h-10 w-10 animate-spin rounded-full border-4 border-slate-200 border-t-blue-600" aria-hidden="true"></div>
        <h1 class="text-xl font-bold text-slate-900">در حال آماده‌سازی پیش‌نمایش</h1>
        <p id="import-processing-message" class="mt-2 text-slate-600">فهرست بلند در صف پردازش است. این صفحه را باز نگه دارید.</p>
    </section>
</main>
<script>
(() => {
    const url = @json($statusUrl);
    const message = document.getElementById('import-processing-message');
    let attempts = 0;
    const check = async () => {
        try {
            const response = await fetch(url, {headers: {'Accept': 'application/json'}, credentials: 'same-origin'});
            const data = await response.json();
            if (data.status === 'ready' && data.redirect_url) { window.location.assign(data.redirect_url); return; }
            if (data.status === 'failed') { message.textContent = data.message || 'پردازش ناموفق بود. لطفاً دوباره تلاش کنید.'; return; }
            attempts++;
            if (attempts > 180) { message.textContent = 'پردازش هنوز در صف است. کمی بعد این صفحه را تازه‌سازی کنید.'; return; }
        } catch (_) { message.textContent = 'ارتباط موقتاً قطع شد. دوباره تلاش می‌کنیم.'; }
        window.setTimeout(check, 2000);
    };
    window.setTimeout(check, 1000);
})();
</script>
</x-dynamic-component>
