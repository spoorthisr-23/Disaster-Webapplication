<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class EmergencyRequest extends Model
{
    protected $table = 'emergency_requests';

    protected $fillable = [
        'request_number',
        'simulation_code',
        'client_message_id',
        'disaster_event_id',
        'request_type',
        'emergency_type',
        'description',
        'required_resources',
        'location_name',
        'latitude',
        'longitude',
        'shelter_id',
        'camp_distance_km',
        'organization_id',
        'assigned_volunteer_id',
        'people_affected',
        'priority',
        'status',
        'source',
        'is_simulation',
        'hop_count',
        'captured_at',
        'received_at',
        'synced_at',
        'cancelled_at',
        'cancellation_reason',
        'requester_name',
        'requester_phone',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'camp_distance_km' => 'float',
        'required_resources' => 'array',
        'hop_count' => 'integer',
        'people_affected' => 'integer',
        'is_simulation' => 'boolean',
        'captured_at' => 'datetime',
        'received_at' => 'datetime',
        'synced_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function getTrackingCodeAttribute(): ?string
    {
        return $this->request_number;
    }

    public function shelter(): BelongsTo
    {
        return $this->belongsTo(Shelter::class, 'shelter_id', 'shelter_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'id');
    }

    public function disasterEvent(): BelongsTo
    {
        return $this->belongsTo(DisasterEvent::class, 'disaster_event_id', 'id');
    }

    public function assignedVolunteer(): BelongsTo
    {
        return $this->belongsTo(Volunteer::class, 'assigned_volunteer_id', 'volunteer_id');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(EmergencyRequestStatusHistory::class, 'emergency_request_id', 'id')
            ->orderBy('changed_at')
            ->orderBy('id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(VolunteerAssignment::class, 'emergency_request_id', 'id');
    }

    public function activeEmergencyAssignments(): HasMany
    {
        return $this->hasMany(VolunteerAssignment::class, 'emergency_request_id', 'id')
            ->where('assignment_type', 'emergency_request')
            ->whereIn('status', ['assigned', 'accepted', 'in_progress']);
    }

    public function offlineSyncRecord(): HasOne
    {
        return $this->hasOne(OfflineSyncRecord::class, 'emergency_request_id', 'id');
    }
}
