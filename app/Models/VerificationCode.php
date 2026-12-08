<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VerificationCode extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'phone',
        'code_hash',
        'expires_at',
        'attempts',
        'used',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'created_at' => 'datetime',
            'attempts' => 'integer',
            'used' => 'boolean',
        ];
    }
}
