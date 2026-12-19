<?php

declare(strict_types=1);

namespace Invaise\Tests;

use Invaise\Exception\ApiException;
use Invaise\Exception\AuthenticationException;
use Invaise\Exception\ConfigException;
use Invaise\Exception\ConnectionException;
use Invaise\Exception\RateLimitException;
use Invaise\Invaise;

final class ClientTest extends TestCase
{
    public function testCheckoutStart(): void
    {
        $invaise = $this->client();
        $this->http->push(200, ['checkout_url' => 'https://app/checkout/t', 'checkout_token' => 't', 'expires_at' => '2027-01-01T00:00:00.000Z']);
        $s = $invaise->checkout->start(['activity_id' => 42, 'success_url' => 'https://a/ok', 'cancel_url' => 'https://a/no', 'currency' => 'USD']);
        self::assertSame('https://app/checkout/t', $s->checkoutUrl);
        self::assertSame('t', $s->checkoutToken);
        $r = $this->http->requests[0];
        self::assertSame('POST', $r->getMethod());
        self::assertSame('http://127.0.0.1:4600/api/v1/checkout/start', (string) $r->getUri());
        self::assertSame('Bearer ck_1:cs_1', $r->getHeaderLine('Authorization'));
        self::assertSame('application/json', $r->getHeaderLine('Content-Type'));
        self::assertSame(['activity_id' => 42, 'success_url' => 'https://a/ok', 'cancel_url' => 'https://a/no', 'currency' => 'USD'], $this->http->lastBody());
    }

    public function testCheckoutErrorCarriesStatusAndCode(): void
    {
        $invaise = $this->client();
        $this->http->push(410, ['error' => 'not_on_sale']);
        try {
            $invaise->checkout->start(['activity_id' => 1, 'success_url' => 'https://a', 'cancel_url' => 'https://b']);
            self::fail('no exception');
        } catch (ApiException $e) {
            self::assertSame(410, $e->status);
            self::assertSame('not_on_sale', $e->errorCode);
        }
    }

    public function testLicenceActivateValidateDeactivate(): void
    {
        $invaise = $this->client();
        $this->http->push(200, ['valid' => true, 'status' => 'active', 'activations_used' => 1, 'activations_limit' => 3, 'product_code' => 'pro', 'subscription' => ['status' => 'trialing', 'trial_end' => '2027-01-10']]);
        $a = $invaise->licenses->activate('K-1', 'shop.example.com');
        self::assertTrue($a->valid);
        self::assertSame(1, $a->activationsUsed);
        self::assertSame('pro', $a->productCode);
        self::assertSame('2027-01-10', $a->trialEnd());
        self::assertSame('Bearer lak_1:las_1', $this->http->requests[0]->getHeaderLine('Authorization'));
        self::assertSame(['license_key' => 'K-1', 'domain' => 'shop.example.com'], $this->http->lastBody());

        $this->http->push(200, ['valid' => false, 'status' => 'expired']);
        $v = $invaise->licenses->validate('K-1'); // SaaS: no domain
        self::assertFalse($v->valid);
        self::assertSame('expired', $v->status);
        self::assertSame(['license_key' => 'K-1'], $this->http->lastBody());

        $this->http->push(200, ['success' => true, 'activations_used' => 0, 'activations_limit' => 3]);
        self::assertTrue($invaise->licenses->deactivate('K-1', 'shop.example.com', [5])['success']);
        self::assertSame(['license_key' => 'K-1', 'domain' => 'shop.example.com', 'activity_ids' => [5]], $this->http->lastBody());
        self::assertStringEndsWith('/api/v1/license/deactivate', (string) $this->http->requests[2]->getUri());
    }

    public function testUnknownKeyIsAnAnswer(): void
    {
        $invaise = $this->client();
        $this->http->push(404, ['valid' => false, 'status' => 'not_found']);
        $v = $invaise->licenses->validate('NOPE', 'x');
        self::assertFalse($v->valid);
        self::assertSame('not_found', $v->status);
    }

    public function testErrors(): void
    {
        $invaise = $this->client();
        $this->http->push(401, ['error' => 'unauthorized']);
        try { $invaise->licenses->validate('K', 'd'); self::fail('no exception'); } catch (AuthenticationException $e) { self::assertSame(401, $e->status); }

        $this->http->push(429, ['error' => 'rate_limited', 'message' => 'slow down'], ['Retry-After' => '17']);
        try { $invaise->rest->getMe(); self::fail('no exception'); } catch (RateLimitException $e) { self::assertSame(17, $e->retryAfter); }

        $this->http->push(502, 'Bad gateway');
        try { $invaise->licenses->validate('K', 'd'); self::fail('no exception'); } catch (ConnectionException) { self::assertTrue(true); }

        $this->http->pushNetworkError('Connection refused');
        try { $invaise->licenses->validate('K', 'd'); self::fail('no exception'); } catch (ConnectionException $e) { self::assertStringContainsString('Connection refused', $e->getMessage()); }

        $this->http->push(200, '<!DOCTYPE html><html></html>');
        $this->expectException(ConnectionException::class);
        $invaise->licenses->validate('K', 'd');
    }

    public function testMissingCredentials(): void
    {
        $invaise = new Invaise([], new Fixtures\MockClient(), new \Nyholm\Psr7\Factory\Psr17Factory(), new \Nyholm\Psr7\Factory\Psr17Factory());
        foreach ([
            fn () => $invaise->checkout->start(['activity_id' => 1, 'success_url' => 'a', 'cancel_url' => 'b']),
            fn () => $invaise->licenses->validate('K'),
            fn () => $invaise->rest->getMe(),
            fn () => $invaise->verifyWebhook('{}', 't=1,v1=00'),
        ] as $call) {
            try { $call(); self::fail('no exception'); } catch (ConfigException) { self::assertTrue(true); }
        }
    }

    public function testSeatsAndPublicStatus(): void
    {
        $invaise = $this->client();
        $this->http->push(409, ['error' => 'no_seats_available']);
        try { $invaise->licenses->seats->occupy('K', 'a@b.c'); self::fail('no exception'); } catch (ApiException $e) { self::assertSame('no_seats_available', $e->errorCode); }

        $this->http->push(200, ['ok' => true]);
        $invaise->licenses->seats->release('K 1', 'a/b@c.d');
        self::assertSame('DELETE', $this->http->requests[1]->getMethod());
        self::assertSame('http://127.0.0.1:4600/api/v1/license/seats/occupy/a%2Fb%40c.d?license_key=K%201', (string) $this->http->requests[1]->getUri());

        $this->http->push(200, ['valid' => true, 'status' => 'active', 'product_id' => 7, 'product_code' => null]);
        self::assertTrue($invaise->licenseStatus('AB/CD')['valid']);
        self::assertSame('http://127.0.0.1:4600/api/license/AB%2FCD/status', (string) $this->http->requests[2]->getUri());
        self::assertFalse($this->http->requests[2]->hasHeader('Authorization'));
    }

    public function testPortalUsesTheLicencePair(): void
    {
        $invaise = $this->client(['license_key' => 'lpk_1', 'license_secret' => 'lps_1']);
        $this->http->push(200, ['url' => 'https://app/api/portal/verify?token=t', 'expires_at' => 'x']);
        self::assertStringContainsString('verify?token=', $invaise->portal->createSession('K', 'seats')['url']);
        self::assertSame('Bearer lpk_1:lps_1', $this->http->requests[0]->getHeaderLine('Authorization'));
        self::assertSame(['license_key' => 'K', 'section' => 'seats'], $this->http->lastBody());
    }

    public function testRestMethodsAndPaginate(): void
    {
        $invaise = $this->client();
        $this->http->push(200, ['id' => 12]);
        $invaise->rest->getInvoice(12);
        self::assertSame('http://127.0.0.1:4600/api/v1/public/invoices/12', (string) $this->http->requests[0]->getUri());
        self::assertSame('Bearer ivk_1', $this->http->requests[0]->getHeaderLine('Authorization'));

        $this->http->push(200, ['id' => 12, 'status' => 'written_off']);
        $invaise->rest->writeOffInvoice(12, ['reason' => 'too_small']);
        self::assertSame(['reason' => 'too_small'], $this->http->lastBody());

        $this->http->push(200, ['data' => [['id' => 1], ['id' => 2]], 'paging' => ['limit' => 2, 'offset' => 0, 'total' => 3, 'next_offset' => 2]]);
        $this->http->push(200, ['data' => [['id' => 3]], 'paging' => ['limit' => 2, 'offset' => 2, 'total' => 3, 'next_offset' => null]]);
        $ids = [];
        foreach ($invaise->rest->paginate('listCustomers', ['limit' => 2, 'search' => 'acme']) as $c) {
            $ids[] = $c['id'];
        }
        self::assertSame([1, 2, 3], $ids);
        self::assertSame('http://127.0.0.1:4600/api/v1/public/customers?offset=0&limit=2&search=acme', (string) $this->http->requests[2]->getUri());
        self::assertSame('http://127.0.0.1:4600/api/v1/public/customers?offset=2&limit=2&search=acme', (string) $this->http->requests[3]->getUri());
    }
}
