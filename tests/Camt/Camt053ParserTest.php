<?php

declare(strict_types=1);

namespace SloukaPetr\BankStatements\Tests\Camt;

use SloukaPetr\Bank\Enums\TransactionStatus;
use SloukaPetr\Bank\Exceptions\InvalidStatement;
use SloukaPetr\Bank\Exceptions\UnsupportedStatementFormat;
use SloukaPetr\BankStatements\Camt\Camt053Parser;
use SloukaPetr\BankStatements\Support\SafeXml;
use SloukaPetr\BankStatements\Tests\Support\FixtureAssert;
use SloukaPetr\BankStatements\Tests\TestCase;

final class Camt053ParserTest extends TestCase
{
    public function test_fixtures_match_expected_json(): void
    {
        $parser = new Camt053Parser;
        $fixtures = glob(__DIR__.'/../fixtures/camt/*.xml');
        $this->assertNotEmpty($fixtures);

        foreach ($fixtures as $path) {
            $statements = $parser->parse((string) file_get_contents($path));
            FixtureAssert::assertMatches($this->expectedPath($path), $statements, 'camt.053');
        }
    }

    public function test_two_statements_are_returned_from_one_document(): void
    {
        $statements = (new Camt053Parser)->parse((string) file_get_contents(__DIR__.'/../fixtures/camt/cba-2026-01-dva.xml'));

        $this->assertCount(2, $statements);
        $this->assertSame(['1', '2'], [$statements[0]->number, $statements[1]->number]);
    }

    public function test_fio_and_cba_symbol_layouts_both_load(): void
    {
        $parser = new Camt053Parser;
        $cba = $parser->parse((string) file_get_contents(__DIR__.'/../fixtures/camt/cba-2026-01.xml'));
        $fio = $parser->parse((string) file_get_contents(__DIR__.'/../fixtures/camt/fio-2026-01.xml'));

        $this->assertSame('1234567890', $cba[0]->transactions[0]->variableSymbol);
        $this->assertSame('42', $cba[0]->transactions[0]->specificSymbol);
        $this->assertSame('558', $cba[0]->transactions[0]->constantSymbol);
        $this->assertSame('1234567890', $fio[0]->transactions[0]->variableSymbol);
        $this->assertSame('42', $fio[0]->transactions[0]->specificSymbol);
        $this->assertSame('558', $fio[0]->transactions[0]->constantSymbol);
        $this->assertSame('111', $fio[0]->transactions[4]->variableSymbol);
        $this->assertSame(2, $cba[0]->transactions[2]->raw['txDetailsCount']);
    }

    public function test_legacy_reference_fields_are_used_when_remittance_has_no_symbols(): void
    {
        $statements = (new Camt053Parser)->parse($this->minimalEntry(
            '<Refs><EndToEndId>VS9</EndToEndId><InstrId>KS0308</InstrId><PmtInfId>SS19</PmtInfId></Refs>',
        ));

        $this->assertSame('9', $statements[0]->transactions[0]->variableSymbol);
        $this->assertSame('308', $statements[0]->transactions[0]->constantSymbol);
        $this->assertSame('19', $statements[0]->transactions[0]->specificSymbol);
    }

    public function test_pending_status_is_mapped(): void
    {
        $xml = str_replace('<Sts>BOOK</Sts>', '<Sts>PDNG</Sts>', $this->minimalEntry(''));
        $statements = (new Camt053Parser)->parse($xml);

        $this->assertSame(TransactionStatus::Pending, $statements[0]->transactions[0]->status);
    }

    public function test_supports_rejects_other_formats_and_empty_input(): void
    {
        $parser = new Camt053Parser;

        $this->assertFalse($parser->supports((string) file_get_contents(__DIR__.'/../fixtures/gpc/fio-2026-01.gpc')));
        $this->assertFalse($parser->supports((string) file_get_contents(__DIR__.'/../fixtures/mt940/fio-2026-01.sta')));
        $this->assertFalse($parser->supports('<?xml version="1.0"?><Invoice xmlns="http://isdoc.cz/namespace/2013"/>'));
        $this->assertFalse($parser->supports(''));
        $this->assertTrue($parser->supports((string) file_get_contents(__DIR__.'/../fixtures/camt/cba-2026-01.xml')));
    }

    public function test_doctype_is_rejected_without_echoing_the_marker(): void
    {
        $xml = '<?xml version="1.0"?><!DOCTYPE foo [<!ENTITY xxe SYSTEM "http://127.0.0.1/XXE_MARKER_9f3a">]><foo>&xxe;</foo>';

        try {
            (new Camt053Parser)->parse($xml);
            $this->fail('A document type definition must be rejected.');
        } catch (InvalidStatement $exception) {
            $this->assertStringNotContainsString('XXE_MARKER_9f3a', $exception->getMessage());
        }
    }

    public function test_malformed_xml_reports_a_line_and_not_the_body(): void
    {
        try {
            (new Camt053Parser)->parse("<?xml version=\"1.0\"?>\n<Document>\n");
            $this->fail('Malformed XML must be rejected.');
        } catch (InvalidStatement $exception) {
            $this->assertNotNull($exception->statementLine);
            $this->assertStringNotContainsString('Firma A', $exception->getMessage());
        }
    }

    public function test_file_over_the_size_limit_is_rejected(): void
    {
        $this->expectException(InvalidStatement::class);
        SafeXml::load(str_repeat('a', SafeXml::MAX_BYTES + 1));
    }

    public function test_other_camt_versions_are_unsupported(): void
    {
        $xml = str_replace('camt.053.001.02', 'camt.053.001.08', (string) file_get_contents(__DIR__.'/../fixtures/camt/cba-2026-01-dva.xml'));

        $this->assertTrue((new Camt053Parser)->supports($xml));
        $this->expectException(UnsupportedStatementFormat::class);
        (new Camt053Parser)->parse($xml);
    }

    public function test_fixtures_validate_against_the_xsd_when_it_is_present(): void
    {
        $schema = dirname(__DIR__, 2).'/.ai/specs/formats/xsd/camt.053.001.02.xsd';

        if (! is_file($schema)) {
            $this->markTestSkipped('Official camt.053.001.02.xsd is not in .ai/specs/formats/xsd.');
        }

        foreach (glob(__DIR__.'/../fixtures/camt/*.xml') as $path) {
            $document = SafeXml::load((string) file_get_contents($path));
            $this->assertTrue($document->schemaValidate($schema), $path);
        }
    }

    private function minimalEntry(string $inner): string
    {
        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.053.001.02">
  <BkToCstmrStmt>
    <GrpHdr><MsgId>test</MsgId></GrpHdr>
    <Stmt>
      <Id>stmt</Id>
      <ElctrncSeqNb>7</ElctrncSeqNb>
      <FrToDt><FrDtTm>2026-01-01T00:00:00</FrDtTm><ToDtTm>2026-01-31T00:00:00</ToDtTm></FrToDt>
      <Acct><Id><IBAN>CZ8120100000002000000018</IBAN></Id><Ccy>CZK</Ccy></Acct>
      <Bal><Tp><CdOrPrtry><Cd>OPBD</Cd></CdOrPrtry></Tp><Amt Ccy="CZK">0.00</Amt><CdtDbtInd>CRDT</CdtDbtInd></Bal>
      <Bal><Tp><CdOrPrtry><Cd>CLBD</Cd></CdOrPrtry></Tp><Amt Ccy="CZK">10.00</Amt><CdtDbtInd>CRDT</CdtDbtInd></Bal>
      <TxsSummry><TtlCdtNtries><Sum>10.00</Sum></TtlCdtNtries><TtlDbtNtries><Sum>0.00</Sum></TtlDbtNtries></TxsSummry>
      <Ntry>
        <Amt Ccy="CZK">10.00</Amt>
        <CdtDbtInd>CRDT</CdtDbtInd>
        <Sts>BOOK</Sts>
        <BookgDt><Dt>2026-01-05</Dt></BookgDt>
        <AcctSvcrRef>REF-MIN</AcctSvcrRef>
        <NtryDtls><TxDtls>{$inner}</TxDtls></NtryDtls>
      </Ntry>
    </Stmt>
  </BkToCstmrStmt>
</Document>
XML;
    }

    private function expectedPath(string $fixture): string
    {
        return (string) preg_replace('/\.[^.]+$/', '.expected.json', $fixture);
    }
}
