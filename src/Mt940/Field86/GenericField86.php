<?php

declare(strict_types=1);

namespace SloukaPetr\BankStatements\Mt940\Field86;

/**
 * Whole :86: text becomes the message. Symbol prefixes are not guessed:
 * no non-Fio sample has confirmed a VS:/KS:/SS: layout.
 */
final class GenericField86 implements Field86Parser
{
    public function parse(string $text): Field86Result
    {
        $text = trim($text);

        return new Field86Result(
            message: $text === '' ? null : $text,
        );
    }
}
