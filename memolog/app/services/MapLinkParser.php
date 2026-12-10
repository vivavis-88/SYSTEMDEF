<?php

declare(strict_types=1);

/**
 * Reads coordinates from what an admin copies out of Google Maps:
 *   - "10.9536, 123.3027"                     (right-click a spot -> click the numbers)
 *   - https://www.google.com/maps/place/.../@10.95,123.30,17z/data=!3d10.9536!4d123.3027
 *   - https://www.google.com/maps?q=10.9536,123.3027
 *   - https://maps.app.goo.gl/xxxx            (short share link; resolved by following its redirect)
 */
class MapLinkParser
{
    private const SHORT_HOSTS = ['maps.app.goo.gl', 'goo.gl', 'g.co'];
    private const GOOGLE_HOSTS = ['google.com', 'www.google.com', 'maps.google.com', 'google.com.ph', 'www.google.com.ph'];

    /** @return array{lat: float, lng: float}|null */
    public static function parse(string $input): ?array
    {
        $text = trim(html_entity_decode($input));
        if ($text === '') {
            return null;
        }
        $text = rawurldecode($text);

        // 1. The exact pin Google stores for a place beats the viewport centre (@lat,lng)
        if (preg_match('/!3d(-?\d{1,3}(?:\.\d+)?)!4d(-?\d{1,3}(?:\.\d+)?)/', $text, $m)) {
            return self::valid((float) $m[1], (float) $m[2]);
        }
        // 2. ?q= / ll= / query= / destination= / center=
        if (preg_match('/[?&](?:q|ll|query|destination|center|daddr)=(-?\d{1,3}(?:\.\d+)?)[,+ ]\s*(-?\d{1,3}(?:\.\d+)?)/', $text, $m)) {
            return self::valid((float) $m[1], (float) $m[2]);
        }
        // 3. /@lat,lng,zoom
        if (preg_match('/@(-?\d{1,3}(?:\.\d+)?),(-?\d{1,3}(?:\.\d+)?)/', $text, $m)) {
            return self::valid((float) $m[1], (float) $m[2]);
        }
        // 4. plain "lat, lng"
        if (preg_match('/^\(?\s*(-?\d{1,3}(?:\.\d+)?)\s*[,;\s]\s*(-?\d{1,3}(?:\.\d+)?)\s*\)?$/', $text, $m)) {
            return self::valid((float) $m[1], (float) $m[2]);
        }
        return null;
    }

    /** Like parse(), but also follows Google short links (best effort, whitelisted hosts only). */
    public static function parseOrResolve(string $input): ?array
    {
        $direct = self::parse($input);
        if ($direct !== null) {
            return $direct;
        }
        $url = trim($input);
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if (!preg_match('#^https://#i', $url) || !in_array($host, self::SHORT_HOSTS, true)) {
            return null;
        }
        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET', 'timeout' => 6, 'follow_location' => 0, 'ignore_errors' => true,
                'header' => "User-Agent: Mozilla/5.0 (MEMOLOG)\r\n",
            ],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        // Follow redirects by hand so every hop can be checked against the allowed hosts (no SSRF).
        for ($hop = 0; $hop < 5; $hop++) {
            @file_get_contents($url, false, $ctx, 0, 1);
            $next = null;
            foreach (($http_response_header ?? []) as $h) {
                if (stripos($h, 'Location:') === 0) {
                    $next = trim(substr($h, 9));
                }
            }
            if ($next === null) {
                return null;
            }
            if (str_starts_with($next, '/')) {
                $next = 'https://' . $host . $next;
            }
            $found = self::parse($next);
            if ($found !== null) {
                return $found;
            }
            $nextHost = strtolower((string) parse_url($next, PHP_URL_HOST));
            if (!preg_match('#^https://#i', $next) || !in_array($nextHost, array_merge(self::SHORT_HOSTS, self::GOOGLE_HOSTS), true)) {
                return null;
            }
            $url = $next;
            $host = $nextHost;
        }
        return null;
    }

    private static function valid(float $lat, float $lng): ?array
    {
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || ($lat == 0.0 && $lng == 0.0)) {
            return null;
        }
        return ['lat' => round($lat, 6), 'lng' => round($lng, 6)];
    }
}
