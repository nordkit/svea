# Error Handling

The SDK uses a typed exception hierarchy:

```
SveaException                            (base)
├── SveaApiException                     (any non-2xx — ->statusCode, ->sveaErrorCode(), ->sveaErrorMessage(), ->getLastResponse())
│   ├── SveaAuthenticationException      (401)
│   ├── SveaInvalidRequestException      (400 — ->errors[])
│   ├── SveaNotFoundException            (404)
│   └── SveaRateLimitException           (429 — auto-retried if max_retries > 0)
├── SveaConnectionException              (network failure / timeout — auto-retried)
└── SignatureVerificationException        (inbound webhook HMAC mismatch)
```

## Catching errors

```php
use Svea\Exceptions\SveaApiException;
use Svea\Exceptions\SveaNotFoundException;

try {
    $order = Svea::admin()->order('12345678')->get();
} catch (SveaNotFoundException $e) {
    // 404 — order not found
} catch (SveaApiException $e) {
    $e->statusCode;         // int
    $e->sveaErrorCode();    // int|null — X-SVEACHECKOUT-ERRORCODE header, e.g. 907
    $e->sveaErrorMessage(); // string|null — X-SVEACHECKOUT-ERRORMESSAGE header
    $e->sveaError;          // array — decoded response body
    $e->getLastResponse();  // SveaResponse — raw body, headers, status
}
```

## Svea error codes

Svea Checkout returns error details in response headers, not the body. `sveaErrorCode()` and `sveaErrorMessage()` read `X-SVEACHECKOUT-ERRORCODE` and `X-SVEACHECKOUT-ERRORMESSAGE` (header names are matched case-insensitively) and return `null` when the headers are missing. When the body has no `Message`, the exception message falls back to the header message.

Common codes for recurring orders:

| Code | Meaning |
| --- | --- |
| 901 | Token does not exist |
| 903 | Recurring orders not enabled for the merchant |
| 906 | Throttled — token used too frequently |
| 907 | Token has expired |
| 909 | Consent amount limit exceeded |
| 910 | Transaction declined |

```php
try {
    Svea::checkout()->createRecurringOrder($token, $order);
} catch (SveaApiException $e) {
    match ($e->sveaErrorCode()) {
        901, 907 => $subscription->markTokenInvalid(),
        910      => $subscription->markPaymentDeclined(),
        default  => throw $e,
    };
}
```

For codes 202, 904, 905, 909, 910 and 911 Svea requires a new `ClientOrderNumber` when retrying.

