<?php

declare(strict_types=1);

namespace Invaise\Laravel\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static array licenseStatus(string $licenseKey)
 * @method static bool verifyWebhook(string $payload, ?string $signatureHeader, int $tolerance = 300)
 * @method static \Invaise\Model\WebhookEvent constructWebhookEvent(string $payload, ?string $signatureHeader, int $tolerance = 300)
 * @method static \Invaise\Checkout checkout()
 * @method static \Invaise\Licenses licenses()
 * @method static \Invaise\Portal portal()
 * @method static \Invaise\Rest rest()
 *
 * @see \Invaise\Invaise
 */
final class Invaise extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Invaise\Invaise::class;
    }
}
