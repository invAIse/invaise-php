<?php

declare(strict_types=1);

namespace Invaise;

use Invaise\Exception\SignatureException;
use Invaise\Model\WebhookEvent;

/**
 * Webhook signature verification (invaise #764). invAIse signs every delivery with
 * `invaise-signature: t=<unix seconds>,v1=<hex HMAC-SHA256(secret, "<t>.<raw body>")>`.
 */
final class Webhook
{
    public const SIGNATURE_HEADER = 'invaise-signature';
    public const EVENT_ID_HEADER = 'invaise-event-id';
    public const EVENT_TYPE_HEADER = 'invaise-event-type';
    public const DEFAULT_TOLERANCE = 300;

    /**
     * True when $header is a valid, recent signature of $payload (the raw request body, exactly as received:
     * in Laravel $request->getContent(), in plain PHP file_get_contents('php://input')).
     */
    public static function verify(string $payload, ?string $header, string $secret, int $tolerance = self::DEFAULT_TOLERANCE, ?int $now = null): bool
    {
        try {
            self::assertValid($payload, $header, $secret, $tolerance, $now);
            return true;
        } catch (SignatureException) {
            return false;
        }
    }

    /**
     * Verifies the signature and returns the event; throws SignatureException when it is not valid.
     * Answer 2xx within 10 seconds and do slow work afterwards (a queued job).
     */
    public static function constructEvent(string $payload, ?string $header, string $secret, int $tolerance = self::DEFAULT_TOLERANCE, ?int $now = null): WebhookEvent
    {
        self::assertValid($payload, $header, $secret, $tolerance, $now);
        try {
            $data = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new SignatureException('The webhook body is not valid JSON');
        }
        if (!is_array($data)) {
            throw new SignatureException('The webhook body is not a JSON object');
        }
        return WebhookEvent::fromArray($data);
    }

    /** Computes a signature header, e.g. to test your own endpoint. */
    public static function sign(string $payload, string $secret, ?int $timestamp = null): string
    {
        $t = $timestamp ?? time();
        return "t={$t},v1=" . hash_hmac('sha256', "{$t}.{$payload}", $secret);
    }

    private static function assertValid(string $payload, ?string $header, string $secret, int $tolerance, ?int $now): void
    {
        if ($secret === '') {
            throw new SignatureException('No webhook signing secret given');
        }
        if ($header === null || $header === '') {
            throw new SignatureException('No ' . self::SIGNATURE_HEADER . ' header');
        }
        $t = null;
        $signatures = [];
        foreach (explode(',', $header) as $piece) {
            $kv = explode('=', $piece, 2);
            if (count($kv) !== 2) {
                continue;
            }
            [$k, $v] = [trim($kv[0]), trim($kv[1])];
            if ($k === 't' && $t === null) {
                $t = $v;
            } elseif ($k === 'v1') {
                $signatures[] = strtolower($v);
            }
        }
        if ($t === null || !ctype_digit($t) || $signatures === []) {
            throw new SignatureException('Malformed ' . self::SIGNATURE_HEADER . ' header');
        }
        if (abs(($now ?? time()) - (int) $t) > $tolerance) {
            throw new SignatureException('The webhook signature is too old (or the clock is off)');
        }
        $expected = hash_hmac('sha256', "{$t}.{$payload}", $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return;
            }
        }
        throw new SignatureException('The webhook signature does not match (wrong secret, or the body was changed)');
    }
}
