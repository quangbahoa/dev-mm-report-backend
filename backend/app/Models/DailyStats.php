<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyStats extends Model
{
    protected $table = 'daily_stats';
    protected $guarded = [];
    public $timestamps = false;
}
