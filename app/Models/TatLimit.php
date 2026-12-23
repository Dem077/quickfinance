<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TatLimit extends Model
{
    protected $fillable = [
        'form',
        'status',
        'days',
    ];

    protected $casts = [
        'days' => 'integer',
    ];
}
