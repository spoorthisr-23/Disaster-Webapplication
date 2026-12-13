<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryReservation extends Model
{
    protected $table = 'inventory_reservations';

    protected $fillable = [
        'volunteer_assignment_id',
        'emergency_request_id',
        'shelter_id',
        'resource_id',
        'reserved_quantity',
        'status',
        'reserved_at',
        'released_at',
        'deducted_at',
    ];

    protected $casts = [
        'reserved_quantity' => 'integer',
        'reserved_at' => 'datetime',
        'released_at' => 'datetime',
        'deducted_at' => 'datetime',
    ];

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(VolunteerAssignment::class, 'volunteer_assignment_id', 'id');
    }

    public function emergencyRequest(): BelongsTo
    {
        return $this->belongsTo(EmergencyRequest::class, 'emergency_request_id', 'id');
    }

    public function shelter(): BelongsTo
    {
        return $this->belongsTo(Shelter::class, 'shelter_id', 'shelter_id');
    }

    public function resource(): BelongsTo
    {
        return $this->belongsTo(Resource::class, 'resource_id', 'resource_id');
    }
}
