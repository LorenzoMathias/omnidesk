<?php

namespace App\Services;

use App\Exceptions\AiServiceException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class AiAssistantClient
{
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
        try {
            $response = $this->client()->get('/v1/providers');
        } catch (ConnectionException $exception) {
            throw new AiServiceException(
                'Serviço de IA temporariamente indisponível.',
                503,
                $exception
            );
        }

        if ($response->failed()) {
            throw new AiServiceException(
                (string) ($response->json('detail') ?? 'Falha ao consultar provedores do serviço de IA.'),
                $response->status() >= 400 && $response->status() < 500 ? $response->status() : 502
            );
        }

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
        try {
            $response = $this->client()->post($path, $payload);
        } catch (ConnectionException $exception) {
            throw new AiServiceException(
                'Serviço de IA temporariamente indisponível.',
                503,
                $exception
            );
        }

        if ($response->failed()) {
            $detail = (string) ($response->json('detail') ?? 'Erro ao processar solicitação no serviço de IA.');
            $status = $response->status();

            throw new AiServiceException(
                $detail,
                $status === 400 || $status === 422 ? $status : 502
            );
        }

        /** @var array<string, mixed> $decoded */
        $decoded = $response->json() ?? [];

        return $decoded;
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl((string) config('ai.service_url'))
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('ai.timeout', 30))
            ->withHeaders([
                'X-Internal-Token' => (string) config('ai.internal_token'),
            ]);
    }
}
