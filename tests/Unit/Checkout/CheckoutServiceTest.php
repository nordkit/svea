<?php

declare(strict_types=1);

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Svea\Checkout\CheckoutOrder;
use Svea\Checkout\CheckoutResponse;
use Svea\Checkout\CheckoutService;
use Svea\Checkout\OrderRow;
use Svea\Checkout\RecurringToken;
use Svea\Transport\SveaConnector;

// ---------------------------------------------------------------------------
// Helper
// ---------------------------------------------------------------------------

/**
 * Create a SveaConnector backed by a MockHandler for the Checkout API.
 *
 * @param  Response[]  $responses  Queued HTTP responses.
 * @param  array<int, mixed>  $history  Reference array populated with request/response pairs.
 */
function checkoutConnector(array $responses, array &$history = []): SveaConnector
{
    $mock = new MockHandler($responses);
    $stack = HandlerStack::create($mock);
    $stack->push(Middleware::history($history));

    return new SveaConnector(
        config: ['merchant_id' => 'test-merchant', 'shared_secret' => 'test-secret'],
        baseUrl: 'https://checkoutapistage.svea.com',
        handlerStack: $stack,
    );
}

// ---------------------------------------------------------------------------
// create()
// ---------------------------------------------------------------------------

test('create posts order payload and returns CheckoutResponse', function (): void {
    $history = [];
    $connector = checkoutConnector(
        responses: [new Response(201, [], json_encode(['OrderId' => 99999999, 'Status' => 'Created', 'Gui' => ['Snippet' => '<div/>']]))],
        history: $history,
    );

    $response = (new CheckoutService($connector))->create(function (CheckoutOrder $order): void {
        $order->currency('SEK')
            ->locale('sv-SE')
            ->countryCode('SE')
            ->clientOrderNumber('ORD-001')
            ->pushUri('https://example.com/push')
            ->addRow(fn (OrderRow $row) => $row->name('Product 1')->quantity(100)->unitPrice(9900)->sku('P1')->vatPercent(2500));
    });

    expect($response)->toBeInstanceOf(CheckoutResponse::class)
        ->and($response->id())->toBe('99999999')
        ->and($response->status())->toBe('Created')
        ->and($response->successful())->toBeTrue()
        ->and($response->snippet())->toBe('<div/>')
        ->and($history[0]['request']->getMethod())->toBe('POST')
        ->and((string) $history[0]['request']->getUri()->getPath())->toBe('/api/orders');
});

test('create attaches raw PSR-7 response via getLastResponse', function (): void {
    $connector = checkoutConnector([
        new Response(201, [], json_encode(['OrderId' => 1, 'Status' => 'Created'])),
    ]);

    $response = (new CheckoutService($connector))->create(fn (CheckoutOrder $o) => $o->currency('SEK'));

    expect($response->getLastResponse())->not->toBeNull()
        ->and($response->getLastResponse()->statusCode)->toBe(201);
});

// ---------------------------------------------------------------------------
// get()
// ---------------------------------------------------------------------------

test('get fetches order by ID and returns CheckoutResponse', function (): void {
    $history = [];
    $connector = checkoutConnector(
        responses: [new Response(200, [], json_encode(['OrderId' => 12345678, 'Status' => 'Final']))],
        history: $history,
    );

    $response = (new CheckoutService($connector))->get('12345678');

    expect($response)->toBeInstanceOf(CheckoutResponse::class)
        ->and($response->id())->toBe('12345678')
        ->and($response->status())->toBe('Final')
        ->and($history[0]['request']->getMethod())->toBe('GET')
        ->and((string) $history[0]['request']->getUri()->getPath())->toBe('/api/orders/12345678');
});

// ---------------------------------------------------------------------------
// update()
// ---------------------------------------------------------------------------

test('update sends PUT payload and returns CheckoutResponse', function (): void {
    $history = [];
    $connector = checkoutConnector(
        responses: [new Response(200, [], json_encode(['OrderId' => 12345678, 'Status' => 'Created']))],
        history: $history,
    );

    $response = (new CheckoutService($connector))->update('12345678', function (CheckoutOrder $order): void {
        $order->addRow(fn (OrderRow $row) => $row->name('Add-on')->quantity(100)->unitPrice(5000)->sku('EXTRA')->vatPercent(2500));
    });

    expect($response)->toBeInstanceOf(CheckoutResponse::class)
        ->and($response->id())->toBe('12345678')
        ->and($history[0]['request']->getMethod())->toBe('POST')
        ->and((string) $history[0]['request']->getUri()->getPath())->toBe('/api/orders/12345678');
});

// ---------------------------------------------------------------------------
// cancel()
// ---------------------------------------------------------------------------

test('cancel sends POST request to the cancel endpoint', function (): void {
    $history = [];
    $connector = checkoutConnector(
        responses: [new Response(200, [], '{}')],
        history: $history,
    );

    (new CheckoutService($connector))->cancel('12345678');

    expect($history[0]['request']->getMethod())->toBe('POST')
        ->and((string) $history[0]['request']->getUri()->getPath())->toBe('/api/orders/12345678/cancel');
});

// ---------------------------------------------------------------------------
// Recurring orders
// ---------------------------------------------------------------------------

test('createRecurringOrder posts only supported fields to the token endpoint', function (): void {
    $history = [];
    $connector = checkoutConnector(
        responses: [new Response(201, [], json_encode(['OrderId' => 569569, 'Status' => 'Final', 'Recurring' => true, 'RecurringToken' => 'tok-123']))],
        history: $history,
    );

    $response = (new CheckoutService($connector))->createRecurringOrder('tok-123', function (CheckoutOrder $order): void {
        $order->currency('SEK')
            ->locale('sv-SE')
            ->countryCode('SE')
            ->clientOrderNumber('SUB-2026-12')
            ->pushUri('https://example.com/push')
            ->recurring()
            ->partnerKey('partner-guid')
            ->addRow(fn (OrderRow $row) => $row->name('Monthly plan')->quantity(100)->unitPrice(19900)->sku('PLAN')->vatPercent(2500));
    });

    $payload = json_decode((string) $history[0]['request']->getBody(), true);

    expect($response)->toBeInstanceOf(CheckoutResponse::class)
        ->and($response->id())->toBe('569569')
        ->and($response->successful())->toBeTrue()
        ->and($history[0]['request']->getMethod())->toBe('POST')
        ->and((string) $history[0]['request']->getUri()->getPath())->toBe('/api/tokens/tok-123/orders')
        ->and(array_keys($payload))->toEqualCanonicalizing(['Currency', 'ClientOrderNumber', 'MerchantSettings', 'Cart', 'PartnerKey'])
        ->and($payload['Cart']['Items'])->toHaveCount(1);
});

test('getRecurringToken fetches the token and returns RecurringToken', function (): void {
    $history = [];
    $connector = checkoutConnector(
        responses: [new Response(200, [], json_encode([
            'Token' => 'tok-123',
            'Status' => 'Active',
            'Currency' => 'SEK',
            'PaymentMethod' => 'Card',
            'PaymentMethodDetails' => ['ExpiryMonth' => 7, 'ExpiryYear' => 28],
        ]))],
        history: $history,
    );

    $token = (new CheckoutService($connector))->getRecurringToken('tok-123');

    expect($token)->toBeInstanceOf(RecurringToken::class)
        ->and($token->token())->toBe('tok-123')
        ->and($token->isActive())->toBeTrue()
        ->and($token->currency())->toBe('SEK')
        ->and($token->paymentMethod())->toBe('Card')
        ->and($token->expiryMonth())->toBe(7)
        ->and($token->expiryYear())->toBe(28)
        ->and($history[0]['request']->getMethod())->toBe('GET')
        ->and((string) $history[0]['request']->getUri()->getPath())->toBe('/api/tokens/tok-123');
});

test('cancelRecurringToken sends PATCH with Cancelled status', function (): void {
    $history = [];
    $connector = checkoutConnector(
        responses: [new Response(200, [], '')],
        history: $history,
    );

    (new CheckoutService($connector))->cancelRecurringToken('tok-123');

    expect($history[0]['request']->getMethod())->toBe('PATCH')
        ->and((string) $history[0]['request']->getUri()->getPath())->toBe('/api/tokens/tok-123')
        ->and(json_decode((string) $history[0]['request']->getBody(), true))->toBe(['Status' => 'Cancelled']);
});

test('getRecurringOrder fetches the order from the token endpoint', function (): void {
    $history = [];
    $connector = checkoutConnector(
        responses: [new Response(200, [], json_encode(['OrderId' => 569569, 'Status' => 'Final', 'Recurring' => true, 'RecurringToken' => 'tok-123']))],
        history: $history,
    );

    $response = (new CheckoutService($connector))->getRecurringOrder('tok-123', '569569');

    expect($response)->toBeInstanceOf(CheckoutResponse::class)
        ->and($response->id())->toBe('569569')
        ->and($response->status())->toBe('Final')
        ->and($response->recurringToken())->toBe('tok-123')
        ->and($history[0]['request']->getMethod())->toBe('GET')
        ->and((string) $history[0]['request']->getUri()->getPath())->toBe('/api/tokens/tok-123/orders/569569');
});
