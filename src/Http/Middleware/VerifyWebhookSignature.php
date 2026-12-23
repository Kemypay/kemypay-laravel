<?php

declare(strict_types=1);

namespace KemyPay\Laravel\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use KemyPay\Exception\SignatureVerificationException;
use KemyPay\Exception\UnexpectedValueException;
use KemyPay\Laravel\Webhooks\WebhookVerifier;
use KemyPay\Webhook;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a request that is not a correctly signed, recent KemyPay webhook. On success, the verified event is in
 * `$request->attributes->get('kemypay_event')` (a {@see \KemyPay\Resource\Event}).
 *
 * Alias: `kemypay.webhook`. Already on the webhook route of the package; add it to your own route if you disable it.
 *
 * - 401: missing or malformed `X-KemyPay-Signature`, wrong signature, delivery older than the tolerance.
 * - 400: signed correctly, but the body is not a KemyPay event.
 * - An exception (500) when no secret is configured: KemyPay retries the delivery once you fix it.
 */
final class VerifyWebhookSignature
{
    public const ATTRIBUTE = 'kemypay_event';

    public function __construct(
        private readonly WebhookVerifier $verifier,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        try {
            // The RAW body, exactly as received: a re-encoded JSON would never match the signature.
            $event = $this->verifier->verify($request->getContent(), $request->headers->get(Webhook::SIGNATURE_HEADER));
        } catch (SignatureVerificationException $e) {
            $this->logger->warning('KemyPay webhook refused: ' . $e->getMessage());

            return new JsonResponse(['error' => 'Invalid signature'], 401);
        } catch (UnexpectedValueException $e) {
            $this->logger->warning('KemyPay webhook refused: ' . $e->getMessage());

            return new JsonResponse(['error' => 'Invalid payload'], 400);
        }

        $request->attributes->set(self::ATTRIBUTE, $event);

        return $next($request);
    }
}
