<?php

declare(strict_types=1);

namespace SloukaPetr\BankStatements\Mt940\Field86;

final readonly class Field86Result
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public ?string $counterAccountNumber = null,
        public ?string $counterBankCode = null,
        public ?string $counterIban = null,
        public ?string $counterName = null,
        public ?string $variableSymbol = null,
        public ?string $constantSymbol = null,
        public ?string $specificSymbol = null,
        public ?string $message = null,
        public ?string $type = null,
        public array $raw = [],
    ) {}
}
