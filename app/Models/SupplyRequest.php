<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplyRequest extends Model
{
    protected $table = 'supply_requests';

    protected $fillable = [
        'shelter_id',
        'requested_by',
        'reviewed_by',
        'status',
        'rejection_reason',
    ];

    public function shelter(): BelongsTo
    {
        return $this->belongsTo(Shelter::class, 'shelter_id', 'shelter_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by', 'id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by', 'id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SupplyRequestItem::class, 'supply_request_id', 'id');
    }
}
