<?php

namespace App\Http\Controllers\Api;

use App\Enums\BuFlag;
use App\Enums\ListingStatus;
use App\Enums\PlacementStatus;
use App\Filament\Resources\JobListings\JobListingResource;
use App\Filament\Resources\Placements\PlacementResource;
use App\Http\Controllers\Controller;
use App\Models\JobListing;
use App\Models\Placement;
use App\Support\HubSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Read-only API for the hub (me.ugosullivan.com).
 * Every response has the same shape: { "data": ..., "meta": {...} }.
 */
class HubController extends Controller
{
    /**
     * GET /api/hub/summary: the standard summary every site returns.
     * The hub shows "stats" on its dashboard and "agenda" on its calendar, and
     * pushes each new "alerts" item (by key) to the phone through ntfy.
     */
    public function summary(): JsonResponse
    {
        return response()->json([
            'data' => [
                'title' => 'Placements',
                'stats' => HubSummary::stats(),
                'agenda' => HubSummary::agenda(),
                'alerts' => HubSummary::alerts(),
            ],
            'meta' => [
                'site' => 'placement',
                'admin_url' => PlacementResource::getUrl(),
                'generated_at' => now()->toIso8601String(),
            ],
        ]);
    }

    /** GET /api/hub/placements?search=acme&status[]=applied&active=1&per_page=25&page=1 */
    public function placements(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['array'],
            'status.*' => [Rule::enum(PlacementStatus::class)],
            'active' => ['boolean'],
            'per_page' => ['integer', 'min:1', 'max:100'],
        ]);

        $page = Placement::query()
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(fn ($query) => $query
                ->where('company', 'like', "%{$search}%")
                ->orWhere('role', 'like', "%{$search}%")))
            ->when($filters['status'] ?? null, fn ($query, $statuses) => $query->whereIn('status', $statuses))
            ->when($request->boolean('active'), fn ($query) => $query->active())
            ->latest('updated_at')
            ->paginate($filters['per_page'] ?? 25);

        return response()->json([
            'data' => collect($page->items())->map(fn (Placement $placement) => [
                'id' => $placement->id,
                'company' => $placement->company,
                'role' => $placement->role,
                'status' => $placement->status->value,
                'location' => $placement->location,
                'url' => $placement->url,
                'applied_on' => $placement->applied_on?->toDateString(),
                'deadline_on' => $placement->deadline_on?->toDateString(),
                'follow_up_on' => $placement->follow_up_on?->toDateString(),
                'updated_at' => $placement->updated_at->toIso8601String(),
            ]),
            'meta' => [
                'page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    /** GET /api/hub/listings?search=audit&flag[]=likely&status[]=new&min_score=60&open=1&per_page=25&page=1 */
    public function listings(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'flag' => ['array'],
            'flag.*' => [Rule::enum(BuFlag::class)],
            'status' => ['array'],
            'status.*' => [Rule::enum(ListingStatus::class)],
            'min_score' => ['integer', 'min:0', 'max:100'],
            'open' => ['boolean'],
            'per_page' => ['integer', 'min:1', 'max:100'],
        ]);

        $page = JobListing::query()
            ->whereNull('duplicate_of_id')
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(fn ($query) => $query
                ->where('company', 'like', "%{$search}%")
                ->orWhere('title', 'like', "%{$search}%")
                ->orWhere('location', 'like', "%{$search}%")))
            ->when($filters['flag'] ?? null, fn ($query, $flags) => $query->whereIn('bu_flag', $flags))
            ->when($filters['status'] ?? null, fn ($query, $statuses) => $query->whereIn('status', $statuses))
            ->when(isset($filters['min_score']), fn ($query) => $query->where('score', '>=', $filters['min_score']))
            ->when($request->boolean('open'), fn ($query) => $query->open())
            ->orderByDesc('score')
            ->latest('first_seen_at')
            ->paginate($filters['per_page'] ?? 25);

        return response()->json([
            'data' => collect($page->items())->map(fn (JobListing $listing) => [
                'id' => $listing->id,
                'title' => $listing->title,
                'company' => $listing->company,
                'location' => $listing->location,
                'url' => $listing->url,
                'source' => $listing->source,
                'score' => $listing->score,
                'cv_match' => $listing->cv_match,
                'bu_flag' => $listing->bu_flag->value,
                'bu_flag_label' => $listing->bu_flag->getLabel(),
                'status' => $listing->status->value,
                'reasons' => array_column($listing->reasons ?? [], 'text'),
                'is_sponsor' => $listing->is_sponsor,
                'closing_on' => $listing->closing_on?->toDateString(),
                'first_seen_at' => $listing->first_seen_at?->toIso8601String(),
                'admin_url' => JobListingResource::getUrl(),
            ]),
            'meta' => [
                'page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ]);
    }
}
