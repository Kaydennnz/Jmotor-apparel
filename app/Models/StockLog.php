<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'variant_id',
        'changed_by',
        'old_stock',
        'new_stock',
        'reason',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'old_stock' => 'integer',
            'new_stock' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    public function changedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
