<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * GET /api/v1/health — a quick install check for shared hosting. Only yes/no answers and the PHP
 * version: never paths, keys or settings. Open it in a browser after uploading the API.
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $checks = [];
        $checks['php_8_2_or_newer'] = version_compare(PHP_VERSION, '8.2.0', '>=');
        foreach (['sodium', 'gd', 'mbstring', 'pdo_mysql', 'openssl', 'fileinfo', 'curl', 'zip', 'bcmath'] as $ext) {
            $checks['ext_'.$ext] = extension_loaded($ext);
        }
        $checks['gd_webp'] = function_exists('imagewebp');
        $checks['app_key_set'] = (string) config('app.key') !== '';
        $checks['ticket_signing_key_set'] = (string) config('ticketkatun.signing.secret') !== '' || is_readable((string) config('ticketkatun.signing.secret_file'));
        $checks['pepper_set'] = (string) config('ticketkatun.pepper') !== '';
        try {
            DB::select('select 1');
            $checks['database'] = true;
            $checks['database_imported'] = DB::table('migrations')->exists();
        } catch (Throwable) {
            $checks['database'] = false;
            $checks['database_imported'] = false;
        }
        $checks['storage_writable'] = is_writable(storage_path('framework')) && is_writable(storage_path('logs'));
        $checks['bootstrap_cache_writable'] = is_writable(base_path('bootstrap/cache'));
        try {
            $probe = '.health-'.bin2hex(random_bytes(4));
            Storage::disk('public')->put($probe, 'ok');
            Storage::disk('public')->delete($probe);
            $checks['uploads_writable'] = true;
        } catch (Throwable) {
            $checks['uploads_writable'] = false;
        }
        $beat = (int) Cache::get('tk:scheduler_heartbeat', 0);
        $checks['cron_running'] = $beat > 0 && time() - $beat < 300;
        $checks['debug_off'] = ! config('app.debug');
        $checks['demo_payments_off'] = ! config('app.payment_fake');

        $ok = ! in_array(false, array_diff_key($checks, ['cron_running' => 1]), true);

        return response()->json(['ok' => $ok, 'php' => PHP_VERSION, 'checks' => $checks], $ok ? 200 : 500)
            ->header('Cache-Control', 'no-store');
    }
}
