<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OpnamItem extends Model
{
    protected $fillable = [
        'opnam_id', 'tariff_id', 'work_category_name', 'work_type_name', 'material_spec_name', 'unit_name',
        'volume', 'unit_price', 'price_source', 'subtotal', 'description', 'sort_order', 'lokasi',
        'faktor', 'ketebalan', 'kompleksitas', 'catatan_tambahan',
        'faktor_ketebalan', 'faktor_kompleksitas',
    ];

    protected function casts(): array
    {
        return [
            'volume' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'faktor' => 'decimal:2',
            'faktor_ketebalan' => 'decimal:2',
            'faktor_kompleksitas' => 'decimal:2',
            'ketebalan' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function opnam(): BelongsTo
    {
        return $this->belongsTo(Opnam::class);
    }

    public function tariff(): BelongsTo
    {
        return $this->belongsTo(Tariff::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(OpnamAttachment::class);
    }
}
