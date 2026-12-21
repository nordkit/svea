<?php

declare(strict_types=1);

namespace Svea\Checkout;

use Svea\Contracts\CheckoutServiceInterface;
use Svea\Transport\SveaConnector;

/**
 * Svea Checkout API service.
 *
 * Implements the full checkout order lifecycle: create, get, update, and cancel,
 * plus recurring orders via tokens.
 * All methods communicate with the Svea Checkout API via {@see SveaConnector}
 * and return typed {@see CheckoutResponse} objects.
 *
 * @see CheckoutServiceInterface
 */
class CheckoutService implements CheckoutServiceInterface
{
    public function __construct(private readonly SveaConnector $connector) {}

    /**
     * Create a new Svea Checkout order.
     *
     * Accepts either a pre-built {@see CheckoutOrder} or a callable that receives
     * a blank order to populate fluently:
     * ```php
     * $svea->checkout()->create(fn (CheckoutOrder $o) =>
     *     $o->currency('SEK')->countryCode('SE')->locale('sv-SE')
     *       ->clientOrderNumber('ORD-1')->merchantSettings($settings)
     *       ->cart($cart)
     * );
     * ```
     *
     * @param  callable(CheckoutOrder): void|CheckoutOrder  $checkout
     */
    public function create(callable|CheckoutOrder $checkout): CheckoutResponse
    {
        $order = $checkout instanceof CheckoutOrder ? $checkout : $this->buildOrder($checkout);
        $response = $this->connector->post('api/orders', $order->toArray());

        return CheckoutResponse::make($response->json)->withLastResponse($response);
    }

    /**
     * Retrieve an existing Svea Checkout order by its ID.
     *
     * @param  string  $orderId  The Svea order identifier.
     */
    public function get(string $orderId): CheckoutResponse
    {
        $response = $this->connector->get("api/orders/{$orderId}");

        return CheckoutResponse::make($response->json)->withLastResponse($response);
    }

    /**
     * Update an existing Svea Checkout order.
     *
     * @param  string  $orderId  The Svea order identifier.
     * @param  callable(CheckoutOrder): void|CheckoutOrder  $checkout
     */
    public function update(string $orderId, callable|CheckoutOrder $checkout): CheckoutResponse
    {
        $order = $checkout instanceof CheckoutOrder ? $checkout : $this->buildOrder($checkout);
        $response = $this->connector->post("api/orders/{$orderId}", $order->toArray());

        return CheckoutResponse::make($response->json)->withLastResponse($response);
    }

    /**
     * Cancel an existing Svea Checkout order.
     *
     * @param  string  $orderId  The Svea order identifier.
     */
    public function cancel(string $orderId): void
    {
        $this->connector->post("api/orders/{$orderId}/cancel");
    }

    /**
     * Charge a customer again using a recurring token.
     *
     * Only `Currency`, `ClientOrderNumber`, `MerchantSettings`, `Cart` and
     * `PartnerKey` are sent — other order fields are not supported by the
     * recurring endpoint and are stripped. Svea caps each token at three
     * orders per day in production.
     *
     * @param  string  $token  The RecurringToken from a finalised recurring order.
     * @param  callable(CheckoutOrder): void|CheckoutOrder  $checkout
     */
    public function createRecurringOrder(string $token, callable|CheckoutOrder $checkout): CheckoutResponse
    {
        $order = $checkout instanceof CheckoutOrder ? $checkout : $this->buildOrder($checkout);
        $response = $this->connector->post(
            'api/tokens/'.rawurlencode($token).'/orders',
            self::recurringOrderPayload($order),
        );

        return CheckoutResponse::make($response->json)->withLastResponse($response);
    }

    /**
     * Retrieve an order that was created with a recurring token.
     *
     * Use this to fetch renewals created via {@see createRecurringOrder()};
     * Svea serves them from the token endpoint rather than `api/orders/{id}`.
     *
     * @param  string  $token  The recurring token the order was created with.
     * @param  string  $orderId  The Svea order identifier of the recurring order.
     */
    public function getRecurringOrder(string $token, string $orderId): CheckoutResponse
    {
        $response = $this->connector->get('api/tokens/'.rawurlencode($token).'/orders/'.rawurlencode($orderId));

        return CheckoutResponse::make($response->json)->withLastResponse($response);
    }

    /**
     * Retrieve a recurring token and its current status.
     *
     * @param  string  $token  The recurring token GUID.
     */
    public function getRecurringToken(string $token): RecurringToken
    {
        $response = $this->connector->get('api/tokens/'.rawurlencode($token));

        return RecurringToken::make($response->json)->withLastResponse($response);
    }

    /**
     * Cancel a recurring token so it can no longer be charged.
     *
     * @param  string  $token  The recurring token GUID.
     */
    public function cancelRecurringToken(string $token): void
    {
        $this->connector->patch('api/tokens/'.rawurlencode($token), ['Status' => RecurringToken::STATUS_CANCELLED]);
    }

    /**
     * Reduce a full order payload to the fields accepted by the recurring order endpoint.
     *
     * @return array<string, mixed>
     */
    public static function recurringOrderPayload(CheckoutOrder $order): array
    {
        return array_intersect_key(
            $order->toArray(),
            array_flip(['Currency', 'ClientOrderNumber', 'MerchantSettings', 'Cart', 'PartnerKey']),
        );
    }

    /**
     * Build a {@see CheckoutOrder} from a callable using a blank instance.
     *
     * @param  callable(CheckoutOrder): void  $callback
     */
    private function buildOrder(callable $callback): CheckoutOrder
    {
        $order = CheckoutOrder::make();
        $callback($order);

        return $order;
    }
}
