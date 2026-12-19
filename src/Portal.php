<?php

declare(strict_types=1);

namespace Invaise;

use Invaise\Http\Transport;

/** One-time signed-in customer portal links (a product line's own Licence API pair). invaise #764 */
final class Portal
{
    public function __construct(private readonly Transport $transport, private readonly \Closure $bearer)
    {
    }

    /**
     * Returns ['url' => ..., 'expires_at' => ...]. Redirect the customer there straight away: it works once and
     * for 5 minutes. Never e-mail it.
     *
     * @param string|null $section subscription, invoices, payment, seats or cancel
     * @param string|null $returnUrl https URL on one of the product line's "Allowed return hosts"
     * @return array<string, mixed>
     */
    public function createSession(string $licenseKey, ?string $section = null, ?string $returnUrl = null): array
    {
        $body = array_filter(['license_key' => $licenseKey, 'section' => $section, 'return_url' => $returnUrl], static fn ($v) => $v !== null);
        return $this->transport->request('POST', '/api/v1/portal/session', $this->bearer, [], $body);
    }
}
