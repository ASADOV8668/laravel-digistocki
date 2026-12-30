<?php

namespace Tests\Unit;

use App\Services\ListingImport\MediaAnalysisPlanner;
use Tests\TestCase;

class MediaAnalysisPlannerTest extends TestCase
{
    public function test_media_analysis_is_disabled_by_default(): void
    {
        config(['listing_import_media.enabled' => false]);

        $plan = app(MediaAnalysisPlanner::class)->initial($this->resolvedEvidence(), true, true);

        $this->assertSame('disabled', $plan['status']);
        $this->assertNull($plan['next_stage']);
    }

    public function test_complete_text_evidence_skips_image_and_video_analysis(): void
    {
        config(['listing_import_media.enabled' => true]);

        $plan = app(MediaAnalysisPlanner::class)->initial($this->resolvedEvidence(), true, true);

        $this->assertSame('text_sufficient', $plan['status']);
        $this->assertSame([], $plan['fields']);
        $this->assertNull($plan['next_stage']);
    }

    public function test_unresolved_fields_choose_images_before_video(): void
    {
        config(['listing_import_media.enabled' => true]);

        $plan = app(MediaAnalysisPlanner::class)->initial($this->unresolvedEvidence(), true, true);

        $this->assertSame('image_pending', $plan['status']);
        $this->assertSame(['color'], $plan['fields']);
        $this->assertSame('image', $plan['next_stage']);
    }

    public function test_video_is_only_scheduled_when_images_are_insufficient(): void
    {
        config(['listing_import_media.enabled' => true]);

        $plan = app(MediaAnalysisPlanner::class)->afterImages($this->unresolvedEvidence(), true);

        $this->assertSame('video_pending', $plan['status']);
        $this->assertSame(['color'], $plan['fields']);
        $this->assertSame('video', $plan['next_stage']);
    }

    public function test_sufficient_image_evidence_stops_before_video(): void
    {
        config(['listing_import_media.enabled' => true]);

        $evidence = $this->resolvedEvidence();
        $evidence['color'] = [
            'value' => null,
            'status' => 'suggested',
            'media_evidence' => ['value' => 'Gold', 'status' => 'confirmed'],
        ];
        $plan = app(MediaAnalysisPlanner::class)->afterImages($evidence, true);

        $this->assertSame('review_ready', $plan['status']);
        $this->assertNull($plan['next_stage']);
    }

    public function test_conflicting_image_evidence_goes_to_manual_review_without_video(): void
    {
        config(['listing_import_media.enabled' => true]);
        $evidence = $this->resolvedEvidence();
        $evidence['model'] = [
            'value' => 'iPhone 13 Pro',
            'status' => 'conflicting',
            'media_evidence' => ['value' => 'iPhone 13 Pro Max', 'status' => 'confirmed'],
        ];

        $plan = app(MediaAnalysisPlanner::class)->afterImages($evidence, true);

        $this->assertSame('manual_review', $plan['status']);
        $this->assertSame(['model'], $plan['fields']);
        $this->assertNull($plan['next_stage']);
    }

    public function test_image_conflict_does_not_overwrite_confirmed_text_value(): void
    {
        $merged = app(MediaAnalysisPlanner::class)->mergeImageEvidence([
            'model' => ['value' => 'iPhone 13 Pro', 'status' => 'confirmed', 'method' => 'catalog match'],
            'color' => ['value' => null, 'status' => 'missing'],
        ], [
            'model' => ['value' => 'iPhone 13 Pro Max', 'status' => 'suggested', 'source_type' => 'image'],
            'color' => ['value' => 'Gold', 'status' => 'suggested', 'source_type' => 'image'],
        ]);

        $this->assertSame('iPhone 13 Pro', $merged['model']['value']);
        $this->assertSame('conflicting', $merged['model']['status']);
        $this->assertSame('iPhone 13 Pro Max', $merged['model']['media_evidence']['value']);
        $this->assertSame('Gold', $merged['color']['media_evidence']['value']);
        $this->assertSame('suggested', $merged['color']['status']);
    }

    private function resolvedEvidence(): array
    {
        return [
            'model' => ['value' => 'iPhone 13 Pro', 'status' => 'confirmed'],
            'color' => ['value' => 'Gold', 'status' => 'confirmed'],
        ];
    }

    private function unresolvedEvidence(): array
    {
        return [
            'model' => ['value' => 'iPhone 13 Pro', 'status' => 'confirmed'],
            'color' => ['value' => null, 'status' => 'missing'],
        ];
    }
}
