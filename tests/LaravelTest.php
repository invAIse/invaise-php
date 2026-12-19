<?php

declare(strict_types=1);

namespace Invaise\Tests;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Invaise\Invaise;
use Invaise\Laravel\Facades\Invaise as InvaiseFacade;
use Invaise\Laravel\InvaiseServiceProvider;
use Invaise\Webhook;
use Orchestra\Testbench\TestCase as Testbench;

final class LaravelTest extends Testbench
{
    private const SECRET = 'whsec_laravel_test';

    protected function getPackageProviders($app): array
    {
        return [InvaiseServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['Invaise' => InvaiseFacade::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('invaise.webhook_secret', self::SECRET);
        $app['config']->set('invaise.license_key', 'lak_x');
        $app['config']->set('invaise.license_secret', 'las_x');
    }

    protected function defineRoutes($router): void
    {
        $router->post('/invaise/webhook', static function (Request $request) {
            $event = $request->attributes->get('invaise_event');
            return response()->json(['type' => $event->type, 'id' => $event->id]);
        })->middleware('invaise.webhook');
    }

    public function testTheClientIsASingletonFromConfig(): void
    {
        $a = $this->app->make(Invaise::class);
        self::assertSame($a, $this->app->make(Invaise::class));
        self::assertSame($a, $this->app->make('invaise'));
        self::assertSame($a->licenses, InvaiseFacade::licenses());
        self::assertSame('https://app.invaise.com', config('invaise.base_url'));
    }

    public function testMiddlewareLetsASignedWebhookThrough(): void
    {
        $body = '{"id":"evt_9","type":"webhook.test","data":{"message":"hi"}}';
        $this->call('POST', '/invaise/webhook', [], [], [], [
            'HTTP_INVAISE_SIGNATURE' => Webhook::sign($body, self::SECRET),
            'CONTENT_TYPE' => 'application/json',
        ], $body)->assertOk()->assertJson(['type' => 'webhook.test', 'id' => 'evt_9']);
    }

    public function testMiddlewareRefusesABadSignature(): void
    {
        $body = '{"id":"evt_9","type":"webhook.test"}';
        $this->call('POST', '/invaise/webhook', [], [], [], [
            'HTTP_INVAISE_SIGNATURE' => Webhook::sign($body, 'whsec_wrong'),
            'CONTENT_TYPE' => 'application/json',
        ], $body)->assertStatus(400);
        $this->call('POST', '/invaise/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)->assertStatus(400);
    }
}
