<?php

declare(strict_types=1);

namespace Invaise;

use Invaise\Http\Transport;
use Invaise\Model\CheckoutSession;

/** Checkout API (per brand: Brands -> (brand) -> Checkout API). invaise #764 */
final class Checkout
{
    public function __construct(private readonly Transport $transport, private readonly \Closure $bearer)
    {
    }

    /**
     * Starts a hosted checkout; redirect the buyer to the returned checkoutUrl (valid for 7 days).
     *
     * @param array{activity_id:int, success_url:string, cancel_url:string, quantity?:int, customer_email?:string, currency?:string, affiliate_ref?:string, ga_client_id?:string, ga_session_id?:string} $params
     * @throws Exception\ApiException 400 (invalid field, currency_not_available), 401, 404 (product not of this brand),
     *         409 (already_subscribed, checkout_paused), 410 (not_on_sale)
     */
    public function start(array $params): CheckoutSession
    {
        return CheckoutSession::fromArray($this->transport->request('POST', '/api/v1/checkout/start', $this->bearer, [], $params));
    }
}
