<?php

declare(strict_types=1);

namespace Invaise;

use Invaise\Exception\ConfigException;
use Invaise\Http\Transport;
use Invaise\Model\WebhookEvent;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * invaise/invaise-php: the official invAIse SDK for PHP (invaise #764).
 * Server-side only: every credential here is a secret. Never ship it in a plugin, app or page customers can read.
 *
 *     $invaise = new Invaise([
 *         'checkout_key' => '...', 'checkout_secret' => '...',   // Brands -> (brand) -> Checkout API
 *         'license_key' => 'lak_...', 'license_secret' => 'las_...', // Organisation -> Products & licences -> License API
 *         'api_key' => 'ivk_...',                                   // Organisation -> API
 *         'webhook_secret' => 'whsec_...',                          // Product line -> Webhook
 *     ]);
 */
final class Invaise
{
    public const VERSION = '0.1.0';
    public const DEFAULT_BASE_URL = 'https://app.invaise.com';

    public readonly Checkout $checkout;
    public readonly Licenses $licenses;
    public readonly Portal $portal;
    public readonly Rest $rest;
    private readonly Transport $transport;
    private readonly ?string $webhookSecret;

    /**
     * @param array{base_url?:string|null, checkout_key?:string|null, checkout_secret?:string|null, license_key?:string|null,
     *   license_secret?:string|null, api_key?:string|null, webhook_secret?:string|null, timeout?:float|int|null} $config
     * @param ClientInterface|null $httpClient any PSR-18 client; default: Guzzle (with `timeout`) when installed, else discovery
     */
    public function __construct(
        array $config = [],
        ?ClientInterface $httpClient = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
    ) {
        $timeout = (float) ($config['timeout'] ?? 15);
        if ($httpClient === null && class_exists(\GuzzleHttp\Client::class)) {
            $httpClient = new \GuzzleHttp\Client(['timeout' => $timeout, 'connect_timeout' => min($timeout, 10.0), 'http_errors' => false]);
        }
        $this->transport = new Transport((string) ($config['base_url'] ?? '') ?: self::DEFAULT_BASE_URL, $httpClient, $requestFactory, $streamFactory);

        $pair = static function (?string $key, ?string $secret, string $what, string $where): \Closure {
            return static function () use ($key, $secret, $what, $where): string {
                if ($key === null || $key === '' || $secret === null || $secret === '') {
                    throw new ConfigException("Set {$what}_key and {$what}_secret ({$where})");
                }
                return "{$key}:{$secret}";
            };
        };
        $license = $pair($config['license_key'] ?? null, $config['license_secret'] ?? null, 'license', 'Organisation -> Products & licences -> License API');
        $this->checkout = new Checkout($this->transport, $pair($config['checkout_key'] ?? null, $config['checkout_secret'] ?? null, 'checkout', 'Brands -> (brand) -> Checkout API'));
        $this->licenses = new Licenses($this->transport, $license);
        $this->portal = new Portal($this->transport, $license);
        $apiKey = $config['api_key'] ?? null;
        $this->rest = new Rest($this->transport, static function () use ($apiKey): string {
            if ($apiKey === null || $apiKey === '') {
                throw new ConfigException('Set api_key (ivk_..., Organisation -> API)');
            }
            return $apiKey;
        });
        $this->webhookSecret = $config['webhook_secret'] ?? null;
    }

    /** The same as ->checkout (handy with the Laravel facade: Invaise::checkout()->start([...])). */
    public function checkout(): Checkout
    {
        return $this->checkout;
    }

    /** The same as ->licenses (Invaise::licenses()->validate(...)). */
    public function licenses(): Licenses
    {
        return $this->licenses;
    }

    /** The same as ->portal. */
    public function portal(): Portal
    {
        return $this->portal;
    }

    /** The same as ->rest (Invaise::rest()->listInvoices([...])). */
    public function rest(): Rest
    {
        return $this->rest;
    }

    /**
     * The public status of a licence key, without credentials (GET /api/license/{key}/status): safe for desktop
     * apps and plugins that cannot keep a secret. Returns valid, status, product_id, product_code.
     *
     * @return array<string, mixed>
     */
    public function licenseStatus(string $licenseKey): array
    {
        return $this->transport->request('GET', '/api/license/' . rawurlencode($licenseKey) . '/status', null);
    }

    /** Verifies a webhook with the configured webhook_secret. */
    public function verifyWebhook(string $payload, ?string $signatureHeader, int $tolerance = Webhook::DEFAULT_TOLERANCE): bool
    {
        return Webhook::verify($payload, $signatureHeader, $this->webhookSecret(), $tolerance);
    }

    /** Verifies a webhook with the configured webhook_secret and returns the event (SignatureException otherwise). */
    public function constructWebhookEvent(string $payload, ?string $signatureHeader, int $tolerance = Webhook::DEFAULT_TOLERANCE): WebhookEvent
    {
        return Webhook::constructEvent($payload, $signatureHeader, $this->webhookSecret(), $tolerance);
    }

    private function webhookSecret(): string
    {
        if ($this->webhookSecret === null || $this->webhookSecret === '') {
            throw new ConfigException('Set webhook_secret (whsec_..., Product line -> Webhook)');
        }
        return $this->webhookSecret;
    }
}
