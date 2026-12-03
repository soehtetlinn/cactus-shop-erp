<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\Setting;
use App\Storefront\Catalog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Build the public static website (Thai by default, English toggle) into storefront-dist/.
 * Upload that folder to any static host (Netlify, Cloudflare Pages, GitHub Pages, Caddy …).
 */
#[Signature('storefront:build {--url= : Public base URL of the site (default: setting storefront_url)} {--out= : Output folder (default: storefront-dist)}')]
#[Description('Generate the static storefront website from published products')]
class BuildStorefront extends Command
{
    public function handle(): int
    {
        $out = $this->option('out') ?: base_path('storefront-dist');
        $base = rtrim((string) ($this->option('url') ?: Setting::get('storefront_url', '')), '/');

        File::deleteDirectory($out);
        File::ensureDirectoryExists($out.'/img');

        $catalog = app(Catalog::class)->build();
        $products = Product::visible()->get()->keyBy('id');

        // Copy local photos into the site so it works on any host.
        foreach ($catalog['products'] as &$item) {
            $product = $products[$item['id']] ?? null;
            $item['photos'] = $product ? $this->exportPhotos($product, $out) : [];
        }
        unset($item);

        $shop = $catalog['shop'];
        $common = ['shop' => $shop, 'base' => $base, 'year' => now()->year, 'categories' => $catalog['categories']];

        File::put($out.'/index.html', view('storefront.index', $common + ['products' => $catalog['products'], 'root' => './'])->render());

        foreach ($catalog['products'] as $item) {
            $dir = $out.'/p/'.$item['slug'];
            File::ensureDirectoryExists($dir);
            File::put($dir.'/index.html', view('storefront.product', $common + ['p' => $item, 'root' => '../../'])->render());
        }

        File::put($out.'/catalog.json', json_encode($catalog, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        File::put($out.'/robots.txt', "User-agent: *\nAllow: /\n".($base ? "Sitemap: {$base}/sitemap.xml\n" : ''));
        File::put($out.'/sitemap.xml', $this->sitemap($base, $catalog['products']));
        File::put($out.'/404.html', view('storefront.index', $common + ['products' => [], 'root' => '/', 'notFound' => true])->render());

        $this->info(count($catalog['products'])." product page(s) written to {$out}".($base ? " for {$base}" : ' (no base URL set: sitemap has relative links)'));

        return self::SUCCESS;
    }

    /** @return array<int, string> site-relative photo paths (img/…) or external URLs */
    private function exportPhotos(Product $product, string $out): array
    {
        $paths = [];
        foreach ($product->photoList() as $path) {
            if (Str::startsWith($path, ['http://', 'https://'])) {
                $paths[] = $path;

                continue;
            }
            $relative = ltrim(Str::after($path, 'storage/'), '/');
            if (Storage::disk('public')->exists($relative)) {
                $name = $product->id.'-'.Str::slug(pathinfo($relative, PATHINFO_FILENAME)).'.'.strtolower(pathinfo($relative, PATHINFO_EXTENSION));
                File::copy(Storage::disk('public')->path($relative), $out.'/img/'.$name);
                $paths[] = 'img/'.$name;
            }
        }

        return $paths;
    }

    private function sitemap(string $base, array $products): string
    {
        $loc = fn (string $path) => htmlspecialchars(($base ?: '').'/'.ltrim($path, '/'), ENT_XML1);
        $today = now()->toDateString();
        $urls = ["<url><loc>{$loc('')}</loc><lastmod>{$today}</lastmod><changefreq>daily</changefreq><priority>1.0</priority></url>"];
        foreach ($products as $p) {
            $urls[] = "<url><loc>{$loc('p/'.$p['slug'].'/')}</loc><lastmod>{$today}</lastmod><changefreq>weekly</changefreq><priority>0.8</priority></url>";
        }

        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n".implode("\n", $urls)."\n</urlset>\n";
    }
}
