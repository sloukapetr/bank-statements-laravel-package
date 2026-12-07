<?php

declare(strict_types=1);

namespace SloukaPetr\BankStatements\Camt;

/**
 * Domestic symbols from the ČBA 2018 standard and the Fio separator change.
 *
 * ČBA kap. 7.3: each CreditorReferenceInformation/Ref starts with VS:, SS: or KS:.
 * Fio kap. 5.3.1.9: since 6 April 2020 the three symbols may be concatenated
 * (VS:123SS:456KS:0308). The older Fio form is /VS/123/SS/456/KS/0308.
 * ČBA also documents the former TPS placement: EndToEndId, InstrId, PmtInfId.
 */
final class SymbolExtractor
{
    private function __construct() {}

    /**
     * @param  list<string>  $references
     * @param  list<string>  $unstructured
     * @return array{variableSymbol: ?string, constantSymbol: ?string, specificSymbol: ?string}
     */
    public static function extract(
        array $references,
        array $unstructured,
        ?string $endToEndId,
        ?string $instructionId,
        ?string $paymentInformationId,
    ): array {
        $symbols = [
            'variableSymbol' => null,
            'constantSymbol' => null,
            'specificSymbol' => null,
        ];

        foreach ([...$references, ...$unstructured] as $value) {
            self::applyPrefixed($symbols, $value);
        }

        self::applyLegacy($symbols, 'variableSymbol', $endToEndId, 'VS');
        self::applyLegacy($symbols, 'constantSymbol', $instructionId, 'KS');
        self::applyLegacy($symbols, 'specificSymbol', $paymentInformationId, 'SS');

        return $symbols;
    }

    /**
     * @param  array{variableSymbol: ?string, constantSymbol: ?string, specificSymbol: ?string}  $symbols
     */
    private static function applyPrefixed(array &$symbols, string $value): void
    {
        $map = [
            'VS' => 'variableSymbol',
            'SS' => 'specificSymbol',
            'KS' => 'constantSymbol',
        ];

        if (preg_match_all('/(VS|SS|KS):(\d{1,10})/', strtoupper($value), $matches, PREG_SET_ORDER) === false) {
            return;
        }

        foreach ($matches as $match) {
            $key = $map[$match[1]];

            if ($symbols[$key] === null) {
                $symbols[$key] = $match[2];
            }
        }

        if (preg_match_all('/\/(VS|SS|KS)\/(\d{1,10})/', strtoupper($value), $slashes, PREG_SET_ORDER) === false) {
            return;
        }

        foreach ($slashes as $match) {
            $key = $map[$match[1]];

            if ($symbols[$key] === null) {
                $symbols[$key] = $match[2];
            }
        }
    }

    /**
     * @param  array{variableSymbol: ?string, constantSymbol: ?string, specificSymbol: ?string}  $symbols
     */
    private static function applyLegacy(array &$symbols, string $key, ?string $value, string $prefix): void
    {
        if ($symbols[$key] !== null || $value === null) {
            return;
        }

        $value = strtoupper(trim($value));

        if (preg_match('/^(?:'.$prefix.':?)?(\d{1,10})$/', $value, $matches) !== 1) {
            return;
        }

        $symbols[$key] = $matches[1];
    }
}
