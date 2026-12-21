<?php

declare(strict_types=1);

namespace Svea\Checkout;

use Svea\SveaResource;

/**
 * Typed response object for a Svea recurring token (`GET /api/tokens/{token}`).
 *
 * A recurring token is created when an order placed with `recurring()` is
 * finalised. It is used to charge the customer again via
 * {@see CheckoutService::createRecurringOrder()}.
 *
 * Raw fields remain accessible via magic properties or array notation.
 */
class RecurringToken extends SveaResource
{
    public const STATUS_ACTIVE = 'Active';

    public const STATUS_CANCELLED = 'Cancelled';

    /**
     * Return the token GUID.
     */
    public function token(): string
    {
        return (string) ($this->value('Token') ?? '');
    }

    /**
     * Return the token status — `Active` or `Cancelled`.
     */
    public function status(): string
    {
        $status = $this->value('Status');

        return match ($status) {
            1, '1' => self::STATUS_ACTIVE,
            2, '2' => self::STATUS_CANCELLED,
            default => (string) ($status ?? ''),
        };
    }

    /**
     * Return true when the token can be used for new recurring orders.
     */
    public function isActive(): bool
    {
        return strcasecmp($this->status(), self::STATUS_ACTIVE) === 0;
    }

    /**
     * Return true when the token has been cancelled.
     */
    public function isCancelled(): bool
    {
        return strcasecmp($this->status(), self::STATUS_CANCELLED) === 0;
    }

    /**
     * Return the ISO 4217 currency the token is bound to.
     */
    public function currency(): string
    {
        return (string) ($this->value('Currency') ?? '');
    }

    /**
     * Return the payment method associated with the token (`Invoice` or `Card`).
     */
    public function paymentMethod(): string
    {
        return (string) ($this->value('PaymentMethod') ?? '');
    }

    /**
     * Return the card expiry month, or null for non-card tokens.
     */
    public function expiryMonth(): ?int
    {
        $value = $this->detail('ExpiryMonth');

        return $value === null ? null : (int) $value;
    }

    /**
     * Return the card expiry year, or null for non-card tokens.
     */
    public function expiryYear(): ?int
    {
        $value = $this->detail('ExpiryYear');

        return $value === null ? null : (int) $value;
    }

    /**
     * Read a top-level field, tolerating both PascalCase and camelCase keys.
     */
    private function value(string $key): mixed
    {
        return $this->data[$key] ?? $this->data[lcfirst($key)] ?? null;
    }

    /**
     * Read a field from PaymentMethodDetails, tolerating key casing.
     */
    private function detail(string $key): mixed
    {
        $details = $this->value('PaymentMethodDetails');

        if (! is_array($details)) {
            return null;
        }

        return $details[$key] ?? $details[lcfirst($key)] ?? null;
    }
}
