<?php

declare(strict_types=1);

namespace Invaise\Tests;

use Invaise\Invaise;
use Invaise\Tests\Fixtures\MockClient;
use Nyholm\Psr7\Factory\Psr17Factory;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    protected MockClient $http;

    /** @param array<string, mixed> $config */
    protected function client(array $config = []): Invaise
    {
        $this->http = new MockClient();
        $f = new Psr17Factory();
        return new Invaise($config + [
            'base_url' => 'http://127.0.0.1:4600/',
            'checkout_key' => 'ck_1', 'checkout_secret' => 'cs_1',
            'license_key' => 'lak_1', 'license_secret' => 'las_1',
            'api_key' => 'ivk_1', 'webhook_secret' => 'whsec_0123456789abcdef',
        ], $this->http, $f, $f);
    }
}
