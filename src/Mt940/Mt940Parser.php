<?php

declare(strict_types=1);

namespace SloukaPetr\BankStatements\Mt940;

use Carbon\CarbonImmutable;
use SloukaPetr\Bank\Contracts\StatementParser;
use SloukaPetr\Bank\Data\AccountRef;
use SloukaPetr\Bank\Data\Statement;
use SloukaPetr\Bank\Data\Transaction;
use SloukaPetr\Bank\Enums\Direction;
use SloukaPetr\Bank\Enums\TransactionStatus;
use SloukaPetr\Bank\Exceptions\InvalidAmount;
use SloukaPetr\Bank\Exceptions\InvalidStatement;
use SloukaPetr\Bank\Support\Iban;
use SloukaPetr\Bank\Support\MinorAmount;
use SloukaPetr\BankStatements\Mt940\Field86\Field86Parser;
use SloukaPetr\BankStatements\Mt940\Field86\Field86Result;
use SloukaPetr\BankStatements\Mt940\Field86\FioField86;
use SloukaPetr\BankStatements\Mt940\Field86\GenericField86;
use SloukaPetr\BankStatements\Support\Encoding;
use SloukaPetr\BankStatements\Support\LineReader;
use Throwable;

/**
 * MT940 / STA. Tag layout follows Fio API kap. 5.3.1.7 and the SWIFT field order in that chapter.
 * :62: is the closing balance: the Fio prose calls :62a: opening, the examples use it as closing.
 */
final class Mt940Parser implements StatementParser
{
    public function format(): string
    {
        return 'mt940';
    }

    public function supports(string $content): bool
    {
        try {
            $head = substr(Encoding::stripBom($content), 0, 2048);

            return str_contains($head, ':20:')
                && str_contains($head, ':25:')
                && (str_contains($head, ':60F:') || str_contains($head, ':60M:'));
        } catch (Throwable) {
            return false;
        }
    }

    public function parse(string $content): array
    {
        $content = Encoding::toUtf8(Encoding::stripBom($content));
        $content = preg_replace('/\{1:.*?\{4:/s', "\n", $content) ?? $content;
        $content = str_replace('-}', "\n", $content);
        $pages = $this->pages(LineReader::read($content));

        if ($pages === []) {
            throw new InvalidStatement('MT940 file has no statement.');
        }

        $statements = [];

        foreach ($this->merge($pages) as $page) {
            $statements[] = $this->statement($page);
        }

        return $statements;
    }

    /**
     * @param  list<array{number: int, text: string}>  $lines
     * @return list<array<string, mixed>>
     */
    private function pages(array $lines): array
    {
        $pages = [];
        $page = null;
        $pending = null;

        foreach ($lines as $line) {
            if (preg_match('/^:([0-9]{2}[A-Z]?):(.*)$/', $line['text'], $matches) === 1) {
                if ($pending !== null) {
                    $this->applyTag($page, $pages, $pending['tag'], $pending['value'], $pending['line']);
                }

                $pending = [
                    'tag' => $matches[1],
                    'value' => $matches[2],
                    'line' => $line['number'],
                ];

                continue;
            }

            if ($pending !== null) {
                $pending['value'] .= $line['text'];
            }
        }

        if ($pending !== null) {
            $this->applyTag($page, $pages, $pending['tag'], $pending['value'], $pending['line']);
        }

        if ($page !== null) {
            $pages[] = $page;
        }

        return array_values(array_filter($pages, static fn (array $page): bool => $page['accountRaw'] !== null || $page['opening'] !== null));
    }

    /**
     * @param  array<string, mixed>|null  $page
     * @param  list<array<string, mixed>>  $pages
     */
    private function applyTag(?array &$page, array &$pages, string $tag, string $value, int $line): void
    {
        if ($tag === '20' || $page === null) {
            if ($page !== null) {
                $pages[] = $page;
            }

            $page = $this->blankPage();
        }

        match ($tag) {
            '20' => $page['reference'] = trim($value),
            '25' => $page['accountRaw'] = preg_replace('/\s+/', '', $value) ?? '',
            '28C', '28' => $this->sequence($page, trim($value), $line),
            '60F', '60M' => $page['opening'] = $this->balance($value, $line, ':'.$tag.':'),
            '62F', '62M' => $page['closing'] = $this->balance($value, $line, ':'.$tag.':'),
            '61' => $page['movements'][] = [
                'line' => $line,
                'value' => trim($value),
                'detail' => null,
            ],
            '86' => $this->attachDetail($page, trim($value), $line),
            '64' => $page['available'] = trim($value),
            default => $page['unknown'][] = $tag,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function blankPage(): array
    {
        return [
            'reference' => null,
            'accountRaw' => null,
            'number' => null,
            'page' => null,
            'opening' => null,
            'closing' => null,
            'movements' => [],
            'available' => null,
            'unknown' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $page
     */
    private function sequence(array &$page, string $value, int $line): void
    {
        if (preg_match('/^0*(\d+)(?:\/0*(\d+))?$/', $value, $matches) !== 1) {
            throw new InvalidStatement('MT940 field :28C: on line '.$line.' is invalid.', $line);
        }

        $page['number'] = $matches[1];
        $page['page'] = isset($matches[2]) && $matches[2] !== '' ? (int) $matches[2] : null;
    }

    /**
     * @param  array<string, mixed>  $page
     */
    private function attachDetail(array &$page, string $value, int $line): void
    {
        $last = array_key_last($page['movements']);

        if ($last === null) {
            $page['unknown'][] = '86:'.$line;

            return;
        }

        $page['movements'][$last]['detail'] = $value;
    }

    /**
     * @param  list<array<string, mixed>>  $pages
     * @return list<array<string, mixed>>
     */
    private function merge(array $pages): array
    {
        $groups = [];

        foreach ($pages as $index => $page) {
            $key = $page['number'] === null
                ? 'page-'.$index
                : ($page['accountRaw'] ?? '').'|'.$page['number'];

            if ($page['number'] !== null && isset($groups[$key])) {
                $groups[$key]['movements'] = array_merge($groups[$key]['movements'], $page['movements']);
                $groups[$key]['closing'] = $page['closing'] ?? $groups[$key]['closing'];
                $groups[$key]['unknown'] = array_merge($groups[$key]['unknown'], $page['unknown']);

                continue;
            }

            $groups[$key] = $page;
        }

        return array_values($groups);
    }

    /**
     * @param  array<string, mixed>  $page
     */
    private function statement(array $page): Statement
    {
        if (! is_array($page['opening']) || ! is_array($page['closing'])) {
            throw new InvalidStatement('MT940 statement is missing an opening or closing balance.');
        }

        $account = $this->account((string) $page['accountRaw'], $page['opening']['currency']);
        $bankCode = $account->bankCode;
        $field86 = $this->field86($bankCode);
        $fio = $bankCode === '2010';
        $transactions = [];

        foreach ($page['movements'] as $movement) {
            $transactions[] = $this->transaction($movement, $field86, $fio, $page['opening']['currency']);
        }

        $totals = $this->totals($transactions);

        return new Statement(
            number: $page['number'],
            account: $account,
            from: $page['opening']['date'],
            to: $page['closing']['date'],
            openingMinor: $page['opening']['minor'],
            closingMinor: $page['closing']['minor'],
            creditsMinor: $totals['credits'],
            debitsMinor: $totals['debits'],
            currency: $page['opening']['currency'],
            transactions: $transactions,
            format: $this->format(),
            raw: [
                'reference' => $page['reference'],
                'turnoversComputed' => true,
                'available' => $page['available'],
                'unknownTags' => $page['unknown'],
            ],
        );
    }

    /**
     * @param  array{line: int, value: string, detail: ?string}  $movement
     */
    private function transaction(array $movement, Field86Parser $field86, bool $fio, string $currency): Transaction
    {
        $parsed = $this->entry($movement['value'], $movement['line'], $currency);
        $detail = $movement['detail'] === null ? new Field86Result : $field86->parse($movement['detail']);
        $message = $detail->message;

        if ($message === null && $parsed['reference'] !== null && strtoupper($parsed['reference']) !== 'NONREF') {
            $message = $parsed['reference'];
        }

        return new Transaction(
            externalId: $fio ? $parsed['bankReference'] : null,
            bookedOn: $parsed['bookedOn'],
            valueOn: $parsed['valueOn'],
            amountMinor: $parsed['amountMinor'],
            currency: $parsed['currency'],
            direction: $parsed['direction'],
            status: TransactionStatus::Booked,
            isReversal: $parsed['reversal'],
            counterAccountNumber: $detail->counterAccountNumber,
            counterBankCode: $detail->counterBankCode,
            counterIban: $detail->counterIban,
            counterName: $detail->counterName,
            variableSymbol: $detail->variableSymbol,
            constantSymbol: $detail->constantSymbol,
            specificSymbol: $detail->specificSymbol,
            message: $message,
            type: $detail->type ?? $parsed['code'],
            raw: [
                'line' => $movement['line'],
                'mark' => $parsed['mark'],
                'swiftType' => $parsed['swiftType'],
                'swiftCode' => $parsed['code'],
                'customerReference' => $parsed['reference'],
                'bankReference' => $parsed['bankReference'],
                'field86' => $detail->raw,
            ],
        );
    }

    /**
     * @return array{date: CarbonImmutable, currency: string, minor: int, mark: string}
     */
    private function balance(string $value, int $line, string $field): array
    {
        $value = preg_replace('/\s+/', '', $value) ?? '';

        if (preg_match('/^([CD])(\d{6})([A-Z]{3})(-?\d+(?:[.,]\d{1,2})?)$/', $value, $matches) !== 1) {
            throw new InvalidStatement('MT940 field '.$field.' on line '.$line.' is invalid.', $line);
        }

        $minor = $this->minor($matches[4], $line, $field);
        $absolute = $minor < 0 ? -$minor : $minor;

        return [
            'date' => $this->date($matches[2], $line),
            'currency' => $matches[3],
            'minor' => $matches[1] === 'D' ? -$absolute : $absolute,
            'mark' => $matches[1],
        ];
    }

    /**
     * @return array{
     *     valueOn: CarbonImmutable,
     *     bookedOn: CarbonImmutable,
     *     amountMinor: int,
     *     currency: string,
     *     direction: Direction,
     *     reversal: bool,
     *     mark: string,
     *     swiftType: string,
     *     code: string,
     *     reference: ?string,
     *     bankReference: ?string
     * }
     */
    private function entry(string $value, int $line, string $statementCurrency): array
    {
        if (preg_match('/^(\d{6})(\d{4})?(RC|RD|C|D)/', $value, $matches) !== 1) {
            throw new InvalidStatement('MT940 field :61: on line '.$line.' is invalid.', $line);
        }

        $rest = substr($value, strlen($matches[0]));
        $currency = $statementCurrency;

        if (preg_match('/^[A-Z]{3}/', $rest) === 1) {
            $currency = substr($rest, 0, 3);
            $rest = substr($rest, 3);
        }

        if (preg_match('/^(-?\d+(?:[.,]\d{1,2})?)/', $rest, $amountMatch) !== 1) {
            throw new InvalidStatement('MT940 field :61: on line '.$line.' has an invalid amount.', $line);
        }

        $rest = substr($rest, strlen($amountMatch[0]));

        if (strlen($rest) < 4) {
            throw new InvalidStatement('MT940 field :61: on line '.$line.' is invalid.', $line);
        }

        $swiftType = substr($rest, 0, 1);
        $code = substr($rest, 1, 3);
        $reference = substr($rest, 4);
        $bankReference = null;

        if (str_contains($reference, '//')) {
            [$reference, $bankReference] = explode('//', $reference, 2);
            $bankReference = trim($bankReference);
            $bankReference = $bankReference === '' ? null : $bankReference;
        }

        $reference = trim($reference);
        $mark = $matches[3];
        $valueOn = $this->date($matches[1], $line);
        $bookedOn = $matches[2] !== '' ? $this->bookingDate($valueOn, $matches[2], $line) : $valueOn;
        $parsedMinor = $this->minor($amountMatch[1], $line, ':61:');
        $absolute = $parsedMinor < 0 ? -$parsedMinor : $parsedMinor;
        $credit = $mark === 'C' || $mark === 'RD';

        return [
            'valueOn' => $valueOn,
            'bookedOn' => $bookedOn,
            'amountMinor' => $credit ? $absolute : -$absolute,
            'currency' => $currency,
            'direction' => $credit ? Direction::Credit : Direction::Debit,
            'reversal' => $mark === 'RC' || $mark === 'RD',
            'mark' => $mark,
            'swiftType' => $swiftType,
            'code' => $code,
            'reference' => $reference === '' ? null : $reference,
            'bankReference' => $bankReference,
        ];
    }

    private function bookingDate(CarbonImmutable $valueOn, string $monthDay, int $line): CarbonImmutable
    {
        if (preg_match('/^(\d{2})(\d{2})$/', $monthDay, $matches) !== 1) {
            throw new InvalidStatement('MT940 field :61: on line '.$line.' has an invalid booking date.', $line);
        }

        $month = (int) $matches[1];
        $day = (int) $matches[2];
        $year = (int) $valueOn->year;

        if ($month === 1 && (int) $valueOn->month === 12) {
            $year++;
        } elseif ($month === 12 && (int) $valueOn->month === 1) {
            $year--;
        }

        if (! checkdate($month, $day, $year)) {
            throw new InvalidStatement('MT940 field :61: on line '.$line.' has an invalid booking date.', $line);
        }

        $date = CarbonImmutable::create($year, $month, $day, 0, 0, 0, 'Europe/Prague');

        if (! $date instanceof CarbonImmutable) {
            throw new InvalidStatement('MT940 field :61: on line '.$line.' has an invalid booking date.', $line);
        }

        return $date;
    }

    private function date(string $value, int $line): CarbonImmutable
    {
        if (preg_match('/^(\d{2})(\d{2})(\d{2})$/', $value, $matches) !== 1) {
            throw new InvalidStatement('MT940 date on line '.$line.' is invalid.', $line);
        }

        $yearShort = (int) $matches[1];
        $year = $yearShort >= 70 ? 1900 + $yearShort : 2000 + $yearShort;
        $month = (int) $matches[2];
        $day = (int) $matches[3];

        if (! checkdate($month, $day, $year)) {
            throw new InvalidStatement('MT940 date on line '.$line.' is invalid.', $line);
        }

        $date = CarbonImmutable::create($year, $month, $day, 0, 0, 0, 'Europe/Prague');

        if (! $date instanceof CarbonImmutable) {
            throw new InvalidStatement('MT940 date on line '.$line.' is invalid.', $line);
        }

        return $date;
    }

    private function minor(string $value, int $line, string $field): int
    {
        try {
            return MinorAmount::fromDecimal($value);
        } catch (InvalidAmount) {
            throw new InvalidStatement('MT940 field '.$field.' on line '.$line.' has an invalid amount.', $line);
        }
    }

    private function account(string $value, string $currency): AccountRef
    {
        if (Iban::isValid($value)) {
            $parsed = (new Iban($value))->toCzech();

            if ($parsed !== null) {
                return AccountRef::fromAccountNumber($parsed->format(), $currency);
            }

            return new AccountRef(null, null, (new Iban($value))->value, $currency);
        }

        if (preg_match('/^(?:(\d{1,6})-)?(\d{2,10})\/(\d{4})$/', $value) === 1) {
            return AccountRef::fromAccountNumber($value, $currency);
        }

        return new AccountRef($value === '' ? null : $value, null, null, $currency);
    }

    private function field86(?string $bankCode): Field86Parser
    {
        return $bankCode === '2010' ? new FioField86 : new GenericField86;
    }

    /**
     * @param  list<Transaction>  $transactions
     * @return array{credits: int, debits: int}
     */
    private function totals(array $transactions): array
    {
        $credits = 0;
        $debits = 0;

        foreach ($transactions as $transaction) {
            if ($transaction->amountMinor > 0) {
                $credits += $transaction->amountMinor;
            } elseif ($transaction->amountMinor < 0) {
                $debits += -$transaction->amountMinor;
            }
        }

        return ['credits' => $credits, 'debits' => $debits];
    }
}
