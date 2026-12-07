<?php

declare(strict_types=1);

namespace SloukaPetr\BankStatements\Gpc;

final class GpcDialects
{
    private function __construct() {}

    /**
     * Fio documents the same accounting codes and KS layout as the only GPC
     * description in this package. There is no separate Fio dialect until a
     * sample shows a difference.
     */
    public static function forBankCode(?string $bankCode): GpcDialect
    {
        unset($bankCode);

        return new Dialects\StandardDialect;
    }
}
