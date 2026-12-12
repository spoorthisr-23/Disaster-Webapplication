<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VolunteerAssignment extends Model
{
    protected $table = 'volunteer_assignments';

    protected $fillable = [
        'volunteer_id',
        'emergency_request_id',
        'shelter_id',
        'assigned_by',
        'assignment_type',
        'assistance_category',
        'status',
        'notes',
        'rejection_reason',
        'assigned_at',
        'responded_at',
        'completed_at',
    ];

    protected $casts = [
        'assigned_at' => 'datetime',
        'responded_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function volunteer(): BelongsTo
    {
        return $this->belongsTo(Volunteer::class, 'volunteer_id', 'volunteer_id');
    }

    public function emergencyRequest(): BelongsTo
    {
        return $this->belongsTo(EmergencyRequest::class, 'emergency_request_id', 'id');
    }

    public function shelter(): BelongsTo
    {
        return $this->belongsTo(Shelter::class, 'shelter_id', 'shelter_id');
    }

    public function assignedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by', 'id');
    }

    public function activityReports(): HasMany
    {
        return $this->hasMany(VolunteerActivityReport::class, 'assignment_id', 'id');
    }
}
