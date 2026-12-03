<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Product template (Odoo-style). Sellable units are its variants. */
class Product extends Model
{
    protected $fillable = ['name', 'name_en', 'name_my', 'sku_prefix', 'category', 'description', 'description_en', 'description_my',
        'image_path', 'photos', 'listing_images', 'active', 'published', 'slug', 'compare_at_price', 'badge', 'sort',
        'url_tiktok', 'url_shopee', 'url_lazada', 'seo_title', 'seo_description', 'focus_keyword'];

    protected $attributes = ['published' => false, 'sort' => 0];

    protected $casts = ['active' => 'boolean', 'published' => 'boolean', 'photos' => 'array', 'listing_images' => 'array', 'compare_at_price' => 'decimal:2'];

    protected static function booted(): void
    {
        static::saving(function (Product $product) {
            if (blank($product->slug) && $product->published) {
                $product->slug = static::uniqueSlug($product->name_en ?: $product->sku_prefix ?: $product->name, $product->id);
            }
        });
    }

    public static function uniqueSlug(string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source) ?: 'product';
        $slug = $base;
        $i = 2;
        while (static::where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    public function scopeVisible($query)
    {
        return $query->where('active', true)->where('published', true);
    }

    /** All photo paths/URLs: main image first, then the gallery. */
    public function photoList(): array
    {
        return array_values(array_unique(array_filter([$this->image_path, ...($this->photos ?? [])])));
    }

    /** Turn a stored path or URL into a full public URL. */
    public static function publicUrl(?string $path, ?string $base = null): ?string
    {
        if (blank($path)) {
            return null;
        }
        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        return rtrim($base ?? config('app.url'), '/').'/storage/'.ltrim(Str::after($path, 'storage/'), '/');
    }

    /** Simple on-page SEO score (0–100) with tips. */
    public function seoReport(): array
    {
        $title = $this->seo_title ?: $this->name;
        $desc = (string) ($this->seo_description ?: Str::limit(strip_tags((string) $this->description), 160, ''));
        $kw = Str::lower((string) $this->focus_keyword);
        $checks = [
            'Has a focus keyword' => filled($kw),
            'Keyword in title' => filled($kw) && Str::contains(Str::lower($title), $kw),
            'Keyword in description' => filled($kw) && Str::contains(Str::lower($desc.' '.$this->description), $kw),
            'Title 20–70 characters' => mb_strlen($title) >= 20 && mb_strlen($title) <= 70,
            'Meta description 70–160 characters' => mb_strlen($desc) >= 70 && mb_strlen($desc) <= 160,
            'Description at least 300 characters' => mb_strlen(strip_tags((string) $this->description)) >= 300,
            'At least 3 photos' => count($this->photoList()) >= 3,
            'English name for the EN page' => filled($this->name_en),
            'Has a marketplace link' => filled($this->url_tiktok) || filled($this->url_shopee) || filled($this->url_lazada),
            'Has a category' => filled($this->category),
        ];
        $score = (int) round(100 * count(array_filter($checks)) / count($checks));

        return ['score' => $score, 'checks' => $checks];
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class);
    }

    public function skuBase(): string
    {
        return Str::upper($this->sku_prefix ?: 'P'.$this->getKey());
    }

    /**
     * Create one variant for every combination of the chosen attribute values.
     * Existing combinations are skipped. Returns the number created.
     *
     * @param  array<int, array<int>>  $valueIds  attribute id => [value ids]
     */
    public function generateVariants(array $valueIds, float $cost = 0, float $sellPrice = 0, ?int $weightG = null): int
    {
        $groups = collect($valueIds)
            ->map(fn ($ids) => ProductAttributeValue::with('attribute')->whereIn('id', (array) $ids)->orderBy('sort')->orderBy('id')->get())
            ->filter(fn (Collection $values) => $values->isNotEmpty())
            ->values();

        if ($groups->isEmpty()) {
            return 0;
        }

        $combos = [[]];
        foreach ($groups as $values) {
            $next = [];
            foreach ($combos as $combo) {
                foreach ($values as $value) {
                    $next[] = [...$combo, $value];
                }
            }
            $combos = $next;
        }

        $existing = $this->variants()->with('attributeValues')->get()
            ->map(fn (ProductVariant $v) => $v->attributeValues->pluck('id')->sort()->values()->implode(','))
            ->all();

        $created = 0;
        DB::transaction(function () use ($combos, $existing, $cost, $sellPrice, $weightG, &$created) {
            foreach ($combos as $combo) {
                $key = collect($combo)->pluck('id')->sort()->values()->implode(',');
                if (in_array($key, $existing, true)) {
                    continue;
                }

                $sku = $this->skuBase().'-'.collect($combo)->map->skuCode()->implode('-');
                $sku = ProductVariant::uniqueSku($sku);

                $variant = $this->variants()->create([
                    'sku' => $sku,
                    'variant_label' => collect($combo)->pluck('value')->implode(' / '),
                    'cost' => $cost,
                    'sell_price' => $sellPrice,
                    'weight_g' => $weightG,
                ]);
                $variant->attributeValues()->sync(collect($combo)->pluck('id'));
                $created++;
            }
        });

        return $created;
    }
}
