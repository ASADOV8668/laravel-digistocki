<?php

namespace App\Models\Support;

use Illuminate\Database\Eloquent\Model;

class Article extends Model
{
    protected $table = 'support_articles';

    protected $guarded = ['id'];
}
