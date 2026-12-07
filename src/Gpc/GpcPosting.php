<?php

declare(strict_types=1);

namespace SloukaPetr\BankStatements\Gpc;

use SloukaPetr\Bank\Enums\Direction;

final readonly class GpcPosting
{
    public function __construct(
        public Direction $direction,
        public bool $reversal,
        public int $sign,
    ) {}
}
