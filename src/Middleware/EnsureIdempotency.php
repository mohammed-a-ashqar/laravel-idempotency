<?php

namespace Alashqar\Idempotency\Middleware;

use Alashqar\Idempotency\BeginResult;
use Alashqar\Idempotency\Contracts\Store;
use Alashqar\Idempotency\Outcome;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/**
 * Makes an endpoint idempotent: a repeated request carrying the same
 * Idempotency-Key returns the original response without executing twice.
 */
class EnsureIdempotency
{
    public function __construct(private readonly Store $store)
    {
    }

    public function handle(Request $request, Closure $next): BaseResponse
    {
        $config = config('idempotency');

        if (! ($config['enabled'] ?? true) || ! in_array($request->getMethod(), $config['methods'] ?? [], true)) {
            return $next($request);
        }

        $headerName = $config['header'] ?? 'Idempotency-Key';
        $key = $request->headers->get($headerName);

        if ($key === null || $key === '') {
            if ($config['enforce'] ?? false) {
                return $this->problem(400, "Missing {$headerName} header.");
            }

            return $next($request);
        }

        if (strlen($key) < 8 || strlen($key) > 255) {
            return $this->problem(400, "Invalid {$headerName}: it must be between 8 and 255 characters.");
        }

        $fingerprint = $this->fingerprint($request);
        $result = $this->store->begin($key, $fingerprint);

        switch ($result->outcome) {
            case Outcome::REPLAY:
                return $this->rebuild($result)->header('Idempotency-Replayed', 'true');

            case Outcome::IN_PROGRESS:
                return $this->problem(409, 'A request with this Idempotency-Key is already being processed.')
                    ->header('Retry-After', '1');

            case Outcome::MISMATCH:
                return $this->problem(422, 'This Idempotency-Key was already used with a different request.');

            case Outcome::FRESH:
            default:
                return $this->execute($request, $next, $key, $config);
        }
    }

    private function execute(Request $request, Closure $next, string $key, array $config): BaseResponse
    {
        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            // A crashed request must not poison the key — release it so the
            // client can retry safely.
            $this->store->forget($key);
            throw $e;
        }

        $status = $response->getStatusCode();

        if (in_array($status, $config['cache_statuses'] ?? [], true)) {
            $this->store->complete($key, $status, [
                'Content-Type' => $response->headers->get('Content-Type'),
            ], (string) $response->getContent());
        } else {
            // Not a cacheable outcome (e.g. a 5xx) — let the client retry.
            $this->store->forget($key);
        }

        $response->headers->set('Idempotency-Key', $key);

        return $response;
    }

    private function fingerprint(Request $request): string
    {
        return hash('sha256', implode('|', [
            $request->getMethod(),
            $request->path(),
            $request->getContent(),
        ]));
    }

    private function rebuild(BeginResult $result): Response
    {
        $response = new Response($result->body, $result->status);

        foreach ($result->headers as $name => $value) {
            if ($value !== null) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }

    private function problem(int $status, string $message): Response
    {
        return new Response(
            json_encode(['message' => $message]),
            $status,
            ['Content-Type' => 'application/json'],
        );
    }
}
