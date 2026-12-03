<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdCampaign extends Model
{
    public const PLATFORMS = ['TikTok' => 'TikTok', 'Shopee' => 'Shopee', 'Lazada' => 'Lazada', 'Facebook' => 'Facebook', 'Google' => 'Google', 'LINE' => 'LINE'];

    protected $fillable = ['platform', 'name', 'product_id', 'start_on', 'end_on', 'budget', 'spend', 'revenue', 'impressions', 'clicks', 'orders', 'status', 'note'];

    protected $attributes = ['spend' => 0, 'revenue' => 0, 'impressions' => 0, 'clicks' => 0, 'orders' => 0, 'status' => 'active'];

    protected $casts = ['start_on' => 'date', 'end_on' => 'date', 'budget' => 'decimal:2', 'spend' => 'decimal:2', 'revenue' => 'decimal:2'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Return on ad spend (revenue ÷ spend). */
    public function getRoasAttribute(): ?float
    {
        return (float) $this->spend > 0 ? round((float) $this->revenue / (float) $this->spend, 2) : null;
    }

    public function getCtrAttribute(): ?float
    {
        return $this->impressions > 0 ? round(100 * $this->clicks / $this->impressions, 2) : null;
    }

    public function getCpaAttribute(): ?float
    {
        return $this->orders > 0 ? round((float) $this->spend / $this->orders, 2) : null;
    }
}
