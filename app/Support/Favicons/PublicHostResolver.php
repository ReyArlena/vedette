<?php

namespace App\Support\Favicons;

/**
 * Decides whether a host may be fetched from the server. Favicons come from
 * addresses typed into the panel, so anything that is not on the public
 * internet (localhost, private and reserved ranges, hosts that do not
 * resolve) is refused.
 */
class PublicHostResolver
{
    /**
     * The public IP address to connect to for this host, or null when the
     * host must not be fetched.
     */
    public function resolve(string $host): ?string
    {
        $host = strtolower(trim($host, '[] '));

        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost')) {
            return null;
        }

        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : $this->lookup($host);

        if ($addresses === []) {
            return null;
        }

        // Every address must be public: a host that also answers on a
        // private address could be steered there on the real request.
        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return null;
            }
        }

        return $addresses[0];
    }

    /**
     * @return list<string>
     */
    protected function lookup(string $host): array
    {
        $ipv4 = gethostbynamel($host) ?: [];
        $ipv6 = array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6');

        return array_values(array_filter([...$ipv4, ...$ipv6], 'is_string'));
    }
}
