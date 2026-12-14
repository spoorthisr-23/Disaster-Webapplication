<?php

namespace App\Models;

use App\Notifications\VolunteerResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Auth\Passwords\CanResetPassword as CanResetPasswordTrait;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements CanResetPassword
{
    /** @use HasFactory<UserFactory> */
    use CanResetPasswordTrait, HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'is_active',
        'organization_id',
        'shelter_id',
        'volunteer_id',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Organization that this user belongs to.
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'id');
    }

    public function shelter(): BelongsTo
    {
        return $this->belongsTo(Shelter::class, 'shelter_id', 'shelter_id');
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isOrganization(): bool
    {
        return $this->role === 'organization';
    }

    public function isCampAdmin(): bool
    {
        return in_array($this->role, ['camp_head', 'camp_admin'], true);
    }

    public function isVolunteer(): bool
    {
        return $this->role === 'volunteer';
    }

    /**
     * Linked volunteer profile for volunteer-role accounts.
     */
    public function volunteer(): HasOne
    {
        return $this->hasOne(Volunteer::class, 'user_id', 'id');
    }

    /**
     * Resolve volunteer record via user_id relation or legacy users.volunteer_id column.
     */
    public function resolveVolunteer(): ?Volunteer
    {
        if ($this->relationLoaded('volunteer') && $this->volunteer) {
            return $this->volunteer;
        }

        $linked = $this->volunteer()->first();
        if ($linked) {
            return $linked;
        }

        return $this->volunteer_id ? Volunteer::find($this->volunteer_id) : null;
    }

    /**
     * Dispatch the volunteer password reset email link notification.
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new VolunteerResetPasswordNotification($token));
    }
}
