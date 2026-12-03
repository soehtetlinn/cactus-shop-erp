<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One planned post in the content calendar. */
class ContentPost extends Model
{
    public const CHANNELS = ['tiktok' => 'TikTok', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'line' => 'LINE', 'telegram' => 'Telegram', 'shopee' => 'Shopee', 'lazada' => 'Lazada', 'website' => 'Website'];

    public const STATUSES = ['idea' => 'Idea', 'draft' => 'Draft', 'scheduled' => 'Scheduled', 'published' => 'Published'];

    protected $fillable = ['publish_on', 'channel', 'product_id', 'title', 'caption', 'status', 'url'];

    protected $attributes = ['status' => 'idea'];

    protected $casts = ['publish_on' => 'date'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
