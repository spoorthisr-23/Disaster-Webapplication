<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VolunteerAttendance extends Model
{
    protected $table = 'volunteer_attendances';

    protected $fillable = [
        'volunteer_id',
        'shelter_id',
        'verified_by_user_id',
        'camp_qr_session_id',
        'verification_method',
        'status',
        'check_in_at',
        'duty_started_at',
        'check_out_at',
        'duty_duration_minutes',
        'notes',
    ];

    protected $casts = [
        'check_in_at' => 'datetime',
        'duty_started_at' => 'datetime',
        'check_out_at' => 'datetime',
        'duty_duration_minutes' => 'integer',
    ];

    public function volunteer(): BelongsTo
    {
        return $this->belongsTo(Volunteer::class, 'volunteer_id', 'volunteer_id');
    }

    public function shelter(): BelongsTo
    {
        return $this->belongsTo(Shelter::class, 'shelter_id', 'shelter_id');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_user_id', 'id');
    }
}
