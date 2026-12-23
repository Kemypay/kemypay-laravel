<?php

declare(strict_types=1);

namespace KemyPay\Laravel\Tests\Fixtures;

use Nyholm\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * A fake PSR-18 client: answers from a queue and records every request. No network call is ever made.
 */
final class MockHttpClient implements ClientInterface
{
    /** @var list<ResponseInterface|\Throwable> */
    private array $queue = [];

    /** @var list<RequestInterface> */
    public array $requests = [];

    /**
     * Queues a KemyPay success envelope.
     *
     * @param array<mixed>|list<array<mixed>> $data
     * @param array<mixed>|null               $pagination
     */
    public function ok(array $data, int $status = 200, ?array $pagination = null, string $requestId = 'a4f8e2c1b3d97056'): self
    {
        $body = ['success' => true, 'data' => $data, 'meta' => ['request_id' => $requestId, 'timestamp' => '2026-12-22T10:00:00+00:00', 'mode' => 'test']];
        if ($pagination !== null) {
            $body['pagination'] = $pagination;
        }

        return $this->json($body, $status, ['X-Request-ID' => $requestId]);
    }

    /**
     * Queues a KemyPay error envelope.
     *
     * @param array<string, mixed> $details
     */
    public function error(int $status, string $code, string $message = 'Refused.', array $details = [], ?string $requestId = 'b5e9f3d2c4a08167'): self
    {
        $error = ['code' => $code, 'message' => $message];
        if ($details !== []) {
            $error['details'] = $details;
        }
        $meta = $requestId !== null ? ['request_id' => $requestId] : [];

        return $this->json(['success' => false, 'error' => $error, 'meta' => $meta], $status);
    }

    /**
     * @param array<mixed>          $body
     * @param array<string, string> $headers
     */
    public function json(array $body, int $status = 200, array $headers = []): self
    {
        return $this->raw((string) json_encode($body), $status, $headers + ['Content-Type' => 'application/json']);
    }

    /**
     * @param array<string, string> $headers
     */
    public function raw(string $body, int $status = 200, array $headers = []): self
    {
        $this->queue[] = new Response($status, $headers, $body);

        return $this;
    }

    public function fail(\Throwable $error): self
    {
        $this->queue[] = $error;

        return $this;
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        $next = array_shift($this->queue);
        if ($next === null) {
            throw new \LogicException('MockHttpClient: no answer queued for ' . $request->getMethod() . ' ' . $request->getUri());
        }
        if ($next instanceof \Throwable) {
            throw $next;
        }

        return $next;
    }

    public function last(): RequestInterface
    {
        $last = end($this->requests);
        if ($last === false) {
            throw new \LogicException('No request was sent.');
        }

        return $last;
    }

    /**
     * JSON body of the last request.
     *
     * @return array<mixed>
     */
    public function lastBody(): array
    {
        $decoded = json_decode((string) $this->last()->getBody(), true);

        return is_array($decoded) ? $decoded : [];
    }

    public function remaining(): int
    {
        return count($this->queue);
    }
}
