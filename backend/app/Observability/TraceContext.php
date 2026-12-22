<?php

namespace App\Observability;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class TraceContext
{
    public const SPAN_KIND_INTERNAL = 1;

    public const SPAN_KIND_SERVER = 2;

    public const SPAN_KIND_CLIENT = 3;

    public const STATUS_UNSET = 0;

    public const STATUS_OK = 1;

    public const STATUS_ERROR = 2;

    private ?string $traceId = null;

    private ?string $rootSpanId = null;

    private ?string $remoteParentSpanId = null;

    private string $traceFlags = '01';

    private bool $started = false;

    /** @var array<string, mixed>|null */
    private ?array $rootSpan = null;

    /** @var list<array<string, mixed>> */
    private array $childSpans = [];

    public function reset(): void
    {
        $this->traceId = null;
        $this->rootSpanId = null;
        $this->remoteParentSpanId = null;
        $this->traceFlags = '01';
        $this->started = false;
        $this->rootSpan = null;
        $this->childSpans = [];
    }

    public function startFromRequest(Request $request): void
    {
        $this->reset();

        $incoming = $this->parseTraceparent($request->header('traceparent'));
        if ($incoming !== null) {
            $this->traceId = $incoming['trace_id'];
            $this->remoteParentSpanId = $incoming['parent_span_id'];
            $this->traceFlags = $incoming['trace_flags'];
        } else {
            $this->traceId = $this->generateHex(16);
            $this->remoteParentSpanId = null;
            $this->traceFlags = '01';
        }

        $this->rootSpanId = $this->generateHex(8);
        $this->started = true;

        $this->rootSpan = [
            'traceId' => $this->traceId,
            'spanId' => $this->rootSpanId,
            'parentSpanId' => $this->remoteParentSpanId,
            'name' => sprintf('%s %s', $request->getMethod(), '/'.ltrim($request->path(), '/')),
            'kind' => self::SPAN_KIND_SERVER,
            'startTimeUnixNano' => $this->nowUnixNano(),
            'endTimeUnixNano' => null,
            'attributes' => [
                'http.request.method' => $request->getMethod(),
                'url.path' => '/'.ltrim($request->path(), '/'),
                'url.scheme' => $request->getScheme(),
                'server.address' => $request->getHost(),
            ],
            'statusCode' => self::STATUS_OK,
            'statusMessage' => '',
        ];
    }

    public function ensureStarted(): void
    {
        if ($this->started && $this->traceId !== null && $this->rootSpanId !== null) {
            return;
        }

        $this->traceId = $this->generateHex(16);
        $this->rootSpanId = $this->generateHex(8);
        $this->remoteParentSpanId = null;
        $this->traceFlags = '01';
        $this->started = true;
    }

    public function traceId(): string
    {
        $this->ensureStarted();

        return (string) $this->traceId;
    }

    public function rootSpanId(): string
    {
        $this->ensureStarted();

        return (string) $this->rootSpanId;
    }

    public function traceparent(?string $spanId = null): string
    {
        $this->ensureStarted();
        $activeSpanId = $spanId ?? (string) $this->rootSpanId;

        return sprintf('00-%s-%s-%s', $this->traceId, $activeSpanId, $this->traceFlags);
    }

    /**
     * Inicia um span filho (ex.: chamada HTTP CLIENT ao ai-service) e devolve o índice + header traceparent propagável.
     *
     * @param  array<string, scalar|null>  $attributes
     * @return array{index: int, span_id: string, traceparent: string}
     */
    public function startChildSpan(string $name, int $kind = self::SPAN_KIND_CLIENT, array $attributes = []): array
    {
        $this->ensureStarted();

        $spanId = $this->generateHex(8);
        $index = count($this->childSpans);

        $this->childSpans[$index] = [
            'traceId' => $this->traceId,
            'spanId' => $spanId,
            'parentSpanId' => $this->rootSpanId,
            'name' => $name,
            'kind' => $kind,
            'startTimeUnixNano' => $this->nowUnixNano(),
            'endTimeUnixNano' => null,
            'attributes' => array_filter($attributes, static fn ($v): bool => $v !== null),
            'statusCode' => self::STATUS_OK,
            'statusMessage' => '',
        ];

        return [
            'index' => $index,
            'span_id' => $spanId,
            'traceparent' => $this->traceparent($spanId),
        ];
    }

    /**
     * @param  array<string, scalar|null>  $attributes
     */
    public function finishChildSpan(
        int $index,
        int $statusCode = self::STATUS_OK,
        array $attributes = [],
        string $statusMessage = ''
    ): void {
        if (! isset($this->childSpans[$index])) {
            return;
        }

        $this->childSpans[$index]['endTimeUnixNano'] = $this->nowUnixNano();
        $this->childSpans[$index]['statusCode'] = $statusCode;
        $this->childSpans[$index]['statusMessage'] = $statusMessage;

        foreach ($attributes as $key => $value) {
            if ($value !== null) {
                $this->childSpans[$index]['attributes'][$key] = $value;
            }
        }
    }

    public function finishRootSpan(int $httpStatus, ?string $routePattern = null, ?string $errorMessage = null): void
    {
        if ($this->rootSpan === null) {
            return;
        }

        if ($routePattern !== null && $routePattern !== '') {
            $method = (string) ($this->rootSpan['attributes']['http.request.method'] ?? 'HTTP');
            $normalizedRoute = '/'.ltrim($routePattern, '/');
            $this->rootSpan['name'] = "{$method} {$normalizedRoute}";
            $this->rootSpan['attributes']['http.route'] = $normalizedRoute;
        }

        $this->rootSpan['attributes']['http.response.status_code'] = $httpStatus;
        $this->rootSpan['endTimeUnixNano'] = $this->nowUnixNano();

        if ($httpStatus >= 500 || $errorMessage !== null) {
            $this->rootSpan['statusCode'] = self::STATUS_ERROR;
            $this->rootSpan['statusMessage'] = $errorMessage ?? "HTTP {$httpStatus}";
        } else {
            $this->rootSpan['statusCode'] = self::STATUS_OK;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function buildOtlpPayload(): array
    {
        $spans = [];

        if ($this->rootSpan !== null) {
            $spans[] = $this->formatSpan($this->rootSpan);
        }

        foreach ($this->childSpans as $child) {
            $spans[] = $this->formatSpan($child);
        }

        return [
            'resourceSpans' => [
                [
                    'resource' => [
                        'attributes' => $this->formatAttributes([
                            'service.name' => (string) config('otel.service_name', 'omnidesk-backend'),
                            'service.version' => (string) config('otel.service_version', '1.0.0'),
                            'deployment.environment.name' => (string) config('app.env', 'local'),
                        ]),
                    ],
                    'scopeSpans' => [
                        [
                            'scope' => [
                                'name' => 'omnidesk.laravel.tracer',
                                'version' => '1.0.0',
                            ],
                            'spans' => $spans,
                        ],
                    ],
                ],
            ],
        ];
    }

    public function export(): void
    {
        if (! config('otel.enabled', false)) {
            return;
        }

        $payload = $this->buildOtlpPayload();
        $spans = $payload['resourceSpans'][0]['scopeSpans'][0]['spans'] ?? [];
        if ($spans === []) {
            return;
        }

        $endpoint = rtrim((string) config('otel.exporter_endpoint', 'http://otel-collector:4318'), '/');
        $timeout = (float) config('otel.timeout', 1.5);

        try {
            Http::timeout($timeout)
                ->connectTimeout(min(0.8, $timeout))
                ->asJson()
                ->post("{$endpoint}/v1/traces", $payload);
        } catch (\Throwable) {
            // Fail-open: telemetria nunca deve degradar ou falhar requisições da API.
        }
    }

    /**
     * @return array{trace_id: string, parent_span_id: string, trace_flags: string}|null
     */
    public function parseTraceparent(?string $header): ?array
    {
        if (! is_string($header)) {
            return null;
        }

        $trimmed = strtolower(trim($header));
        if (! preg_match('/^00-([0-9a-f]{32})-([0-9a-f]{16})-([0-9a-f]{2})$/', $trimmed, $matches)) {
            return null;
        }

        if ($matches[1] === str_repeat('0', 32) || $matches[2] === str_repeat('0', 16)) {
            return null;
        }

        return [
            'trace_id' => $matches[1],
            'parent_span_id' => $matches[2],
            'trace_flags' => $matches[3],
        ];
    }

    /**
     * @param  array<string, mixed>  $span
     * @return array<string, mixed>
     */
    private function formatSpan(array $span): array
    {
        $endTime = $span['endTimeUnixNano'] ?? $this->nowUnixNano();
        $formatted = [
            'traceId' => $span['traceId'],
            'spanId' => $span['spanId'],
            'name' => $span['name'],
            'kind' => $span['kind'],
            'startTimeUnixNano' => (string) $span['startTimeUnixNano'],
            'endTimeUnixNano' => (string) $endTime,
            'attributes' => $this->formatAttributes($span['attributes'] ?? []),
            'status' => array_filter([
                'code' => $span['statusCode'] ?? self::STATUS_OK,
                'message' => ($span['statusMessage'] ?? '') !== '' ? $span['statusMessage'] : null,
            ], static fn ($v): bool => $v !== null),
        ];

        if (! empty($span['parentSpanId'])) {
            $formatted['parentSpanId'] = $span['parentSpanId'];
        }

        return $formatted;
    }

    /**
     * @param  array<string, scalar>  $attributes
     * @return list<array<string, mixed>>
     */
    private function formatAttributes(array $attributes): array
    {
        $result = [];

        foreach ($attributes as $key => $value) {
            if (is_bool($value)) {
                $typed = ['boolValue' => $value];
            } elseif (is_int($value)) {
                $typed = ['intValue' => (string) $value];
            } elseif (is_float($value)) {
                $typed = ['doubleValue' => $value];
            } else {
                $typed = ['stringValue' => (string) $value];
            }

            $result[] = [
                'key' => (string) $key,
                'value' => $typed,
            ];
        }

        return $result;
    }

    private function generateHex(int $bytes): string
    {
        return bin2hex(random_bytes($bytes));
    }

    private function nowUnixNano(): string
    {
        $now = microtime(true);
        $seconds = (int) floor($now);
        $nanos = (int) round(($now - $seconds) * 1_000_000_000);

        return sprintf('%d%09d', $seconds, max(0, min(999_999_999, $nanos)));
    }
}
