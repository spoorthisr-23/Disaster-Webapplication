<?php

namespace App\Policies;

use App\Models\SupplyRequest;
use App\Models\User;

class SupplyRequestPolicy
{
    /**
     * Only active Organization Admins can list their organization's camp supply requests.
     */
    public function viewAny(User $user): bool
    {
        return $user->isOrganization() && $user->is_active !== false && ! empty($user->organization_id);
    }

    /**
     * Only an Organization Admin owning the requesting camp (shelter.organization_id) may access it.
     */
    public function view(User $user, SupplyRequest $supplyRequest): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        $supplyRequest->loadMissing('shelter');

        return $supplyRequest->shelter !== null
            && $supplyRequest->shelter->organization_id !== null
            && (int) $supplyRequest->shelter->organization_id === (int) $user->organization_id;
    }

    public function approve(User $user, SupplyRequest $supplyRequest): bool
    {
        return $this->view($user, $supplyRequest);
    }

    public function reject(User $user, SupplyRequest $supplyRequest): bool
    {
        return $this->view($user, $supplyRequest);
    }

    public function fulfill(User $user, SupplyRequest $supplyRequest): bool
    {
        return $this->view($user, $supplyRequest);
    }
}
