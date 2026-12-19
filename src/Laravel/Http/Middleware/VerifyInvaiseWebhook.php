<?php

declare(strict_types=1);

namespace Invaise\Laravel\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Invaise\Exception\SignatureException;
use Invaise\Invaise;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses webhook requests without a valid invAIse signature (400) and puts the verified event on the request:
 * $request->attributes->get('invaise_event') (an Invaise\Model\WebhookEvent). invaise #764
 *
 *     Route::post('/invaise/webhook', InvaiseWebhookController::class)->middleware('invaise.webhook');
 *
 * Exclude that route from CSRF protection (bootstrap/app.php: $middleware->validateCsrfTokens(except: ['invaise/webhook'])).
 */
final class VerifyInvaiseWebhook
{
    public function __construct(private readonly Invaise $invaise)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $event = $this->invaise->constructWebhookEvent($request->getContent(), $request->headers->get('invaise-signature'));
        } catch (SignatureException $e) {
            return new Response('Invalid invAIse signature', 400);
        }
        $request->attributes->set('invaise_event', $event);

        return $next($request);
    }
}
