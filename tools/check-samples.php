<?php

declare(strict_types=1);

/**
 * Parse every file in .ai/samples and print a table without account data.
 * Usage: php tools/check-samples.php
 */

require dirname(__DIR__).'/vendor/autoload.php';

use SloukaPetr\BankStatements\Camt\Camt053Parser;
use SloukaPetr\BankStatements\Gpc\GpcParser;
use SloukaPetr\BankStatements\Mt940\Mt940Parser;

$root = dirname(__DIR__).'/.ai/samples';
$parsers = [new Camt053Parser, new Mt940Parser, new GpcParser];

if (! is_dir($root)) {
    echo "No sample directory.\n";

    exit(0);
}

$files = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

foreach ($iterator as $file) {
    if ($file->isFile()) {
        $files[] = $file->getPathname();
    }
}

sort($files);

if ($files === []) {
    echo "No sample files.\n";

    exit(0);
}

echo str_pad('file', 40).str_pad('format', 12).str_pad('statements', 12).str_pad('balanced', 12)."totals\n";

foreach ($files as $path) {
    $content = (string) file_get_contents($path);
    $parser = null;

    foreach ($parsers as $candidate) {
        if ($candidate->supports($content)) {
            $parser = $candidate;

            break;
        }
    }

    $name = basename($path);

    if ($parser === null) {
        echo str_pad($name, 40).str_pad('unsupported', 12)."\n";

        continue;
    }

    try {
        $statements = $parser->parse($content);
    } catch (Throwable $exception) {
        echo str_pad($name, 40).str_pad($parser->format(), 12).'error '.$exception::class."\n";

        continue;
    }

    $balanced = true;
    $totals = true;

    foreach ($statements as $statement) {
        $balanced = $balanced && $statement->isBalanced();
        $totals = $totals && $statement->transactionsMatchTotals();
    }

    echo str_pad($name, 40)
        .str_pad($parser->format(), 12)
        .str_pad((string) count($statements), 12)
        .str_pad($balanced ? 'yes' : 'no', 12)
        .($totals ? 'yes' : 'no')
        ."\n";
}
