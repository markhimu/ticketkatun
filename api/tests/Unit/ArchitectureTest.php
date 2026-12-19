<?php

/**
 * §20.1: "Test that no API path sets status='active' outside the state machine."
 * Scans app/ for writes of a ticket status anywhere except TicketStateMachine.
 */
it('writes ticket status only inside TicketStateMachine', function () {
    $offenders = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path()));
    foreach ($it as $file) {
        if ($file->getExtension() !== 'php' || str_ends_with($file->getPathname(), 'TicketStateMachine.php')) {
            continue;
        }
        $src = file_get_contents($file->getPathname());
        $touchesTickets = str_contains($src, 'Ticket::') || str_contains($src, "table('tickets')") || str_contains($src, '$ticket');
        if (! $touchesTickets) {
            continue;
        }
        // Ticket status writes. Audit payloads and enum casts are not writes.
        foreach (explode("\n", $src) as $n => $line) {
            if (str_contains($line, 'Audit::record') || str_contains($line, 'TicketStatus::class')) {
                continue;
            }
            if (preg_match('/[\'"](?:tickets\.)?status[\'"]\s*=>\s*(?:TicketStatus::|[\'"](?:active|used|inactive|available|reserved|void)[\'"])/', $line)
                || preg_match('/->status\s*=\s*TicketStatus::/', $line)) {
                $offenders[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname()).':'.($n + 1);
            }
        }
    }
    expect($offenders)->toBe([]);
});

it('never uses DomPDF or Chromium based PDF tools', function () {
    $composer = json_decode(file_get_contents(base_path('composer.json')), true);
    $all = array_keys(($composer['require'] ?? []) + ($composer['require-dev'] ?? []));
    expect($all)->not->toContain('dompdf/dompdf')->not->toContain('barryvdh/laravel-dompdf')->not->toContain('spatie/browsershot');
});

it('only depends on the packages allowed by the dependency policy', function () {
    $composer = json_decode(file_get_contents(base_path('composer.json')), true);
    $allowed = ['php', 'laravel/framework', 'laravel/sanctum', 'chillerlan/php-qrcode', 'mpdf/mpdf', 'pragmarx/google2fa', 'laravel/tinker'];
    expect(array_diff(array_keys($composer['require']), $allowed))->toBe([]);
});
