<?php

namespace App\Http\Middleware;

use App\Observability\TraceContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TraceRequest
{
    public function __construct(
        private readonly TraceContext $traceContext,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->traceContext->startFromRequest($request);

        try {
            /** @var Response $response */
            $response = $next($request);
        } catch (\Throwable $exception) {
            $this->traceContext->finishRootSpan(500, $request->route()?->uri(), $exception->getMessage());
            throw $exception;
        }

        $this->traceContext->finishRootSpan($response->getStatusCode(), $request->route()?->uri());
        $response->headers->set('traceparent', $this->traceContext->traceparent());
        $response->headers->set('X-Trace-Id', $this->traceContext->traceId());

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->traceContext->export();
    }
}
