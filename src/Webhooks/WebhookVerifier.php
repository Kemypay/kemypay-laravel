<?php

declare(strict_types=1);

namespace KemyPay\Laravel\Webhooks;

use KemyPay\Exception\InvalidArgumentException;
use KemyPay\Exception\SignatureVerificationException;
use KemyPay\Resource\Event;
use KemyPay\Webhook;

/**
 * Verifies a delivery against every configured secret (the endpoint secret first, then the additional ones), with
 * the HMAC-SHA256 check of kemypay-php: constant-time comparison, 5 minute window, raw body.
 */
final class WebhookVerifier
{
    /** @var list<string> */
    private readonly array $secrets;

    /**
     * @param list<string> $secrets
     */
    public function __construct(array $secrets, private readonly int $tolerance = Webhook::DEFAULT_TOLERANCE)
    {
        $this->secrets = array_values(array_unique(array_filter(
            array_map(static fn (mixed $secret): string => is_string($secret) ? trim($secret) : '', $secrets),
            static fn (string $secret): bool => $secret !== '',
        )));
    }

    /**
     * @param array{secret?: mixed, additional_secrets?: mixed, tolerance?: mixed} $config the `kemypay.webhook` config
     */
    public static function fromConfig(array $config): self
    {
        $additional = $config['additional_secrets'] ?? [];
        $secrets = array_merge([$config['secret'] ?? ''], is_array($additional) ? array_values($additional) : [$additional]);

        return new self(
            array_values(array_map(static fn (mixed $s): string => is_string($s) ? $s : '', $secrets)),
            is_numeric($config['tolerance'] ?? null) ? (int) $config['tolerance'] : Webhook::DEFAULT_TOLERANCE,
        );
    }

    public function hasSecret(): bool
    {
        return $this->secrets !== [];
    }

    /**
     * @throws InvalidArgumentException               no secret configured
     * @throws SignatureVerificationException         missing or malformed header, wrong signature, too old or too new
     * @throws \KemyPay\Exception\UnexpectedValueException correctly signed, but not a KemyPay event
     */
    public function verify(string $payload, ?string $signatureHeader): Event
    {
        if (!$this->hasSecret()) {
            throw new InvalidArgumentException('KemyPay: set KEMYPAY_WEBHOOK_SECRET in your .env (the signing secret of your endpoint, in Developers → Webhooks). Webhooks are refused until then.');
        }

        $failure = null;
        foreach ($this->secrets as $secret) {
            try {
                Webhook::verifySignature($payload, $signatureHeader, $secret, $this->tolerance);
            } catch (SignatureVerificationException $e) {
                $failure = $e;
                continue;
            }

            return Webhook::constructEvent($payload, $signatureHeader, $secret, $this->tolerance);
        }

        throw $failure ?? new SignatureVerificationException('Signature mismatch.', $signatureHeader);
    }
}
