<?php

declare(strict_types=1);

namespace SloukaPetr\BankStatements\Tests\Gpc;

use SloukaPetr\Bank\Data\AccountRef;
use SloukaPetr\Bank\Enums\Direction;
use SloukaPetr\Bank\Exceptions\InvalidStatement;
use SloukaPetr\BankStatements\Gpc\Dialects\StandardDialect;
use SloukaPetr\BankStatements\Gpc\GpcParser;
use SloukaPetr\BankStatements\Tests\Support\FixtureAssert;
use SloukaPetr\BankStatements\Tests\TestCase;

final class GpcParserTest extends TestCase
{
    public function test_fixtures_match_expected_json(): void
    {
        $parser = new GpcParser;
        $fixtures = glob(__DIR__.'/../fixtures/gpc/*.gpc');
        $this->assertNotEmpty($fixtures);

        foreach ($fixtures as $path) {
            $statements = $parser->parse((string) file_get_contents($path));
            FixtureAssert::assertMatches($this->expectedPath($path), $statements, 'gpc');
        }
    }

    public function test_windows_1250_diacritics_are_utf8(): void
    {
        $statements = (new GpcParser)->parse((string) file_get_contents(__DIR__.'/../fixtures/gpc/fio-2026-01.gpc'));
        $name = $statements[0]->transactions[4]->counterName;

        $this->assertSame('ěščřžýáíéůú', $name);
        $this->assertSame('ěščřžýáíéůú', $statements[0]->transactions[4]->message);
    }

    public function test_two_statements_and_an_empty_statement_are_separate_fixtures(): void
    {
        $parser = new GpcParser;
        $two = $parser->parse((string) file_get_contents(__DIR__.'/../fixtures/gpc/fio-2026-01-dva.gpc'));
        $empty = $parser->parse((string) file_get_contents(__DIR__.'/../fixtures/gpc/fio-2026-02-prazdny.gpc'));

        $this->assertCount(2, $two);
        $this->assertSame(['1', '2'], [$two[0]->number, $two[1]->number]);
        $this->assertCount(1, $empty);
        $this->assertSame([], $empty[0]->transactions);
        $this->assertTrue($empty[0]->isBalanced());
    }

    public function test_supports_rejects_other_formats_and_empty_input(): void
    {
        $parser = new GpcParser;
        $camt = (string) file_get_contents(__DIR__.'/../fixtures/camt/cba-2026-01.xml');
        $mt940 = (string) file_get_contents(__DIR__.'/../fixtures/mt940/fio-2026-01.sta');

        $this->assertFalse($parser->supports($camt));
        $this->assertFalse($parser->supports($mt940));
        $this->assertFalse($parser->supports("%PDF-1.4\n"));
        $this->assertFalse($parser->supports(''));
        $this->assertTrue($parser->supports((string) file_get_contents(__DIR__.'/../fixtures/gpc/fio-2026-02-prazdny.gpc')));
    }

    public function test_short_record_exception_names_the_line_and_hides_the_line_text(): void
    {
        $content = (string) file_get_contents(__DIR__.'/../fixtures/gpc/fio-2026-02-prazdny.gpc');
        $content .= "075COUNTERPARTYTOKEN\r\n";

        try {
            (new GpcParser)->parse($content);
            $this->fail('A short GPC record must be rejected.');
        } catch (InvalidStatement $exception) {
            $this->assertSame(2, $exception->statementLine);
            $this->assertStringContainsString('075', $exception->getMessage());
            $this->assertStringContainsString('line 2', $exception->getMessage());
            $this->assertStringNotContainsString('COUNTERPARTYTOKEN', $exception->getMessage());
        }
    }

    public function test_storno_credit_is_a_negative_reversal(): void
    {
        $statement = (new GpcParser)->parse($this->singleMovement('5', 1000, '0000000000000000', '0000000000'))[0];
        $transaction = $statement->transactions[0];

        $this->assertSame(-1000, $transaction->amountMinor);
        $this->assertSame(Direction::Debit, $transaction->direction);
        $this->assertTrue($transaction->isReversal);
        $this->assertNull($transaction->externalId);
        $this->assertTrue($statement->isBalanced());
        $this->assertTrue($statement->transactionsMatchTotals());
    }

    public function test_unknown_record_is_stored_and_does_not_fail(): void
    {
        $content = $this->singleMovement('2', 1000, '0000001000000005', '0001000558');
        $content .= '078'.str_repeat('0', 125)."\r\n";
        $statement = (new GpcParser)->parse($content)[0];

        $this->assertSame('078', $statement->transactions[0]->raw['supplements'][0]['type']);
        $this->assertSame('558', $statement->transactions[0]->constantSymbol);
        $this->assertSame('0100', $statement->transactions[0]->counterBankCode);
    }

    public function test_optional_account_bank_code_selects_the_standard_dialect(): void
    {
        $content = (string) file_get_contents(__DIR__.'/../fixtures/gpc/fio-2026-02-prazdny.gpc');
        $statement = (new GpcParser('2010'))->parse($content)[0];

        $this->assertSame('2010', $statement->account->bankCode);
        $this->assertSame('2000000018', $statement->account->accountNumber);
        $this->assertNotNull($statement->account->iban);
        $this->assertSame(StandardDialect::class, $statement->raw['dialect']);
        $this->assertSame(
            AccountRef::fromAccountNumber('2000000018/2010')->iban,
            $statement->account->iban,
        );
    }

    private function singleMovement(string $code, int $amount, string $counter, string $constantSymbolField): string
    {
        $header = '074'
            .'0000002000000018'
            .str_pad('Testovaci ucet', 20)
            .'010126'
            .$this->digits(0, 14)
            .'+'
            .$this->digits($code === '5' ? $amount : $amount, 14)
            .($code === '5' ? '-' : '+')
            .$this->digits($code === '5' ? $amount : 0, 14)
            .'0'
            .$this->digits($code === '5' ? 0 : $amount, 14)
            .'0'
            .'004'
            .'010126'
            .str_repeat(' ', 14);
        $movement = '075'
            .'0000002000000018'
            .$counter
            .$this->digits(1, 13)
            .$this->digits($amount, 12)
            .$code
            .$this->digits(0, 10)
            .$constantSymbolField
            .$this->digits(0, 10)
            .'010126'
            .str_pad('Firma A s.r.o.', 20)
            .'0'
            .'0203'
            .'010126';

        $this->assertSame(128, strlen($header));
        $this->assertSame(128, strlen($movement));

        return $header."\r\n".$movement."\r\n";
    }

    private function digits(int $value, int $length): string
    {
        return str_pad((string) $value, $length, '0', STR_PAD_LEFT);
    }

    private function expectedPath(string $fixture): string
    {
        return (string) preg_replace('/\.[^.]+$/', '.expected.json', $fixture);
    }
}
