<?php

namespace App\Sourcing;

use App\Models\Listing;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductAttributeValue;
use App\Models\Setting;
use App\Models\SourcingCandidate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Phase B: find the sizes / colours (variants) of a product on 1688.
 *
 *  1. Get the offer data — fetch the 1688 page, or paste its page source / scraper JSON
 *     (1688 often shows a login or slider check to robots; we never try to get around it).
 *  2. Parse the option lists and per-SKU price / stock, translate common Chinese names.
 *  3. Save it as a "1688 match" (sourcing candidate).
 *  4. "Create variants" turns the chosen match into product variants with an estimated cost.
 */
class VariantDiscovery
{
    public function __construct(private Offer1688Parser $parser, private AttributeTranslator $tr) {}

    public function fetch(string $url): string
    {
        if (! preg_match('~^https://(detail|m)\.1688\.com/~', $url)) {
            throw new \RuntimeException('Use a 1688 product link like https://detail.1688.com/offer/123456789.html');
        }

        $response = Http::timeout(25)->withHeaders([
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36',
            'Accept-Language' => 'zh-CN,zh;q=0.9,en;q=0.8',
        ])->get($url);

        $body = (string) $response->body();
        if ($response->failed() || $this->looksBlocked($body)) {
            throw new \RuntimeException('1688 asked for a login or human check, so the page could not be read automatically. '
                .'Open the link in your browser, press Ctrl+U (view source), copy everything and paste it into "Page source".');
        }

        return $body;
    }

    public function looksBlocked(string $body): bool
    {
        return ! str_contains($body, 'skuProps') && ! str_contains($body, 'skuInfoMap')
            && (str_contains($body, 'login.1688.com') || str_contains($body, 'punish') || str_contains($body, 'nocaptcha')
                || str_contains($body, 'x5secdata') || strlen($body) < 2000);
    }

    /** Parse + translate + save as a sourcing candidate. */
    public function discover(?string $url, ?string $source = null, ?Listing $listing = null, ?Product $product = null): SourcingCandidate
    {
        $source = filled($source) ? $source : $this->fetch((string) $url);
        $offer = $this->parser->parse($source, $url);

        if (! $offer['attributes'] && ! $offer['skus']) {
            throw new \RuntimeException('No size / colour options were found in that page. Is it a 1688 product page?');
        }

        $attributes = [];
        foreach ($offer['attributes'] as $name => $values) {
            $attributes[] = [
                'source' => $name,
                'name' => $this->tr->name($name),
                'values' => array_map(fn ($v) => ['source' => $v, 'value' => $this->tr->value($v)], $values),
            ];
        }

        $offerId = $offer['offer_id'] ?? Offer1688Parser::offerIdFromUrl($url);
        $attrs = [
            'listing_id' => $listing?->id,
            'product_id' => $product?->id ?? $listing?->product_id,
            'photo_path' => $listing?->photo_path,
            'url' => $url ?: ($offerId ? "https://detail.1688.com/offer/{$offerId}.html" : null),
            'title' => $offer['title'],
            'shop' => $offer['shop'],
            'price_cny' => $offer['price_cny'],
            'raw_skus' => ['attributes' => $attributes, 'skus' => $offer['skus']],
        ];

        return $offerId
            ? SourcingCandidate::updateOrCreate(['offer_id' => $offerId, 'listing_id' => $listing?->id], $attrs)
            : SourcingCandidate::create($attrs);
    }

    /**
     * Create the variants of the candidate on a product.
     *
     * @param  array<int, string>|null  $only  limit to these translated values (null = all)
     * @return int number of variants created
     */
    public function createVariants(SourcingCandidate $candidate, Product $product, ?float $sellPrice = null, ?int $weightG = null, ?array $only = null): int
    {
        $data = $candidate->raw_skus ?? [];
        if (empty($data['attributes'])) {
            throw new \RuntimeException('This match has no size / colour data. Run "Find variants" first.');
        }

        $rate = (float) Setting::get('cny_rate', 5.3);
        $cargo = (float) Setting::get('cargo_thb_per_kg', 15);
        $landed = fn (?float $cny) => round(((float) ($cny ?? $candidate->price_cny ?? 0)) * $rate + ($weightG ? $weightG / 1000 * $cargo : 0), 2);

        return DB::transaction(function () use ($data, $product, $sellPrice, $weightG, $only, $landed, $candidate) {
            $valueIds = [];
            $lookup = []; // source attribute name => [source value => value id]
            foreach ($data['attributes'] as $sort => $attr) {
                $attribute = ProductAttribute::firstOrCreate(['name' => $attr['name']], ['sort' => 10 + $sort]);
                foreach ($attr['values'] as $i => $val) {
                    if ($only !== null && ! in_array($val['value'], $only, true)) {
                        continue;
                    }
                    $value = ProductAttributeValue::firstOrCreate(
                        ['product_attribute_id' => $attribute->id, 'value' => $val['value']],
                        ['code' => $this->tr->code($val['value']) ?? substr($attr['name'], 0, 1).($i + 1), 'sort' => $i],
                    );
                    $valueIds[$attribute->id][] = $value->id;
                    $lookup[$attr['source']][$val['source']] = $value->id;
                }
            }

            $created = $product->generateVariants($valueIds, $landed(null), (float) ($sellPrice ?? 0), $weightG);

            // Per-SKU cost from the 1688 price of that exact combination.
            $variants = $product->variants()->with('attributeValues')->get();
            foreach ($data['skus'] ?? [] as $sku) {
                if (empty($sku['price'])) {
                    continue;
                }
                $ids = collect($sku['props'])->map(fn ($v, $name) => $lookup[$name][$v] ?? null)->filter()->sort()->values()->all();
                $variant = $variants->first(fn ($v) => $v->attributeValues->pluck('id')->sort()->values()->all() === $ids);
                if ($variant && (float) $variant->cost == $landed(null)) {
                    $variant->update(['cost' => $landed((float) $sku['price'])]);
                }
            }

            $candidate->forceFill(['chosen' => true, 'product_id' => $product->id])->save();

            return $created;
        });
    }
}
