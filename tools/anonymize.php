<?php

declare(strict_types=1);

/**
 * Anonymize a local statement before it is copied into tests/fixtures.
 * The script is not part of the package. It does not print account numbers.
 *
 * Usage: php tools/anonymize.php [file]
 * Without arguments it looks in .ai/samples and writes next to each file as *.anonymized.
 */
$root = dirname(__DIR__);
$samples = $root.'/.ai/samples';
$paths = [];

if (isset($argv[1])) {
    $paths[] = $argv[1];
} elseif (is_dir($samples)) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($samples, FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
        if ($file->isFile()) {
            $paths[] = $file->getPathname();
        }
    }
}

if ($paths === []) {
    echo "No sample files.\n";

    exit(0);
}

foreach ($paths as $path) {
    $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $target = isset($argv[2]) && count($paths) === 1 ? $argv[2] : $path.'.anonymized';
    $bytes = (string) file_get_contents($path);

    $anonymized = match ($extension) {
        'gpc', 'abo' => anonymizeGpc($bytes),
        default => anonymizeText($bytes),
    };

    file_put_contents($target, $anonymized);
    echo basename($path).' -> '.basename($target).' ('.strlen($anonymized)." bytes)\n";
}

function anonymizeGpc(string $bytes): string
{
    $newline = str_contains($bytes, "\r\n") ? "\r\n" : "\n";
    $text = str_replace("\r\n", "\n", $bytes);
    $text = str_replace("\r", "\n", $text);
    $lines = explode("\n", $text);
    $own = str_pad('2000000018', 16, '0', STR_PAD_LEFT);
    $counter = str_pad('1000000005', 16, '0', STR_PAD_LEFT);

    foreach ($lines as $index => $line) {
        if ($line === '' || strlen($line) < 35) {
            continue;
        }

        $type = substr($line, 0, 3);

        if ($type === '074' || $type === '075') {
            $line = substr_replace($line, $own, 3, 16);
        }

        if ($type === '075') {
            $line = substr_replace($line, $counter, 19, 16);
            $line = substr_replace($line, paddedLabel('Firma A s.r.o.', 20), 97, 20);
        }

        if ($type === '074') {
            $line = substr_replace($line, paddedLabel('Testovaci ucet', 20), 19, 20);
        }

        $lines[$index] = $line;
    }

    $joined = implode($newline, $lines);

    return str_ends_with($bytes, $newline) ? $joined : rtrim($joined, "\r\n");
}

function anonymizeText(string $bytes): string
{
    $replaced = preg_replace('/\b[A-Z]{2}\d{2}[A-Z0-9]{10,30}\b/', 'CZ0000000000000000000000', $bytes) ?? $bytes;

    return preg_replace('/\b\d{6,16}\/\d{4}\b/', '2000000018/2010', $replaced) ?? $replaced;
}

function paddedLabel(string $label, int $length): string
{
    $encoded = iconv('UTF-8', 'Windows-1250//IGNORE', $label);

    if ($encoded === false) {
        $encoded = $label;
    }

    return str_pad(substr($encoded, 0, $length), $length, ' ');
}
