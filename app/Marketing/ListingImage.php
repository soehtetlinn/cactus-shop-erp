<?php

namespace App\Marketing;

use App\Models\Product;
use App\Models\Setting;
use GdImage;
use Illuminate\Support\Facades\Storage;

/**
 * Marketplace product cards made with GD: square 1:1 (1080×1080) and vertical 9:16 (1080×1920).
 * Product photo on a brand background (or an optional AI scene), Thai title, ฿ price, old price struck through,
 * and the brand name only (Setting shop_name) — never a person's name.
 */
class ListingImage
{
    public const FORMATS = ['square' => [1080, 1080], 'story' => [1080, 1920]];

    private const FONT_GLOBS = [
        '/usr/share/fonts/opentype/tlwg/Loma-Bold.otf', '/usr/share/fonts/truetype/tlwg/Loma-Bold.ttf',
        '/usr/share/fonts/opentype/tlwg/Loma.otf', '/usr/share/fonts/truetype/tlwg/Loma.ttf',
        '/usr/share/fonts/*/tlwg/Kinnari-Bold.*', '/usr/share/fonts/*/tlwg/*.?tf',
        '/usr/share/fonts/truetype/noto/NotoSansThai*.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
    ];

    public static function font(): ?string
    {
        $custom = config('services.listing_font');
        if ($custom && is_file($custom)) {
            return $custom;
        }
        foreach (self::FONT_GLOBS as $g) {
            foreach (glob($g) ?: [] as $f) {
                return $f;
            }
        }

        return null;
    }

    /**
     * Build both cards (and the AI scene if enabled), store them on the public disk and on the product.
     *
     * @return array<string, string> format => storage path
     */
    public function generate(Product $product, bool $withScene = true): array
    {
        $font = self::font() ?? throw new \RuntimeException('No font found for listing images: install fonts-thai-tlwg or set LISTING_FONT_PATH.');
        $disk = Storage::disk('public');

        $photo = $this->photo($product);
        $paths = [];
        $scene = null;

        if ($withScene && SceneGenerator::enabled()) {
            $bytes = rescue(fn () => app(SceneGenerator::class)->generate($product->category), null);
            if ($bytes && ($scene = @imagecreatefromstring($bytes))) {
                $paths['scene'] = "products/cards/{$product->id}-scene.jpg";
                $disk->put($paths['scene'], $this->jpeg($scene));
            }
        }

        foreach (self::FORMATS as $format => [$w, $h]) {
            $img = $this->card($product, $photo, $scene, $w, $h, $font);
            $paths[$format] = "products/cards/{$product->id}-{$format}.jpg";
            $disk->put($paths[$format], $this->jpeg($img));
        }

        $product->forceFill(['listing_images' => $paths])->saveQuietly();

        return $paths;
    }

    private function photo(Product $product): ?GdImage
    {
        $disk = Storage::disk('public');
        foreach ($product->photoList() as $path) {
            if (str_starts_with($path, 'http')) {
                continue; // remote links are not fetched
            }
            if ($disk->exists($path) && ($img = @imagecreatefromstring($disk->get($path)))) {
                return $img;
            }
        }

        return null;
    }

    private function card(Product $product, ?GdImage $photo, ?GdImage $scene, int $w, int $h, string $font): GdImage
    {
        $img = imagecreatetruecolor($w, $h);
        imagealphablending($img, true);
        [$r, $g, $b] = self::rgb((string) Setting::get('brand_color', '#14532d'));
        $white = imagecolorallocate($img, 255, 255, 255);
        $ink = imagecolorallocate($img, 31, 41, 55);
        $muted = imagecolorallocate($img, 120, 120, 120);
        $accent = imagecolorallocate($img, 220, 38, 38);

        // Background: AI scene (cover) or brand gradient.
        if ($scene) {
            $this->cover($img, $scene, 0, 0, $w, $h);
        } else {
            for ($y = 0; $y < $h; $y++) {
                $t = $y / $h;
                $c = imagecolorallocate($img, (int) ($r + (255 - $r) * $t * 0.25), (int) ($g + (255 - $g) * $t * 0.25), (int) ($b + (255 - $b) * $t * 0.25));
                imageline($img, 0, $y, $w, $y, $c);
            }
        }

        $story = $h > $w;
        $pad = 60;
        $brandH = 110;
        $infoH = $story ? 520 : 300;
        $photoBox = [$pad, $brandH, $w - 2 * $pad, $h - $brandH - $infoH - 20];

        // Brand name (top)
        $brand = (string) Setting::get('shop_name', 'Cactus Shop');
        $this->text($img, $brand, $font, 40, $pad, 75, $white);

        // Photo on a white rounded card, kept unchanged (contain, no crop).
        $this->roundedRect($img, $photoBox[0], $photoBox[1], $photoBox[2], $photoBox[3], 36, $white);
        if ($photo) {
            $this->contain($img, $photo, $photoBox[0] + 24, $photoBox[1] + 24, $photoBox[2] - 48, $photoBox[3] - 48);
        }

        // Info panel
        $y0 = $h - $infoH;
        $this->roundedRect($img, $pad, $y0, $w - 2 * $pad, $infoH - $pad, 36, $white);
        $title = trim((string) ($product->seo_title ?: $product->name));
        $size = $story ? 52 : 42;
        $lines = $this->wrap($title, $font, $size, $w - 2 * $pad - 80, $story ? 4 : 2);
        $y = $y0 + 30 + $size;
        foreach ($lines as $line) {
            $this->text($img, $line, $font, $size, $pad + 40, $y, $ink);
            $y += (int) ($size * 1.45);
        }

        $price = (float) $product->variants()->where('active', true)->min('sell_price');
        if ($price > 0) {
            $py = $y0 + $infoH - $pad - 45;
            $label = '฿'.number_format($price, 0);
            $box = $this->text($img, $label, $font, $story ? 96 : 76, $pad + 40, $py, $accent);
            $old = (float) $product->compare_at_price;
            if ($old > $price) {
                $ox = $box[2] + 40;
                $oldLabel = '฿'.number_format($old, 0);
                $ob = $this->text($img, $oldLabel, $font, $story ? 48 : 40, $ox, $py, $muted);
                imagesetthickness($img, 4);
                imageline($img, $ob[0] - 4, (int) (($ob[1] + $ob[5]) / 2), $ob[2] + 4, (int) (($ob[1] + $ob[5]) / 2), $muted);
                imagesetthickness($img, 1);
            }
        }

        return $img;
    }

    /** Draw text; returns imagettftext's bounding box. */
    private function text(GdImage $img, string $text, string $font, int $size, int $x, int $y, int $color): array
    {
        return imagettftext($img, $size * 0.75, 0, $x, $y, $color, $font, $text) ?: [$x, $y, $x, $y, $x, $y, $x, $y];
    }

    /** Wrap by width. Thai has no spaces between words, so long runs are split by characters. */
    private function wrap(string $text, string $font, int $size, int $maxW, int $maxLines): array
    {
        $width = fn (string $s) => ($b = imagettfbbox($size * 0.75, 0, $font, $s)) ? abs($b[2] - $b[0]) : 0;
        $lines = [];
        $line = '';
        foreach (preg_split('/(\s+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE) as $word) {
            if ($width($line.$word) <= $maxW) {
                $line .= $word;

                continue;
            }
            if (trim($line) !== '') {
                $lines[] = trim($line);
                $line = '';
            }
            foreach (mb_str_split(ltrim($word)) as $ch) {
                if ($width($line.$ch) > $maxW && $line !== '') {
                    $lines[] = $line;
                    $line = '';
                }
                $line .= $ch;
            }
        }
        if (trim($line) !== '') {
            $lines[] = trim($line);
        }
        if (count($lines) > $maxLines) {
            $lines = array_slice($lines, 0, $maxLines);
            $lines[$maxLines - 1] = rtrim(mb_substr($lines[$maxLines - 1], 0, max(1, mb_strlen($lines[$maxLines - 1]) - 1))).'…';
        }

        return $lines;
    }

    private function contain(GdImage $dst, GdImage $src, int $x, int $y, int $w, int $h): void
    {
        $sw = imagesx($src);
        $sh = imagesy($src);
        $scale = min($w / $sw, $h / $sh);
        $nw = (int) round($sw * $scale);
        $nh = (int) round($sh * $scale);
        imagecopyresampled($dst, $src, $x + intdiv($w - $nw, 2), $y + intdiv($h - $nh, 2), 0, 0, $nw, $nh, $sw, $sh);
    }

    private function cover(GdImage $dst, GdImage $src, int $x, int $y, int $w, int $h): void
    {
        $sw = imagesx($src);
        $sh = imagesy($src);
        $scale = max($w / $sw, $h / $sh);
        $cw = (int) round($w / $scale);
        $ch = (int) round($h / $scale);
        imagecopyresampled($dst, $src, $x, $y, intdiv($sw - $cw, 2), intdiv($sh - $ch, 2), $w, $h, $cw, $ch);
    }

    private function roundedRect(GdImage $img, int $x, int $y, int $w, int $h, int $r, int $color): void
    {
        imagefilledrectangle($img, $x + $r, $y, $x + $w - $r, $y + $h, $color);
        imagefilledrectangle($img, $x, $y + $r, $x + $w, $y + $h - $r, $color);
        foreach ([[$x + $r, $y + $r], [$x + $w - $r, $y + $r], [$x + $r, $y + $h - $r], [$x + $w - $r, $y + $h - $r]] as [$cx, $cy]) {
            imagefilledellipse($img, $cx, $cy, 2 * $r, 2 * $r, $color);
        }
    }

    private function jpeg(GdImage $img): string
    {
        ob_start();
        imagejpeg($img, null, 88);

        return (string) ob_get_clean();
    }

    public static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (! preg_match('/^[0-9a-f]{6}$/i', $hex)) {
            $hex = '14532d';
        }

        return array_map('hexdec', str_split($hex, 2));
    }
}
