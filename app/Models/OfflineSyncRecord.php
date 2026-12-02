<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfflineSyncRecord extends Model
{
    protected $table = 'offline_sync_records';

    protected $fillable = [
        'client_message_id',
        'emergency_request_id',
        'submitted_by_user_id',
        'hop_count',
        'captured_at',
        'received_at',
        'synced_at',
        'sync_status',
        'payload_snapshot',
    ];

    protected $casts = [
        'hop_count' => 'integer',
        'captured_at' => 'datetime',
        'received_at' => 'datetime',
        'synced_at' => 'datetime',
        'payload_snapshot' => 'array',
    ];

    public function emergencyRequest(): BelongsTo
    {
        return $this->belongsTo(EmergencyRequest::class, 'emergency_request_id', 'id');
    }

    public function submittedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_user_id', 'id');
    }
}
