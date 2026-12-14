<?php

namespace App\Services;

use App\Models\CampInventory;
use App\Models\CampInventoryMovement;
use App\Models\EmergencyRequest;
use App\Models\InventoryReservation;
use App\Models\Shelter;
use App\Models\User;
use App\Models\VolunteerAssignment;

class InventoryReservationService
{
    public function __construct(private readonly ResourceCollectionService $collectionService)
    {
    }

    /**
     * Reserve matching camp inventory atomically inside an active DB transaction.
     * Handles insufficient or missing camp inventory safely without producing negative stock.
     *
     * @return array<int, InventoryReservation>
     */
    public function reserveForAssignment(
        VolunteerAssignment $assignment,
        EmergencyRequest $alert,
        ?Shelter $preferredCamp,
        User $actor,
        ?string $categoryFilter = null
    ): array {
        $requested = $this->collectionService->extractRequestedResources($alert);
        if ($requested === []) {
            return [];
        }

        if ($categoryFilter !== null && trim($categoryFilter) !== '') {
            $normalizedFilter = strtolower(trim($categoryFilter));
            $filtered = array_values(array_filter(
                $requested,
                fn (array $item) => $item['key'] === $normalizedFilter
                    || $this->collectionService->matchesResourceItem($normalizedFilter, $item['label'], $item['key'])
            ));

            $requested = $filtered !== []
                ? $filtered
                : [['key' => $normalizedFilter, 'label' => $normalizedFilter, 'requested_quantity' => max(1, (int) ($alert->people_affected ?? 1))]];
        }

        $candidateShelterIds = $this->resolveCandidateShelterIds($alert, $preferredCamp);
        if ($candidateShelterIds === []) {
            return [];
        }

        $created = [];
        foreach ($requested as $req) {
            $needed = max(1, (int) $req['requested_quantity']);
            $reservedSoFar = 0;

            foreach ($candidateShelterIds as $shelterId) {
                if ($reservedSoFar >= $needed) {
                    break;
                }

                $inventories = CampInventory::with('resource')
                    ->where('shelter_id', $shelterId)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                foreach ($inventories as $inv) {
                    if ($reservedSoFar >= $needed) {
                        break;
                    }
                    if (! $inv->resource) {
                        continue;
                    }
                    if (! $this->collectionService->matchesResourceItem(
                        $req['key'],
                        (string) $inv->resource->item_name,
                        (string) $inv->resource->category
                    )) {
                        continue;
                    }

                    $alreadyExists = InventoryReservation::where('volunteer_assignment_id', $assignment->id)
                        ->where('resource_id', $inv->resource_id)
                        ->lockForUpdate()
                        ->exists();

                    if ($alreadyExists) {
                        continue;
                    }

                    $available = max(0, (int) $inv->quantity - (int) ($inv->reserved_quantity ?? 0));
                    $take = min($needed - $reservedSoFar, $available);
                    if ($take <= 0) {
                        continue;
                    }

                    $inv->reserved_quantity = min((int) $inv->quantity, (int) ($inv->reserved_quantity ?? 0) + $take);
                    $inv->save();

                    $reservation = InventoryReservation::create([
                        'volunteer_assignment_id' => $assignment->id,
                        'emergency_request_id' => $alert->id,
                        'shelter_id' => $shelterId,
                        'resource_id' => (int) $inv->resource_id,
                        'reserved_quantity' => $take,
                        'status' => 'reserved',
                        'reserved_at' => now(),
                    ]);

                    CampInventoryMovement::create([
                        'shelter_id' => $shelterId,
                        'resource_id' => (int) $inv->resource_id,
                        'user_id' => $actor->id,
                        'movement_type' => 'reserved',
                        'quantity' => $take,
                        'notes' => "Reserved for {$alert->request_number} (Assignment #{$assignment->id}).",
                    ]);

                    $reservedSoFar += $take;
                    $created[] = $reservation;
                }
            }
        }

        return $created;
    }

    /**
     * Release active stock reservations back to available camp inventory when cancelled/rejected.
     * Idempotent: repeated calls release 0 rows once released or deducted.
     */
    public function releaseForAssignment(VolunteerAssignment $assignment, User $actor, string $reason = 'Assignment cancelled/rejected'): int
    {
        $rows = InventoryReservation::where('volunteer_assignment_id', $assignment->id)
            ->where('status', 'reserved')
            ->lockForUpdate()
            ->get();

        $releasedCount = 0;
        foreach ($rows as $res) {
            $inv = CampInventory::where('shelter_id', (int) $res->shelter_id)
                ->where('resource_id', (int) $res->resource_id)
                ->lockForUpdate()
                ->first();

            if ($inv) {
                $inv->reserved_quantity = max(0, (int) ($inv->reserved_quantity ?? 0) - (int) $res->reserved_quantity);
                $inv->save();
            }

            $res->update([
                'status' => 'released',
                'released_at' => now(),
            ]);

            CampInventoryMovement::create([
                'shelter_id' => (int) $res->shelter_id,
                'resource_id' => (int) $res->resource_id,
                'user_id' => $actor->id,
                'movement_type' => 'released',
                'quantity' => (int) $res->reserved_quantity,
                'notes' => "{$reason} (Assignment #{$assignment->id}).",
            ]);

            $releasedCount++;
        }

        return $releasedCount;
    }

    /**
     * Deduct physical stock and clear reservation when an SOS duty completes.
     * Idempotent: already-deducted reservations are skipped so duplicate deductions cannot occur.
     */
    public function commitForAssignment(VolunteerAssignment $assignment, User $actor, string $reason = 'Emergency duty completed'): int
    {
        $rows = InventoryReservation::where('volunteer_assignment_id', $assignment->id)
            ->where('status', 'reserved')
            ->lockForUpdate()
            ->get();

        $deductedCount = 0;
        foreach ($rows as $res) {
            $inv = CampInventory::where('shelter_id', (int) $res->shelter_id)
                ->where('resource_id', (int) $res->resource_id)
                ->lockForUpdate()
                ->first();

            if ($inv) {
                $deduct = min((int) $inv->quantity, (int) $res->reserved_quantity);
                $inv->quantity = max(0, (int) $inv->quantity - $deduct);
                $inv->reserved_quantity = max(0, min($inv->quantity, (int) ($inv->reserved_quantity ?? 0) - (int) $res->reserved_quantity));
                $inv->save();
            }

            $res->update([
                'status' => 'deducted',
                'deducted_at' => now(),
            ]);

            CampInventoryMovement::create([
                'shelter_id' => (int) $res->shelter_id,
                'resource_id' => (int) $res->resource_id,
                'user_id' => $actor->id,
                'movement_type' => 'distributed',
                'quantity' => (int) $res->reserved_quantity,
                'notes' => "{$reason} (Assignment #{$assignment->id}).",
            ]);

            $deductedCount++;
        }

        return $deductedCount;
    }

    /**
     * @return array<int, int>
     */
    private function resolveCandidateShelterIds(EmergencyRequest $alert, ?Shelter $preferredCamp): array
    {
        $ids = [];
        $primaryCamp = $preferredCamp ?? $alert->shelter;
        if ($primaryCamp) {
            $ids[] = (int) $primaryCamp->shelter_id;
        }

        $orgId = $primaryCamp?->organization_id ?? $alert->organization_id;
        if ($orgId) {
            $orgShelters = Shelter::where('organization_id', (int) $orgId)
                ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'CLOSED'))
                ->orderBy('shelter_id')
                ->pluck('shelter_id')
                ->all();

            foreach ($orgShelters as $sid) {
                $ids[] = (int) $sid;
            }
        }

        return array_values(array_unique(array_filter($ids)));
    }
}
