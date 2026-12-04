<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VolunteerTask extends Model
{
    protected $table = 'volunteer_tasks';

    protected $fillable = [
        'shelter_id',
        'volunteer_id',
        'assigned_by',
        'title',
        'description',
        'category',
        'priority',
        'status',
        'blocker',
        'due_at',
    ];

    protected $casts = [
        'due_at' => 'datetime',
    ];

    public function shelter(): BelongsTo
    {
        return $this->belongsTo(Shelter::class, 'shelter_id', 'shelter_id');
    }

    public function volunteer(): BelongsTo
    {
        return $this->belongsTo(Volunteer::class, 'volunteer_id', 'volunteer_id');
    }
}
