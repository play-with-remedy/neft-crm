<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\User;

class TaskPolicy
{
    public function viewAny(?User $user): bool
    {
        return $user?->isSuperAdmin() ?? false;
    }

    public function view(?User $user, Task $task): bool
    {
        return $this->viewAny($user);
    }

    public function create(?User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(?User $user, Task $task): bool
    {
        return $this->viewAny($user);
    }

    public function archive(?User $user, Task $task): bool
    {
        return $this->viewAny($user);
    }

    public function restore(?User $user, Task $task): bool
    {
        return $this->viewAny($user);
    }
}
