<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ProductAttributeValue extends Model
{
    protected $fillable = ['product_attribute_id', 'value', 'code', 'sort'];

    public function attribute(): BelongsTo
    {
        return $this->belongsTo(ProductAttribute::class, 'product_attribute_id');
    }

    /** Short code used inside generated SKUs. */
    public function skuCode(): string
    {
        return Str::upper($this->code ?: Str::slug($this->value, ''));
    }
}
