<?php

namespace App\Services\ListingImport;

/**
 * Applies the safe text -> image -> video decision order without claiming that
 * a media provider ran. Media execution remains disabled until a provider is
 * installed, configured and connected to the import workflow.
 */
final class MediaAnalysisPlanner
{
    private const ANALYSIS_FIELDS = ['model', 'color'];

    /** @param array<string, array<string, mixed>> $fieldEvidence
     * @return array{status:string,fields:array<int,string>,next_stage:?string,reason:string}
     */
    public function initial(array $fieldEvidence, bool $hasImages, bool $hasVideos): array
    {
        if (! config('listing_import_media.enabled', false)) {
            return $this->plan('disabled', [], null, 'media_analysis_feature_disabled');
        }

        $unresolved = $this->unresolved($fieldEvidence);
        if ($unresolved === []) {
            return $this->plan('text_sufficient', [], null, 'text_fields_resolved');
        }

        if (config('listing_import_media.images_enabled', true) && $hasImages) {
            return $this->plan('image_pending', $unresolved, 'image', 'unresolved_fields_need_image_evidence');
        }

        if (config('listing_import_media.videos_enabled', true) && $hasVideos) {
            return $this->plan('video_pending', $unresolved, 'video', 'no_usable_image_evidence_available');
        }

        return $this->plan('manual_review', $unresolved, null, 'no_enabled_media_available');
    }

    /** @param array<string, array<string, mixed>> $fieldEvidence
     * @param  array<string, array<string, mixed>>  $imageEvidence
     * @return array<string, array<string, mixed>>
     */
    public function mergeImageEvidence(array $fieldEvidence, array $imageEvidence): array
    {
        foreach (self::ANALYSIS_FIELDS as $field) {
            $image = $imageEvidence[$field] ?? null;
            if (! is_array($image) || ! array_key_exists('value', $image)) {
                continue;
            }

            $text = $fieldEvidence[$field] ?? null;
            if (is_array($text) && in_array($text['status'] ?? null, ['confirmed', 'manual'], true)
                && ($text['value'] ?? null) !== null && $image['value'] !== null
                && (string) $text['value'] !== (string) $image['value']) {
                $fieldEvidence[$field]['status'] = 'conflicting';
                $fieldEvidence[$field]['media_evidence'] = $image;
                $fieldEvidence[$field]['method'] = trim((string) ($text['method'] ?? '')).' · شواهد رسانه با مقدار متن/انتخاب دستی تعارض دارد.';

                continue;
            }

            if (! is_array($text) || in_array($text['status'] ?? null, ['missing', 'ambiguous', 'suggested'], true)) {
                $fieldEvidence[$field] = [
                    ...($text ?? []),
                    'media_evidence' => $image,
                    'status' => $image['value'] === null ? ($text['status'] ?? 'missing') : 'suggested',
                    'source_type' => 'image',
                ];
            }
        }

        return $fieldEvidence;
    }

    /** @param array<string, array<string, mixed>> $fieldEvidence
     * @return array{status:string,fields:array<int,string>,next_stage:?string,reason:string}
     */
    public function afterImages(array $fieldEvidence, bool $hasVideos): array
    {
        $unresolved = $this->unresolved($fieldEvidence);
        $conflicts = array_values(array_filter($unresolved, fn (string $field): bool => ($fieldEvidence[$field]['status'] ?? null) === 'conflicting'));
        if ($conflicts !== []) {
            return $this->plan('manual_review', $conflicts, null, 'image_evidence_conflicts_with_text_or_manual_choice');
        }

        if ($unresolved === []) {
            return $this->plan('review_ready', [], null, 'image_evidence_resolved_requested_fields');
        }

        if (config('listing_import_media.enabled', false)
            && config('listing_import_media.videos_enabled', true) && $hasVideos) {
            return $this->plan('video_pending', $unresolved, 'video', 'image_evidence_insufficient');
        }

        return $this->plan('manual_review', $unresolved, null, 'image_evidence_insufficient_or_video_disabled');
    }

    /** @param array<string, array<string, mixed>> $fieldEvidence
     * @return array<int, string>
     */
    private function unresolved(array $fieldEvidence): array
    {
        return array_values(array_filter(self::ANALYSIS_FIELDS, function (string $field) use ($fieldEvidence): bool {
            $evidence = $fieldEvidence[$field] ?? [];
            $status = $evidence['status'] ?? 'missing';
            if ($status === 'conflicting') {
                return true;
            }

            if (($evidence['media_evidence']['status'] ?? null) === 'confirmed') {
                return false;
            }

            return in_array($status, ['suggested', 'ambiguous', 'missing'], true);
        }));
    }

    /** @param array<int,string> $fields
     * @return array{status:string,fields:array<int,string>,next_stage:?string,reason:string}
     */
    private function plan(string $status, array $fields, ?string $nextStage, string $reason): array
    {
        return ['status' => $status, 'fields' => $fields, 'next_stage' => $nextStage, 'reason' => $reason];
    }
}
