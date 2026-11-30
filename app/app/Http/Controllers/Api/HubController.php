<?php

namespace App\Http\Controllers\Api;

use App\Enums\PlacementStatus;
use App\Filament\Resources\Placements\PlacementResource;
use App\Http\Controllers\Controller;
use App\Models\Placement;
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
     * The hub shows "stats" on its dashboard and "agenda" on its calendar.
     */
    public function summary(): JsonResponse
    {
        return response()->json([
            'data' => [
                'title' => 'Placements',
                'stats' => Placement::stats(),
                'agenda' => Placement::agenda(),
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
}
