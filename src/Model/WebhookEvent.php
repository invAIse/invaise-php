<?php

declare(strict_types=1);

namespace Invaise\Model;

/**
 * One webhook delivery (invaise #764). Types: subscription.created, trial.ending, subscription.activated,
 * subscription.renewed, payment.failed, subscription.past_due, subscription.suspended, subscription.reactivated,
 * subscription.cancelled, subscription.ended, seats.changed, plan.changed, license.activated,
 * license.deactivated, webhook.test. New fields can appear: everything is in $raw.
 */
final class WebhookEvent
{
    /**
     * @param array<string, mixed>|null $subscription the state at the moment of the event
     * @param array<string, mixed>|null $license key, status, activation_limit, activations_used
     * @param array<string, mixed>|null $customer id, email, company_name, contact_name, language, country
     * @param array<string, mixed> $product id, product_code, name
     * @param array<string, mixed> $data event-specific extras (e.g. domain for licence events)
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly string $createdAt,
        public readonly bool $test,
        public readonly array $product,
        public readonly ?array $subscription,
        public readonly ?array $license,
        public readonly ?array $customer,
        public readonly array $data,
        public readonly array $raw,
    ) {
    }

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        $arr = static fn (string $k): ?array => isset($a[$k]) && is_array($a[$k]) ? $a[$k] : null;

        return new self(
            (string) ($a['id'] ?? ''),
            (string) ($a['type'] ?? ''),
            (string) ($a['created_at'] ?? ''),
            ($a['test'] ?? false) === true,
            $arr('product') ?? [],
            $arr('subscription'),
            $arr('license'),
            $arr('customer'),
            $arr('data') ?? [],
            $a,
        );
    }
}
