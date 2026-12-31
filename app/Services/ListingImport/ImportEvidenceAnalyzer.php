<?php

namespace App\Services\ListingImport;

/** Explainable rule-based evidence; scores are review indicators, not calibrated probabilities. */
final class ImportEvidenceAnalyzer
{
    /** @param array<int, array<string, mixed>> $rows @return array<int, array<string, mixed>> */
    public function analyze(array $rows): array
    {
        foreach ($rows as &$row) {
            $raw = (string) ($row['raw'] ?? '');
            $evidence = [];
            $issues = (array) ($row['issues'] ?? []);
            $modelMethod = match ($row['model_match_method'] ?? null) {
                'approved_alias' => 'تطبیق با نام مستعار ثبت و تأییدشدهٔ مدیر',
                'canonical_market_name' => 'تطبیق مخفف شناخته‌شده با مدل کاتالوگ',
                'catalog_name' => 'تطبیق مرزبندی‌شده با نام مدل کاتالوگ',
                'php_fuzzy_high_similarity' => 'تطبیق تقریبی PHP با نام کاتالوگ و فاصلهٔ کافی از گزینهٔ بعدی',
                'manual_candidate_selection' => 'مدیر/فروشنده مدل را از فهرست پیشنهادهای همین ردیف انتخاب کرده است',
                default => ! empty($row['phone_model_id']) ? 'تطبیق با مدل فعال کاتالوگ' : 'مدل با کاتالوگ تطبیق نشد',
            };
            $this->field($evidence, 'model', $row['model_name'] ?? null, $raw,
                ! empty($row['phone_model_id']) ? match ($row['model_match_method'] ?? null) {
                    'approved_alias' => 94,
                    'manual_candidate_selection' => 100,
                    'php_fuzzy_high_similarity' => min(92, (int) ($row['model_match_score'] ?? 0)),
                    default => 96,
                } : 0,
                $modelMethod,
                $this->modelStatus($row));
            $price = $row['price'] ?? null;
            $hasExplicitUnit = preg_match('/(?<!\pL)(?:میلیون|میلیارد|هزار|تومان|تومن|ریال|million|rial|m)(?!\pL)/iu', $raw) === 1;
            $unitNeedsConfirmation = ! empty($row['price_unit_confirmation_required']);
            $shortBarePrice = $price !== null && (int) $price > 0 && (int) $price < 1000000 && ! $hasExplicitUnit;
            $priceScore = $price === null ? 0 : ($unitNeedsConfirmation ? 20 : ($shortBarePrice ? 55 : 90));
            $priceMethod = $price === null ? 'قیمت مشخصی پیدا نشد'
                : ($hasExplicitUnit ? 'عدد همراه با واحد پول/مقیاس صریح' : ($unitNeedsConfirmation ? 'واحد پیش‌فرض فروشگاه تنظیم نشده؛ مبلغ با قواعد تشخیص تفسیر شده و نیازمند بازبینی است' : 'تفسیر عدد با واحد پیش‌فرض یا قواعد قیمت پروژه'));
            $this->field($evidence, 'price', $price, $raw, $priceScore, $priceMethod,
                $price === null ? 'missing' : ($unitNeedsConfirmation ? 'ambiguous' : 'confirmed'));
            if ($unitNeedsConfirmation) {
                $issues[] = 'واحد قیمت صریح نیست؛ مبلغ پیشنهادی را بررسی کنید و در صورت نیاز اصلاح کنید.';
            } elseif ($shortBarePrice) {
                $issues[] = 'واحد قیمت روشن نیست؛ مبلغ پیشنهادی را پیش از ثبت بررسی کنید.';
            }
            $storage = $this->attributeBySlug($row, 'storage');
            $this->field($evidence, 'storage', $storage, $raw, $storage !== null ? 88 : 0,
                $storage !== null ? 'واحد حافظه در متن ردیف' : 'ظرفیت در متن مشخص نیست',
                $storage !== null ? 'confirmed' : 'missing');
            $battery = $this->attributeBySlug($row, 'battery_health');
            $this->field($evidence, 'battery_health', $battery, $raw, $battery !== null ? 90 : 0,
                $battery !== null ? 'عدد همراه با نشانهٔ باتری' : 'سلامت باتری در متن مشخص نیست',
                $battery !== null ? 'confirmed' : 'missing');
            $this->field($evidence, 'color', $row['color'] ?? null, $raw,
                ($row['color'] ?? null) !== null ? 82 : 0,
                ($row['color'] ?? null) !== null ? 'رنگ/نشانهٔ رنگ در متن و گزینه‌های مدل' : 'رنگ قطعی تشخیص داده نشد',
                $this->colorStatus($row));

            $normalized = mb_strtolower($raw);
            $hasUnregistered = preg_match('/(?:بدون|فاقد)\s*(?:رجیستر|کد)|رجیستر\s*نشده|رجیستر\s*ندارد|\bunregistered\b|\bnot\s+registered\b/iu', $normalized) === 1;
            $hasRegistered = preg_match('/(?:رجیستر(?:ی)?\s*(?:شده|دار[د])|با\s*کد|\bregistered\b)/iu', $normalized) === 1
                || (! $hasUnregistered && preg_match('/✅|☑|✔/u', $raw) === 1);
            if ($hasRegistered && $hasUnregistered) {
                $issues[] = 'عبارت‌های رجیستر شده و رجیستر نشده هم‌زمان در متن دیده شد.';
                $evidence['registration_status'] = ['value' => null, 'source' => $raw, 'source_type' => 'text', 'method' => 'تعارض عبارت‌های مثبت و منفی', 'score' => 0, 'level' => 'manual', 'status' => 'conflicting'];
            } elseif ($hasRegistered || $hasUnregistered) {
                $emojiEvidence = preg_match('/✅|☑|✔/u', $raw) === 1 && ! preg_match('/رجیستر|\bregistered\b/iu', $raw);
                $evidence['registration_status'] = ['value' => $hasRegistered, 'source' => $raw, 'source_type' => 'text', 'method' => $emojiEvidence ? 'علامت تأیید به‌عنوان نشانهٔ رجیستر بودن' : 'عبارت صریح رجیستری', 'score' => $emojiEvidence ? 82 : 92, 'level' => $emojiEvidence ? 'review' : 'strong', 'status' => $emojiEvidence ? 'suggested' : 'confirmed'];
            }

            if (preg_match('/(?:سلامت\s*باتری|battery|\bbat\b)\D{0,8}(\d{1,3})/iu', $raw, $batteryMatch)
                && (int) $batteryMatch[1] > 100) {
                $issues[] = 'عدد سلامت باتری بیشتر از ۱۰۰ است و باید دستی بررسی شود.';
                $evidence['battery_health'] = ['value' => null, 'source' => $batteryMatch[0], 'source_type' => 'text', 'method' => 'اعتبارسنجی بازهٔ ۰ تا ۱۰۰', 'score' => 0, 'level' => 'manual', 'status' => 'conflicting'];
            }
            if (preg_match('/(?:بدون\s*تعمیر|تعمیر\s*نشده)/u', $normalized)
                && preg_match('/(?:تعمیر\s*شده|تعویض\s*(?:شد|شده)|قطعه\s*تعویض)/u', $normalized)) {
                $issues[] = 'متن هم‌زمان ادعای بدون تعمیر و تعمیر/تعویض قطعه دارد.';
                $evidence['repair_status'] = ['value' => null, 'source' => $raw, 'source_type' => 'text', 'method' => 'تعارض عبارت‌های تعمیر', 'score' => 0, 'level' => 'manual', 'status' => 'conflicting'];
            }
            if ((preg_match('/(?:باتری|battery)\s*(?:تعویض\s*شده|replaced)/iu', $normalized)
                    && preg_match('/(?:باتری|battery)\s*(?:تعویض\s*نشده|not\s*replaced)/iu', $normalized))) {
                $issues[] = 'وضعیت باتری هم تعویض‌شده و هم تعویض‌نشده ذکر شده است.';
                $evidence['battery_replacement'] = ['value' => null, 'source' => $raw, 'source_type' => 'text', 'method' => 'تعارض وضعیت تعویض باتری', 'score' => 0, 'level' => 'manual', 'status' => 'conflicting'];
            }
            if (($row['price'] ?? null) !== null && (int) $row['price'] <= 0) {
                $issues[] = 'قیمت باید بیشتر از صفر باشد.';
                $evidence['price']['score'] = 0;
                $evidence['price']['level'] = 'manual';
                $evidence['price']['status'] = 'conflicting';
            }

            $scores = array_column($evidence, 'score');
            $row['field_evidence'] = $evidence;
            $row['confidence_score'] = $scores === [] ? 0 : (int) round(array_sum($scores) / count($scores));
            $row['confidence_level'] = $this->level($row['confidence_score']);
            $row['issues'] = array_values(array_unique($issues));
        }
        unset($row);

        return $rows;
    }

    private function field(array &$target, string $key, mixed $value, string $source, int $score, string $method, string $status): void
    {
        $target[$key] = [
            'value' => $value,
            'source' => $source,
            'source_type' => 'text',
            'method' => $method,
            'score' => $score,
            'level' => $this->level($score),
            'status' => $status,
        ];
    }

    /** @param array<string, mixed> $row */
    private function modelStatus(array $row): string
    {
        if (($row['model_match_method'] ?? null) === 'manual_candidate_selection') {
            return 'manual';
        }
        if (empty($row['phone_model_id'])) {
            return ! empty($row['model_candidates']) ? 'ambiguous' : 'missing';
        }

        return ($row['model_match_method'] ?? null) === 'php_fuzzy_high_similarity' ? 'suggested' : 'confirmed';
    }

    /** @param array<string, mixed> $row */
    private function colorStatus(array $row): string
    {
        if (($row['color'] ?? null) === null) {
            return ! empty($row['color_candidates_matched']) ? 'ambiguous' : 'missing';
        }

        // A symbol-based match is useful evidence, but does not prove the device's
        // physical color. Keep it reviewable and avoid presenting it as confirmed.
        return ! empty($row['color_candidates_matched']) ? 'suggested' : 'confirmed';
    }

    private function level(int $score): string
    {
        $thresholds = config('listing_import.confidence_thresholds', []);
        if ($score >= (int) ($thresholds['strong'] ?? 95)) {
            return 'strong';
        }
        if ($score >= (int) ($thresholds['review'] ?? 80)) {
            return 'review';
        }
        if ($score >= (int) ($thresholds['ambiguous'] ?? 60)) {
            return 'ambiguous';
        }

        return 'manual';
    }

    private function attributeBySlug(array $row, string $slug): mixed
    {
        foreach ((array) ($row['attribute_definitions'] ?? []) as $definition) {
            if (($definition['slug'] ?? null) === $slug) {
                return $row['attributes'][$definition['id']] ?? null;
            }
        }

        return null;
    }
}
