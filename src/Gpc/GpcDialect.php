<?php

declare(strict_types=1);

namespace SloukaPetr\BankStatements\Gpc;

interface GpcDialect
{
    public function sourceEncoding(): string;

    public function posting(string $code): ?GpcPosting;

    /**
     * Bytes 72–81 of record 075. Fio kap. 5.3.1.3: ten digits, bank code and constant symbol.
     *
     * @return array{bankCode: ?string, constantSymbol: ?string}
     */
    public function counterBankAndConstantSymbol(string $field): array;
}
