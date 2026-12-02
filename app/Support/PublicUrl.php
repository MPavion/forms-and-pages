<?php

namespace App\Support;

use Closure;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Guard for every web address that comes from a client or the open web.
 *
 * The server also runs private services (n8n, Mautic, Leads), so we only send webhooks to
 * public addresses. Without this check, someone could type an internal address into a
 * "website" box and make our server fetch it for them. So we only ever fetch
 * http/https pages on the normal web ports whose host resolves to public
 * internet addresses, and we re-check every redirect.
 */
class PublicUrl
{
    public const MAX_REDIRECTS = 5;

    /** Swappable in tests so they never depend on real DNS. */
    public static ?Closure $resolver = null;

    /** Throws when the address is not a plain public web address. */
    public static function assert(string $url): void
    {
        $parts = parse_url(trim($url));
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new RuntimeException('Only http and https web addresses can be read.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('Web addresses with a username or password cannot be read.');
        }
        if (isset($parts['port']) && ! in_array((int) $parts['port'], [80, 443], true)) {
            throw new RuntimeException('Only the standard web ports can be read.');
        }

        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.internal') || str_ends_with($host, '.local')) {
            throw new RuntimeException('That address points to a private network and cannot be read.');
        }

        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::resolve($host);
        if ($addresses === []) {
            throw new RuntimeException('Could not find the website '.$host.'.');
        }
        foreach ($addresses as $ip) {
            if (! self::isPublicIp($ip)) {
                throw new RuntimeException('That address points to a private network and cannot be read.');
            }
        }
    }

    public static function isAllowed(?string $url): bool
    {
        if (! $url) {
            return false;
        }
        try {
            self::assert($url);

            return true;
        } catch (RuntimeException) {
            return false;
        }
    }

    /**
     * GET a page, checking the first address and every redirect hop.
     *
     * @param  array<string, string>  $headers
     */
    public static function get(string $url, int $timeout = 30, array $headers = []): Response
    {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            self::assert($url);
            $response = Http::timeout($timeout)->withHeaders($headers)
                ->withOptions(['allow_redirects' => false])->get($url);

            $next = $response->redirect() ? (string) $response->header('Location') : '';
            if ($next === '') {
                return $response;
            }
            $url = self::absolute($url, $next);
        }

        throw new RuntimeException('Too many redirects.');
    }

    public static function isPublicIp(string $ip): bool
    {
        // IPv4 written inside IPv6 (::ffff:10.0.0.1) must be judged as the IPv4 address.
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $m)) {
            $ip = $m[1];
        }
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        // Ranges PHP's filter does not cover: carrier-grade NAT, link-local IPv6, unique-local IPv6.
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $long = ip2long($ip);

            return ! ($long >= ip2long('100.64.0.0') && $long <= ip2long('100.127.255.255'));
        }
        $first = strtolower(substr($ip, 0, 4));

        return ! (str_starts_with($first, 'fe8') || str_starts_with($first, 'fe9')
            || str_starts_with($first, 'fea') || str_starts_with($first, 'feb')
            || str_starts_with($first, 'fc') || str_starts_with($first, 'fd'));
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        if (self::$resolver) {
            return array_values((self::$resolver)($host));
        }
        $ips = gethostbynamel($host) ?: [];
        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
            if (! empty($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        return array_values(array_unique($ips));
    }

    private static function absolute(string $base, string $location): string
    {
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }
        $p = parse_url($base);
        $root = ($p['scheme'] ?? 'https').'://'.($p['host'] ?? '').(isset($p['port']) ? ':'.$p['port'] : '');
        if (str_starts_with($location, '//')) {
            return ($p['scheme'] ?? 'https').':'.$location;
        }
        if (str_starts_with($location, '/')) {
            return $root.$location;
        }
        $dir = isset($p['path']) ? preg_replace('#/[^/]*$#', '/', $p['path']) : '/';

        return $root.$dir.$location;
    }
}
