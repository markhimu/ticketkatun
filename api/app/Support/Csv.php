<?php

namespace App\Support;

/** CSV writer with formula-injection protection (§20.4). */
final class Csv
{
    public static function cell(mixed $value): string
    {
        $s = (string) ($value ?? '');
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            $s = "'".$s;
        }

        return $s;
    }

    /** @param iterable<array> $rows */
    public static function build(array $header, iterable $rows): string
    {
        $fh = fopen('php://temp', 'w+');
        fwrite($fh, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows Bangla correctly
        fputcsv($fh, array_map([self::class, 'cell'], $header), escape: '');
        foreach ($rows as $row) {
            fputcsv($fh, array_map([self::class, 'cell'], $row), escape: '');
        }
        rewind($fh);
        $out = stream_get_contents($fh);
        fclose($fh);

        return $out;
    }
}
