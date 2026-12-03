<?php

namespace App\Sourcing;

use Illuminate\Support\Str;

/** Turns common 1688 option names / values (Chinese) into English for SKUs and labels. */
class AttributeTranslator
{
    public const NAMES = [
        '颜色' => 'Color', '颜色分类' => 'Color', '主要颜色' => 'Color', '色号' => 'Color',
        '尺码' => 'Size', '尺寸' => 'Size', '码数' => 'Size', '鞋码' => 'Size', '大小' => 'Size',
        '规格' => 'Spec', '型号' => 'Model', '款式' => 'Style', '容量' => 'Capacity', '套餐' => 'Set', '材质' => 'Material',
    ];

    public const VALUES = [
        '黑色' => 'Black', '白色' => 'White', '灰色' => 'Gray', '浅灰色' => 'Light gray', '深灰色' => 'Dark gray',
        '红色' => 'Red', '酒红色' => 'Wine', '蓝色' => 'Blue', '浅蓝色' => 'Light blue', '天蓝色' => 'Sky blue',
        '藏青色' => 'Navy', '藏蓝色' => 'Navy', '深蓝色' => 'Navy', '绿色' => 'Green', '军绿色' => 'Army green',
        '墨绿色' => 'Dark green', '黄色' => 'Yellow', '粉色' => 'Pink', '粉红色' => 'Pink', '紫色' => 'Purple',
        '卡其色' => 'Khaki', '米色' => 'Beige', '米白色' => 'Off white', '杏色' => 'Apricot', '咖啡色' => 'Coffee',
        '棕色' => 'Brown', '橙色' => 'Orange', '银色' => 'Silver', '金色' => 'Gold', '透明' => 'Clear', '花色' => 'Pattern',
        '均码' => 'Free size', '常规' => 'Regular', '加大' => 'Plus',
    ];

    public function name(string $name): string
    {
        $name = trim($name);

        return self::NAMES[$name] ?? $name;
    }

    public function value(string $value): string
    {
        $value = trim($value);
        if (isset(self::VALUES[$value])) {
            return self::VALUES[$value];
        }
        // "黑色【加绒】" style: translate the colour part, keep the rest
        foreach (self::VALUES as $cn => $en) {
            if (Str::startsWith($value, $cn)) {
                $rest = trim(Str::after($value, $cn), " \t【】()（）-");

                return trim($en.($rest !== '' ? ' '.$rest : ''));
            }
        }

        return $value;
    }

    /** Short SKU code: ascii letters/digits, max 6 chars; null when the value has none (e.g. Chinese). */
    public function code(string $translated): ?string
    {
        $code = Str::upper(preg_replace('/[^A-Za-z0-9]/', '', Str::ascii($translated)));

        return $code !== '' && preg_match('/^[\x20-\x7E]+$/', $translated) ? Str::limit($code, 6, '') : null;
    }
}
