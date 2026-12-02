<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Volunteer extends Model
{
    protected $table = 'volunteers';

    protected $primaryKey = 'volunteer_id';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'volunteer_code',
        'name',
        'phone',
        'skills',
        'experience_years',
        'assigned_area',
        'current_latitude',
        'current_longitude',
        'location_shared_at',
        'organization_id',
        'shelter_id',
        'is_available',
        'assignment_status',
        'current_activity',
        'created_at',
    ];

    protected $casts = [
        'is_available' => 'boolean',
        'experience_years' => 'integer',
        'current_latitude' => 'float',
        'current_longitude' => 'float',
        'location_shared_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'id');
    }

    public function shelter(): BelongsTo
    {
        return $this->belongsTo(Shelter::class, 'shelter_id', 'shelter_id');
    }

    public function distributions(): HasMany
    {
        return $this->hasMany(Distribution::class, 'distributed_by_volunteer_id', 'volunteer_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(VolunteerAssignment::class, 'volunteer_id', 'volunteer_id');
    }

    public function activityReports(): HasMany
    {
        return $this->hasMany(VolunteerActivityReport::class, 'volunteer_id', 'volunteer_id');
    }

    public function assignedEmergencyRequests(): HasMany
    {
        return $this->hasMany(EmergencyRequest::class, 'assigned_volunteer_id', 'volunteer_id');
    }
}
