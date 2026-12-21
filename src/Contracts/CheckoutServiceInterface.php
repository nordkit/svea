<?php

declare(strict_types=1);

namespace Svea\Contracts;

use Svea\Checkout\CheckoutOrder;
use Svea\Checkout\CheckoutResponse;
use Svea\Checkout\CheckoutService;
use Svea\Checkout\RecurringToken;
use Svea\Testing\FakeCheckoutService;

/**
 * Contract for the Svea Checkout API service.
 *
 * Implemented by {@see CheckoutService} for real API calls and by
 * {@see FakeCheckoutService} for in-memory test doubles.
 *
 * Type-hint against this interface in application code to allow seamless
 * swapping between the real service and the fake in tests.
 */
interface CheckoutServiceInterface
{
    /**
     * Create a new Svea Checkout order.
     *
     * Accepts either a pre-built {@see CheckoutOrder} or a callable that receives
     * a blank order to populate fluently.
     *
     * @param  callable(CheckoutOrder): void|CheckoutOrder  $checkout
     * @return CheckoutResponse The created order, including the Gui snippet.
     */
    public function create(callable|CheckoutOrder $checkout): CheckoutResponse;

    /**
     * Retrieve an existing Svea Checkout order by its ID.
     *
     * @param  string  $orderId  The Svea order identifier.
     * @return CheckoutResponse The current order state.
     */
    public function get(string $orderId): CheckoutResponse;

    /**
     * Update an existing Svea Checkout order.
     *
     * @param  string  $orderId  The Svea order identifier.
     * @param  callable(CheckoutOrder): void|CheckoutOrder  $checkout
     * @return CheckoutResponse The updated order state.
     */
    public function update(string $orderId, callable|CheckoutOrder $checkout): CheckoutResponse;

    /**
     * Cancel an existing Svea Checkout order.
     *
     * @param  string  $orderId  The Svea order identifier.
     */
    public function cancel(string $orderId): void;

    /**
     * Charge a customer again using a recurring token.
     *
     * @param  string  $token  The RecurringToken from a finalised recurring order.
     * @param  callable(CheckoutOrder): void|CheckoutOrder  $checkout
     * @return CheckoutResponse The newly created recurring order.
     */
    public function createRecurringOrder(string $token, callable|CheckoutOrder $checkout): CheckoutResponse;

    /**
     * Retrieve an order that was created with a recurring token.
     *
     * @param  string  $token  The recurring token the order was created with.
     * @param  string  $orderId  The Svea order identifier of the recurring order.
     * @return CheckoutResponse The current state of the recurring order.
     */
    public function getRecurringOrder(string $token, string $orderId): CheckoutResponse;

    /**
     * Retrieve a recurring token and its current status.
     *
     * @param  string  $token  The recurring token GUID.
     */
    public function getRecurringToken(string $token): RecurringToken;

    /**
     * Cancel a recurring token so it can no longer be charged.
     *
     * @param  string  $token  The recurring token GUID.
     */
    public function cancelRecurringToken(string $token): void;
}
