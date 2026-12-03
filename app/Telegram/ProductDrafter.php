<?php

namespace App\Telegram;

use App\Marketing\Gemini;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\StockMove;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Photo(s) + caption from the owner → DRAFT product (inactive, not on the website) waiting for Approve. */
class ProductDrafter
{
    public function __construct(private Telegram $tg) {}

    /** Selling price from cost using the highest platform fee and the target margin, rounded up to …9. */
    public static function suggestSell(float $cost): float
    {
        $fee = max((float) Setting::get('fee_tiktok', 0.17), (float) Setting::get('fee_shopee', 0.14), (float) Setting::get('fee_lazada', 0.13));
        $margin = (float) Setting::get('margin_target', 0.30);
        $raw = $cost / max(0.05, 1 - $fee - $margin);

        return (float) (ceil(($raw + 1) / 10) * 10 - 1);
    }

    /** @param  array<int, string>  $fileIds */
    public function create(array $fileIds, ?string $caption): Product
    {
        $info = CaptionParser::parse($caption);

        $photos = [];
        $firstBytes = null;
        foreach (array_slice($fileIds, 0, 10) as $fileId) {
            $bytes = $this->tg->download($fileId);
            if ($bytes === null) {
                continue;
            }
            $firstBytes ??= $bytes;
            $path = 'products/tg-'.now()->format('Ymd-His').'-'.Str::lower(Str::random(6)).'.jpg';
            Storage::disk('public')->put($path, $bytes);
            $photos[] = $path;
        }

        $ai = ['title_th' => '', 'description_th' => '', 'name_en' => '', 'name_my' => '', 'category' => ''];
        if (Gemini::enabled()) {
            $ai = rescue(fn () => app(Gemini::class)->draftListing((string) $caption, $firstBytes), $ai);
        }

        $cost = (float) ($info['cost'] ?? 0);
        $sell = $info['sell'] ?? ($cost > 0 ? self::suggestSell($cost) : 0.0);
        $name = $ai['title_th'] ?: ($info['name'] ?: 'Draft '.now()->format('Y-m-d H:i'));

        $product = DB::transaction(function () use ($name, $ai, $info, $photos, $cost, $sell) {
            $product = Product::create([
                'name' => Str::limit($name, 250, ''),
                'name_en' => $ai['name_en'] ?: null,
                'name_my' => $ai['name_my'] ?: null,
                'category' => $ai['category'] ?: null,
                'description' => trim($ai['description_th']."\n\n".($info['link'] ? "Source: {$info['link']}" : '')) ?: null,
                'image_path' => $photos[0] ?? null,
                'photos' => $photos,
                'active' => false,
                'published' => false,
            ]);

            if ($info['sizes']) {
                $size = ProductAttribute::firstOrCreate(['name' => 'Size']);
                $ids = collect($info['sizes'])->map(fn ($s) => $size->values()->firstOrCreate(['value' => $s])->id)->all();
                $product->generateVariants([$size->id => $ids], $cost, $sell);
            } else {
                $product->variants()->create(['sku' => ProductVariant::uniqueSku($product->skuBase()), 'cost' => $cost, 'sell_price' => $sell]);
            }

            return $product;
        });

        if ($info['stock']) {
            Cache::put("tg.draft.stock.{$product->id}", $info['stock'], now()->addDays(30));
        }

        return $product;
    }

    public function summary(Product $product): string
    {
        $e = [Telegram::class, 'e'];
        $v = $product->variants()->orderBy('id')->get();
        $stock = Cache::get("tg.draft.stock.{$product->id}");
        $first = $v->first();

        return "📝 <b>Draft ပစ္စည်း #{$product->id}</b>\n"
            .$e($product->name)."\n"
            .($product->name_my ? '🇲🇲 '.$e($product->name_my)."\n" : '')
            .($product->name_en ? '🇬🇧 '.$e($product->name_en)."\n" : '')
            .($product->category ? '📂 '.$e($product->category)."\n" : '')
            .'💰 ဝယ်ဈေး ฿'.number_format((float) $first?->cost, 0).' · ရောင်းဈေး ฿'.number_format((float) $first?->sell_price, 0)."\n"
            .'📐 '.$v->count().' variant: '.$e($v->pluck('sku')->implode(', '))."\n"
            .($stock ? "📦 လက်ကျန် {$stock} (Approve ရင် သွင်းမယ်)\n" : '')
            .'🖼 ပုံ '.count($product->photoList());
    }

    public function buttons(Product $product): array
    {
        return [[
            ['text' => '✅ Approve', 'callback_data' => "ok:{$product->id}"],
            ['text' => '🗑 မတင်တော့ဘူး', 'callback_data' => "del:{$product->id}"],
        ]];
    }

    /** Publish: active + on the website, and book the stock from the caption. */
    public function approve(Product $product): void
    {
        DB::transaction(function () use ($product) {
            $product->update(['active' => true, 'published' => true]);
            $stock = (int) Cache::pull("tg.draft.stock.{$product->id}", 0);
            $variants = $product->variants()->get();
            if ($stock > 0 && $variants->count() === 1) {
                StockMove::create([
                    'product_variant_id' => $variants[0]->id, 'qty' => $stock, 'type' => 'adjustment',
                    'reference' => 'Opening stock (Telegram)', 'unit_cost' => $variants[0]->cost,
                ]);
            }
        });
    }

    /** Delete a draft that was never approved. */
    public function discard(Product $product): bool
    {
        if ($product->active || $product->published) {
            return false;
        }
        DB::transaction(function () use ($product) {
            foreach ($product->variants as $v) {
                $v->attributeValues()->detach();
                $v->delete();
            }
            $product->delete();
        });
        Storage::disk('public')->delete($product->photos ?? []);
        Cache::forget("tg.draft.stock.{$product->id}");

        return true;
    }
}
