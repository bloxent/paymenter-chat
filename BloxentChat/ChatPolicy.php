<?php

namespace Paymenter\Extensions\Others\BloxentChat;

use App\Models\User;

class ChatPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('admin.bxchat.view');
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('admin.bxchat.update');
    }

    public function update(User $user): bool
    {
        return $this->create($user);
    }

    public function delete(User $user): bool
    {
        return $this->create($user);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
