<?php

namespace App\Policies;

use App\Models\Shelter;
use App\Models\User;

class ShelterPolicy
{
    /**
     * Organization Admin may list or create camps for their own active organization.
     */
    public function viewAny(User $user): bool
    {
        return $user->isOrganization() && $user->is_active !== false && ! empty($user->organization_id);
    }

    /**
     * Strict organization ownership: shelter must explicitly belong to the caller's organization_id.
     */
    public function view(User $user, Shelter $shelter): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        return $shelter->organization_id !== null
            && (int) $shelter->organization_id === (int) $user->organization_id;
    }

    public function update(User $user, Shelter $shelter): bool
    {
        return $this->view($user, $shelter);
    }

    public function assignCampAdmin(User $user, Shelter $shelter): bool
    {
        return $this->view($user, $shelter);
    }
}
