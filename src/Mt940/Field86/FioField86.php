<?php

declare(strict_types=1);

namespace SloukaPetr\BankStatements\Mt940\Field86;

use SloukaPetr\Bank\Support\Iban;

/**
 * Fio STA :86: subfields from API kap. 5.3.1.7.
 * 010 domestic, 020 foreign, 030 other. Subfields are ?00, ?20, ?21, …
 */
final class FioField86 implements Field86Parser
{
    public function parse(string $text): Field86Result
    {
        $text = str_replace(["\r", "\n"], '', trim($text));

        if (preg_match('/^(\d{3})(?=\?|$)/', $text, $kindMatch) !== 1) {
            return (new GenericField86)->parse($text);
        }

        $kind = $kindMatch[1];
        $fields = $this->fields(substr($text, 3));
        $account = $this->account($kind === '030' ? null : ($fields['20'] ?? null));
        $symbols = $this->symbols($kind, $fields);
        $name = $this->name($kind, $fields);
        $message = $this->message($kind, $fields);
        $raw = ['kind' => $kind];

        if ($kind === '020' && isset($fields['21']) && trim($fields['21']) !== '') {
            $raw['bank'] = trim($fields['21']);
        }

        return new Field86Result(
            counterAccountNumber: $account['account'],
            counterBankCode: $account['bank'],
            counterIban: $account['iban'],
            counterName: $name,
            variableSymbol: $symbols['variableSymbol'],
            constantSymbol: $symbols['constantSymbol'],
            specificSymbol: $symbols['specificSymbol'],
            message: $message,
            type: $this->nullable($fields['00'] ?? null),
            raw: $raw,
        );
    }

    /**
     * @return array<string, string>
     */
    private function fields(string $text): array
    {
        $fields = [];

        foreach (preg_split('/\?(?=\d{2})/', $text) ?: [] as $piece) {
            if ($piece === '' || strlen($piece) < 2) {
                continue;
            }

            $code = substr($piece, 0, 2);
            $value = substr($piece, 2);
            $fields[$code] = isset($fields[$code]) ? $fields[$code].$value : $value;
        }

        return $fields;
    }

    /**
     * @param  array<string, string>  $fields
     */
    private function name(string $kind, array $fields): ?string
    {
        if ($kind === '020') {
            $foreign = trim(($fields['32'] ?? '').' '.($fields['33'] ?? ''));

            if ($foreign !== '') {
                return $foreign;
            }
        }

        if ($kind === '030') {
            return null;
        }

        return $this->nullable($fields['24'] ?? null);
    }

    /**
     * @param  array<string, string>  $fields
     */
    private function message(string $kind, array $fields): ?string
    {
        $keys = $kind === '030' ? ['27', '28', '29'] : ['28', '29'];
        $parts = [];

        foreach ($keys as $key) {
            $value = trim($fields[$key] ?? '');

            if ($value !== '') {
                $parts[] = $value;
            }
        }

        if ($parts === []) {
            return null;
        }

        return implode(' ', $parts);
    }

    /**
     * @return array{account: ?string, bank: ?string, iban: ?string}
     */
    private function account(?string $value): array
    {
        $value = str_replace(' ', '', trim((string) $value));

        if ($value === '') {
            return ['account' => null, 'bank' => null, 'iban' => null];
        }

        if (Iban::isValid($value)) {
            $iban = new Iban($value);
            $czech = $iban->toCzech();

            return [
                'account' => $czech?->format(false),
                'bank' => $czech?->bankCode,
                'iban' => $iban->value,
            ];
        }

        if (preg_match('/^(?:(\d{1,6})-)?(\d{1,10})\/(\d{4})$/', $value, $matches) !== 1) {
            return ['account' => null, 'bank' => null, 'iban' => null];
        }

        $prefix = ltrim($matches[1], '0');
        $number = ltrim($matches[2], '0');

        if ($number === '') {
            return ['account' => null, 'bank' => null, 'iban' => null];
        }

        return [
            'account' => $prefix === '' ? $number : $prefix.'-'.$number,
            'bank' => $matches[3],
            'iban' => null,
        ];
    }

    /**
     * Domestic 010 keeps VS/SS/KS in ?21/?22/?23. Other payments (030) keep them in ?20/?21/?22.
     * Foreign 020 uses those subfields for the bank, the original amount and the rate.
     *
     * @param  array<string, string>  $fields
     * @return array{variableSymbol: ?string, constantSymbol: ?string, specificSymbol: ?string}
     */
    private function symbols(string $kind, array $fields): array
    {
        if ($kind === '020') {
            return ['variableSymbol' => null, 'constantSymbol' => null, 'specificSymbol' => null];
        }

        if ($kind === '030') {
            return [
                'variableSymbol' => $this->symbol($fields['20'] ?? null, 'VS'),
                'specificSymbol' => $this->symbol($fields['21'] ?? null, 'SS'),
                'constantSymbol' => $this->symbol($fields['22'] ?? null, 'KS'),
            ];
        }

        return [
            'variableSymbol' => $this->symbol($fields['21'] ?? null, 'VS'),
            'specificSymbol' => $this->symbol($fields['22'] ?? null, 'SS'),
            'constantSymbol' => $this->symbol($fields['23'] ?? null, 'KS'),
        ];
    }

    private function symbol(?string $value, string $prefix): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        $upper = strtoupper($value);

        if (str_starts_with($upper, $prefix)) {
            $value = substr($value, strlen($prefix));
            $value = ltrim($value, ':');
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function nullable(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
