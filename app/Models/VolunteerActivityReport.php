<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VolunteerActivityReport extends Model
{
    protected $table = 'volunteer_activity_reports';

    protected $fillable = [
        'volunteer_id',
        'assignment_id',
        'emergency_request_id',
        'shelter_id',
        'summary',
        'people_assisted',
        'resources_used',
        'reported_at',
    ];

    protected $casts = [
        'people_assisted' => 'integer',
        'reported_at' => 'datetime',
    ];

    public function volunteer(): BelongsTo
    {
        return $this->belongsTo(Volunteer::class, 'volunteer_id', 'volunteer_id');
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(VolunteerAssignment::class, 'assignment_id', 'id');
    }

    public function emergencyRequest(): BelongsTo
    {
        return $this->belongsTo(EmergencyRequest::class, 'emergency_request_id', 'id');
    }

    public function shelter(): BelongsTo
    {
        return $this->belongsTo(Shelter::class, 'shelter_id', 'shelter_id');
    }
}
