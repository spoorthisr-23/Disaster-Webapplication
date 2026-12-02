<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Emergency\SyncOfflineAlertsRequest;
use App\Services\EmergencyAlertService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class OfflineAlertSyncController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly EmergencyAlertService $alertService)
    {
    }

    /**
     * Batch-synchronize offline peer-to-peer SOS alerts captured via Android Nearby/Bluetooth.
     * Supports idempotent retries using client_message_id and preserves captured_at vs received_at vs synced_at.
     */
    public function sync(SyncOfflineAlertsRequest $request): JsonResponse
    {
        $messages = $request->validated('messages');
        $submittedByUserId = auth('sanctum')->id();
        $batchSyncedAt = now();

        $results = [];
        $syncedCount = 0;
        $duplicateCount = 0;
        $failedCount = 0;

        foreach ($messages as $item) {
            $clientMessageId = (string) $item['client_message_id'];

            try {
                $outcome = $this->alertService->ingestSosAlert(
                    $item,
                    'offline_sync',
                    $submittedByUserId,
                    $batchSyncedAt
                );

                $alert = $outcome['alert'];
                $isDuplicate = $outcome['duplicate'];

                if ($isDuplicate) {
                    $duplicateCount++;
                } else {
                    $syncedCount++;
                }

                $results[] = [
                    'client_message_id' => $clientMessageId,
                    'tracking_code' => $alert->request_number,
                    'alert_type' => $alert->request_type,
                    'sync_status' => $isDuplicate ? 'duplicate' : 'synced',
                    'status' => $alert->status,
                    'hop_count' => (int) ($item['hop_count'] ?? $alert->hop_count ?? 0),
                    'captured_at' => $alert->captured_at?->toIso8601String(),
                    'received_at' => ($alert->received_at ?? $alert->created_at)?->toIso8601String(),
                    'synced_at' => ($alert->synced_at ?? $batchSyncedAt)->toIso8601String(),
                ];
            } catch (\Throwable $e) {
                $failedCount++;
                Log::warning('Offline SOS message sync failed.', [
                    'client_message_id' => $clientMessageId,
                    'error' => $e->getMessage(),
                ]);

                $results[] = [
                    'client_message_id' => $clientMessageId,
                    'tracking_code' => null,
                    'alert_type' => 'SOS',
                    'sync_status' => 'failed',
                    'status' => null,
                    'error' => 'Unable to process message.',
                ];
            }
        }

        return $this->successResponse([
            'synced_count' => $syncedCount,
            'duplicate_count' => $duplicateCount,
            'failed_count' => $failedCount,
            'synced_at' => $batchSyncedAt->toIso8601String(),
            'results' => $results,
        ], 'Offline emergency alerts synchronization completed.');
    }
}
