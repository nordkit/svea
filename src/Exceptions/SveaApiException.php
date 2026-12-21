<?php

declare(strict_types=1);

namespace Svea\Exceptions;

use Svea\Transport\SveaResponse;

/**
 * Thrown for any non-2xx HTTP response from the Svea API.
 *
 * Carries the raw {@see SveaResponse} for inspection, as well as the parsed
 * HTTP status code and the full Svea error payload.
 *
 * Concrete subtypes cover the most common error statuses:
 * - {@see SveaAuthenticationException} — 401 invalid credentials
 * - {@see SveaInvalidRequestException} — 400 validation failure
 * - {@see SveaNotFoundException}       — 404 resource not found
 * - {@see SveaRateLimitException}      — 429 rate limit exceeded
 *
 * All other non-2xx responses are thrown as `SveaApiException` directly.
 *
 * Svea Checkout reports error details in the `X-SVEACHECKOUT-ERRORCODE` and
 * `X-SVEACHECKOUT-ERRORMESSAGE` response headers rather than the body. These
 * are exposed via {@see sveaErrorCode()} and {@see sveaErrorMessage()}.
 */
class SveaApiException extends SveaException
{
    /** Response header carrying the Svea Checkout error code. */
    public const ERROR_CODE_HEADER = 'X-SVEACHECKOUT-ERRORCODE';

    /** Response header carrying the Svea Checkout error message. */
    public const ERROR_MESSAGE_HEADER = 'X-SVEACHECKOUT-ERRORMESSAGE';

    /** HTTP status code returned by the Svea API. */
    public readonly int $statusCode;

    /**
     * Raw error payload from the Svea API response body.
     *
     * @var array<string, mixed>
     */
    public readonly array $sveaError;

    /**
     * @param  SveaResponse  $response  The raw HTTP response that triggered this exception.
     */
    public function __construct(protected readonly SveaResponse $response)
    {
        $this->statusCode = $response->statusCode;
        $this->sveaError = $response->json;

        parent::__construct(
            message: $response->json['Message']
                ?? self::headerValue($response, self::ERROR_MESSAGE_HEADER)
                ?? "Svea API error [{$response->statusCode}]",
            code: $response->statusCode,
        );
    }

    /**
     * Return the raw HTTP response that triggered this exception.
     */
    public function getLastResponse(): SveaResponse
    {
        return $this->response;
    }

    /**
     * Return the Svea error code from the `X-SVEACHECKOUT-ERRORCODE` header.
     *
     * Examples for recurring orders: 901 token does not exist, 903 recurring
     * not enabled, 906 throttled, 907 token expired, 909 consent amount limit
     * exceeded, 910 transaction declined.
     *
     * @return int|null The error code, or null when the header is missing or not numeric.
     */
    public function sveaErrorCode(): ?int
    {
        $value = self::headerValue($this->response, self::ERROR_CODE_HEADER);

        return $value !== null && ctype_digit($value) ? (int) $value : null;
    }

    /**
     * Return the Svea error message from the `X-SVEACHECKOUT-ERRORMESSAGE` header.
     *
     * @return string|null The error message, or null when the header is missing.
     */
    public function sveaErrorMessage(): ?string
    {
        return self::headerValue($this->response, self::ERROR_MESSAGE_HEADER);
    }

    /**
     * Read the first value of a response header, matching the name case-insensitively.
     *
     * @return string|null The trimmed header value, or null when missing or empty.
     */
    private static function headerValue(SveaResponse $response, string $name): ?string
    {
        foreach ($response->headers as $header => $values) {
            if (strcasecmp((string) $header, $name) !== 0) {
                continue;
            }

            $value = trim((string) ($values[0] ?? ''));

            return $value === '' ? null : $value;
        }

        return null;
    }
}
