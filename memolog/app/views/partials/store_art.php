<?php
/** Photo (or illustrated placeholder) for a store / product. JS swaps in the placeholder if the photo fails to load. */
if (!function_exists('store_art')) {
    function store_art(?string $imageUrl, ?string $category, string $class = ''): string
    {
        $icon = Establishment::categoryIconUrl($category);
        $tint = 'tint-' . basename($icon, '.svg');
        if ($imageUrl) {
            return '<span class="art ' . $tint . ' ' . htmlspecialchars($class) . '"><img class="art-photo" src="' . htmlspecialchars($imageUrl)
                . '" data-icon="' . htmlspecialchars($icon) . '" alt="" loading="lazy"></span>';
        }
        return '<span class="art is-ph ' . $tint . ' ' . htmlspecialchars($class) . '"><img class="art-ph" src="' . htmlspecialchars($icon) . '" alt=""></span>';
    }
}
