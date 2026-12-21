# Checkout

The Checkout API creates the customer-facing order, returns a JavaScript snippet to embed, and lets you fetch / update / cancel it.

::: tip Source of truth
Until the docs site grows, the canonical reference for every field, optional flag, and edge case is the [README — Checkout](https://github.com/nordkit/svea/blob/main/README.md#checkout). This page summarises the API surface.
:::

## Methods

| Method | Returns | Notes |
| --- | --- | --- |
| `Svea::checkout()->create($order)` | `CheckoutResponse` | Accepts a `CheckoutOrder` instance **or** a fluent callback (see below). |
| `Svea::checkout()->get($orderId)` | `CheckoutResponse` | Fetch the current state. |
| `Svea::checkout()->update($orderId, $order)` | `CheckoutResponse` | Same input shape as `create()`. |
| `Svea::checkout()->cancel($orderId)` | `void` | |
| `Svea::checkout()->createRecurringOrder($token, $order)` | `CheckoutResponse` | Charges a stored recurring token. Only `Currency`, `ClientOrderNumber`, `MerchantSettings`, `Cart`, `PartnerKey` are sent. |
| `Svea::checkout()->getRecurringOrder($token, $orderId)` | `CheckoutResponse` | Fetch an order created with a token. Use this for renewals — not `get()`. |
| `Svea::checkout()->getRecurringToken($token)` | `RecurringToken` | Token status, payment method and card expiry. |
| `Svea::checkout()->cancelRecurringToken($token)` | `void` | Deactivates the token. |

## Supported markets

Every checkout order requires a matching `countryCode`, `currency`, and `locale`. These three parameters identify the merchant market and determine which payment methods and checkout UI language Svea presents to the customer.

| Market | Country code | Currency | Locale |
|---|---|---|---|
| Sweden | `SE` | `SEK` | `sv-SE` |
| Norway | `NO` | `NOK` | `nn-NO` |
| Denmark | `DK` | `DKK` | `da-DK` |
| Finland | `FI` | `EUR` | `fi-FI` |

Additional supported locales for international checkouts: `de-DE`, `en-US`.

## Two ways to build a request

Every method that accepts a `CheckoutOrder` supports two equivalent input styles. Use whichever fits the situation.

### 1. Named-constructor style

Best when all the data is known upfront and you want a single statement:

```php
use Svea\Checkout\Cart;
use Svea\Checkout\CheckoutOrder;
use Svea\Checkout\MerchantSettings;
use Svea\Checkout\OrderRow;

$order = Svea::checkout()->create(new CheckoutOrder(
    currency: 'SEK',
    countryCode: 'SE',
    locale: 'sv-SE',
    clientOrderNumber: 'ORD-001',
    merchantSettings: new MerchantSettings(
        pushUri: route('webhooks.svea'),
        termsUri: route('terms'),
        confirmationUri: route('checkout.confirmation'),
        checkoutUri: route('checkout'),
    ),
    cart: new Cart([
        new OrderRow(quantity: 100, unitPrice: 29900, vatPercent: 2500, sku: 'TSHIRT-BLK-M', name: 'T-Shirt Black M'),
    ]),
));
```

### 2. Fluent callback style

Best when you need loops, conditionals, or to compose the order across multiple methods. Pass a closure that receives a pre-constructed `CheckoutOrder` and chain setters on it:

```php
$order = Svea::checkout()->create(function (CheckoutOrder $order) use ($cart) {
    $order
        ->currency('SEK')
        ->countryCode('SE')
        ->locale('sv-SE')
        ->clientOrderNumber($cart->reference)
        ->merchantSettings(fn (MerchantSettings $s) => $s
            ->pushUri(route('webhooks.svea'))
            ->termsUri(route('terms'))
            ->confirmationUri(route('checkout.confirmation'))
            ->checkoutUri(route('checkout')));

    foreach ($cart->items as $item) {
        $order->addRow(fn (OrderRow $row) => $row
            ->sku($item->sku)
            ->name($item->name)
            ->quantity($item->qty * 100)     // minor units: 100 = 1 unit
            ->unitPrice($item->unit_price)   // incl. VAT, minor currency (öre)
            ->vatPercent($item->vat_percent) // 2500 = 25%
            ->unit('st'));
    }

    // Conditional rows — see Conditionable below
    $order->when($cart->has_discount, fn ($o) => $o->addRow(
        fn (OrderRow $r) => $r->sku('DISC')->name('Discount')->unitPrice(-500)->quantity(100)->vatPercent(2500)
    ));
});
```

Both forms produce identical HTTP requests. Mix freely across `create()`, `update()`, and tests.

## Conditional builders — `when()` / `unless()`

Every builder (`CheckoutOrder`, `MerchantSettings`, `OrderRow`, `AdminOrderRequest`, `AdminOrderRow`, `CreditRequest`) uses the `Conditionable` trait. Inline branching without breaking the chain:

```php
Svea::checkout()->create(function (CheckoutOrder $order) use ($cart, $isB2B) {
    $order
        ->currency('SEK')
        ->locale('sv-SE')
        ->when($isB2B, fn ($o) => $o->requireElectronicIdAuthentication())
        ->unless($isB2B, fn ($o) => $o->metadata(['segment' => 'consumer']))
        ->when(
            $cart->has_promo,
            fn ($o) => $o->merchantData("promo:{$cart->promo_code}"),
            fn ($o) => $o->merchantData('no-promo'), // optional else branch
        );
});
```

`when($condition, $then, $else = null)` calls `$then($builder)` if the condition is truthy, otherwise the optional `$else($builder)`. `unless()` is the inverse. Both return the builder so chaining continues seamlessly.

## Response helpers

```php
$order = Svea::checkout()->get('12345678');

$order->id();                          // '12345678'
$order->status();                      // 'Created' | 'Final' | 'Cancelled'
$order->snippet();                     // '<script>...</script>'
$order->successful();
$order->isRecurring();                 // bool — order was created with recurring()
$order->recurringToken();              // ?string — set once a recurring order is Final
$order->getLastResponse()->statusCode;
```

## Recurring orders

Create the first order with `->recurring()`. Once it is `Final`, store `$order->recurringToken()` and charge again later:

```php
$renewal = Svea::checkout()->createRecurringOrder($token, fn (CheckoutOrder $o) => $o
    ->currency('SEK')
    ->clientOrderNumber('SUB-42-2')
    ->merchantSettings(fn (MerchantSettings $s) => $s->pushUri($pushUri))
    ->addRow(fn (OrderRow $r) => $r->sku('PLAN')->name('Monthly plan')->quantity(100)->unitPrice(19900)->vatPercent(2500)));

$renewal = Svea::checkout()->getRecurringOrder($token, $renewal->id()); // renewals are fetched via the token endpoint
$status = Svea::checkout()->getRecurringToken($token); // RecurringToken: isActive(), paymentMethod(), expiryMonth(), expiryYear()
Svea::checkout()->cancelRecurringToken($token);
```

Recurring must be enabled on the merchant account, and Svea limits each token to three orders per day in production. Failures expose Svea's error code via `$e->sveaErrorCode()` — see [Error Handling](../guide/error-handling.md#svea-error-codes).

## Builders reference

- **`CheckoutOrder`** — `currency()`, `locale()`, `countryCode()`, `clientOrderNumber()`, `merchantSettings()`, `addRow()`, plus optional `merchantData()`, `partnerKey()`, `recurring()`, `requireElectronicIdAuthentication()`, `metadata()`
- **`MerchantSettings`** — `pushUri()`, `termsUri()`, `confirmationUri()`, `checkoutUri()`
- **`OrderRow`** — `sku()`, `name()`, `quantity()`, `unitPrice()`, `vatPercent()`, `discountPercent()`, `unit()`

All builders use the **minor-unit** convention (`100` = 1 unit, `2500` = 25%).
