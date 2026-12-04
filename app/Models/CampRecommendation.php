<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampRecommendation extends Model
{
    protected $table = 'camp_recommendations';

    protected $fillable = [
        'shelter_id',
        'emergency_request_id',
        'recommended_by_user_id',
        'recommendation_note',
        'recommended_capacity_available',
        'distance_km',
        'status',
    ];

    protected $casts = [
        'recommended_capacity_available' => 'integer',
        'distance_km' => 'float',
    ];

    public function shelter(): BelongsTo
    {
        return $this->belongsTo(Shelter::class, 'shelter_id', 'shelter_id');
    }

    public function emergencyRequest(): BelongsTo
    {
        return $this->belongsTo(EmergencyRequest::class, 'emergency_request_id', 'id');
    }

    public function recommendedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recommended_by_user_id', 'id');
    }
}
