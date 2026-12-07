<?php

declare(strict_types=1);

namespace SloukaPetr\BankStatements\Tests\Mt940;

use SloukaPetr\Bank\Enums\Direction;
use SloukaPetr\Bank\Exceptions\InvalidStatement;
use SloukaPetr\BankStatements\Mt940\Mt940Parser;
use SloukaPetr\BankStatements\Tests\Support\FixtureAssert;
use SloukaPetr\BankStatements\Tests\TestCase;

final class Mt940ParserTest extends TestCase
{
    public function test_fixtures_match_expected_json(): void
    {
        $parser = new Mt940Parser;
        $fixtures = glob(__DIR__.'/../fixtures/mt940/*.sta');
        $this->assertNotEmpty($fixtures);

        foreach ($fixtures as $path) {
            $statements = $parser->parse((string) file_get_contents($path));
            FixtureAssert::assertMatches($this->expectedPath($path), $statements, 'mt940');
        }
    }

    public function test_booking_date_crosses_into_the_next_year(): void
    {
        $statement = (new Mt940Parser)->parse($this->statement(
            ':60F:C261231CZK0,00',
            ':61:2612310102CCZK10,00NTRFNONREF',
            ':62F:C270102CZK10,00',
        ))[0];

        $this->assertSame('2026-12-31', $statement->transactions[0]->valueOn?->toDateString());
        $this->assertSame('2027-01-02', $statement->transactions[0]->bookedOn->toDateString());
        $this->assertSame(1000, $statement->transactions[0]->amountMinor);
        $this->assertTrue($statement->isBalanced());
    }

    public function test_booking_date_in_the_same_year_stays_in_that_year(): void
    {
        $statement = (new Mt940Parser)->parse($this->statement(
            ':60F:C260115CZK0,00',
            ':61:2601150116CCZK10,00NTRFNONREF',
            ':62F:C260116CZK10,00',
        ))[0];

        $this->assertSame('2026-01-16', $statement->transactions[0]->bookedOn->toDateString());
    }

    public function test_credit_reversal_is_negative_and_a_negative_debit_amount_is_not_doubled(): void
    {
        $reversal = (new Mt940Parser)->parse($this->statement(
            ':60F:C260101CZK10,00',
            ':61:2601020102RCCZK10,00NTRFNONREF//9000000099',
            ':62F:C260102CZK0,00',
        ))[0]->transactions[0];
        $debit = (new Mt940Parser)->parse($this->statement(
            ':60F:C260101CZK10,00',
            ':61:2601020102DCZK-10,00NTRFPlatba 1',
            ':62F:C260102CZK0,00',
        ))[0]->transactions[0];

        $this->assertSame(-1000, $reversal->amountMinor);
        $this->assertSame(Direction::Debit, $reversal->direction);
        $this->assertTrue($reversal->isReversal);
        $this->assertSame('9000000099', $reversal->externalId);
        $this->assertSame(-1000, $debit->amountMinor);
        $this->assertFalse($debit->isReversal);
        $this->assertSame('Platba 1', $debit->message);
    }

    public function test_field_86_continuation_line_is_joined(): void
    {
        $statement = (new Mt940Parser)->parse($this->statement(
            ':60F:C260101CZK0,00',
            ":61:2601050105CCZK10,00NTRFNONREF//9000000008\n:86:010?00TP_PRIJEM?28Platba\n?29dalsi",
            ':62F:C260105CZK10,00',
        ))[0];

        $this->assertSame('Platba dalsi', $statement->transactions[0]->message);
        $this->assertSame('TP_PRIJEM', $statement->transactions[0]->type);
    }

    public function test_generic_field_86_keeps_the_text_and_has_no_external_id(): void
    {
        $body = str_replace(
            'CZ8120100000002000000018',
            '2000000018',
            $this->statement(
                ':60F:C260101CZK0,00',
                ":61:2601050105C10,00NTRFNONREF//SHOULD-NOT-BE-ID\n:86:VS:123456 text",
                ':62F:C260105CZK10,00',
            ),
        );
        $transaction = (new Mt940Parser)->parse($body)[0]->transactions[0];

        $this->assertNull($transaction->externalId);
        $this->assertNull($transaction->variableSymbol);
        $this->assertSame('VS:123456 text', $transaction->message);
        $this->assertNull($transaction->counterBankCode);
    }

    public function test_pages_with_the_same_statement_number_are_one_statement(): void
    {
        $statements = (new Mt940Parser)->parse((string) file_get_contents(__DIR__.'/../fixtures/mt940/fio-2026-01-stranky.sta'));

        $this->assertCount(1, $statements);
        $this->assertSame('5', $statements[0]->number);
        $this->assertCount(2, $statements[0]->transactions);
        $this->assertTrue($statements[0]->isBalanced());
        $this->assertTrue($statements[0]->transactionsMatchTotals());
    }

    public function test_supports_rejects_other_formats_and_empty_input(): void
    {
        $parser = new Mt940Parser;

        $this->assertFalse($parser->supports((string) file_get_contents(__DIR__.'/../fixtures/gpc/fio-2026-01.gpc')));
        $this->assertFalse($parser->supports((string) file_get_contents(__DIR__.'/../fixtures/camt/cba-2026-01.xml')));
        $this->assertFalse($parser->supports("%PDF-1.4\n"));
        $this->assertFalse($parser->supports(''));
        $this->assertTrue($parser->supports((string) file_get_contents(__DIR__.'/../fixtures/mt940/fio-2026-01.sta')));
    }

    public function test_invalid_entry_hides_the_field_text(): void
    {
        try {
            (new Mt940Parser)->parse($this->statement(
                ':60F:C260101CZK0,00',
                ':61:NOT-A-DATE Firma A s.r.o.',
                ':62F:C260101CZK0,00',
            ));
            $this->fail('A broken :61: must be rejected.');
        } catch (InvalidStatement $exception) {
            $this->assertNotNull($exception->statementLine);
            $this->assertStringNotContainsString('Firma A', $exception->getMessage());
            $this->assertStringNotContainsString('NOT-A-DATE', $exception->getMessage());
        }
    }

    private function statement(string $opening, string $entries, string $closing): string
    {
        return ":20:TEST\n:25:CZ8120100000002000000018\n:28C:9/1\n{$opening}\n{$entries}\n{$closing}\n";
    }

    private function expectedPath(string $fixture): string
    {
        return (string) preg_replace('/\.[^.]+$/', '.expected.json', $fixture);
    }
}
