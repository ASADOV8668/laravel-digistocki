<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Jobs\BuildListingImportPreview;
use App\Models\Attribute;
use App\Models\Listing;
use App\Models\ListingImportFeedback;
use App\Models\ListingImportParser;
use App\Models\ListingImportRun;
use App\Models\PhoneModel;
use App\Models\TelegramPriceMessage;
use App\Models\User;
use App\Notifications\PendingListingNotification;
use App\Services\DefaultListingImage;
use App\Services\ImageService;
use App\Services\ListingImport\ImportedListingService;
use App\Services\ListingImport\ImportEvidenceAnalyzer;
use App\Services\ListingImport\InventoryMatch;
use App\Services\ListingImport\ListingImportParserRegistry;
use App\Services\ListingImport\ListingImportRollbackService;
use App\Services\ListingMediaService;
use App\Services\ListingRules;
use App\Services\SystemOptions;
use App\Support\PersianDate;
use App\Support\PersianDigits;
use App\Support\StorageCapacity;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ListingImportController extends Controller
{
    public function create(Request $request, ListingRules $rules): View|RedirectResponse
    {
        $seller = $this->seller($request);
        $parser = $seller?->storefront?->listingImportParser;
        $colorOptions = Attribute::query()->where('slug', 'color')->value('options') ?? [];
        $adminImport = $request->routeIs('admin.listing-imports.test.*');
        $restriction = $adminImport && $seller ? $this->restriction($seller, $rules) : null;
        $token = $request->query('preview');
        if (is_string($token) && preg_match('/\A[a-f0-9]{32}\z/', $token)) {
            $preview = $request->session()->get('listing_import.preview.'.$token);
            abort_unless($parser && $this->matchesPreview($request, $preview, $seller, $parser), 419);
            $rows = $preview['rows'];
            $telegramMessage = is_numeric($preview['telegram_message_id'] ?? null)
                ? TelegramPriceMessage::query()->find((int) $preview['telegram_message_id'])
                : null;
            $telegramMedia = $this->telegramMediaForReview($telegramMessage);
            foreach ($rows as $index => &$row) {
                $submitted = $request->old('rows.'.$index, []);
                if (! is_array($submitted)) {
                    continue;
                }
                $row['action'] = $submitted['action'] ?? ($row['supported'] && ! isset($row['inventory_match']) ? 'new' : 'skip');
                $row['suggested_model_id'] = is_scalar($submitted['suggested_model_id'] ?? null) ? (string) $submitted['suggested_model_id'] : '';
                $row['price_unit_choice'] = is_scalar($submitted['price_unit_choice'] ?? null) ? (string) $submitted['price_unit_choice'] : '';
                $row['price_unit_confirmed'] = filter_var($submitted['price_unit_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $row['price'] = is_scalar($submitted['price'] ?? null) ? $submitted['price'] : $row['price'];
                if (array_key_exists('price_on_request', $submitted)) {
                    $row['price_on_request'] = filter_var($submitted['price_on_request'], FILTER_VALIDATE_BOOLEAN);
                }
                if (is_array($submitted['attributes'] ?? null)) {
                    $row['attributes'] = array_replace($row['attributes'], $submitted['attributes']);
                }
            }
            unset($row);

            return view('listings.import-preview', [
                'parser' => $parser,
                'seller' => $seller,
                'rows' => $rows,
                'token' => $token,
                'listingDate' => $preview['date'],
                'colorOptions' => $colorOptions,
                'telegramMedia' => $telegramMedia,
            ]);
        }

        $sellers = $adminImport ? User::query()->with('storefront')
            ->where('role', 'user')->whereHas('storefront', fn ($query) => $query->where('approval_status', 'approved'))
            ->orderBy('name')->get() : collect();
        $telegramMessage = null;
        if ($adminImport && $request->filled('telegram_message')) {
            $telegramMessage = TelegramPriceMessage::query()->findOrFail((int) $request->query('telegram_message'));
            if (! in_array($telegramMessage->status, ['new', 'previewing'], true)) {
                return $this->inactiveTelegramMessage($telegramMessage);
            }
        }

        return view('listings.import', compact('parser', 'colorOptions', 'seller', 'restriction', 'sellers', 'telegramMessage'));
    }

    public function preview(Request $request, ListingImportParserRegistry $registry, ListingRules $rules): RedirectResponse|View|Response
    {
        $seller = $this->seller($request);
        $parser = $seller?->storefront?->listingImportParser;
        abort_unless($seller, 404);
        if ($request->routeIs('admin.listing-imports.test.*') && ($restriction = $this->restriction($seller, $rules))) {
            return $this->importPage($request, $seller)->withErrors(['seller' => $restriction])->withInput();
        }
        abort_unless($parser?->is_active, 403);
        $validated = $request->validate([
            'text' => ['required', 'string', 'min:10', 'max:200000'],
            'listing_date' => ['nullable', 'string'],
            'telegram_message_id' => ['nullable', 'integer', 'exists:telegram_price_messages,id'],
        ]);
        $telegramMessage = null;
        if ($request->routeIs('admin.listing-imports.test.*') && filled($validated['telegram_message_id'] ?? null)) {
            $telegramMessage = TelegramPriceMessage::query()->findOrFail((int) $validated['telegram_message_id']);
            if (! in_array($telegramMessage->status, ['new', 'previewing'], true)) {
                return $this->inactiveTelegramMessage($telegramMessage);
            }
            $telegramMessage->update(['status' => 'previewing']);
        }
        $inputDate = $validated['listing_date'] ?? null;
        $listingDate = $inputDate === null ? today('Asia/Tehran')->toDateString() : $this->parseImportDate($inputDate);
        if ($listingDate === null) {
            return $this->importPage($request, $seller)
                ->withErrors(['listing_date' => 'تاریخ آگهی معتبر نیست. یک تاریخ شمسی با قالب سال/ماه/روز وارد کنید.'])
                ->withInput();
        }
        $asyncThreshold = max(1, (int) config('listing_import.async_threshold_bytes', 12000));
        if (strlen($validated['text']) >= $asyncThreshold && config('queue.default') !== 'sync') {
            $token = bin2hex(random_bytes(16));
            $run = ListingImportRun::query()->create([
                'token' => $token,
                'actor_id' => $request->user()->id,
                'seller_id' => $seller->id,
                'listing_import_parser_id' => $parser->id,
                'telegram_price_message_id' => $telegramMessage?->id,
                'source' => $telegramMessage ? 'telegram' : ($request->routeIs('admin.listing-imports.test.*') ? 'admin_test' : 'manual'),
                'status' => 'queued',
                'original_text' => $validated['text'],
                'parsed_rows' => [],
                'result_rows' => ['date' => $listingDate],
            ]);
            BuildListingImportPreview::dispatch($run->id);

            return response()->view('listings.import-processing', [
                'statusUrl' => route('listings.import.processing-status', $run),
                'adminImport' => $request->routeIs('admin.listing-imports.test.*'),
            ], 202);
        }
        $defaultPriceUnit = $seller->storefront?->listing_import_price_unit;
        $result = $registry->make($parser, $defaultPriceUnit)->parse($validated['text'], $listingDate);
        $rows = $result['items'];
        if ($rows === []) {
            return back()->withErrors(['text' => 'از متن واردشده هیچ ردیف قابل تشخیصی پیدا نشد.'])->withInput();
        }
        $maximumRows = max(1, (int) config('listing_import.max_detected_rows', 250));
        if (count($rows) > $maximumRows) {
            return back()->withErrors(['text' => 'تعداد ردیف‌های قابل تشخیص از سقف مجاز '.$maximumRows.' ردیف بیشتر است. متن را به چند بخش کوتاه‌تر تقسیم کنید.'])->withInput();
        }
        foreach ($rows as &$row) {
            $hasUnitInText = preg_match('/(?<!\pL)(?:میلیارد|میلیون|هزار|تومان|تومن|ریال|million|rial|m)(?!\pL)/iu', (string) ($row['raw'] ?? '')) === 1;
            $row['price_unit'] = $hasUnitInText ? 'text' : ($defaultPriceUnit ?: '');
            $row['price_unit_label'] = $hasUnitInText ? 'واحد از متن پیام' : match ($defaultPriceUnit) {
                'toman' => 'تومان · پیش‌فرض فروشگاه',
                'thousand_toman' => 'هزار تومان · پیش‌فرض فروشگاه',
                'million_toman' => 'میلیون تومان · پیش‌فرض فروشگاه',
                'rial' => 'ریال · پیش‌فرض فروشگاه',
                default => 'نیازمند تعیین واحد',
            };
            $row['price_raw_amount'] = $this->rawPriceAmount((string) ($row['raw'] ?? ''));
            $row['price_unit_confirmation_required'] = ($row['price'] ?? null) !== null && ! $hasUnitInText && ! $defaultPriceUnit;
        }
        unset($row);
        $token = bin2hex(random_bytes(16));
        $colorOptions = Attribute::query()->where('slug', 'color')->value('options') ?? [];
        $rows = $this->withAttributeDefinitions($rows, $seller, app(DefaultListingImage::class));
        $rows = app(ImportEvidenceAnalyzer::class)->analyze($rows);
        $rows = app(InventoryMatch::class)->preview($seller, $rows);
        $telegramMedia = $this->telegramMediaForReview($telegramMessage);
        $importRun = ListingImportRun::query()->create([
            'token' => $token,
            'actor_id' => $request->user()->id,
            'seller_id' => $seller->id,
            'listing_import_parser_id' => $parser->id,
            'telegram_price_message_id' => $telegramMessage?->id,
            'source' => $telegramMessage ? 'telegram' : ($request->routeIs('admin.listing-imports.test.*') ? 'admin_test' : 'manual'),
            'status' => 'previewed',
            'original_text' => $validated['text'],
            'parsed_rows' => $result['items'],
            'detected_count' => count($rows),
        ]);
        $request->session()->put('listing_import.preview.'.$token, [
            'actor_id' => $request->user()->id,
            'seller_id' => $seller->id,
            'admin' => $request->routeIs('admin.listing-imports.test.*'),
            'parser_id' => $parser->id,
            'rows' => $rows,
            'date' => $listingDate,
            'telegram_message_id' => $telegramMessage?->id,
            'import_run_id' => $importRun->id,
        ]);

        return view('listings.import-preview', [
            'parser' => $parser,
            'seller' => $seller,
            'rows' => $rows,
            'token' => $token,
            'listingDate' => $listingDate,
            'colorOptions' => $colorOptions,
            'telegramMedia' => $telegramMedia,
        ]);
    }

    public function processingStatus(Request $request, ListingImportRun $run): JsonResponse
    {
        abort_unless($run->actor_id === $request->user()->id && $run->status !== 'cancelled', 404);
        if ($run->status === 'failed') {
            return response()->json(['status' => 'failed', 'message' => 'پردازش فهرست کامل نشد. متن را کوتاه‌تر کنید و دوباره تلاش کنید.']);
        }
        if ($run->status !== 'ready') {
            return response()->json(['status' => $run->status]);
        }

        $seller = User::query()->with('storefront.listingImportParser')->findOrFail($run->seller_id);
        $parserModel = $seller->storefront?->listingImportParser;
        abort_unless($parserModel && $parserModel->id === $run->listing_import_parser_id, 409);
        $isAdmin = $run->source === 'admin_test';
        $parser = app(ListingImportParserRegistry::class)->make($parserModel, $seller->storefront?->listing_import_price_unit);
        $rows = $run->parsed_rows ?? [];
        foreach ($rows as &$row) {
            $raw = (string) ($row['raw'] ?? '');
            $hasUnit = preg_match('/(?<!\pL)(?:میلیارد|میلیون|هزار|تومان|تومن|ریال|million|rial|m)(?!\pL)/iu', $raw) === 1;
            $unit = $seller->storefront?->listing_import_price_unit;
            $row['price_unit'] = $hasUnit ? 'text' : ($unit ?: '');
            $row['price_unit_label'] = $hasUnit ? 'واحد از متن پیام' : match ($unit) {
                'toman' => 'تومان · پیش‌فرض فروشگاه', 'thousand_toman' => 'هزار تومان · پیش‌فرض فروشگاه',
                'million_toman' => 'میلیون تومان · پیش‌فرض فروشگاه', 'rial' => 'ریال · پیش‌فرض فروشگاه',
                default => 'نیازمند تعیین واحد',
            };
            $row['price_raw_amount'] = $this->rawPriceAmount($raw);
            $row['price_unit_confirmation_required'] = ($row['price'] ?? null) !== null && ! $hasUnit && ! $unit;
        }
        unset($row);
        $rows = $this->withAttributeDefinitions($rows, $seller, app(DefaultListingImage::class));
        $rows = app(ImportEvidenceAnalyzer::class)->analyze($rows);
        $rows = app(InventoryMatch::class)->preview($seller, $rows);
        $telegramMessage = $run->telegram_price_message_id ? TelegramPriceMessage::query()->find($run->telegram_price_message_id) : null;
        $token = $run->token;
        $request->session()->put('listing_import.preview.'.$token, [
            'actor_id' => $request->user()->id, 'seller_id' => $seller->id, 'admin' => $isAdmin,
            'parser_id' => $parserModel->id, 'rows' => $rows, 'date' => $run->result_rows['date'] ?? today('Asia/Tehran')->toDateString(),
            'telegram_message_id' => $telegramMessage?->id, 'import_run_id' => $run->id,
        ]);
        $run->update(['status' => 'previewed', 'result_rows' => ['date' => $run->result_rows['date'] ?? today('Asia/Tehran')->toDateString()]]);
        $url = $isAdmin
            ? route('admin.listing-imports.test.create', ['seller' => $seller->id, 'preview' => $token])
            : route('listings.import.create', ['preview' => $token]);

        return response()->json(['status' => 'ready', 'redirect_url' => $url]);
    }

    public function store(Request $request, ImportedListingService $service, ListingRules $rules, ImageService $imageService, ListingMediaService $mediaService, InventoryMatch $inventory): RedirectResponse
    {
        $seller = $this->seller($request);
        $parser = $seller?->storefront?->listingImportParser;
        $adminImport = $request->routeIs('admin.listing-imports.test.*');
        $token = $request->input('token');
        abort_unless(is_string($token) && preg_match('/\A[a-f0-9]{32}\z/', $token), 419);
        $preview = $request->session()->get('listing_import.preview.'.$token);
        abort_unless($parser && $this->matchesPreview($request, $preview, $seller, $parser), 419);
        if ($adminImport && ($restriction = $this->restriction($seller, $rules))) {
            return $this->importPage($request, $seller)->withErrors(['seller' => $restriction]);
        }
        $date = $this->parseImportDate($request->string('listing_date')->toString());
        if ($date === null) {
            return $this->importPage($request, $seller, ['preview' => $token])
                ->withErrors(['listing_date' => 'تاریخ آگهی معتبر نیست. یک تاریخ شمسی با قالب سال/ماه/روز وارد کنید.'])
                ->withInput();
        }
        $rows = $request->input('rows', []);
        $originalRows = $preview['rows'] ?? [];
        if (! is_array($rows) || $rows === []) {
            return $this->importPage($request, $seller, ['preview' => $token])
                ->withErrors(['rows' => 'حداقل یک ردیف برای ثبت انتخاب کنید.']);
        }

        $created = 0;
        $updated = 0;
        $processedIds = [];
        $createdListings = [];
        $createdTelegramMedia = [];
        $createdListingSnapshots = [];
        $changedListingSnapshots = [];
        $auditResults = [];
        $telegramMessage = null;
        $importRun = is_numeric($preview['import_run_id'] ?? null)
            ? ListingImportRun::query()->whereKey((int) $preview['import_run_id'])
                ->where('token', $token)->where('actor_id', $request->user()->id)->first()
            : null;
        DB::beginTransaction();
        try {
            // Serialize imports for this seller while checking the current inventory.
            User::query()->whereKey($seller->id)->lockForUpdate()->firstOrFail();
            if ($importRun) {
                $importRun = ListingImportRun::query()->whereKey($importRun->id)->lockForUpdate()->firstOrFail();
                abort_unless($importRun->status === 'previewed', 409);
            }
            $telegramMessageId = $adminImport ? ($preview['telegram_message_id'] ?? null) : null;
            if (is_numeric($telegramMessageId)) {
                $telegramMessage = TelegramPriceMessage::query()->lockForUpdate()->findOrFail((int) $telegramMessageId);
                abort_unless($telegramMessage->status === 'previewing', 409);
            }
            foreach ($rows as $index => $submitted) {
                if (! is_array($submitted)) {
                    continue;
                }
                $source = $originalRows[$index] ?? null;
                if (! is_array($source)) {
                    continue;
                }
                $selectedModelId = filter_var($submitted['suggested_model_id'] ?? null, FILTER_VALIDATE_INT);
                if ($selectedModelId && $selectedModelId > 0) {
                    $candidate = collect($source['model_candidates'] ?? [])->first(fn (array $item): bool => (int) ($item['phone_model_id'] ?? 0) === $selectedModelId);
                    if (! $candidate) {
                        throw ValidationException::withMessages(['rows.'.$index.'.suggested_model_id' => 'مدل انتخاب‌شده جزو پیشنهادهای همین ردیف نیست. پیش‌نمایش را دوباره بسازید.']);
                    }
                    $selectedModel = PhoneModel::query()->with('brand')->whereKey($selectedModelId)->where('is_active', true)->first();
                    if (! $selectedModel || $selectedModel->brand_id !== (int) ($candidate['brand_id'] ?? 0)) {
                        throw ValidationException::withMessages(['rows.'.$index.'.suggested_model_id' => 'مدل انتخاب‌شده دیگر فعال یا معتبر نیست.']);
                    }
                    $source['phone_model_id'] = $selectedModel->id;
                    $source['brand_id'] = $selectedModel->brand_id;
                    $source['brand_name'] = $selectedModel->brand?->name_en ?: $selectedModel->brand?->name;
                    $source['model_name'] = $selectedModel->name_en ?: $selectedModel->name_fa ?: $selectedModel->name;
                    $source['model_match_method'] = 'manual_candidate_selection';
                    $source['manual_model_candidate_id'] = $selectedModel->id;
                    $source['supported'] = in_array(mb_strtolower((string) $source['brand_name']), ['apple', 'samsung', 'xiaomi'], true);
                    $source['unsupported'] = ! $source['supported'];
                    $source['attributes'] = [];
                    $source = $this->withAttributeDefinitions([$source], $seller, app(DefaultListingImage::class))[0];
                    $source = app(InventoryMatch::class)->preview($seller, [$source])[0];
                }
                if (! filter_var($submitted['enabled'] ?? true, FILTER_VALIDATE_BOOLEAN)) {
                    continue;
                }
                if (($submitted['action'] ?? 'new') === 'skip') {
                    $auditResults[] = ['row' => (int) $index, 'action' => 'skip'];

                    continue;
                }
                if (! is_array($source) || ! ($source['supported'] ?? false)) {
                    continue;
                }
                if (! empty($source['manual_model_candidate_id'])) {
                    $phrase = $this->sourceModelPhrase((string) ($source['raw'] ?? ''));
                    if ($phrase !== '') {
                        ListingImportFeedback::query()->firstOrCreate([
                            'seller_id' => $seller->id,
                            'phone_model_id' => (int) $source['manual_model_candidate_id'],
                            'source_phrase' => $phrase,
                        ], [
                            'actor_id' => $request->user()->id,
                            'listing_import_run_id' => $importRun?->id,
                            'field_key' => 'model',
                            'status' => 'pending',
                        ]);
                    }
                }
                if (! empty($source['price_unit_confirmation_required'])) {
                    $confirmedUnit = (string) ($submitted['price_unit_choice'] ?? '');
                    if (! in_array($confirmedUnit, ['toman', 'thousand_toman', 'million_toman', 'rial'], true)
                        || ! filter_var($submitted['price_unit_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                        throw ValidationException::withMessages(['rows.'.$index.'.price_unit_choice' => 'واحد و مبلغ این ردیف را انتخاب و تأیید کنید یا ردیف را رد کنید.']);
                    }
                }
                $row = $source;
                $row['price_on_request'] = filter_var($submitted['price_on_request'] ?? $source['price_on_request'] ?? false, FILTER_VALIDATE_BOOLEAN);
                if ($row['price_on_request'] && ! app(SystemOptions::class)->allowContactPrice()) {
                    throw ValidationException::withMessages(['rows.'.$index.'.price' => 'امکان انتخاب «تماس بگیرید» در تنظیمات سیستم فعال نیست.']);
                }
                $row['price'] = $row['price_on_request'] ? null : (! empty($source['price_unit_confirmation_required'])
                    ? $this->confirmedTomanPrice($submitted['price'] ?? null)
                    : $this->normalizePrice($submitted['price'] ?? $source['price'] ?? null, (int) ($source['price'] ?? 0)));
                if (! $row['price_on_request'] && ! empty($source['price_unit_confirmation_required']) && $row['price'] === null) {
                    throw ValidationException::withMessages(['rows.'.$index.'.price' => 'مبلغ نهایی برحسب تومان معتبر نیست.']);
                }
                $row['description'] = trim((string) ($submitted['description'] ?? $source['description'] ?? ''));
                $row['part_number'] = trim((string) ($submitted['part_number'] ?? $source['part_number'] ?? '')) ?: null;
                if ($row['part_number'] !== null && ! preg_match('/^[a-zA-Z0-9][a-zA-Z0-9\/-]{0,79}$/D', $row['part_number'])) {
                    throw ValidationException::withMessages(['rows.'.$index.'.part_number' => 'پارت نامبر این ردیف معتبر نیست.']);
                }
                $row['attributes'] = (array) ($source['attributes'] ?? []);
                $submittedAttributes = (array) ($submitted['attributes'] ?? []);
                $storage = collect($source['attribute_definitions'] ?? [])->firstWhere('slug', 'storage');
                if ($storage) {
                    $id = $storage['id'];
                    $value = array_key_exists($id, $submittedAttributes) ? $submittedAttributes[$id] : ($row['attributes'][$id] ?? null);
                    unset($submittedAttributes[$id], $row['attributes'][$id]);
                    if ($value !== null && $value !== '') {
                        $capacity = StorageCapacity::forAttribute($value, $storage);
                        if ($capacity === null) {
                            throw ValidationException::withMessages([
                                'rows.'.$index.'.attributes.'.$id => 'حافظه ردیف '.($index + 1).' معتبر نیست. گزینه حافظه مدل یا مقداری مانند 512GB یا 1TB را وارد کنید.',
                            ]);
                        }
                        $row['attributes'][$id] = $capacity;
                    }
                }
                foreach ($submittedAttributes as $attributeId => $attributeValue) {
                    if ($attributeValue === '' || $attributeValue === [] || $attributeValue === null) {
                        continue;
                    }
                    $row['attributes'][(int) $attributeId] = $attributeValue;
                }
                $action = $submitted['action'] ?? 'new';
                if ($action === 'update') {
                    $before = $source['inventory_match'] ?? [];
                    $beforeListing = Listing::query()->findOrFail((int) ($before['id'] ?? 0));
                    $existing = $inventory->updatePrice($seller, $source, $row, 'rows.'.$index.'.action');
                    $processedIds[] = $existing->id;
                    $changedListingSnapshots[] = [
                        'listing_id' => $existing->id,
                        'before' => ['price' => $before['price'] ?? null, 'price_on_request' => $before['price_on_request'] ?? false],
                        'after' => ['price' => $existing->price, 'price_on_request' => $existing->price_on_request, 'updated_at' => $existing->fresh()->updated_at?->toISOString()],
                        'before_updated_at' => $beforeListing->updated_at?->toISOString(),
                    ];
                    $auditResults[] = ['row' => (int) $index, 'action' => 'update', 'listing_id' => $existing->id, 'price' => $existing->price, 'price_on_request' => $existing->price_on_request];
                    $updated++;

                    continue;
                }
                if ($action !== 'new') {
                    throw ValidationException::withMessages(['rows.'.$index.'.action' => 'عملیات انتخاب‌شده معتبر نیست.']);
                }
                if (! isset($source['inventory_match']) && isset($inventory->find($seller, $row)['inventory_match'])) {
                    throw ValidationException::withMessages(['rows.'.$index.'.action' => 'آگهی مشابهی پیدا شد. پیش‌نمایش را دوباره بسازید و عملیات را انتخاب کنید.']);
                }
                if (! $row['price_on_request'] && $row['price'] === null) {
                    throw ValidationException::withMessages(['rows.'.$index.'.price' => 'قیمت این ردیف نامعتبر است.']);
                }
                $upload = $request->file('uploads.'.$index);
                $mediaId = filled($request->input('media_ids.'.$index)) ? (int) $request->input('media_ids.'.$index) : null;
                $selectedIndices = $request->input('telegram_media.'.$index, []);
                if (! is_array($selectedIndices)) {
                    throw ValidationException::withMessages(['telegram_media.'.$index => 'رسانه‌های انتخاب‌شده معتبر نیستند.']);
                }
                $availableTelegramMedia = collect($telegramMessage?->reviewMediaItems() ?? [])->keyBy('index');
                $selectedItems = collect($selectedIndices)->unique()->map(function ($selectedIndex) use ($availableTelegramMedia, $index): array {
                    if (! is_scalar($selectedIndex) || ! ctype_digit((string) $selectedIndex) || ! $availableTelegramMedia->has((int) $selectedIndex)) {
                        throw ValidationException::withMessages(['telegram_media.'.$index => 'یکی از رسانه‌های انتخاب‌شده متعلق به این پیام نیست.']);
                    }

                    return $availableTelegramMedia->get((int) $selectedIndex);
                })->values();
                $selectedImages = $selectedItems->where('kind', 'image')->values();
                $selectedVideos = $selectedItems->where('kind', 'video')->values();
                $selectedImageCount = $selectedImages->count();
                if ($selectedVideos->count() > 5) {
                    throw ValidationException::withMessages(['telegram_media.'.$index => 'برای هر آگهی حداکثر پنج ویدیو انتخاب کنید.']);
                }
                if ($selectedImageCount + (($upload || $mediaId) ? 1 : 0) > app(SystemOptions::class)->maxImageUploadCount()) {
                    throw ValidationException::withMessages(['telegram_media.'.$index => 'تعداد تصاویر انتخاب‌شده از سقف تصاویر هر آگهی بیشتر است.']);
                }
                if (! $upload && ! $mediaId && $selectedImages->isNotEmpty()) {
                    $firstImage = $selectedImages->shift();
                    $upload = $this->telegramMediaUpload($firstImage);
                }
                $defaultImageSource = is_string($source['default_image_source'] ?? null) ? $source['default_image_source'] : null;
                $colorAttribute = collect($source['attribute_definitions'] ?? [])->firstWhere('slug', 'color');
                if ($colorAttribute && isset($row['attributes'][$colorAttribute['id']]) && is_string($row['attributes'][$colorAttribute['id']])) {
                    $modelId = (int) ($source['phone_model_id'] ?? 0);
                    $modelSlug = PhoneModel::query()->whereKey($modelId)->value('slug');
                    $defaultImageSource = app(DefaultListingImage::class)->sourcePath($modelId, $row['attributes'][$colorAttribute['id']], $modelSlug);
                }
                // Admin imports may be saved for review without a catalog image.
                // A manually selected color does not guarantee a matching image exists.
                $manualColor = $colorAttribute && isset($submittedAttributes[$colorAttribute['id']])
                    && is_string($submittedAttributes[$colorAttribute['id']])
                    && trim($submittedAttributes[$colorAttribute['id']]) !== '';
                $copyId = isset($source['inventory_match']) ? (int) $source['inventory_match']['id'] : null;
                if (! $upload && ! $mediaId && ! $defaultImageSource && ! $copyId && ! ($adminImport && ($manualColor || $selectedVideos->isNotEmpty()))) {
                    throw ValidationException::withMessages(['uploads.'.$index => 'برای این ردیف یک تصویر از رسانه‌ها انتخاب یا تصویر جدیدی آپلود کنید.']);
                }
                if (! $adminImport && ! $rules->canCreate($seller)) {
                    return redirect()->route('home')->with('status', 'ثبت آگهی برای این حساب در حال حاضر فعال نیست.');
                }
                $listing = $service->create($seller, $row, $upload, $mediaId, $date, $rules, $imageService, $mediaService, requireReview: $adminImport, defaultImageSource: $copyId ? null : $defaultImageSource, copyListingId: $copyId && ! $upload && ! $mediaId ? $copyId : null);
                $sortOrder = (int) ($listing->images()->max('sort_order') ?? -1) + 1;
                foreach ($selectedImages as $imageItem) {
                    $imageMedia = $mediaService->createFromUpload($seller, $this->telegramMediaUpload($imageItem), $imageService);
                    $createdTelegramMedia[] = $imageMedia;
                    $mediaService->attachToListing($listing, $imageMedia, $listing->images()->doesntExist(), $sortOrder++);
                }
                $videoOrder = (int) ($listing->videos()->max('sort_order') ?? -1) + 1;
                foreach ($selectedVideos as $videoItem) {
                    $videoPath = Storage::disk('local')->path($videoItem['path']);
                    abort_unless(is_file($videoPath), 422, 'فایل ویدیوی انتخاب‌شده در صف پیدا نشد.');
                    $videoMedia = $seller->addMediaFromDisk($videoItem['path'], 'local')
                        ->usingName(pathinfo($videoItem['name'], PATHINFO_FILENAME))
                        ->toMediaCollection('listing-videos', 'public');
                    $createdTelegramMedia[] = $videoMedia;
                    $listing->videos()->create(['media_id' => $videoMedia->id, 'sort_order' => $videoOrder++]);
                }
                $createdListings[] = $listing;
                $createdListingSnapshots[] = app(ListingImportRollbackService::class)->snapshot($listing->fresh());
                $processedIds[] = $listing->id;
                $auditResults[] = ['row' => (int) $index, 'action' => 'new', 'listing_id' => $listing->id, 'price' => $listing->price, 'price_on_request' => $listing->price_on_request];
                $created++;
            }
            if ($adminImport && $processedIds === []) {
                throw ValidationException::withMessages(['rows' => 'حداقل یک ردیف قابل ثبت انتخاب کنید.']);
            }
            if ($telegramMessage && $processedIds !== []) {
                $telegramMessage->forceFill([
                    'status' => 'imported',
                    'reviewed_by' => $request->user()->id,
                    'reviewed_at' => now(),
                    'listing_ids' => array_values(array_unique($processedIds)),
                ])->save();
            }
            if ($importRun) {
                $importRun->forceFill([
                    'status' => 'completed',
                    'result_rows' => $auditResults,
                    'listing_ids' => array_values(array_unique($processedIds)),
                    'created_listing_snapshots' => $createdListingSnapshots,
                    'changed_listing_snapshots' => $changedListingSnapshots,
                    'created_count' => $created,
                    'updated_count' => $updated,
                    'completed_at' => now(),
                ])->save();
            }
            DB::commit();
        } catch (\Throwable $exception) {
            DB::rollBack();
            foreach ($createdTelegramMedia as $media) {
                try {
                    $media->delete();
                } catch (\Throwable) {
                    // Best-effort cleanup after a failed import transaction.
                }
            }
            if ($exception instanceof ValidationException && ! $request->expectsJson()) {
                return $this->importPage($request, $seller, ['preview' => $token])->withErrors($exception->errors())->withInput();
            }
            throw $exception;
        }
        $request->session()->forget('listing_import.preview.'.$token);
        collect($createdListings)->filter(fn ($listing): bool => $listing->status->value === 'pending')->each(
            fn ($listing) => User::query()->where('role', 'admin')->get()->each(fn (User $admin) => $admin->notify(new PendingListingNotification($listing))),
        );

        return redirect()->route($adminImport ? 'admin.listings.index' : 'dashboard')
            ->with('status', $created.' آگهی ایجاد و قیمت '.$updated.' آگهی به‌روزرسانی شد.');
    }

    private function seller(Request $request): ?User
    {
        if (! $request->routeIs('admin.listing-imports.test.*')) {
            $user = $request->user();
            abort_unless($user?->canImportListings(), 403);

            return $user;
        }

        if (! $request->query->has('seller')) {
            return null;
        }

        $seller = User::query()->with('storefront.listingImportParser')->findOrFail((int) $request->query('seller'));
        abort_unless($seller->isUser() && $seller->isSeller(), 404);

        return $seller;
    }

    private function telegramMediaUpload(array $item): UploadedFile
    {
        $path = Storage::disk('local')->path($item['path']);
        abort_unless(is_file($path) && is_readable($path), 422, 'فایل تصویر انتخاب‌شده در صف پیدا نشد.');

        return new UploadedFile($path, $item['name'], $item['mime_type'], null, true);
    }

    private function telegramMediaForReview(?TelegramPriceMessage $message): array
    {
        if (! $message) {
            return [];
        }

        return collect($message->reviewMediaItems())
            ->map(fn (array $item): array => $item + [
                'url' => route('admin.listing-imports.automatic.media', [$message, $item['index']]),
            ])
            ->all();
    }

    private function restriction(User $seller, ListingRules $rules): ?string
    {
        if (! $seller->canImportListings()) {
            return 'برای این فروشنده قالب فعال ایمپورت آگهی تعیین نشده است.';
        }

        if ($rules->canCreate($seller)) {
            return null;
        }

        if ($seller->storefront?->business_license_expires_at?->isBefore(today())) {
            return 'اعتبار جواز کسب این فروشگاه پایان یافته است. برای ثبت آگهی، تاریخ جواز را به‌روزرسانی کنید.';
        }

        return 'ثبت آگهی برای این فروشنده در حال حاضر فعال نیست.';
    }

    private function matchesPreview(Request $request, mixed $preview, User $seller, ListingImportParser $parser): bool
    {
        return is_array($preview)
            && ($preview['actor_id'] ?? null) === $request->user()->id
            && $preview['seller_id'] === $seller->id
            && $preview['admin'] === $request->routeIs('admin.listing-imports.test.*')
            && $preview['parser_id'] === $parser->id;
    }

    private function importPage(Request $request, User $seller, array $parameters = []): RedirectResponse
    {
        if ($request->routeIs('admin.listing-imports.test.*')) {
            return redirect()->route('admin.listing-imports.test.create', ['seller' => $seller->id] + $parameters);
        }

        return redirect()->route('listings.import.create', $parameters);
    }

    private function inactiveTelegramMessage(TelegramPriceMessage $message): RedirectResponse
    {
        $status = $message->status === 'dismissed' ? 'dismissed' : 'imported';
        $notice = $message->status === 'dismissed'
            ? 'این پیام در سطل زباله است. ابتدا آن را بازیابی کنید و سپس دوباره پیش‌نمایش بسازید.'
            : 'این پیام قبلاً به مرحلهٔ بررسی آگهی فرستاده شده و دوباره قابل ایمپورت نیست.';

        return redirect()->route('admin.listing-imports.automatic.index', ['status' => $status])->with('status', $notice);
    }

    /** @param array<int, array<string, mixed>> $rows */
    private function withAttributeDefinitions(array $rows, User $user, DefaultListingImage $gallery): array
    {
        $modelIds = collect($rows)->pluck('phone_model_id')->merge(collect($rows)->flatMap(fn (array $row): array => collect($row['model_candidates'] ?? [])->pluck('phone_model_id')->all()))
            ->filter()->map(fn ($id): int => (int) $id)->unique()->values();
        if ($modelIds->isEmpty()) {
            return $rows;
        }

        $models = PhoneModel::query()
            ->whereIn('id', $modelIds)
            ->with(['brand', 'attributes' => fn ($query) => $query
                ->where('attributes.is_active', true)
                ->with('optionRestrictions')
                ->orderBy('model_attributes.sort_order')])
            ->get()
            ->keyBy('id');

        $imageUrls = [];

        return array_map(function (array $row) use ($models, $gallery, &$imageUrls): array {
            if (! app(SystemOptions::class)->allowContactPrice()) {
                $row['price_on_request'] = false;
            }
            $modelId = (int) ($row['phone_model_id'] ?? 0);
            $model = $models->get($modelId);

            $row['attribute_definitions'] = $model?->attributes
                ->filter(fn (Attribute $attribute): bool => $attribute->isVisibleForModel($modelId))
                ->map(fn (Attribute $attribute): array => [
                    'id' => $attribute->id,
                    'name' => $attribute->name,
                    'slug' => $attribute->slug,
                    'type' => $attribute->type->value,
                    'unit' => $attribute->unit,
                    'options' => $attribute->optionsForModel($modelId),
                    'option_labels' => $attribute->option_labels ?? [],
                ])
                ->values()
                ->all() ?? [];

            $row['model_candidate_details'] = collect($row['model_candidates'] ?? [])->mapWithKeys(function (array $candidate) use ($models): array {
                $candidateId = (int) ($candidate['phone_model_id'] ?? 0);
                $candidateModel = $models->get($candidateId);
                if (! $candidateModel) {
                    return [];
                }

                $definitions = $candidateModel->attributes
                    ->filter(fn (Attribute $attribute): bool => $attribute->isVisibleForModel($candidateId))
                    ->map(fn (Attribute $attribute): array => [
                        'id' => $attribute->id,
                        'name' => $attribute->name,
                        'slug' => $attribute->slug,
                        'type' => $attribute->type->value,
                        'unit' => $attribute->unit,
                        'options' => $attribute->optionsForModel($candidateId),
                        'option_labels' => $attribute->option_labels ?? [],
                    ])->values()->all();
                $color = collect($definitions)->firstWhere('slug', 'color');
                $colorImages = [];
                foreach ($color['options'] ?? [] as $option) {
                    if (is_string($option)) {
                        $colorImages[$option] = $gallery->forModel($candidateId, $candidateModel->slug, $option);
                    }
                }

                return [$candidateId => [
                    'phone_model_id' => $candidateId,
                    'brand_id' => $candidateModel->brand_id,
                    'brand_name' => $candidateModel->brand?->name_en ?: $candidateModel->brand?->name,
                    'model_name' => $candidateModel->name_en ?: $candidateModel->name_fa ?: $candidateModel->name,
                    'attribute_definitions' => $definitions,
                    'color_image_urls' => $colorImages,
                    'media_url' => $gallery->forModel($candidateId, $candidateModel->slug, ''),
                    'default_image_source' => $gallery->sourcePath($candidateId, '', $candidateModel->slug),
                ]];
            })->all();

            $storage = collect($row['attribute_definitions'])->firstWhere('slug', 'storage');
            if ($storage && isset($row['attributes'][$storage['id']])) {
                $row['attributes'][$storage['id']] = StorageCapacity::forAttribute($row['attributes'][$storage['id']], $storage);
            }

            $colorAttribute = collect($row['attribute_definitions'])->firstWhere('slug', 'color');
            $color = $colorAttribute ? ($row['attributes'][$colorAttribute['id']] ?? '') : '';
            $color = is_scalar($color) ? (string) $color : '';
            $row['media_id'] = null;
            $row['media_url'] = $gallery->forModel($modelId, $model?->slug, $color);
            $row['default_image_source'] = $gallery->sourcePath($modelId, $color, $model?->slug);
            if ($model && $colorAttribute) {
                if (! isset($imageUrls[$modelId])) {
                    $imageUrls[$modelId] = [];
                    foreach ($colorAttribute['options'] as $option) {
                        if (is_string($option)) {
                            $imageUrls[$modelId][$option] = $gallery->forModel($modelId, $model->slug, $option);
                        }
                    }
                }
                $row['color_image_urls'] = $imageUrls[$modelId];
            }

            return $row;
        }, $rows);
    }

    private function rawPriceAmount(string $text): ?int
    {
        if (! preg_match_all('/(?<!\d)(\d{1,4}(?:[.,٬،\/]\d{3}){1,3}|\d{5,12})(?!\d)/u', $text, $matches)
            || ($matches[1] ?? []) === []) {
            return null;
        }

        $value = end($matches[1]);

        return is_string($value) ? (int) preg_replace('/\D/u', '', $value) : null;
    }

    private function sourceModelPhrase(string $raw): string
    {
        $line = trim((string) (preg_split('/\R/u', $raw, 2)[0] ?? ''));
        $line = preg_replace('/\s+(?:\d{1,4}\s*(?:gb|tb|g|گیگ(?:ابایت)?|حافظه)|ram|رم|battery|باتری|price|قیمت)\b.*$/iu', '', $line) ?? $line;
        $line = preg_replace('/[^\pL\pN\s-]/u', ' ', $line) ?? '';
        $line = trim(preg_replace('/\s+/u', ' ', $line) ?? '');

        return mb_substr($line, 0, 100);
    }

    private function parseImportDate(string $value): ?string
    {
        $submittedDate = PersianDigits::toEnglish(trim($value));
        $date = null;
        if (preg_match('~^\d{4}/\d{1,2}/\d{1,2}$~D', $submittedDate)) {
            $canonicalDate = PersianDate::fromParts(...explode('/', $submittedDate));
            $parsedDate = PersianDate::parseDate($canonicalDate);
            if ($parsedDate && PersianDigits::toEnglish(PersianDate::format($parsedDate)) === $canonicalDate) {
                $date = $parsedDate->toDateString();
            }
        } elseif (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $submittedDate, $parts)
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            $date = $submittedDate;
        }

        return $date;
    }

    private function normalizePrice(mixed $value, ?int $sourcePrice = null): ?int
    {
        $value = PersianDigits::toEnglish($value);
        if (! is_scalar($value)) {
            return null;
        }
        $raw = trim((string) $value);
        if ($sourcePrice && preg_replace('/\D/', '', $raw) === (string) $sourcePrice) {
            return $sourcePrice;
        }
        $hasThousandsSeparator = preg_match('/[,\/٬،]/u', $raw) === 1 || preg_match('/\.\d{3}(?:\D|$)/', $raw) === 1;
        $normalized = preg_replace('/[^\d]/', '', $raw) ?? '';
        if ($normalized === '') {
            return null;
        }
        $number = (int) $normalized;

        return $hasThousandsSeparator || $number < 1000000 ? $number * 1000 : $number;
    }

    private function confirmedTomanPrice(mixed $value): ?int
    {
        $value = PersianDigits::toEnglish($value);
        if (! is_scalar($value)) {
            return null;
        }
        $digits = preg_replace('/\D/u', '', trim((string) $value)) ?? '';
        if ($digits === '' || strlen($digits) > 15) {
            return null;
        }
        $price = (int) $digits;

        return $price > 0 ? $price : null;
    }
}
