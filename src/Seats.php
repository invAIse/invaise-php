<?php

declare(strict_types=1);

namespace Invaise;

use Invaise\Http\Transport;

/** Seat occupancy for products sold per seat (Licence API credentials). invaise #764 */
final class Seats
{
    public function __construct(private readonly Transport $transport, private readonly \Closure $bearer)
    {
    }

    /**
     * Lets a user in (a returning user is always let in). Throws ApiException 409 no_seats_available when all
     * seats are taken; 400 license_not_active / not_seats_based; 404 not_found.
     *
     * @param string $occupantId a stable id of the person (an e-mail address, not a session id)
     * @return array<string, mixed> occupied, seats_purchased, seats_occupied, product_id, product_code
     */
    public function occupy(string $licenseKey, string $occupantId, ?string $occupantLabel = null, ?string $domain = null): array
    {
        $body = array_filter(['license_key' => $licenseKey, 'occupant_id' => $occupantId, 'occupant_label' => $occupantLabel, 'domain' => $domain], static fn ($v) => $v !== null);
        return $this->transport->request('POST', '/api/v1/license/seats/occupy', $this->bearer, [], $body);
    }

    /** Frees the seat of this occupant (always succeeds). @return array<string, mixed> */
    public function release(string $licenseKey, string $occupantId): array
    {
        return $this->transport->request('DELETE', '/api/v1/license/seats/occupy/' . rawurlencode($occupantId), $this->bearer, ['license_key' => $licenseKey]);
    }

    /** Who holds a seat. @return array<string, mixed> seats_purchased, seats_occupied, product_id, product_code, occupants */
    public function list(string $licenseKey): array
    {
        return $this->transport->request('GET', '/api/v1/license/seats', $this->bearer, ['license_key' => $licenseKey]);
    }
}
