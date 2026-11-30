<?php
declare(strict_types=1);

namespace Cis\Identity;

final class Csv
{
    /** @return \Generator<int,array<string,string>> rows keyed by header */
    public static function rows(string $path): \Generator
    {
        $fh = fopen($path, 'rb');
        if ($fh === false) {
            throw new \RuntimeException("Cannot open {$path}");
        }
        $header = fgetcsv($fh, null, ',', '"', '');
        $line = 1;
        while (($row = fgetcsv($fh, null, ',', '"', '')) !== false) {
            $line++;
            if ($row === [null]) {
                continue;
            }
            if (count($row) !== count($header)) {
                throw new \RuntimeException("{$path} line {$line}: expected " . count($header) . ' columns, found ' . count($row));
            }
            yield $line => array_combine($header, $row);
        }
        fclose($fh);
    }
}
