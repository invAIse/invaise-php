# invAIse SDK for PHP and Laravel

The official [invAIse](https://invaise.com) SDK for PHP 8.2+:

- **Checkout**: start a hosted checkout for a product and send the buyer to it.
- **Licences**: activate, validate and deactivate licence keys (also the SaaS check without a domain), seats, number of users.
- **Webhooks**: verify the `invaise-signature` header; a Laravel middleware does it for you.
- **REST API**: one method per operation of the OpenAPI spec (customers, invoices, subscriptions, products, brands).

Works with any PSR-18 HTTP client (Guzzle, Symfony HttpClient, ...). Laravel 10, 11 and 12: service provider, config file, facade and webhook middleware, discovered automatically.

> **Server-side only.** Every key and secret below is a secret. Keep it in `.env` on your server; never put it in a WordPress plugin you distribute, a desktop app or a page customers can read. For desktop apps see [Licence checks in desktop apps](#licence-checks-in-desktop-apps).

## Install

```bash
composer require invaise/invaise-php
```

Laravel already has Guzzle. Outside Laravel, install a PSR-18 client if you have none: `composer require guzzlehttp/guzzle`.

## Credentials

| What | Where in invAIse | Config / `.env` |
|---|---|---|
| Checkout API key + secret | **Brands → (brand) → Checkout API** | `INVAISE_CHECKOUT_KEY`, `INVAISE_CHECKOUT_SECRET` |
| Licence API key + secret (`lak_`/`las_`, or a product line's `lpk_`/`lps_`) | **Organisation → Products & licences → License API** | `INVAISE_LICENSE_KEY`, `INVAISE_LICENSE_SECRET` |
| REST API key (`ivk_…`) | **Organisation → API** | `INVAISE_API_KEY` |
| Webhook signing secret (`whsec_…`) | **Organisation → Products & licences → Product lines → Webhook** | `INVAISE_WEBHOOK_SECRET` |

## Laravel

Add the values to `.env` (optional: `php artisan vendor:publish --tag=invaise-config` for `config/invaise.php`):

```dotenv
INVAISE_CHECKOUT_KEY=...
INVAISE_CHECKOUT_SECRET=...
INVAISE_LICENSE_KEY=lak_...
INVAISE_LICENSE_SECRET=las_...
INVAISE_WEBHOOK_SECRET=whsec_...
```

Inject `Invaise\Invaise` (a singleton built from the config) or use the `Invaise` facade.

### 1. Start a checkout

```php
use Invaise\Invaise;

Route::post('/buy', function (Invaise $invaise) {
    $session = $invaise->checkout->start([
        'activity_id' => 42,                       // the product id from invAIse
        'success_url' => url('/thanks'),
        'cancel_url' => url('/pricing'),
        // 'quantity' => 5, 'customer_email' => 'buyer@example.com', 'currency' => 'USD'
    ]);
    return redirect()->away($session->checkoutUrl, 303);
});
```

### 2. Validate and activate a licence key

```php
// Once, when the customer enters the key:
$activation = Invaise::licenses()->activate($key, 'customer-site.example.com');

// Regularly, e.g. once a day:
$check = Invaise::licenses()->validate($key, 'customer-site.example.com');
if (! $check->valid) {
    logger()->info("Licence not valid: {$check->status}"); // expired, suspended, no_activations_left, not_found, ...
}

// A SaaS product ("licence check without domain activation" on the product): no domain.
$saas = Invaise::licenses()->validate($key);

// When the customer uninstalls or moves:
Invaise::licenses()->deactivate($key, 'customer-site.example.com');
```

**Always check `->valid`.** A licence that is not valid is an answer, not an exception; an unknown key gives `valid: false`, status `not_found`. `LicenseCheck` also has `activationsUsed`, `activationsLimit`, `productId`, `productCode`, `subscription`, `customer`, `trialEnd()` and every field in `->raw`.

If invAIse cannot be reached you get `Invaise\Exception\ConnectionException`: **let the user in and log it**, don't lock out a paying customer because of a network hiccup.

Seats, number of users and a signed-in portal link:

```php
$invaise->licenses->seats->occupy($key, $user->email);   // ApiException 409 no_seats_available when full
$invaise->licenses->seats->release($key, $user->email);
$invaise->licenses->setQuantity($key, 12, 'set_for_next_invoice', 'acme-2027-01');
$link = $invaise->portal->createSession($key, 'seats', 'https://app.example.com/settings'); // product line pair only
```

### 3. Verify webhooks

```php
// routes/web.php
Route::post('/invaise/webhook', InvaiseWebhookController::class)->middleware('invaise.webhook');
```

```php
// bootstrap/app.php: the webhook comes from invAIse, not from a form
->withMiddleware(function (Middleware $middleware) {
    $middleware->validateCsrfTokens(except: ['invaise/webhook']);
})
```

```php
class InvaiseWebhookController
{
    public function __invoke(Request $request)
    {
        $event = $request->attributes->get('invaise_event'); // Invaise\Model\WebhookEvent, signature checked
        match ($event->type) {
            'subscription.created' => GiveAccess::dispatch($event->customer['email']),
            'subscription.ended' => RemoveAccess::dispatch($event->customer['email']),
            default => null,
        };
        return response()->noContent(); // answer within 10 seconds; queue slow work
    }
}
```

The middleware answers `400` for a missing, wrong or too old (more than 5 minutes) signature. The event id stays the same on retries: store the ids you handled and skip repeats.

## Plain PHP

```php
use Invaise\Invaise;
use Invaise\Webhook;

$invaise = new Invaise([
    'checkout_key' => getenv('INVAISE_CHECKOUT_KEY'), 'checkout_secret' => getenv('INVAISE_CHECKOUT_SECRET'),
    'license_key' => getenv('INVAISE_LICENSE_KEY'), 'license_secret' => getenv('INVAISE_LICENSE_SECRET'),
    'api_key' => getenv('INVAISE_API_KEY'),
    // 'base_url' => 'https://app.invaise.com', 'timeout' => 15
]);

$check = $invaise->licenses->validate($key, $domain);

// Webhook endpoint:
$event = Webhook::constructEvent(file_get_contents('php://input'), $_SERVER['HTTP_INVAISE_SIGNATURE'] ?? null, getenv('INVAISE_WEBHOOK_SECRET'));
```

Pass your own PSR-18 client and PSR-17 factories as the 2nd-4th constructor arguments if you want.

## REST API

```php
$overdue = $invaise->rest->listInvoices(['status' => 'overdue', 'limit' => 50]);
$invoice = $invaise->rest->getInvoice(123);
$draft = $invaise->rest->createInvoice(['customer_id' => 12, 'brand_id' => 1, 'line_items' => [['description' => 'Consultancy', 'quantity' => 4, 'unit_price' => 95]]]);
foreach ($invaise->rest->paginate('listCustomers', ['country' => 'NL']) as $customer) { /* every page */ }
```

Every operation of the [API reference](https://app.invaise.com/api/v1/public/docs) has a method; `$invaise->rest->call('operationId', $path, $query, $body)` calls any of them. Limit: 60 requests per minute per key (`RateLimitException` with `retryAfter`).

## Exceptions

| Exception (`Invaise\Exception\…`) | When |
|---|---|
| `ApiException` | invAIse answered 4xx: `status`, `errorCode` (e.g. `not_on_sale`, `already_subscribed`, `checkout_paused`, `no_seats_available`), `body` |
| `AuthenticationException` | 401: wrong, revoked or expired credentials |
| `RateLimitException` | 429: `retryAfter` seconds |
| `ConnectionException` | network error, timeout or a 5xx |
| `ConfigException` | a call without the credentials it needs |
| `SignatureException` | a webhook signature that is missing, wrong or too old |

All extend `InvaiseException`.

## Licence checks in desktop apps

A desktop app or a plugin you distribute cannot keep a secret, so it must not contain your Licence API credentials. Either let it ask **your own server**, which calls `licenses->activate()/validate()` with the secret, or use the **public status check** without credentials: `$invaise->licenseStatus($key)` (`GET /api/license/{key}/status`) only answers whether the key is valid and its `product_id`/`product_code`; it cannot activate or count installations and does not say who bought it.

## Testing

Use **Send test event** under **Product lines → Webhook** to check your webhook endpoint, and try the licence calls with a licence key of your own. `base_url` (`INVAISE_BASE_URL`) points the SDK at another invAIse server when invAIse gives you one for testing.

## Development

```bash
composer install
vendor/bin/phpunit
```

## License

MIT
