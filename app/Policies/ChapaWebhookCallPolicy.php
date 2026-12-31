<?php

namespace App\Policies;

use App\Models\ChapaWebhookCall;
use App\Models\User;

class ChapaWebhookCallPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canView($user);
    }

    public function view(User $user, ChapaWebhookCall $call): bool
    {
        return $this->canView($user);
    }

    public function reverify(User $user, ChapaWebhookCall $call): bool
    {
        return $user->is_active && $user->hasAnyRole(['super_admin', 'operations_manager']);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, ChapaWebhookCall $call): bool
    {
        return false;
    }

    public function delete(User $user, ChapaWebhookCall $call): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, ChapaWebhookCall $call): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, ChapaWebhookCall $call): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    private function canView(User $user): bool
    {
        return $user->is_active && $user->hasAnyRole([
            'super_admin', 'operations_manager', 'finance_auditor',
        ]);
    }
}
