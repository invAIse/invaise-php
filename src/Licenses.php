<?php

declare(strict_types=1);

namespace Invaise;

use Invaise\Http\Transport;
use Invaise\Model\LicenseCheck;

/**
 * Licence API (Organisation -> Products & licences -> License API, or a product line's own pair). invaise #764
 * `domain` is whatever identifies one installation to you (a hostname, a device id); send the same value every time.
 */
final class Licenses
{
    public readonly Seats $seats;

    public function __construct(private readonly Transport $transport, private readonly \Closure $bearer)
    {
        $this->seats = new Seats($transport, $bearer);
    }

    /**
     * Activates the key for one installation (once, when the customer enters the key). Calling it again for
     * the same domain does not use a second activation. An unknown key: valid false, status not_found.
     *
     * @param int[]|null $activityIds only accept keys of these products
     */
    public function activate(string $licenseKey, string $domain, ?array $activityIds = null): LicenseCheck
    {
        return LicenseCheck::fromArray($this->post('activate', $licenseKey, $domain, $activityIds));
    }

    /**
     * Checks the licence (for example once a day). Pass $domain = null for a SaaS product
     * ("licence check without domain activation"). Always check ->valid.
     *
     * @param int[]|null $activityIds
     */
    public function validate(string $licenseKey, ?string $domain = null, ?array $activityIds = null): LicenseCheck
    {
        return LicenseCheck::fromArray($this->post('validate', $licenseKey, $domain, $activityIds));
    }

    /**
     * Frees the activation of this domain. Returns the answer: success, activations_used, activations_limit
     * (success false, error not_found for an unknown key).
     *
     * @param int[]|null $activityIds
     * @return array<string, mixed>
     */
    public function deactivate(string $licenseKey, string $domain, ?array $activityIds = null): array
    {
        return $this->post('deactivate', $licenseKey, $domain, $activityIds);
    }

    /**
     * Changes the number of users the customer pays for (only the product line's own credential, when the product
     * allows it). $mode: "raise" or "set_for_next_invoice". Refusals throw ApiException (mode_not_allowed, ...).
     *
     * @return array<string, mixed> previous_quantity, quantity, seats_now, pending_quantity, effective, effective_date, ...
     */
    public function setQuantity(string $licenseKey, int $quantity, string $mode, string $idempotencyKey, ?string $reason = null): array
    {
        $body = ['license_key' => $licenseKey, 'quantity' => $quantity, 'mode' => $mode, 'idempotency_key' => $idempotencyKey];
        if ($reason !== null) {
            $body['reason'] = $reason;
        }
        return $this->transport->request('POST', '/api/v1/license/quantity', $this->bearer, [], $body);
    }

    /**
     * @param int[]|null $activityIds
     * @return array<string, mixed>
     */
    private function post(string $action, string $licenseKey, ?string $domain, ?array $activityIds): array
    {
        $body = ['license_key' => $licenseKey];
        if ($domain !== null && $domain !== '') {
            $body['domain'] = $domain;
        }
        if ($activityIds !== null) {
            $body['activity_ids'] = array_values($activityIds);
        }
        return $this->transport->request('POST', "/api/v1/license/{$action}", $this->bearer, [], $body, [404]);
    }
}
