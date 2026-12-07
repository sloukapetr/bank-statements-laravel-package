<?php

declare(strict_types=1);

namespace SloukaPetr\BankStatements\Gpc\Dialects;

use SloukaPetr\Bank\Enums\Direction;
use SloukaPetr\BankStatements\Gpc\GpcDialect;
use SloukaPetr\BankStatements\Gpc\GpcPosting;

/**
 * Accounting codes and the KS field from Fio API kap. 5.3.1.3.
 * The documented example field 0020100558 is bank 2010 and constant symbol 0558:
 * two leading zeros, a 4-digit bank code, and a 4-digit constant symbol.
 */
final class StandardDialect implements GpcDialect
{
    public function sourceEncoding(): string
    {
        return 'Windows-1250';
    }

    public function posting(string $code): ?GpcPosting
    {
        return match ($code) {
            '1' => new GpcPosting(Direction::Debit, false, -1),
            '2' => new GpcPosting(Direction::Credit, false, 1),
            '4' => new GpcPosting(Direction::Credit, true, 1),
            '5' => new GpcPosting(Direction::Debit, true, -1),
            default => null,
        };
    }

    public function counterBankAndConstantSymbol(string $field): array
    {
        if (strlen($field) !== 10 || ! ctype_digit($field)) {
            return ['bankCode' => null, 'constantSymbol' => null];
        }

        $bankCode = substr($field, 2, 4);
        $constantSymbol = substr($field, 6, 4);

        return [
            'bankCode' => $bankCode === '0000' ? null : $bankCode,
            'constantSymbol' => $constantSymbol,
        ];
    }
}
