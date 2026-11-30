<?php

namespace App\Models\Support;

use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    protected $table = 'support_categories';

    protected $guarded = ['id'];
}
