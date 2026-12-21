<?php

declare(strict_types=1);

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Svea\Exceptions\SveaApiException;
use Svea\Exceptions\SveaAuthenticationException;
use Svea\Exceptions\SveaInvalidRequestException;
use Svea\Exceptions\SveaNotFoundException;
use Svea\Exceptions\SveaRateLimitException;
use Svea\Transport\SveaConnector;

// ---------------------------------------------------------------------------
// Helper
// ---------------------------------------------------------------------------

/**
 * Create a SveaConnector backed by a single queued mock response.
 *
 * @param  Response  $response  The single response to return.
 */
function connectorWithResponse(Response $response): SveaConnector
{
    $stack = HandlerStack::create(new MockHandler([$response]));

    return new SveaConnector(
        config: ['merchant_id' => 'test', 'shared_secret' => 'secret'],
        baseUrl: 'https://checkoutapistage.svea.com',
        handlerStack: $stack,
    );
}

// ---------------------------------------------------------------------------
// HTTP status → exception class mapping
// ---------------------------------------------------------------------------

dataset('http_error_responses', [
    '400 maps to SveaInvalidRequestException' => [
        400,
        SveaInvalidRequestException::class,
    ],
    '401 maps to SveaAuthenticationException' => [
        401,
        SveaAuthenticationException::class,
    ],
    '404 maps to SveaNotFoundException' => [
        404,
        SveaNotFoundException::class,
    ],
    '429 maps to SveaRateLimitException' => [
        429,
        SveaRateLimitException::class,
    ],
    '400 maps to SveaApiException' => [
        400,
        SveaApiException::class,
    ],
    '500 maps to SveaApiException' => [
        500,
        SveaApiException::class,
    ],
    '503 maps to SveaApiException' => [
        503,
        SveaApiException::class,
    ],
]);

test('connector maps HTTP error status to typed exception', function (int $status, string $exceptionClass): void {
    $connector = connectorWithResponse(new Response($status, [], json_encode(['Message' => 'Error'])));

    expect(fn () => $connector->get('api/v2/orders/1'))
        ->toThrow($exceptionClass);
})->with('http_error_responses');

// ---------------------------------------------------------------------------
// SveaApiException carries status code and last response
// ---------------------------------------------------------------------------

test('SveaApiException exposes statusCode and last response body', function (): void {
    $connector = connectorWithResponse(
        new Response(400, [], json_encode(['Message' => 'Bad request', 'ErrorCode' => 'INVALID']))
    );

    try {
        $connector->get('api/v2/orders/1');
        expect(false)->toBeTrue('Expected SveaApiException to be thrown');
    } catch (SveaApiException $e) {
        expect($e->statusCode)->toBe(400)
            ->and($e->getLastResponse())->not->toBeNull()
            ->and($e->getLastResponse()->statusCode)->toBe(400);
    }
});

// ---------------------------------------------------------------------------
// 2xx response does NOT throw
// ---------------------------------------------------------------------------

dataset('successful_statuses', [200, 201, 202, 204]);

test('connector does not throw on successful status', function (int $status): void {
    $connector = connectorWithResponse(new Response($status, [], '{}'));

    expect(fn () => $connector->get('api/v2/orders/1'))
        ->not->toThrow(SveaApiException::class);
})->with('successful_statuses');

// ---------------------------------------------------------------------------
// Svea error code / message headers
// ---------------------------------------------------------------------------

/**
 * Send a request through a connector returning the given response and return the thrown exception.
 */
function captureSveaException(Response $response): SveaApiException
{
    try {
        connectorWithResponse($response)->get('api/tokens/tok-123');
    } catch (SveaApiException $e) {
        return $e;
    }

    throw new RuntimeException('Expected SveaApiException to be thrown');
}

test('SveaApiException reads error code and message from Svea headers', function (): void {
    $e = captureSveaException(new Response(400, [
        'X-SVEACHECKOUT-ERRORCODE' => '907',
        'X-SVEACHECKOUT-ERRORMESSAGE' => 'Token has expired.',
    ], ''));

    expect($e->sveaErrorCode())->toBe(907)
        ->and($e->sveaErrorMessage())->toBe('Token has expired.')
        ->and($e->getMessage())->toBe('Token has expired.')
        ->and($e->getCode())->toBe(400);
});

test('SveaApiException reads Svea headers case-insensitively', function (): void {
    $e = captureSveaException(new Response(400, [
        'x-sveacheckout-errorcode' => '910',
        'X-SveaCheckout-ErrorMessage' => 'Transaction declined.',
    ], ''));

    expect($e->sveaErrorCode())->toBe(910)
        ->and($e->getMessage())->toBe('Transaction declined.');
});

test('SveaApiException prefers body Message over header message', function (): void {
    $e = captureSveaException(new Response(400, [
        'X-SVEACHECKOUT-ERRORCODE' => '901',
        'X-SVEACHECKOUT-ERRORMESSAGE' => 'Token does not exist.',
    ], json_encode(['Message' => 'Body message'])));

    expect($e->getMessage())->toBe('Body message')
        ->and($e->sveaErrorCode())->toBe(901);
});

test('SveaApiException subclasses expose Svea error headers', function (int $status, string $exceptionClass): void {
    $e = captureSveaException(new Response($status, ['X-SVEACHECKOUT-ERRORCODE' => '906'], ''));

    expect($e)->toBeInstanceOf($exceptionClass)
        ->and($e->sveaErrorCode())->toBe(906);
})->with('http_error_responses');

test('SveaApiException behaves as before when Svea headers are missing', function (): void {
    $withBody = captureSveaException(new Response(400, [], json_encode(['Message' => 'Bad request'])));
    $withoutBody = captureSveaException(new Response(500, [], ''));

    expect($withBody->sveaErrorCode())->toBeNull()
        ->and($withBody->sveaErrorMessage())->toBeNull()
        ->and($withBody->getMessage())->toBe('Bad request')
        ->and($withoutBody->sveaErrorCode())->toBeNull()
        ->and($withoutBody->getMessage())->toBe('Svea API error [500]');
});

test('SveaApiException returns null for a non-numeric error code header', function (): void {
    $e = captureSveaException(new Response(400, ['X-SVEACHECKOUT-ERRORCODE' => 'abc'], ''));

    expect($e->sveaErrorCode())->toBeNull();
});

// ---------------------------------------------------------------------------
// SveaInvalidRequestException (400)
// ---------------------------------------------------------------------------

test('SveaInvalidRequestException populates errors from the response body', function (): void {
    $errors = [['Field' => 'Cart', 'Message' => 'Missing cart.']];
    $e = captureSveaException(new Response(400, [
        'X-SVEACHECKOUT-ERRORCODE' => '102',
        'X-SVEACHECKOUT-ERRORMESSAGE' => 'Missing cart.',
    ], json_encode(['Message' => 'Validation failed', 'Errors' => $errors])));

    expect($e)->toBeInstanceOf(SveaInvalidRequestException::class)
        ->and($e->errors)->toBe($errors)
        ->and($e->statusCode)->toBe(400)
        ->and($e->sveaError)->toBe(['Message' => 'Validation failed', 'Errors' => $errors])
        ->and($e->getMessage())->toBe('Validation failed')
        ->and($e->sveaErrorCode())->toBe(102)
        ->and($e->sveaErrorMessage())->toBe('Missing cart.');
});

test('SveaInvalidRequestException has empty errors when the body has none', function (): void {
    $e = captureSveaException(new Response(400, [], ''));

    expect($e)->toBeInstanceOf(SveaInvalidRequestException::class)
        ->and($e->errors)->toBe([])
        ->and($e->sveaErrorCode())->toBeNull()
        ->and($e->getMessage())->toBe('Svea API error [400]');
});
