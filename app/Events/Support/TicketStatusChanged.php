<?php

namespace App\Events\Support;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class TicketStatusChanged implements ShouldDispatchAfterCommit
{
    public function __construct(
        public readonly int $ticketId,
        public readonly int $actorId,
        public readonly string $previous,
        public readonly string $current,
    ) {}
}
