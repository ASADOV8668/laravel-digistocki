<?php

namespace App\Models\Support;

use Illuminate\Database\Eloquent\Model;

class Faq extends Model
{
    protected $table = 'support_faqs';

    protected $guarded = ['id'];
}
