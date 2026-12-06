<?php

namespace App\Models\Support;

use Illuminate\Database\Eloquent\Model;

class CannedReply extends Model
{
    protected $table = 'support_replies';

    protected $guarded = ['id'];
}
