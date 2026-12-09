<?php

namespace App\Services;

use App\Models\CampInventory;
use App\Models\CampInventoryMovement;
use App\Models\Organization;
use App\Models\Resource;
use App\Models\SupplyRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SupplyRequestService
{
    public const STATUS_PENDING_REVIEW = 'PENDING_REVIEW';
    public const STATUS_APPROVED = 'APPROVED';
    public const STATUS_REJECTED = 'REJECTED';
    public const STATUS_FULFILLED = 'FULFILLED';

    /**
     * Valid status transitions for camp supply requests.
     */
    public const ALLOWED_TRANSITIONS = [
        self::STATUS_PENDING_REVIEW => [self::STATUS_APPROVED, self::STATUS_REJECTED],
        self::STATUS_APPROVED => [self::STATUS_FULFILLED],
        self::STATUS_REJECTED => [],
        self::STATUS_FULFILLED => [],
    ];

    /**
     * Return scoped camp supply requests and status counts for an organization.
     *
     * @return array{summary: array<string, int>, supply_requests: array<int, array<string, mixed>>}
     */
    public function listForOrganization(Organization $org, ?string $status = null, ?int $shelterId = null): array
    {
        $all = SupplyRequest::with(['shelter', 'items.resource', 'requester', 'reviewer'])
            ->whereHas('shelter', fn ($q) => $q->where('organization_id', $org->id))
            ->orderByDesc('id')
            ->get();

        $summary = [
            'total' => $all->count(),
            'pending_review' => $all->filter(fn ($r) => strtoupper((string) $r->status) === self::STATUS_PENDING_REVIEW)->count(),
            'approved' => $all->filter(fn ($r) => strtoupper((string) $r->status) === self::STATUS_APPROVED)->count(),
            'rejected' => $all->filter(fn ($r) => strtoupper((string) $r->status) === self::STATUS_REJECTED)->count(),
            'fulfilled' => $all->filter(fn ($r) => strtoupper((string) $r->status) === self::STATUS_FULFILLED)->count(),
        ];

        $filtered = $all;
        if ($status !== null && trim($status) !== '') {
            $targetStatus = strtoupper(trim($status));
            $filtered = $filtered->filter(fn ($r) => strtoupper((string) $r->status) === $targetStatus);
        }
        if ($shelterId !== null && $shelterId > 0) {
            $filtered = $filtered->filter(fn ($r) => (int) $r->shelter_id === $shelterId);
        }

        $campStockMap = $this->loadCampInventoryMap($filtered->pluck('shelter_id')->unique()->filter()->all());

        return [
            'summary' => $summary,
            'supply_requests' => $filtered->values()->map(
                fn (SupplyRequest $sr) => $this->formatSupplyRequest($sr, $campStockMap)
            )->all(),
        ];
    }

    /**
     * Format a single supply request with camp stock context.
     *
     * @param  array<string, int>|null  $campStockMap
     * @return array<string, mixed>
     */
    public function formatSupplyRequest(SupplyRequest $sr, ?array $campStockMap = null): array
    {
        $sr->loadMissing(['shelter', 'items.resource', 'requester', 'reviewer']);

        if ($campStockMap === null && $sr->shelter_id) {
            $campStockMap = $this->loadCampInventoryMap([(int) $sr->shelter_id]);
        }

        $normalizedStatus = strtoupper((string) $sr->status);
        $allowedActions = match ($normalizedStatus) {
            self::STATUS_PENDING_REVIEW => ['approve', 'reject'],
            self::STATUS_APPROVED => ['fulfill'],
            default => [],
        };

        return [
            'id' => (int) $sr->id,
            'shelter_id' => (int) $sr->shelter_id,
            'shelter_name' => $sr->shelter?->shelter_name ?? "Camp #{$sr->shelter_id}",
            'shelter_area' => $sr->shelter?->area,
            'organization_id' => $sr->shelter?->organization_id !== null ? (int) $sr->shelter->organization_id : null,
            'status' => $normalizedStatus,
            'rejection_reason' => $sr->rejection_reason,
            'requested_by_id' => $sr->requested_by !== null ? (int) $sr->requested_by : null,
            'requested_by' => $sr->requester?->name ?? 'Camp Admin',
            'reviewed_by_id' => $sr->reviewed_by !== null ? (int) $sr->reviewed_by : null,
            'reviewed_by' => $sr->reviewer?->name,
            'allowed_actions' => $allowedActions,
            'created_at' => $sr->created_at?->toIso8601String(),
            'updated_at' => $sr->updated_at?->toIso8601String(),
            'items' => $sr->items->map(function ($it) use ($sr, $campStockMap) {
                $stockKey = "{$sr->shelter_id}:{$it->resource_id}";

                return [
                    'id' => (int) $it->id,
                    'resource_id' => (int) $it->resource_id,
                    'item_name' => $it->resource?->item_name ?? "Resource #{$it->resource_id}",
                    'category' => $it->resource?->category,
                    'unit' => $it->resource?->unit ?? 'units',
                    'requested_quantity' => (int) $it->requested_quantity,
                    'approved_quantity' => $it->approved_quantity !== null ? (int) $it->approved_quantity : null,
                    'urgency' => $it->urgency,
                    'reason' => $it->reason,
                    'warehouse_available' => $it->resource ? (int) $it->resource->quantity_available : null,
                    'camp_current_stock' => (int) ($campStockMap[$stockKey] ?? 0),
                ];
            })->values()->all(),
        ];
    }

    /**
     * Approve a pending camp supply request and lock in per-item approved quantities.
     *
     * @param  array<int, array{id: int, approved_quantity: int}>  $itemOverrides
     * @throws \InvalidArgumentException
     */
    public function approve(SupplyRequest $supplyRequest, User $reviewer, array $itemOverrides = []): SupplyRequest
    {
        return DB::transaction(function () use ($supplyRequest, $reviewer, $itemOverrides) {
            /** @var SupplyRequest $locked */
            $locked = SupplyRequest::with(['shelter', 'items.resource'])
                ->lockForUpdate()
                ->findOrFail($supplyRequest->id);

            $this->assertOwnership($locked, $reviewer);
            $this->assertTransition($locked, self::STATUS_APPROVED);

            $overridesById = [];
            foreach ($itemOverrides as $row) {
                $overridesById[(int) $row['id']] = (int) $row['approved_quantity'];
            }

            $validItemIds = $locked->items->pluck('id')->map(fn ($id) => (int) $id)->all();
            foreach (array_keys($overridesById) as $submittedItemId) {
                if (! in_array($submittedItemId, $validItemIds, true)) {
                    throw new \InvalidArgumentException("Supply request item #{$submittedItemId} does not belong to request #{$locked->id}.");
                }
            }

            foreach ($locked->items as $item) {
                $qty = $overridesById[(int) $item->id] ?? (int) $item->requested_quantity;
                $item->update(['approved_quantity' => $qty]);
            }

            $locked->update([
                'status' => self::STATUS_APPROVED,
                'reviewed_by' => $reviewer->id,
                'rejection_reason' => null,
            ]);

            return $locked->fresh(['shelter', 'items.resource', 'requester', 'reviewer']);
        });
    }

    /**
     * Reject a pending camp supply request with an explanatory reason.
     *
     * @throws \InvalidArgumentException
     */
    public function reject(SupplyRequest $supplyRequest, User $reviewer, string $reason): SupplyRequest
    {
        return DB::transaction(function () use ($supplyRequest, $reviewer, $reason) {
            /** @var SupplyRequest $locked */
            $locked = SupplyRequest::with(['shelter', 'items.resource'])
                ->lockForUpdate()
                ->findOrFail($supplyRequest->id);

            $this->assertOwnership($locked, $reviewer);
            $this->assertTransition($locked, self::STATUS_REJECTED);

            $locked->update([
                'status' => self::STATUS_REJECTED,
                'reviewed_by' => $reviewer->id,
                'rejection_reason' => trim($reason),
            ]);

            return $locked->fresh(['shelter', 'items.resource', 'requester', 'reviewer']);
        });
    }

    /**
     * Fulfill an approved supply request atomically and increment camp_inventories without duplicates.
     *
     * @throws \InvalidArgumentException
     */
    public function fulfill(SupplyRequest $supplyRequest, User $actor): SupplyRequest
    {
        return DB::transaction(function () use ($supplyRequest, $actor) {
            /** @var SupplyRequest $locked */
            $locked = SupplyRequest::with(['shelter', 'items.resource'])
                ->lockForUpdate()
                ->findOrFail($supplyRequest->id);

            $this->assertOwnership($locked, $actor);
            $this->assertTransition($locked, self::STATUS_FULFILLED);

            if ($locked->items->isEmpty()) {
                throw new \InvalidArgumentException('Supply request has no items to fulfill.');
            }

            $orgId = (int) $locked->shelter->organization_id;

            foreach ($locked->items as $item) {
                $qty = (int) ($item->approved_quantity ?? $item->requested_quantity);
                if ($qty <= 0) {
                    throw new \InvalidArgumentException('Fulfillment quantity must be at least 1.');
                }

                if ($item->approved_quantity === null) {
                    $item->update(['approved_quantity' => $qty]);
                }

                $inventory = CampInventory::where('shelter_id', (int) $locked->shelter_id)
                    ->where('resource_id', (int) $item->resource_id)
                    ->lockForUpdate()
                    ->first();

                if (! $inventory) {
                    $inventory = CampInventory::create([
                        'shelter_id' => (int) $locked->shelter_id,
                        'resource_id' => (int) $item->resource_id,
                        'quantity' => 0,
                    ]);
                }

                $inventory->quantity = (int) $inventory->quantity + $qty;
                $inventory->save();

                CampInventoryMovement::create([
                    'shelter_id' => (int) $locked->shelter_id,
                    'resource_id' => (int) $item->resource_id,
                    'user_id' => $actor->id,
                    'movement_type' => 'received',
                    'quantity' => $qty,
                    'notes' => "Supply Request #{$locked->id} fulfilled by Organization.",
                ]);

                $resource = Resource::where('resource_id', (int) $item->resource_id)
                    ->lockForUpdate()
                    ->first();

                if ($resource && (int) $resource->organization_id === $orgId) {
                    $resource->quantity_available = max(0, (int) $resource->quantity_available - $qty);
                    $resource->last_updated = now();
                    $resource->save();
                }
            }

            $locked->update([
                'status' => self::STATUS_FULFILLED,
                'reviewed_by' => $locked->reviewed_by ?? $actor->id,
            ]);

            return $locked->fresh(['shelter', 'items.resource', 'requester', 'reviewer']);
        });
    }

    private function assertOwnership(SupplyRequest $sr, User $actor): void
    {
        if (
            ! $sr->shelter
            || $sr->shelter->organization_id === null
            || (int) $sr->shelter->organization_id !== (int) $actor->organization_id
        ) {
            throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException(
                'This supply request does not belong to your organization.'
            );
        }
    }

    private function assertTransition(SupplyRequest $sr, string $targetStatus): void
    {
        $current = strtoupper((string) $sr->status);
        $allowed = self::ALLOWED_TRANSITIONS[$current] ?? [];

        if (! in_array($targetStatus, $allowed, true)) {
            throw new \InvalidArgumentException(
                "Invalid status transition from '{$current}' to '{$targetStatus}'."
            );
        }
    }

    /**
     * @param  array<int, int>  $shelterIds
     * @return array<string, int>
     */
    private function loadCampInventoryMap(array $shelterIds): array
    {
        if ($shelterIds === []) {
            return [];
        }

        $map = [];
        foreach (CampInventory::whereIn('shelter_id', $shelterIds)->get(['shelter_id', 'resource_id', 'quantity']) as $row) {
            $map["{$row->shelter_id}:{$row->resource_id}"] = (int) $row->quantity;
        }

        return $map;
    }
}
