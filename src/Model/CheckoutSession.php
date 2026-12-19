<?php

declare(strict_types=1);

namespace Invaise\Model;

/** Answer of Checkout::start(). invaise #764 */
final class CheckoutSession
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public readonly string $checkoutUrl,
        public readonly string $checkoutToken,
        public readonly string $expiresAt,
        public readonly array $raw,
    ) {
    }

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        return new self((string) ($a['checkout_url'] ?? ''), (string) ($a['checkout_token'] ?? ''), (string) ($a['expires_at'] ?? ''), $a);
    }
}
