<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shelter extends Model
{
    protected $table = 'shelters';

    protected $primaryKey = 'shelter_id';

    public $timestamps = false;

    protected $fillable = [
        'shelter_name',
        'simulation_code',
        'camp_type',
        'area',
        'address',
        'latitude',
        'longitude',
        'capacity',
        'current_occupancy',
        'status',
        'is_simulation',
        'has_food',
        'has_water',
        'has_medical',
        'organization_id',
        'contact_person',
        'contact_phone',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'capacity' => 'integer',
        'current_occupancy' => 'integer',
        'has_food' => 'boolean',
        'has_water' => 'boolean',
        'has_medical' => 'boolean',
        'is_simulation' => 'boolean',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(VolunteerAssignment::class, 'shelter_id', 'shelter_id');
    }

    /**
     * Camp Admin users assigned to manage this relief camp.
     */
    public function campAdmins(): HasMany
    {
        return $this->hasMany(User::class, 'shelter_id', 'shelter_id')
            ->whereIn('role', ['camp_head', 'camp_admin']);
    }
}
