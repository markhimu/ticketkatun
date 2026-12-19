<?php

/**
 * §23: concurrency against a real MySQL test database with parallel PHP processes.
 * Data is committed (no wrapping transaction) so workers in other processes can see it.
 */

use App\Models\ScanSession;
use App\Models\Ticket;
use App\Support\TicketToken;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    Artisan::call('migrate:fresh', ['--force' => true]);
    $this->barrier = sys_get_temp_dir().DIRECTORY_SEPARATOR.'tk-barrier-'.bin2hex(random_bytes(6));
});

afterEach(function () {
    @unlink($this->barrier);
});

/**
 * Start one PHP process per job, release them together, collect their JSON output.
 *
 * @param  array<int,array{0:string,1:array}>  $jobs
 */
function runParallel(string $barrier, array $jobs): array
{
    $env = array_merge(getenv(), [
        'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => config('database.connections.mysql.database'),
        'DB_HOST' => config('database.connections.mysql.host'), 'DB_PORT' => (string) config('database.connections.mysql.port'),
        'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'null', 'SESSION_DRIVER' => 'array', 'MAIL_MAILER' => 'array',
        'TK_PEPPER' => config('ticketkatun.pepper'), 'TICKET_SIGNING_SECRET' => config('ticketkatun.signing.secret'), 'TICKET_SIGNING_KEY_ID' => '1',
        'TICKET_PUBLIC_KEYS' => '',
    ]);
    // Output goes to files, not pipes: a worker can never block on a full pipe buffer.
    $procs = [];
    foreach ($jobs as $i => [$action, $args]) {
        $args['barrier'] = $barrier;
        $out = $barrier.'-'.$i.'.out';
        $err = $barrier.'-'.$i.'.err';
        // A read timeout turns a lost MySQL reply into a visible error instead of a silent hang.
        $cmd = [PHP_BINARY, '-d', 'mysqlnd.net_read_timeout=15', __DIR__.DIRECTORY_SEPARATOR.'worker.php', $action, json_encode($args)];
        $p = proc_open($cmd, [0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'], 1 => ['file', $out, 'w'], 2 => ['file', $err, 'w']], $pipes, base_path(), $env);
        $procs[] = [$p, $out, $err];
    }
    usleep(2_500_000); // let every worker boot and reach the barrier
    touch($barrier);

    $deadline = microtime(true) + 240;
    foreach ($procs as [$p]) {
        while (proc_get_status($p)['running'] && microtime(true) < $deadline) {
            usleep(20_000);
        }
    }
    $results = [];
    foreach ($procs as [$p, $out, $err]) {
        $status = proc_get_status($p);
        $running = $status['running'];
        if ($running) {
            PHP_OS_FAMILY === 'Windows' ? exec('taskkill /F /T /PID '.(int) $status['pid'].' 2>NUL') : posix_kill($status['pid'], 9);
        }
        proc_close($p);
        $stdout = (string) @file_get_contents($out);
        $stderr = (string) @file_get_contents($err);
        @unlink($out);
        @unlink($err);
        expect($running)->toBeFalse("Worker timed out. stdout: {$stdout} stderr: ".substr($stderr, 0, 2000));
        $decoded = json_decode(trim((string) collect(explode("\n", trim($stdout)))->last()), true);
        expect($decoded)->toBeArray("Worker output: {$stdout} ".substr($stderr, 0, 2000));
        expect($decoded)->not->toHaveKey('error');
        $results[] = $decoded;
    }

    return $results;
}

it('sells exactly 100 tickets to 500 concurrent buyers', function () {
    [$org] = $this->organization();
    $event = $this->event($org, [[100000, 100, 100]], 100);
    $type = $event->ticketTypes()->first();

    $jobs = [];
    for ($w = 0; $w < 20; $w++) {
        $phones = [];
        for ($i = 0; $i < 25; $i++) {
            $phones[] = '017'.str_pad((string) ($w * 100 + $i), 8, '0', STR_PAD_LEFT);
        }
        $jobs[] = ['reserve', ['event_id' => $event->id, 'type_id' => $type->id, 'phones' => $phones]];
    }
    $results = runParallel($this->barrier, $jobs);

    expect(array_sum(array_column($results, 'ok')))->toBe(100)
        ->and(array_sum(array_column($results, 'fail')))->toBe(400)
        ->and(Ticket::query()->where('event_id', $event->id)->where('status', 'reserved')->count())->toBe(100)
        ->and(Ticket::query()->where('event_id', $event->id)->whereNotNull('order_id')->distinct('order_id')->count('order_id'))->toBe(100)
        ->and(DB::table('orders')->where('event_id', $event->id)->count())->toBe(100);
});

it('lets exactly one of 20 parallel approves win', function () {
    [$org] = $this->organization();
    $event = $this->event($org, [[100000, 10, 0]]);
    $gate = $this->gate($event);
    $ticket = $this->setStatus($this->offlineTicket($event), 'active');

    $jobs = [];
    for ($i = 0; $i < 20; $i++) {
        [$u, , $device] = $this->staff($org, $event, 'gate_staff');
        $session = ScanSession::create(['ticket_id' => $ticket->id, 'user_id' => $u->id, 'device_id' => $device->id, 'gate_id' => $gate->id, 'expires_at' => now()->addMinutes(5)]);
        $jobs[] = ['approve', ['user_id' => $u->id, 'device_id' => $device->id, 'session_id' => $session->id]];
    }
    $results = array_count_values(array_column(runParallel($this->barrier, $jobs), 'result'));
    ksort($results);

    expect($results)->toBe(['already_used' => 19, 'approved' => 1])
        ->and($ticket->fresh()->status->value)->toBe('used')
        ->and(DB::table('scan_logs')->where('ticket_id', $ticket->id)->where('result', 'approved')->count())->toBe(1);
});

it('lets only one of two sellers activate the same ticket', function () {
    [$org] = $this->organization();
    $event = $this->event($org, [[100000, 10, 0]]);
    $ticket = $this->offlineTicket($event);
    $jobs = [];
    for ($i = 0; $i < 2; $i++) {
        [$u, , $device] = $this->staff($org, $event, 'seller');
        $jobs[] = ['activate', ['user_id' => $u->id, 'device_id' => $device->id, 'ticket_id' => $ticket->id]];
    }
    $results = array_count_values(array_column(runParallel($this->barrier, $jobs), 'result'));
    ksort($results);

    expect($results)->toBe(['activated' => 1, 'not_inactive' => 1]);
});

it('admits 2000 tickets exactly once while copies are scanned at the same time', function () {
    [$org] = $this->organization();
    $event = $this->event($org, [[100000, 2000, 0]], 2000, true, ['offline_activation_required' => false]);
    $gate = $this->gate($event);
    $tokens = Ticket::query()->where('event_id', $event->id)->orderBy('serial')->get()->map(fn ($t) => app(TicketToken::class)->issue($t))->all();

    // 8 gates scan the originals; 8 more scan photocopies of the same tickets in reverse order.
    $jobs = [];
    $chunks = array_chunk($tokens, 250);
    foreach ($chunks as $chunk) {
        foreach ([$chunk, array_reverse($chunk)] as $list) {
            [$u, , $device] = $this->staff($org, $event, 'gate_staff');
            $jobs[] = ['entry', ['user_id' => $u->id, 'device_id' => $device->id, 'gate_id' => $gate->id, 'tokens' => $list]];
        }
    }
    $results = runParallel($this->barrier, $jobs);
    $totals = [];
    foreach ($results as $r) {
        foreach ($r['counts'] as $k => $v) {
            $totals[$k] = ($totals[$k] ?? 0) + $v;
        }
    }

    expect($totals['approved'] ?? 0)->toBe(2000)
        ->and($totals['already_used'] ?? 0)->toBe(2000)
        ->and(array_keys($totals))->toEqualCanonicalizing(['approved', 'already_used'])
        ->and(Ticket::query()->where('event_id', $event->id)->where('status', 'used')->count())->toBe(2000)
        ->and(DB::table('scan_logs')->where('event_id', $event->id)->where('result', 'approved')->selectRaw('ticket_id, COUNT(*) c')->groupBy('ticket_id')->having('c', '>', 1)->count())->toBe(0);
})->group('slow');
