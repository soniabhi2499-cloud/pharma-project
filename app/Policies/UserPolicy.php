<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Auth\Access\Response;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permissions::USERS_MANAGE);
    }

    public function create(User $actor): bool
    {
        return $actor->can(Permissions::USERS_MANAGE);
    }

    public function update(User $actor, User $target): Response
    {
        // Users of another workspace are reported as missing, so their existence is not disclosed.
        if ($actor->workspace_id !== $target->workspace_id) {
            return Response::denyAsNotFound();
        }

        return $actor->can(Permissions::USERS_MANAGE) ? Response::allow() : Response::deny();
    }

    public function toggleStatus(User $actor, User $target): Response
    {
        $response = $this->update($actor, $target);
        if ($response->denied()) {
            return $response;
        }

        return $actor->is($target)
            ? Response::deny(__('You cannot deactivate your own account.'))
            : Response::allow();
    }
}
