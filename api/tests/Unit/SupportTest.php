<?php

use App\Support\Crockford;
use App\Support\Csv;
use App\Support\HtmlSanitizer;
use App\Support\LogRedactor;
use App\Support\ManualCode;
use App\Support\Phone;
use Illuminate\Support\Str;

it('masks BD phones as first 3 + last 4', function (string $in, ?string $masked) {
    expect(Phone::mask($in))->toBe($masked);
})->with([
    ['01712345678', '017*****678'],
    ['+8801712345678', '017*****678'],
    ['8801812345678', '018*****678'],
    ['017-1234-5678', '017*****678'],
    ['01212345678', null],
    ['0171234567', null],
]);

it('validates BD mobile numbers 01[3-9]XXXXXXXX', function () {
    expect(Phone::isValid('01311111111'))->toBeTrue()
        ->and(Phone::isValid('01911111111'))->toBeTrue()
        ->and(Phone::isValid('01211111111'))->toBeFalse()
        ->and(Phone::e164('01712345678'))->toBe('+8801712345678');
});

it('hashes phones with the pepper, not plain sha', function () {
    expect(Phone::hash('01712345678'))->toBe(Phone::hash('+8801712345678'))
        ->not->toBe(hash('sha256', '+8801712345678'));
});

it('makes an 8-char crockford manual code that changes on reissue', function () {
    $id = (string) Str::ulid();
    $c1 = ManualCode::for($id, 1);
    $c2 = ManualCode::for($id, 2);
    expect($c1)->toMatch('/^[0-9A-HJKMNP-TV-Z]{8}$/')
        ->and($c1)->not->toBe($c2)
        ->and(ManualCode::format($c1))->toMatch('/^.{4}-.{4}$/')
        ->and(ManualCode::matches($id, 1, strtolower(ManualCode::format($c1))))->toBeTrue()
        ->and(ManualCode::matches($id, 2, $c1))->toBeFalse();
});

it('normalises crockford look-alikes', function () {
    expect(Crockford::normalize('7kq4-m2xo'))->toBe('7KQ4M2X0')
        ->and(Crockford::normalize('il'))->toBe('11');
});

it('strips XSS from rich text', function (string $dirty, string $mustNotContain) {
    expect(strtolower(HtmlSanitizer::clean($dirty)))->not->toContain($mustNotContain);
})->with([
    ['<p>Hi<script>alert(1)</script></p>', '<script'],
    ['<img src=x onerror=alert(1)>', 'onerror'],
    ['<a href="javascript:alert(1)">x</a>', 'javascript:'],
    ['<a href="  JaVaScRiPt:alert(1)">x</a>', 'javascript'],
    ['<iframe src="https://evil"></iframe>', '<iframe'],
    ['<svg onload=alert(1)>', '<svg'],
    ['<p style="background:url(javascript:x)">a</p>', 'style='],
    ['<div onclick="x()">a</div>', 'onclick'],
    ['<img src="data:image/svg+xml,<svg onload=alert(1)>">', 'data:'],
]);

it('keeps allowed formatting and adds safe link rel', function () {
    $out = HtmlSanitizer::clean('<p><strong>Bold</strong> <a href="https://x.com">link</a></p><ul><li>a</li></ul>');
    expect($out)->toContain('<strong>Bold</strong>')->toContain('rel="nofollow noopener noreferrer"')->toContain('<li>a</li>');
});

it('protects CSV cells against formula injection', function () {
    expect(Csv::cell('=cmd|"/c calc"!A1'))->toBe("'=cmd|\"/c calc\"!A1")
        ->and(Csv::cell('+1'))->toBe("'+1")
        ->and(Csv::cell('-2'))->toBe("'-2")
        ->and(Csv::cell('@SUM(1)'))->toBe("'@SUM(1)")
        ->and(Csv::cell('normal'))->toBe('normal');
});

it('redacts phones, e-mails and tokens from log lines', function () {
    $token = str_repeat('A', 123);
    $out = LogRedactor::redact("call 01712345678 or +8801812345678, mail a.b@c.com, /t/{$token} and {$token}");
    expect($out)->not->toContain('01712345678')->not->toContain('a.b@c.com')->not->toContain($token);
});
