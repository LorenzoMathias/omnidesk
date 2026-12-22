<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use PDO;
use Throwable;

class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $dbStatus = 'ok';
        $dbInfo = [];
        $httpStatus = 200;

        try {
            // Executa duas consultas parametrizadas seguidas para validar
            // PDO::ATTR_EMULATE_PREPARES => true sob PgBouncer em modo transaction.
            $first = DB::selectOne(
                'SELECT current_database() AS database, version() AS pg_version, (?::int + ?::int) AS probe',
                [20, 22]
            );
            $second = DB::selectOne(
                'SELECT (?::text) AS mode_check',
                ['pgbouncer-transaction-ok']
            );

            $pdo = DB::connection()->getPdo();
            $emulatePrepares = (bool) $pdo->getAttribute(PDO::ATTR_EMULATE_PREPARES);

            $dbInfo = [
                'connection' => config('database.default'),
                'host' => config('database.connections.pgsql.host'),
                'port' => (int) config('database.connections.pgsql.port'),
                'database' => $first->database ?? null,
                'pg_version' => $first->pg_version ?? null,
                'emulate_prepares' => $emulatePrepares,
                'prepared_statement_probe' => ($first->probe === 42 && $second->mode_check === 'pgbouncer-transaction-ok'),
            ];
        } catch (Throwable $e) {
            $dbStatus = 'error';
            $dbInfo = ['message' => $e->getMessage()];
            $httpStatus = 503;
        }

        $passportKeysReady = is_file(storage_path('oauth-private.key'))
            && is_file(storage_path('oauth-public.key'));

        return response()->json([
            'status' => $dbStatus === 'ok' ? 'ok' : 'degraded',
            'service' => 'omnidesk-api',
            'laravel_version' => app()->version(),
            'php_version' => PHP_VERSION,
            'database' => $dbInfo,
            'passport_keys_ready' => $passportKeysReady,
            'timestamp' => now()->toIso8601String(),
        ], $httpStatus);
    }
}
