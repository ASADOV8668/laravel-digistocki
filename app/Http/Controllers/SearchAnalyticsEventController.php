<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Services\SearchAnalytics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchAnalyticsEventController extends Controller
{
    public function store(Request $request, SearchAnalytics $analytics): JsonResponse
    {
        $data = $request->validate([
            'event' => ['required', 'in:search_result_clicked,seller_contact_clicked'],
            'search_id' => ['required', 'uuid'],
            'listing_id' => ['required', 'integer', 'min:1'],
        ]);
        $listing = Listing::query()->published()->findOrFail($data['listing_id']);
        $recorded = $analytics->recordInteraction($request, $data['event'], $data['search_id'], $listing);

        return response()->json(['recorded' => $recorded], $recorded ? 201 : 202);
    }
}
