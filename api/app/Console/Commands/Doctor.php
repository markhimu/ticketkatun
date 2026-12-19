<?php

namespace App\Console\Commands;

use App\Services\Notifier;
use App\Support\KeyRing;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Spec §3.4: health check for shared hosting. */
class Doctor extends Command
{
    protected $signature = 'tk:doctor {--alert : e-mail the admin when a check fails}';

    protected $description = 'Check PHP extensions, storage, cron, queue and signing key';

    public function handle(Notifier $notifier): int
    {
        $checks = [];
        foreach (['sodium', 'gd', 'mbstring', 'intl', 'bcmath', 'zip', 'pdo_mysql', 'openssl', 'fileinfo', 'curl'] as $ext) {
            $checks["ext:$ext"] = extension_loaded($ext);
        }
        $checks['php>=8.3'] = version_compare(PHP_VERSION, '8.3.0', '>=');
        foreach (['storage/app', 'storage/framework/cache', 'storage/logs', 'bootstrap/cache'] as $dir) {
            $checks["writable:$dir"] = is_writable(base_path($dir));
        }
        try {
            DB::select('SELECT 1');
            $checks['database'] = true;
        } catch (Throwable) {
            $checks['database'] = false;
        }
        $beat = (int) Cache::get('tk:scheduler_heartbeat', 0);
        $checks['scheduler (last run < 2 min)'] = $beat > 0 && now()->timestamp - $beat < 120;
        try {
            $backlog = DB::table('jobs')->count();
            $failed = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();
        } catch (Throwable) {
            $backlog = $failed = -1;
        }
        $checks["queue backlog ({$backlog}) < 500"] = $backlog >= 0 && $backlog < 500;
        try {
            $keys = app(KeyRing::class);
            $ok = $keys->hasSecret();
            if ($ok) {
                $probe = random_bytes(16);
                $ok = sodium_crypto_sign_verify_detached($keys->sign($probe), $probe, $keys->publicKey($keys->activeKeyId()));
            }
            $checks['ed25519 signing key loaded'] = $ok;
        } catch (Throwable) {
            $checks['ed25519 signing key loaded'] = false;
        }
        $checks['pepper configured'] = (string) config('ticketkatun.pepper') !== '';
        $checks['APP_DEBUG off in production'] = ! app()->isProduction() || ! config('app.debug');

        $failedChecks = [];
        foreach ($checks as $name => $ok) {
            $this->line(($ok ? '<info>  OK </info>' : '<error>FAIL</error>').'  '.$name);
            if (! $ok) {
                $failedChecks[] = $name;
            }
        }
        if ($failed > 0) {
            $this->warn("  {$failed} failed jobs in the last 24 h");
        }
        if ($failedChecks && $this->option('alert')) {
            $notifier->alertAdmin('system_alert', ['title' => 'tk:doctor failed', 'message' => implode("\n", $failedChecks)]);
        }

        return $failedChecks ? self::FAILURE : self::SUCCESS;
    }
}
