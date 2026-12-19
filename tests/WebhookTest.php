<?php

declare(strict_types=1);

namespace Invaise\Tests;

use Invaise\Exception\SignatureException;
use Invaise\Webhook;

final class WebhookTest extends TestCase
{
    private const SECRET = 'whsec_0123456789abcdef';
    private const T = 1765199112;
    // Signed by Node's crypto exactly as the invAIse server does (lib/product-webhooks.mjs); UTF-8 body.
    private const BODY = '{"id":"evt_1","type":"license.activated","api_version":"2026-12-08","data":{"domain":"shop.example.com"},"customer":{"company_name":"Bäckerei Müller €"}}';
    private const HEADER = 't=1765199112,v1=4eafc8c006980d0f5455e34045d1012e5efad9011d81f80be459ae33b5b69df8';

    public function testAcceptsTheServerSignature(): void
    {
        self::assertTrue(Webhook::verify(self::BODY, self::HEADER, self::SECRET, 300, self::T));
        self::assertTrue(Webhook::verify(self::BODY, self::HEADER, self::SECRET, 300, self::T + 299));
        self::assertSame(self::HEADER, Webhook::sign(self::BODY, self::SECRET, self::T));
    }

    public function testRefusesTamperingWrongSecretAgeAndGarbage(): void
    {
        self::assertFalse(Webhook::verify(self::BODY . ' ', self::HEADER, self::SECRET, 300, self::T));
        self::assertFalse(Webhook::verify(self::BODY, self::HEADER, 'whsec_other', 300, self::T));
        self::assertFalse(Webhook::verify(self::BODY, self::HEADER, self::SECRET, 300, self::T + 301));
        self::assertFalse(Webhook::verify(self::BODY, self::HEADER, self::SECRET, 300, self::T - 301));
        self::assertTrue(Webhook::verify(self::BODY, self::HEADER, self::SECRET, 900, self::T + 600));
        self::assertFalse(Webhook::verify(self::BODY, null, self::SECRET, 300, self::T));
        self::assertFalse(Webhook::verify(self::BODY, '', self::SECRET, 300, self::T));
        self::assertFalse(Webhook::verify(self::BODY, 'v1=abc', self::SECRET, 300, self::T));
        self::assertFalse(Webhook::verify(self::BODY, 't=abc,v1=00', self::SECRET, 300, self::T));
        self::assertFalse(Webhook::verify(self::BODY, self::HEADER, '', 300, self::T));
    }

    public function testASecondSignatureIsAccepted(): void
    {
        $v1 = explode(',', self::HEADER)[1];
        self::assertTrue(Webhook::verify(self::BODY, 't=' . self::T . ',v1=' . str_repeat('0', 64) . ',' . $v1, self::SECRET, 300, self::T));
    }

    public function testConstructEvent(): void
    {
        $e = Webhook::constructEvent(self::BODY, self::HEADER, self::SECRET, 300, self::T);
        self::assertSame('evt_1', $e->id);
        self::assertSame('license.activated', $e->type);
        self::assertSame('shop.example.com', $e->data['domain']);
        self::assertSame('Bäckerei Müller €', $e->raw['customer']['company_name']);
        self::assertNull($e->subscription);

        $this->expectException(SignatureException::class);
        Webhook::constructEvent(self::BODY, self::HEADER, 'whsec_wrong', 300, self::T);
    }

    public function testClientUsesTheConfiguredSecret(): void
    {
        $invaise = $this->client();
        $header = Webhook::sign(self::BODY, self::SECRET);
        self::assertTrue($invaise->verifyWebhook(self::BODY, $header));
        self::assertSame('evt_1', $invaise->constructWebhookEvent(self::BODY, $header)->id);
    }
}
