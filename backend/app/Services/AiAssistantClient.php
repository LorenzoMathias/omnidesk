<?php

namespace App\Services;

use App\Exceptions\AiServiceException;
use App\Observability\TraceContext;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class AiAssistantClient
{
    public function __construct(
        private readonly TraceContext $traceContext,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function ask(array $payload): array
    {
        return $this->sendPost('/v1/rag/ask', $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function suggestForTicket(array $payload): array
    {
        return $this->sendPost('/v1/rag/ticket-suggest', $payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function providers(): array
    {
        $span = $this->traceContext->startChildSpan(
            'ai-service GET /v1/providers',
            TraceContext::SPAN_KIND_CLIENT,
            [
                'http.request.method' => 'GET',
                'url.path' => '/v1/providers',
                'peer.service' => 'omnidesk-ai-service',
            ]
        );

        try {
            $response = $this->client($span['traceparent'])->get('/v1/providers');
        } catch (ConnectionException $exception) {
            $this->traceContext->finishChildSpan(
                $span['index'],
                TraceContext::STATUS_ERROR,
                ['error.type' => ConnectionException::class],
                $exception->getMessage()
            );

            throw new AiServiceException(
                'Serviço de IA temporariamente indisponível.',
                503,
                $exception
            );
        }

        if ($response->failed()) {
            $this->traceContext->finishChildSpan(
                $span['index'],
                TraceContext::STATUS_ERROR,
                ['http.response.status_code' => $response->status()],
                "HTTP {$response->status()}"
            );

            throw new AiServiceException(
                (string) ($response->json('detail') ?? 'Falha ao consultar provedores do serviço de IA.'),
                $response->status() >= 400 && $response->status() < 500 ? $response->status() : 502
            );
        }

        $this->traceContext->finishChildSpan(
            $span['index'],
            TraceContext::STATUS_OK,
            ['http.response.status_code' => $response->status()]
        );

        /** @var array<string, mixed> $decoded */
        $decoded = $response->json() ?? [];

        return $decoded;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function sendPost(string $path, array $payload): array
    {
        $span = $this->traceContext->startChildSpan(
            "ai-service POST {$path}",
            TraceContext::SPAN_KIND_CLIENT,
            [
                'http.request.method' => 'POST',
                'url.path' => $path,
                'peer.service' => 'omnidesk-ai-service',
                'ai.requested_provider' => (string) ($payload['provider'] ?? 'auto'),
            ]
        );

        try {
            $response = $this->client($span['traceparent'])->post($path, $payload);
        } catch (ConnectionException $exception) {
            $this->traceContext->finishChildSpan(
                $span['index'],
                TraceContext::STATUS_ERROR,
                ['error.type' => ConnectionException::class],
                $exception->getMessage()
            );

            throw new AiServiceException(
                'Serviço de IA temporariamente indisponível.',
                503,
                $exception
            );
        }

        if ($response->failed()) {
            $detail = (string) ($response->json('detail') ?? 'Erro ao processar solicitação no serviço de IA.');
            $status = $response->status();

            $this->traceContext->finishChildSpan(
                $span['index'],
                TraceContext::STATUS_ERROR,
                ['http.response.status_code' => $status],
                $detail
            );

            throw new AiServiceException(
                $detail,
                $status === 400 || $status === 422 ? $status : 502
            );
        }

        $this->traceContext->finishChildSpan(
            $span['index'],
            TraceContext::STATUS_OK,
            ['http.response.status_code' => $response->status()]
        );

        /** @var array<string, mixed> $decoded */
        $decoded = $response->json() ?? [];

        return $decoded;
    }

    private function client(string $traceparent): PendingRequest
    {
        return Http::baseUrl((string) config('ai.service_url'))
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('ai.timeout', 30))
            ->withHeaders([
                'X-Internal-Token' => (string) config('ai.internal_token'),
                'traceparent' => $traceparent,
            ]);
    }
}
