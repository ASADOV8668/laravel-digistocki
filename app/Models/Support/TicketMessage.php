<?php

namespace App\Models\Support;

use Illuminate\Database\Eloquent\Model;

class TicketMessage extends Model
{
    protected $table = 'support_ticket_messages';

    protected $guarded = ['id'];
}
