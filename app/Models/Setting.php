<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = [
        'id',
        'shop_name',
        'contact_phone',
        'address',
        'gcash_name',
        'gcash_number',
        'gcash_qr_image',
        'payment_cod_enabled',
        'payment_gcash_enabled',
        'payment_card_enabled',
        'low_stock_threshold',
    ];

    protected function casts(): array
    {
        return [
            'payment_cod_enabled' => 'boolean',
            'payment_gcash_enabled' => 'boolean',
            'payment_card_enabled' => 'boolean',
            'low_stock_threshold' => 'integer',
            'updated_at' => 'datetime',
        ];
    }

    public static function current(): self
    {
        return static::query()->find(1) ?? new self([
            'id' => 1,
            'shop_name' => 'Jmotor Apparel',
            'contact_phone' => '09170000000',
            'address' => '123 Rider Ave, Cabaluay, Zamboanga City, 7000',
            'gcash_name' => 'Jmotor Apparel',
            'gcash_number' => '09170000000',
            'payment_cod_enabled' => true,
            'payment_gcash_enabled' => true,
            'payment_card_enabled' => true,
            'low_stock_threshold' => 5,
        ]);
    }
}
