<?php

namespace App\Policies;

use App\Models\Support\Ticket;
use App\Models\User;

class TicketPolicy
{
    public function workQueue(User $user): bool
    {
        return $user->is_active && ($user->isAdmin() || ($user->support_operator && ! $user->isSeller()));
    }

    public function workOn(User $user, Ticket $ticket): bool
    {
        return $this->workQueue($user) && ($user->isAdmin() || (int) $ticket->operator_id === $user->id);
    }

    public function viewOwn(User $user, Ticket $ticket): bool
    {
        return $user->is_active && $ticket->ownedBy($user);
    }
}
