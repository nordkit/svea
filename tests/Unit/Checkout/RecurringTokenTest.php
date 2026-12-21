<?php

declare(strict_types=1);

use Svea\Checkout\CheckoutResponse;
use Svea\Checkout\RecurringToken;

test('CheckoutResponse exposes recurring flag and token', function (): void {
    $response = CheckoutResponse::make(['OrderId' => 1, 'Status' => 'Final', 'Recurring' => true, 'RecurringToken' => 'tok-123']);

    expect($response->isRecurring())->toBeTrue()
        ->and($response->recurringToken())->toBe('tok-123');
});

test('CheckoutResponse returns null token when none is issued', function (): void {
    $response = CheckoutResponse::make(['OrderId' => 1, 'Status' => 'Created', 'Recurring' => true, 'RecurringToken' => null]);

    expect($response->isRecurring())->toBeTrue()
        ->and($response->recurringToken())->toBeNull()
        ->and(CheckoutResponse::make([])->isRecurring())->toBeFalse();
});

test('RecurringToken maps numeric status values', function (): void {
    expect(RecurringToken::make(['Status' => 1])->isActive())->toBeTrue()
        ->and(RecurringToken::make(['Status' => 2])->isCancelled())->toBeTrue()
        ->and(RecurringToken::make(['Status' => 2])->isActive())->toBeFalse();
});

test('RecurringToken tolerates camelCase keys', function (): void {
    $token = RecurringToken::make([
        'token' => 'tok-123',
        'status' => 'Cancelled',
        'currency' => 'SEK',
        'paymentMethod' => 'Card',
        'paymentMethodDetails' => ['expiryMonth' => 12, 'expiryYear' => 30],
    ]);

    expect($token->token())->toBe('tok-123')
        ->and($token->isCancelled())->toBeTrue()
        ->and($token->currency())->toBe('SEK')
        ->and($token->paymentMethod())->toBe('Card')
        ->and($token->expiryMonth())->toBe(12)
        ->and($token->expiryYear())->toBe(30);
});

test('RecurringToken returns null expiry for invoice tokens', function (): void {
    $token = RecurringToken::make(['PaymentMethod' => 'Invoice', 'PaymentMethodDetails' => null]);

    expect($token->expiryMonth())->toBeNull()
        ->and($token->expiryYear())->toBeNull();
});
