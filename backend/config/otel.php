<?php

return [
    'enabled' => filter_var(env('OTEL_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'service_name' => (string) env('OTEL_SERVICE_NAME', 'omnidesk-backend'),
    'service_version' => (string) env('OTEL_SERVICE_VERSION', '1.0.0'),
    'exporter_endpoint' => rtrim((string) env('OTEL_EXPORTER_OTLP_ENDPOINT', 'http://otel-collector:4318'), '/'),
    'timeout' => (float) env('OTEL_EXPORTER_TIMEOUT', 1.5),
];
