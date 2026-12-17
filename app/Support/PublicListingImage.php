<?php

namespace App\Support;

final class PublicListingImage
{
    public const FALLBACK = 'web/images/listings/professional-images/1.png';

    /**
     * Bundled images used when a category/subcategory has no uploaded file.
     * Indexed by record id so Owl carousel clones keep a stable image per item.
     *
     * @return list<string>
     */
    public static function fallbacks(): array
    {
        return [
            'web/images/listings/professional-images/1.png',
            'web/images/listings/professional-images/2.png',
            'web/images/listings/professional-images/3.png',
            'web/images/listings/professional-images/4.png',
            'web/images/listings/professional-images/5.png',
            'web/images/listings/professional-images/6.png',
            'web/images/listings/professional-images/7.png',
            'web/images/listings/professional-images/8.png',
            'web/images/listings/professional-images/9.png',
            'web/images/listings/center-images/1.png',
            'web/images/listings/center-images/2.png',
            'web/images/listings/center-images/3.png',
            'web/images/listings/center-images/4.png',
            'web/images/listings/center-images/5.png',
            'web/images/listings/center-images/6.png',
            'web/images/listings/center-images/7.png',
            'web/images/listings/center-images/8.png',
            'web/images/listings/center-images/9.png',
            'web/images/listings/center-images/10.png',
        ];
    }

    public static function fallbackUrl(int $seed = 0): string
    {
        $fallbacks = self::fallbacks();
        $index = $seed > 0 ? ($seed - 1) % count($fallbacks) : 0;

        return asset($fallbacks[$index]);
    }

    public static function storedUrl(?string $path, int $seed = 0): string
    {
        if (filled($path)) {
            return asset('storage/'.$path);
        }

        return self::fallbackUrl($seed);
    }
}
