<?php

declare(strict_types=1);

namespace Svea\Testing;

use Svea\Checkout\CheckoutOrder;
use Svea\Checkout\CheckoutResponse;
use Svea\Checkout\CheckoutService;
use Svea\Checkout\RecurringToken;
use Svea\Contracts\CheckoutServiceInterface;

/**
 * In-memory fake for CheckoutService, used in tests via FakeSveaClient::fake().
 *
 * Mirrors the full CheckoutService API — create, get, update, cancel, and recurring tokens.
 * All calls are recorded for assertion via {@see SveaFakeAssertions}.
 *
 * Pre-seed responses using the fake key map:
 * ```php
 * Svea::fake(['checkout.create' => CheckoutResponse::make([...])]);
 * ```
 *
 * Then assert after running code under test:
 * ```php
 * Svea::assertCheckoutCreated();
 * ```
 */
class FakeCheckoutService implements CheckoutServiceInterface
{
    public function __construct(private readonly SveaFakeAssertions $assertions) {}

    /**
     * Record a checkout.create call and return a seeded or default response.
     *
     * @param  callable(CheckoutOrder): void|CheckoutOrder  $checkout
     */
    public function create(callable|CheckoutOrder $checkout): CheckoutResponse
    {
        $order = $checkout instanceof CheckoutOrder ? $checkout : $this->buildOrder($checkout);
        $this->assertions->recordCall('checkout.create', [$order->toArray()]);
        if ($this->assertions->hasFakeFor('checkout.create')) {
            return $this->assertions->fakeFor('checkout.create');
        }
        if ($this->assertions->isPreventingStrayRequests()) {
            throw new \RuntimeException('Svea fake has no response seeded for [checkout.create] and stray requests are prevented.');
        }

        return CheckoutResponse::make(['OrderId' => 'fake-order-id', 'Status' => 'Created', 'Gui' => ['Snippet' => '<div>fake</div>']]);
    }

    /**
     * Record a checkout.get call and return a seeded or default response.
     *
     * @param  string  $orderId  The Svea order identifier.
     */
    public function get(string $orderId): CheckoutResponse
    {
        $this->assertions->recordCall('checkout.get', [$orderId]);
        if ($this->assertions->hasFakeFor('checkout.get')) {
            return $this->assertions->fakeFor('checkout.get');
        }

        return CheckoutResponse::make(['OrderId' => $orderId, 'Status' => 'Created']);
    }

    /**
     * Record a checkout.update call and return a seeded or default response.
     *
     * @param  string  $orderId  The Svea order identifier.
     * @param  callable(CheckoutOrder): void|CheckoutOrder  $checkout
     */
    public function update(string $orderId, callable|CheckoutOrder $checkout): CheckoutResponse
    {
        $order = $checkout instanceof CheckoutOrder ? $checkout : $this->buildOrder($checkout);
        $this->assertions->recordCall('checkout.update', [$orderId, $order->toArray()]);
        if ($this->assertions->hasFakeFor('checkout.update')) {
            return $this->assertions->fakeFor('checkout.update');
        }

        return CheckoutResponse::make(['OrderId' => $orderId, 'Status' => 'Created']);
    }

    /**
     * Record a checkout.cancel call.
     *
     * @param  string  $orderId  The Svea order identifier.
     */
    public function cancel(string $orderId): void
    {
        $this->assertions->recordCall('checkout.cancel', [$orderId]);
    }

    /**
     * Record a checkout.createRecurringOrder call and return a seeded or default response.
     *
     * @param  string  $token  The recurring token.
     * @param  callable(CheckoutOrder): void|CheckoutOrder  $checkout
     */
    public function createRecurringOrder(string $token, callable|CheckoutOrder $checkout): CheckoutResponse
    {
        $order = $checkout instanceof CheckoutOrder ? $checkout : $this->buildOrder($checkout);
        $this->assertions->recordCall('checkout.createRecurringOrder', [$token, CheckoutService::recurringOrderPayload($order)]);
        if ($this->assertions->hasFakeFor('checkout.createRecurringOrder')) {
            return $this->assertions->fakeFor('checkout.createRecurringOrder');
        }
        if ($this->assertions->isPreventingStrayRequests()) {
            throw new \RuntimeException('Svea fake has no response seeded for [checkout.createRecurringOrder] and stray requests are prevented.');
        }

        return CheckoutResponse::make(['OrderId' => 'fake-recurring-order-id', 'Status' => 'Final', 'Recurring' => true, 'RecurringToken' => $token]);
    }

    /**
     * Record a checkout.getRecurringOrder call and return a seeded or default response.
     *
     * @param  string  $token  The recurring token.
     * @param  string  $orderId  The Svea order identifier of the recurring order.
     */
    public function getRecurringOrder(string $token, string $orderId): CheckoutResponse
    {
        $this->assertions->recordCall('checkout.getRecurringOrder', [$token, $orderId]);
        if ($this->assertions->hasFakeFor('checkout.getRecurringOrder')) {
            return $this->assertions->fakeFor('checkout.getRecurringOrder');
        }

        return CheckoutResponse::make(['OrderId' => $orderId, 'Status' => 'Final', 'Recurring' => true, 'RecurringToken' => $token]);
    }

    /**
     * Record a checkout.getRecurringToken call and return a seeded or default token.
     *
     * @param  string  $token  The recurring token.
     */
    public function getRecurringToken(string $token): RecurringToken
    {
        $this->assertions->recordCall('checkout.getRecurringToken', [$token]);
        if ($this->assertions->hasFakeFor('checkout.getRecurringToken')) {
            return $this->assertions->fakeFor('checkout.getRecurringToken');
        }

        return RecurringToken::make(['Token' => $token, 'Status' => RecurringToken::STATUS_ACTIVE]);
    }

    /**
     * Record a checkout.cancelRecurringToken call.
     *
     * @param  string  $token  The recurring token.
     */
    public function cancelRecurringToken(string $token): void
    {
        $this->assertions->recordCall('checkout.cancelRecurringToken', [$token]);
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
