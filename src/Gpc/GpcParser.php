<?php

declare(strict_types=1);

namespace SloukaPetr\BankStatements\Gpc;

use Carbon\CarbonImmutable;
use SloukaPetr\Bank\Contracts\StatementParser;
use SloukaPetr\Bank\Data\AccountRef;
use SloukaPetr\Bank\Data\Statement;
use SloukaPetr\Bank\Data\Transaction;
use SloukaPetr\Bank\Enums\TransactionStatus;
use SloukaPetr\Bank\Exceptions\InvalidStatement;
use SloukaPetr\BankStatements\Support\Encoding;
use SloukaPetr\BankStatements\Support\LineReader;
use Throwable;

/**
 * GPC (ABO) statement. Field positions are the byte positions from Fio API kap. 5.3.1.3.
 * Records are 128 characters plus a line ending. Fio states Windows-1250, where one character is one byte.
 */
final class GpcParser implements StatementParser
{
    private const int RECORD_LENGTH = 128;

    public function __construct(
        private readonly ?string $accountBankCode = null,
        private readonly ?GpcDialect $dialect = null,
    ) {}

    public function format(): string
    {
        return 'gpc';
    }

    public function supports(string $content): bool
    {
        try {
            $content = Encoding::stripBom($content);
            $head = substr($content, 0, 1024);
            $head = str_replace("\r\n", "\n", $head);
            $head = str_replace("\r", "\n", $head);

            foreach (explode("\n", $head) as $line) {
                if (trim($line) === '') {
                    continue;
                }

                return str_starts_with($line, '074') && strlen($line) === self::RECORD_LENGTH;
            }
        } catch (Throwable) {
            return false;
        }

        return false;
    }

    public function parse(string $content): array
    {
        $content = Encoding::stripBom($content);
        $characters = Encoding::isUtf8($content);
        $dialect = $this->dialect ?? GpcDialects::forBankCode($this->accountBankCode);
        $statements = [];
        $current = null;

        foreach (LineReader::read($content) as $row) {
            $record = $this->record($row['text'], $row['number'], $characters);
            $type = substr($characters ? mb_substr($record, 0, 3, 'UTF-8') : $record, 0, 3);

            if ($type === '074') {
                if ($current !== null) {
                    $statements[] = $this->statement($current);
                }

                $current = $this->header($record, $row['number'], $characters, $dialect);
            } elseif ($type === '075') {
                if ($current === null) {
                    throw new InvalidStatement('GPC record 075 on line '.$row['number'].' is outside a statement.', $row['number']);
                }

                $this->closeMovement($current);
                $current['pending'] = $this->movement($record, $row['number'], $characters, $dialect, $current['currency']);
            } else {
                if ($current === null) {
                    throw new InvalidStatement(
                        'GPC record '.$this->safeType($type).' on line '.$row['number'].' is outside a statement.',
                        $row['number'],
                    );
                }

                $supplement = [
                    'type' => $this->safeType($type),
                    'line' => $row['number'],
                    'text' => $this->text($record, $characters, $dialect),
                ];

                if ($current['pending'] !== null) {
                    $current['pending']['supplements'][] = $supplement;
                } else {
                    $current['supplements'][] = $supplement;
                }
            }
        }

        if ($current === null) {
            throw new InvalidStatement('GPC file has no statement header.');
        }

        $statements[] = $this->statement($current);

        return $statements;
    }

    /**
     * @param  array<string, mixed>  $current
     */
    private function statement(array $current): Statement
    {
        $this->closeMovement($current);

        return new Statement(
            number: $current['number'],
            account: $current['account'],
            from: $current['from'],
            to: $current['to'],
            openingMinor: $current['openingMinor'],
            closingMinor: $current['closingMinor'],
            creditsMinor: $current['creditsMinor'],
            debitsMinor: $current['debitsMinor'],
            currency: $current['currency'],
            transactions: $current['transactions'],
            format: $this->format(),
            raw: [
                'record' => '074',
                'line' => $current['line'],
                'accountName' => $current['accountName'],
                'dialect' => $current['dialect'],
                'filler' => $current['filler'],
                'supplements' => $current['supplements'],
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $current
     */
    private function closeMovement(array &$current): void
    {
        if ($current['pending'] === null) {
            return;
        }

        $pending = $current['pending'];
        $current['transactions'][] = new Transaction(
            externalId: null,
            bookedOn: $pending['bookedOn'],
            valueOn: $pending['valueOn'],
            amountMinor: $pending['amountMinor'],
            currency: $pending['currency'],
            direction: $pending['direction'],
            status: TransactionStatus::Booked,
            isReversal: $pending['reversal'],
            counterAccountNumber: $pending['counterAccountNumber'],
            counterBankCode: $pending['counterBankCode'],
            counterName: $pending['name'],
            variableSymbol: $pending['variableSymbol'],
            constantSymbol: $pending['constantSymbol'],
            specificSymbol: $pending['specificSymbol'],
            message: $pending['name'],
            raw: [
                'record' => '075',
                'line' => $pending['line'],
                'documentNumber' => $pending['documentNumber'],
                'accountingCode' => $pending['accountingCode'],
                'currencyCode' => $pending['currencyCode'],
                'supplements' => $pending['supplements'],
            ],
        );
        $current['pending'] = null;
    }

    /**
     * @return array<string, mixed>
     */
    private function header(string $record, int $line, bool $characters, GpcDialect $dialect): array
    {
        $account = $this->accountNumber($this->field($record, 4, 16, $characters));
        $currency = 'CZK';

        if ($account === null) {
            throw new InvalidStatement('GPC record 074 on line '.$line.' has an invalid account number field.', $line);
        }

        $accountRef = $this->accountRef($account, $currency);

        return [
            'number' => $this->statementNumber($this->field($record, 106, 3, $characters), $line),
            'account' => $accountRef,
            'accountName' => $this->nullableText($this->field($record, 20, 20, $characters), $characters, $dialect),
            'from' => $this->date($this->field($record, 40, 6, $characters), $line, '074', 'opening balance'),
            'to' => $this->date($this->field($record, 109, 6, $characters), $line, '074', 'accounting'),
            'openingMinor' => $this->signedHellers($this->field($record, 46, 14, $characters), $this->field($record, 60, 1, $characters), $line, '074', 'opening balance'),
            'closingMinor' => $this->signedHellers($this->field($record, 61, 14, $characters), $this->field($record, 75, 1, $characters), $line, '074', 'closing balance'),
            'debitsMinor' => $this->turnover($this->field($record, 76, 14, $characters), $this->field($record, 90, 1, $characters), $line, 'debit turnover'),
            'creditsMinor' => $this->turnover($this->field($record, 91, 14, $characters), $this->field($record, 105, 1, $characters), $line, 'credit turnover'),
            'currency' => $currency,
            'line' => $line,
            'dialect' => $dialect::class,
            'filler' => $this->nullableText($this->field($record, 115, 14, $characters), $characters, $dialect),
            'transactions' => [],
            'pending' => null,
            'supplements' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function movement(string $record, int $line, bool $characters, GpcDialect $dialect, string $currency): array
    {
        $code = $this->field($record, 61, 1, $characters);
        $posting = $dialect->posting($code);

        if ($posting === null) {
            throw new InvalidStatement('GPC record 075 on line '.$line.' has an unknown accounting code.', $line);
        }

        $symbols = $dialect->counterBankAndConstantSymbol($this->field($record, 72, 10, $characters));
        $currencyCode = $this->field($record, 119, 4, $characters);
        $movementCurrency = $this->currency($currencyCode, $line);

        if ($movementCurrency !== $currency) {
            throw new InvalidStatement('GPC record 075 on line '.$line.' has a currency that differs from the statement.', $line);
        }

        $amount = $this->hellers($this->field($record, 49, 12, $characters), $line, '075', 'amount');
        $bookedOn = $this->date($this->field($record, 123, 6, $characters), $line, '075', 'booking');
        $valueRaw = $this->field($record, 92, 6, $characters);
        $valueOn = $valueRaw === '000000'
            ? $bookedOn
            : $this->date($valueRaw, $line, '075', 'value');

        return [
            'line' => $line,
            'bookedOn' => $bookedOn,
            'valueOn' => $valueOn,
            'amountMinor' => $amount * $posting->sign,
            'currency' => $currency,
            'direction' => $posting->direction,
            'reversal' => $posting->reversal,
            'counterAccountNumber' => $this->accountNumber($this->field($record, 20, 16, $characters)),
            'counterBankCode' => $symbols['bankCode'],
            'variableSymbol' => $this->field($record, 62, 10, $characters),
            'constantSymbol' => $symbols['constantSymbol'],
            'specificSymbol' => $this->field($record, 82, 10, $characters),
            'name' => $this->nullableText($this->field($record, 98, 20, $characters), $characters, $dialect),
            'documentNumber' => $this->field($record, 36, 13, $characters),
            'accountingCode' => $code,
            'currencyCode' => $currencyCode,
            'supplements' => [],
        ];
    }

    private function record(string $line, int $number, bool $characters): string
    {
        $length = $characters ? mb_strlen($line, 'UTF-8') : strlen($line);

        if ($length === self::RECORD_LENGTH) {
            return $line;
        }

        $type = substr($line, 0, 3);

        throw new InvalidStatement(
            'GPC record '.$this->safeType($type).' on line '.$number.' does not have length 128.',
            $number,
        );
    }

    private function field(string $record, int $start, int $length, bool $characters): string
    {
        if ($characters) {
            return mb_substr($record, $start - 1, $length, 'UTF-8');
        }

        return substr($record, $start - 1, $length);
    }

    private function accountNumber(string $digits): ?string
    {
        if (strlen($digits) !== 16 || ! ctype_digit($digits)) {
            return null;
        }

        $prefix = ltrim(substr($digits, 0, 6), '0');
        $number = ltrim(substr($digits, 6, 10), '0');

        if ($number === '') {
            return null;
        }

        return $prefix === '' ? $number : $prefix.'-'.$number;
    }

    private function accountRef(string $accountNumber, string $currency): AccountRef
    {
        if ($this->accountBankCode !== null && preg_match('/^\d{4}$/', $this->accountBankCode) === 1) {
            return AccountRef::fromAccountNumber($accountNumber.'/'.$this->accountBankCode, $currency);
        }

        return new AccountRef(
            accountNumber: $accountNumber,
            bankCode: null,
            iban: null,
            currency: $currency,
        );
    }

    private function statementNumber(string $value, int $line): string
    {
        if (! ctype_digit($value)) {
            throw new InvalidStatement('GPC record 074 on line '.$line.' has an invalid statement number field.', $line);
        }

        $number = ltrim($value, '0');

        return $number === '' ? '0' : $number;
    }

    private function signedHellers(string $digits, string $sign, int $line, string $record, string $field): int
    {
        if ($sign !== '+' && $sign !== '-') {
            throw new InvalidStatement('GPC record '.$record.' on line '.$line.' has an invalid '.$field.' sign.', $line);
        }

        $amount = $this->hellers($digits, $line, $record, $field);

        return $sign === '-' ? -$amount : $amount;
    }

    /**
     * Turnover digits are an absolute amount. Fio uses "-" on a debit turnover and "0" on a credit turnover.
     */
    private function turnover(string $digits, string $sign, int $line, string $field): int
    {
        if (! in_array($sign, ['0', '-', '+'], true)) {
            throw new InvalidStatement('GPC record 074 on line '.$line.' has an invalid '.$field.' sign.', $line);
        }

        return $this->hellers($digits, $line, '074', $field);
    }

    private function hellers(string $digits, int $line, string $record, string $field): int
    {
        if ($digits === '' || ! ctype_digit($digits)) {
            throw new InvalidStatement('GPC record '.$record.' on line '.$line.' has an invalid '.$field.' amount.', $line);
        }

        $normalized = ltrim($digits, '0');

        if ($normalized === '') {
            return 0;
        }

        if ((string) (int) $normalized !== $normalized) {
            throw new InvalidStatement('GPC record '.$record.' on line '.$line.' has an invalid '.$field.' amount.', $line);
        }

        return (int) $normalized;
    }

    private function currency(string $code, int $line): string
    {
        if ($code === '0203') {
            return 'CZK';
        }

        throw new InvalidStatement('GPC record 075 on line '.$line.' has an unknown currency code field.', $line);
    }

    private function date(string $value, int $line, string $record, string $field): CarbonImmutable
    {
        if (preg_match('/^(\d{2})(\d{2})(\d{2})$/', $value, $matches) !== 1) {
            throw new InvalidStatement('GPC record '.$record.' on line '.$line.' has an invalid '.$field.' date.', $line);
        }

        $day = (int) $matches[1];
        $month = (int) $matches[2];
        $yearShort = (int) $matches[3];
        $year = $yearShort >= 70 ? 1900 + $yearShort : 2000 + $yearShort;

        if (! checkdate($month, $day, $year)) {
            throw new InvalidStatement('GPC record '.$record.' on line '.$line.' has an invalid '.$field.' date.', $line);
        }

        $date = CarbonImmutable::create($year, $month, $day, 0, 0, 0, 'Europe/Prague');

        if (! $date instanceof CarbonImmutable) {
            throw new InvalidStatement('GPC record '.$record.' on line '.$line.' has an invalid '.$field.' date.', $line);
        }

        return $date;
    }

    private function nullableText(string $value, bool $characters, GpcDialect $dialect): ?string
    {
        $text = trim($this->text($value, $characters, $dialect));

        return $text === '' ? null : $text;
    }

    private function text(string $value, bool $characters, GpcDialect $dialect): string
    {
        if ($characters || Encoding::isUtf8($value)) {
            return $value;
        }

        $converted = iconv($dialect->sourceEncoding(), 'UTF-8//IGNORE', $value);

        return $converted === false ? '' : $converted;
    }

    private function safeType(string $type): string
    {
        return preg_match('/^\d{3}$/', $type) === 1 ? $type : 'unknown';
    }
}
