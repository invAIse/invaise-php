<?php

declare(strict_types=1);

namespace Invaise\Model;

/**
 * Answer of activate and validate (invaise #764). Always check $valid: a licence that is not valid is an answer,
 * not an exception ($status says why: expired, suspended, no_activations_left, not_activated_for_domain,
 * not_found, seller_inactive, ...). Every field of the answer is in $raw.
 */
final class LicenseCheck
{
    /**
     * @param array<string, mixed>|null $subscription id, status, renewal_date, trial_end, free_trial, commitment_months, commitment_end, cancel_at
     * @param array<string, mixed>|null $customer id, company_name, contact_name, email, language
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly bool $valid,
        public readonly ?string $status,
        public readonly ?int $activationsUsed,
        public readonly ?int $activationsLimit,
        public readonly ?int $productId,
        public readonly ?string $productCode,
        public readonly ?string $expiresAt,
        public readonly ?int $seatsPurchased,
        public readonly ?int $seatsOccupied,
        public readonly ?array $subscription,
        public readonly ?array $customer,
        public readonly array $raw,
    ) {
    }

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        $int = static fn (string $k): ?int => isset($a[$k]) && is_numeric($a[$k]) ? (int) $a[$k] : null;
        $str = static fn (string $k): ?string => isset($a[$k]) && is_scalar($a[$k]) ? (string) $a[$k] : null;

        return new self(
            ($a['valid'] ?? false) === true,
            $str('status'),
            $int('activations_used'),
            $int('activations_limit'),
            $int('product_id'),
            $str('product_code'),
            $str('expires_at'),
            $int('seats_purchased'),
            $int('seats_occupied'),
            isset($a['subscription']) && is_array($a['subscription']) ? $a['subscription'] : null,
            isset($a['customer']) && is_array($a['customer']) ? $a['customer'] : null,
            $a,
        );
    }

    /** The trial end date (YYYY-MM-DD) while the subscription is trialing, otherwise null. */
    public function trialEnd(): ?string
    {
        return $this->subscription['trial_end'] ?? null;
    }
}
