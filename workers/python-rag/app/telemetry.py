from __future__ import annotations

from fastapi import FastAPI, Request
from opentelemetry import trace
from opentelemetry.exporter.otlp.proto.http.trace_exporter import OTLPSpanExporter
from opentelemetry.instrumentation.fastapi import FastAPIInstrumentor
from opentelemetry.sdk.resources import Resource
from opentelemetry.sdk.trace import TracerProvider
from opentelemetry.sdk.trace.export import BatchSpanProcessor

from app.config import WorkerConfig

_provider_initialized = False


def configure_telemetry(app: FastAPI, config: WorkerConfig) -> None:
    """Configura OpenTelemetry (W3C traceparent) no FastAPI com exportação OTLP/HTTP opcional."""
    global _provider_initialized

    if not _provider_initialized:
        resource = Resource.create(
            {
                "service.name": config.otel_service_name,
                "service.version": "1.0.0",
            }
        )
        provider = TracerProvider(resource=resource)

        if config.otel_enabled and config.otel_exporter_endpoint:
            exporter = OTLPSpanExporter(
                endpoint=f"{config.otel_exporter_endpoint.rstrip('/')}/v1/traces",
                timeout=2,
            )
            provider.add_span_processor(
                BatchSpanProcessor(
                    exporter,
                    max_queue_size=512,
                    schedule_delay_millis=1000,
                    max_export_batch_size=128,
                )
            )

        trace.set_tracer_provider(provider)
        _provider_initialized = True

    @app.middleware("http")
    async def attach_trace_response_headers(request: Request, call_next):
        response = await call_next(request)
        span = trace.get_current_span()
        ctx = span.get_span_context() if span else None
        if ctx and ctx.is_valid:
            trace_id = f"{ctx.trace_id:032x}"
            span_id = f"{ctx.span_id:016x}"
            flags = f"{int(ctx.trace_flags):02x}"
            response.headers["traceparent"] = f"00-{trace_id}-{span_id}-{flags}"
            response.headers["X-Trace-Id"] = trace_id
        return response

    FastAPIInstrumentor.instrument_app(
        app,
        tracer_provider=trace.get_tracer_provider(),
        excluded_urls="health",
    )


def get_tracer(name: str = "omnidesk.ai_service") -> trace.Tracer:
    return trace.get_tracer(name)
