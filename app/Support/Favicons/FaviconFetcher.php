<?php

namespace App\Support\Favicons;

use DOMDocument;
use DOMElement;
use finfo;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Finds the favicon of a project's site. Domains are tried in order and the
 * first one with a working image wins: the icons the page names in its
 * <link> tags first, then /favicon.ico.
 *
 * The addresses come from the panel, so every request, including each
 * redirect hop, is checked by PublicHostResolver and pinned to the address
 * it approved.
 */
class FaviconFetcher
{
    /**
     * The largest image stored.
     */
    public const MAX_BYTES = 100 * 1024;

    protected const MAX_PAGE_BYTES = 1024 * 1024;

    protected const MAX_REDIRECTS = 3;

    protected const MIME_TYPES = ['image/png', 'image/x-icon', 'image/gif', 'image/jpeg', 'image/webp', 'image/svg+xml'];

    public function __construct(protected PublicHostResolver $hosts) {}

    /**
     * @param  list<string>  $domains  Hosts or URLs, as entered on the project.
     */
    public function fetch(array $domains): ?Favicon
    {
        foreach ($domains as $domain) {
            $pageUrl = str_contains($domain, '://') ? $domain : "https://{$domain}";

            foreach ($this->candidates($pageUrl) as $url) {
                $favicon = $this->image($url);

                if ($favicon !== null) {
                    return $favicon;
                }
            }
        }

        return null;
    }

    /**
     * Icon URLs to try for a site, best first.
     *
     * @return list<string>
     */
    protected function candidates(string $pageUrl): array
    {
        $candidates = [];
        $page = $this->get($pageUrl, self::MAX_PAGE_BYTES);

        if ($page !== null) {
            [$pageUrl, $response] = $page;

            if ($response->successful()) {
                $candidates = $this->iconLinks($response->body(), $pageUrl);
            }
        }

        $candidates[] = $this->resolve($pageUrl, '/favicon.ico');

        return array_values(array_unique(array_filter($candidates)));
    }

    /**
     * The hrefs of the page's icon links, "icon" before "apple-touch-icon".
     *
     * @return list<string|null>
     */
    protected function iconLinks(string $html, string $pageUrl): array
    {
        if (trim($html) === '') {
            return [];
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $icons = [];
        $touchIcons = [];

        foreach ($document->getElementsByTagName('link') as $link) {
            if (! $link instanceof DOMElement || trim($link->getAttribute('href')) === '') {
                continue;
            }

            $rel = preg_split('/\s+/', strtolower(trim($link->getAttribute('rel')))) ?: [];
            $url = $this->resolve($pageUrl, trim($link->getAttribute('href')));

            if (in_array('icon', $rel, true)) {
                $icons[] = $url;
            } elseif (array_intersect($rel, ['apple-touch-icon', 'apple-touch-icon-precomposed']) !== []) {
                $touchIcons[] = $url;
            }
        }

        return [...$icons, ...$touchIcons];
    }

    protected function image(string $url): ?Favicon
    {
        $result = $this->get($url, self::MAX_BYTES);

        if ($result === null) {
            return null;
        }

        [$url, $response] = $result;
        $body = $response->body();

        if (! $response->successful() || $body === '' || strlen($body) > self::MAX_BYTES) {
            return null;
        }

        $mimeType = $this->mimeType($body);

        return in_array($mimeType, self::MIME_TYPES, true) ? new Favicon($mimeType, $body, $url) : null;
    }

    /**
     * What the bytes are, whatever the server claimed.
     */
    protected function mimeType(string $body): string
    {
        $mimeType = (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($body);

        if ($mimeType === 'image/vnd.microsoft.icon') {
            return 'image/x-icon';
        }

        // SVG without an XML declaration is often reported as plain text.
        if (! str_starts_with($mimeType, 'image/') && preg_match('/^\s*(<\?xml[^>]*>\s*)?(<!--.*?-->\s*)*(<!DOCTYPE[^>]*>\s*)?<svg[\s>]/is', substr($body, 0, 2048)) === 1) {
            return 'image/svg+xml';
        }

        return $mimeType;
    }

    /**
     * GET a URL, following redirects by hand so every hop is checked.
     *
     * @return array{0: string, 1: Response}|null The final URL and its response.
     */
    protected function get(string $url, int $maxBytes): ?array
    {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $parts = parse_url($url);
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            $host = (string) ($parts['host'] ?? '');

            if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
                return null;
            }

            $address = $this->hosts->resolve($host);

            if ($address === null) {
                return null;
            }

            $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
            $pinned = str_contains($address, ':') ? "[{$address}]" : $address;

            try {
                $response = Http::connectTimeout(3)
                    ->timeout(5)
                    ->withUserAgent('Vedette favicon fetcher')
                    ->withOptions([
                        'allow_redirects' => false,
                        // Connect to the address that was just checked, not
                        // whatever the name resolves to a moment later.
                        'curl' => [CURLOPT_RESOLVE => [trim($host, '[]').":{$port}:{$pinned}"]],
                        'progress' => function (int $total, int $downloaded) use ($maxBytes): void {
                            if ($downloaded > $maxBytes) {
                                throw new RuntimeException('Response too large.');
                            }
                        },
                    ])
                    ->get($url);
            } catch (Throwable) {
                return null;
            }

            if (! $response->redirect() || $response->header('Location') === '') {
                return [$url, $response];
            }

            $next = $this->resolve($url, $response->header('Location'));

            if ($next === null) {
                return null;
            }

            $url = $next;
        }

        return null;
    }

    /**
     * An absolute URL for a link found at $baseUrl, or null when it is not
     * something that can be fetched (a data: URI, a broken link).
     */
    protected function resolve(string $baseUrl, string $link): ?string
    {
        try {
            $url = UriResolver::resolve(new Uri($baseUrl), new Uri($link));
        } catch (Throwable) {
            return null;
        }

        return in_array($url->getScheme(), ['http', 'https'], true) && $url->getHost() !== '' ? (string) $url->withFragment('') : null;
    }
}
