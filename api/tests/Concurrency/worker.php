<?php

/**
 * Concurrency test worker. Boots the app against the test database, waits for the
 * start barrier file, runs one action and prints a JSON result line.
 *
 * Usage: php worker.php <action> <json-args>
 */

use App\Exceptions\ApiException;
use App\Models\Event;
use App\Models\Gate;
use App\Models\ScannerDevice;
use App\Models\User;
use App\Services\ActivationService;
use App\Services\CheckinService;
use App\Services\ReservationService;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[$action, $json] = [$argv[1], $argv[2]];
$args = json_decode($json, true);

// Barrier: everyone starts at the same moment.
$deadline = microtime(true) + 60;
while (! file_exists($args['barrier']) && microtime(true) < $deadline) {
    usleep(1000);
}

$out = [];
try {
    switch ($action) {
        case 'reserve':
            $event = Event::query()->withoutGlobalScopes()->findOrFail($args['event_id']);
            $svc = app(ReservationService::class);
            $ok = $fail = 0;
            foreach ($args['phones'] as $phone) {
                try {
                    $svc->reserve($event, [['ticket_type_id' => $args['type_id'], 'quantity' => 1]], ['name' => 'Bot', 'phone' => $phone], null, 'bkash');
                    $ok++;
                } catch (ApiException $e) {
                    $fail++;
                }
            }
            $out = ['ok' => $ok, 'fail' => $fail];
            break;

        case 'approve':
            $user = User::findOrFail($args['user_id']);
            $device = ScannerDevice::findOrFail($args['device_id']);
            $r = app(CheckinService::class)->approve($user, $device, $args['session_id'], '127.0.0.1');
            $out = ['result' => $r['result']];
            break;

        case 'activate':
            $user = User::findOrFail($args['user_id']);
            $device = ScannerDevice::findOrFail($args['device_id']);
            $r = app(ActivationService::class)->activate($user, $device, $args['ticket_id'], ['sale_method' => 'cash', 'buyer_phone' => '01712345678'], '127.0.0.1');
            $out = ['result' => $r['result']];
            break;

        case 'entry':
            // Scripted gate: scan + approve every token in the list (auto-approve off → two steps).
            $user = User::findOrFail($args['user_id']);
            $device = ScannerDevice::findOrFail($args['device_id']);
            $gate = Gate::query()->with('event')->findOrFail($args['gate_id']);
            $svc = app(CheckinService::class);
            $counts = [];
            foreach ($args['tokens'] as $token) {
                $scan = $svc->scan($user, $device, $gate, $token, null, null, '127.0.0.1');
                $result = $scan['result'];
                if ($result === 'valid_pending') {
                    $result = $svc->approve($user, $device, $scan['scan_session_id'], '127.0.0.1')['result'];
                }
                $counts[$result] = ($counts[$result] ?? 0) + 1;
            }
            $out = ['counts' => $counts];
            break;
    }
} catch (Throwable $e) {
    $out = ['error' => get_class($e).': '.$e->getMessage()];
}

echo json_encode($out), PHP_EOL;
