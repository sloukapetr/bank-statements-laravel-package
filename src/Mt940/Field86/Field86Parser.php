<?php

declare(strict_types=1);

namespace SloukaPetr\BankStatements\Mt940\Field86;

interface Field86Parser
{
    public function parse(string $text): Field86Result;
}
