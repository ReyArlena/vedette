<?php

namespace App\Support\Favicons;

/**
 * An image fetched by FaviconFetcher.
 */
final readonly class Favicon
{
    public function __construct(
        public string $mimeType,
        public string $content,
        public string $sourceUrl,
    ) {}
}
