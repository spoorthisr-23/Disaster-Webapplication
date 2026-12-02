<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DisasterEvent extends Model
{
    protected $table = 'disaster_events';

    protected $fillable = [
        'title',
        'slug',
        'type',
        'severity',
        'status',
        'description',
        'location_name',
        'latitude',
        'longitude',
        'radius_km',
        'affected_population',
        'started_at',
        'ended_at',
        'created_by',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'radius_km' => 'float',
        'affected_population' => 'integer',
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    public function emergencyRequests(): HasMany
    {
        return $this->hasMany(EmergencyRequest::class, 'disaster_event_id', 'id');
    }
}