<?php

declare(strict_types=1);

namespace SloukaPetr\BankStatements\Tests;

use SloukaPetr\Bank\Exceptions\UnsupportedStatementFormat;
use SloukaPetr\Bank\Facades\Bank;
use SloukaPetr\BankStatements\Camt\Camt053Parser;
use SloukaPetr\BankStatements\Gpc\GpcParser;
use SloukaPetr\BankStatements\Mt940\Mt940Parser;

final class DetectionTest extends TestCase
{
    public function test_bank_parse_selects_the_same_result_as_the_parser(): void
    {
        $files = [
            'camt.053' => glob(__DIR__.'/fixtures/camt/*.xml') ?: [],
            'mt940' => glob(__DIR__.'/fixtures/mt940/*.sta') ?: [],
            'gpc' => glob(__DIR__.'/fixtures/gpc/*.gpc') ?: [],
        ];

        foreach ($files as $format => $paths) {
            $this->assertNotEmpty($paths, $format);

            foreach ($paths as $path) {
                $content = (string) file_get_contents($path);
                $parsed = Bank::parse($content);
                $direct = match ($format) {
                    'camt.053' => (new Camt053Parser)->parse($content),
                    'mt940' => (new Mt940Parser)->parse($content),
                    default => (new GpcParser)->parse($content),
                };

                $this->assertSame($format, Bank::parsers()->detect($content)->format(), $path);
                $this->assertSame(count($direct), count($parsed), $path);
                $this->assertSame($direct[0]->number, $parsed[0]->number, $path);
                $this->assertSame($direct[0]->openingMinor, $parsed[0]->openingMinor, $path);
                $this->assertCount(count($direct[0]->transactions), $parsed[0]->transactions, $path);
            }
        }
    }

    public function test_unrelated_files_are_rejected_and_a_bom_still_selects_gpc(): void
    {
        $this->expectUnsupported("%PDF-1.4\n%".random_bytes(8));
        $this->expectUnsupported("datum;castka\n2026-01-01;10\n");
        $this->expectUnsupported('<?xml version="1.0"?><Invoice xmlns="http://isdoc.cz/namespace/2013"><Id>1</Id></Invoice>');
        $this->expectUnsupported('');

        $gpc = (string) file_get_contents(__DIR__.'/fixtures/gpc/fio-2026-02-prazdny.gpc');
        $parsed = Bank::parse("\xEF\xBB\xBF".$gpc);

        $this->assertSame('gpc', Bank::parsers()->detect("\xEF\xBB\xBF".$gpc)->format());
        $this->assertSame('3', $parsed[0]->number);
        $this->assertSame([], $parsed[0]->transactions);
    }

    private function expectUnsupported(string $content): void
    {
        try {
            Bank::parse($content);
            $this->fail('Unrelated content must not parse.');
        } catch (UnsupportedStatementFormat) {
            $this->addToAssertionCount(1);
        }
    }
}
