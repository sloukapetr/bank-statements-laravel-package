<?php

declare(strict_types=1);

namespace SloukaPetr\BankStatements\Tests\Support;

use PHPUnit\Framework\Assert;
use SloukaPetr\Bank\Data\Statement;

final class FixtureAssert
{
    private function __construct() {}

    /**
     * @param  list<Statement>  $statements
     */
    public static function assertMatches(string $expectedPath, array $statements, string $format): void
    {
        /** @var array{statements: list<array<string, mixed>>} $expected */
        $expected = json_decode((string) file_get_contents($expectedPath), true, 512, JSON_THROW_ON_ERROR);
        Assert::assertCount(count($expected['statements']), $statements, $expectedPath);

        foreach ($expected['statements'] as $index => $row) {
            $statement = $statements[$index];
            $label = $expectedPath.' statement '.$index;

            Assert::assertSame($format, $statement->format, $label);
            Assert::assertSame($row['number'], $statement->number, $label);
            Assert::assertSame($row['from'], $statement->from->toDateString(), $label);
            Assert::assertSame($row['to'], $statement->to->toDateString(), $label);
            Assert::assertSame($row['accountNumber'], $statement->account->accountNumber, $label);
            Assert::assertSame($row['bankCode'], $statement->account->bankCode, $label);
            Assert::assertSame($row['iban'], $statement->account->iban, $label);
            Assert::assertSame($row['currency'], $statement->currency, $label);
            Assert::assertSame($row['openingMinor'], $statement->openingMinor, $label);
            Assert::assertSame($row['closingMinor'], $statement->closingMinor, $label);
            Assert::assertSame($row['creditsMinor'], $statement->creditsMinor, $label);
            Assert::assertSame($row['debitsMinor'], $statement->debitsMinor, $label);
            Assert::assertCount($row['transactionCount'], $statement->transactions, $label);
            Assert::assertTrue($statement->isBalanced(), $label);
            Assert::assertTrue($statement->transactionsMatchTotals(), $label);

            foreach ($row['transactions'] as $expectedTransaction) {
                $actual = $statement->transactions[$expectedTransaction['index']];
                $transactionLabel = $label.' transaction '.$expectedTransaction['index'];

                foreach ($expectedTransaction as $key => $value) {
                    if ($key === 'index' || $key === 'raw') {
                        continue;
                    }

                    $actualValue = match ($key) {
                        'direction' => $actual->direction->value,
                        'status' => $actual->status->value,
                        'bookedOn' => $actual->bookedOn->toDateString(),
                        'valueOn' => $actual->valueOn?->toDateString(),
                        default => $actual->{$key},
                    };

                    Assert::assertSame($value, $actualValue, $transactionLabel.' '.$key);
                }

                if (isset($expectedTransaction['raw']) && is_array($expectedTransaction['raw'])) {
                    foreach ($expectedTransaction['raw'] as $key => $value) {
                        Assert::assertSame($value, $actual->raw[$key] ?? null, $transactionLabel.' raw '.$key);
                    }
                }
            }
        }
    }
}
