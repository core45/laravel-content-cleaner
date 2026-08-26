<?php

declare(strict_types=1);

namespace Core45\ContentCleaner\Services;

use Core45\ContentCleaner\Exceptions\CleanerUnavailableException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Throwable;

/**
 * Thin transport for the watermarks-remover HTTP sidecar.
 *
 * Owns base64 framing, bearer auth, timeouts and response validation. Every
 * higher-level service goes through here so there is exactly one place where a
 * malformed reply can leak into the application.
 */
final class WatermarksClient
{
    public function __construct(
        private readonly HttpFactory $http,
        private readonly string $baseUrl,
        private readonly ?string $apiKey,
        private readonly int $timeout,
        private readonly int $connectTimeout,
    ) {}

    /**
     * @param  array<string, bool|string>  $options
     * @return array{content: string, report: array<string, mixed>}
     *
     * @throws CleanerUnavailableException
     */
    public function clean(string $payload, string $name, array $options = []): array
    {
        $body = ['file' => base64_encode($payload), 'name' => $name];

        if ($options !== []) {
            $body['options'] = $options;
        }

        $response = $this->post('/clean', $body);

        $cleaned = $response['cleaned'] ?? null;

        if (!is_string($cleaned)) {
            throw CleanerUnavailableException::badResponse("missing 'cleaned' in /clean response");
        }

        $decoded = base64_decode($cleaned, true);

        if ($decoded === false) {
            throw CleanerUnavailableException::badResponse('cleaned payload was not valid base64');
        }

        /** @var array<string, mixed> $report */
        $report = is_array($response['report'] ?? null) ? $response['report'] : [];

        return ['content' => $decoded, 'report' => $report];
    }

    /**
     * The stylometry scorer lives on /detect only. /clean accepts detect_before
     * and detect_after, but those run the vendor detectors alone and come back
     * empty on a stock deployment -- verified against a running service.
     *
     * @return list<array<string, mixed>>
     *
     * @throws CleanerUnavailableException
     */
    public function detect(string $payload, string $name): array
    {
        $response = $this->post('/detect', [
            'file' => base64_encode($payload),
            'name' => $name,
        ]);

        $detections = $response['detections'] ?? null;

        if (!is_array($detections)) {
            throw CleanerUnavailableException::badResponse("missing 'detections' in /detect response");
        }

        /** @var list<array<string, mixed>> $detections */
        return array_values(array_filter($detections, 'is_array'));
    }

    /**
     * @return array{suspicious: bool, kind: string, report: array<string, mixed>}
     *
     * @throws CleanerUnavailableException
     */
    public function inspect(string $payload, string $name): array
    {
        $response = $this->post('/inspect', [
            'file' => base64_encode($payload),
            'name' => $name,
        ]);

        /** @var array<string, mixed> $report */
        $report = is_array($response['report'] ?? null) ? $response['report'] : [];

        return [
            'suspicious' => (bool) ($response['suspicious'] ?? false),
            'kind' => is_string($response['kind'] ?? null) ? $response['kind'] : 'unknown',
            'report' => $report,
        ];
    }

    public function isHealthy(): bool
    {
        try {
            return (bool) ($this->get('/health')['ok'] ?? false);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Which optional backends the sidecar actually has. Useful for telling a
     * user that pixel-domain removal is unavailable rather than silently not
     * doing it.
     *
     * @return array<string, mixed>
     */
    public function capabilities(): array
    {
        return $this->get('/capabilities');
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     *
     * @throws CleanerUnavailableException
     */
    private function post(string $path, array $body): array
    {
        try {
            $response = $this->request()->post($this->baseUrl.$path, $body);
        } catch (Throwable $e) {
            throw CleanerUnavailableException::transport($e->getMessage());
        }

        return $this->validate($response, $path);
    }

    /**
     * Every response, GET or POST, must clear the same three bars: transport
     * succeeded, the body is JSON, and the service itself reported success.
     *
     * @return array<string, mixed>
     *
     * @throws CleanerUnavailableException
     */
    private function validate(Response $response, string $path): array
    {
        if ($response->failed()) {
            throw CleanerUnavailableException::badResponse("HTTP {$response->status()} from {$path}");
        }

        $payload = $response->json();

        if (!is_array($payload)) {
            throw CleanerUnavailableException::badResponse("non-JSON body from {$path}");
        }

        if (($payload['ok'] ?? false) !== true) {
            $error = is_string($payload['error'] ?? null) ? $payload['error'] : 'unknown error';

            throw CleanerUnavailableException::badResponse("{$path}: {$error}");
        }

        /** @var array<string, mixed> $payload */
        return $payload;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws CleanerUnavailableException
     */
    private function get(string $path): array
    {
        try {
            $response = $this->request()->get($this->baseUrl.$path);
        } catch (Throwable $e) {
            throw CleanerUnavailableException::transport($e->getMessage());
        }

        // Validated exactly like post(): a 401 or 500 that happens to carry a
        // JSON body must not reach a caller looking like data. capabilities()
        // in particular returns this array straight through, so an unchecked
        // error object here would be read as a capability set.
        return $this->validate($response, $path);
    }

    private function request(): PendingRequest
    {
        $request = $this->http
            ->timeout($this->timeout)
            ->connectTimeout($this->connectTimeout)
            ->acceptJson();

        return $this->apiKey === null || $this->apiKey === ''
            ? $request
            : $request->withToken($this->apiKey);
    }
}
