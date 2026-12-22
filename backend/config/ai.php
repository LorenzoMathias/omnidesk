<?php

return [
    'service_url' => rtrim((string) env('AI_SERVICE_URL', 'http://ai-service:8090'), '/'),
    'internal_token' => (string) env('AI_INTERNAL_TOKEN', 'omnidesk-internal-ai-dev-token'),
    'timeout' => (int) env('AI_SERVICE_TIMEOUT', 30),
    'default_provider' => (string) env('LLM_PROVIDER', 'auto'),
];
