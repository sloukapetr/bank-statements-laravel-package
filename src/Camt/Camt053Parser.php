<?php

declare(strict_types=1);

namespace SloukaPetr\BankStatements\Camt;

use Carbon\CarbonImmutable;
use DOMElement;
use DOMNode;
use DOMXPath;
use InvalidArgumentException;
use SloukaPetr\Bank\Contracts\StatementParser;
use SloukaPetr\Bank\Data\AccountRef;
use SloukaPetr\Bank\Data\Statement;
use SloukaPetr\Bank\Data\Transaction;
use SloukaPetr\Bank\Enums\Direction;
use SloukaPetr\Bank\Enums\TransactionStatus;
use SloukaPetr\Bank\Exceptions\InvalidAmount;
use SloukaPetr\Bank\Exceptions\InvalidStatement;
use SloukaPetr\Bank\Exceptions\UnsupportedStatementFormat;
use SloukaPetr\Bank\Support\AccountNumber;
use SloukaPetr\Bank\Support\Iban;
use SloukaPetr\Bank\Support\MinorAmount;
use SloukaPetr\BankStatements\Support\Encoding;
use SloukaPetr\BankStatements\Support\SafeXml;
use Throwable;

/**
 * CAMT.053 statements. Versions are those described by the ČBA 2018 standard and Fio kap. 5.3.1.8–9.
 */
final class Camt053Parser implements StatementParser
{
    /** @var list<string> */
    private const array VERSIONS = ['001.02'];

    public function format(): string
    {
        return 'camt.053';
    }

    public function supports(string $content): bool
    {
        try {
            $head = substr(Encoding::stripBom($content), 0, 2048);

            return str_contains($head, 'urn:iso:std:iso:20022:tech:xsd:camt.053.')
                && str_contains($head, 'BkToCstmrStmt');
        } catch (Throwable) {
            return false;
        }
    }

    public function parse(string $content): array
    {
        $document = SafeXml::load($content);
        $namespace = $document->documentElement?->namespaceURI ?? '';

        if (preg_match('/^urn:iso:std:iso:20022:tech:xsd:camt\.053\.(\d{3}\.\d{2})$/', $namespace, $matches) !== 1) {
            throw new UnsupportedStatementFormat('Unsupported statement format.');
        }

        if (! in_array($matches[1], self::VERSIONS, true)) {
            throw new UnsupportedStatementFormat('CAMT.053 version '.$matches[1].' is not supported.');
        }

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('c', $namespace);
        $messageId = $this->value($xpath, $document, '//c:BkToCstmrStmt/c:GrpHdr/c:MsgId');
        $statements = [];

        foreach ($this->elements($xpath, '//c:BkToCstmrStmt/c:Stmt', $document) as $index => $statement) {
            $statements[] = $this->statement($xpath, $statement, $index + 1, $messageId, $matches[1]);
        }

        return $statements;
    }

    private function statement(DOMXPath $xpath, DOMElement $statement, int $index, ?string $messageId, string $version): Statement
    {
        $path = 'Stmt['.$index.']';
        $from = $this->date($this->firstValue($xpath, $statement, ['c:FrToDt/c:FrDtTm', 'c:FrToDt/c:FrDt']), $path.'/FrToDt');
        $to = $this->date($this->firstValue($xpath, $statement, ['c:FrToDt/c:ToDtTm', 'c:FrToDt/c:ToDt']), $path.'/FrToDt');
        $currency = $this->value($xpath, $statement, 'c:Acct/c:Ccy') ?? 'CZK';
        $account = $this->account($xpath, $statement, $currency, $path);
        $balances = $this->balances($xpath, $statement, $path);
        $transactions = [];

        foreach ($this->elements($xpath, 'c:Ntry', $statement) as $entryIndex => $entry) {
            $transactions[] = $this->transaction($xpath, $entry, $path.'/Ntry['.($entryIndex + 1).']', $currency);
        }

        $credits = $this->summary($xpath, $statement, 'c:TxsSummry/c:TtlCdtNtries/c:Sum');
        $debits = $this->summary($xpath, $statement, 'c:TxsSummry/c:TtlDbtNtries/c:Sum');
        $computed = $this->totals($transactions);
        $turnoversComputed = $credits === null || $debits === null;

        return new Statement(
            number: $this->value($xpath, $statement, 'c:LglSeqNb')
                ?? $this->value($xpath, $statement, 'c:ElctrncSeqNb')
                ?? $this->value($xpath, $statement, 'c:Id'),
            account: $account,
            from: $from,
            to: $to,
            openingMinor: $balances['opening'],
            closingMinor: $balances['closing'],
            creditsMinor: $credits ?? $computed['credits'],
            debitsMinor: $debits ?? $computed['debits'],
            currency: $currency,
            transactions: $transactions,
            format: $this->format(),
            raw: [
                'version' => $version,
                'messageId' => $messageId,
                'balances' => $balances['other'],
                'turnoversComputed' => $turnoversComputed,
            ],
        );
    }

    private function transaction(DOMXPath $xpath, DOMElement $entry, string $path, string $statementCurrency): Transaction
    {
        $amount = $this->amount($xpath, $entry, $path.'/Amt');
        $indicator = $this->value($xpath, $entry, 'c:CdtDbtInd');
        $signed = $this->signed($amount['minor'], $indicator, $path.'/CdtDbtInd');
        $credit = strtoupper((string) $indicator) === 'CRDT';
        $details = $this->elements($xpath, 'c:NtryDtls/c:TxDtls', $entry);
        $detail = $details[0] ?? null;
        $statusCode = $this->statusCode($xpath, $entry);
        $bookedOn = $this->date(
            $this->firstValue($xpath, $entry, ['c:BookgDt/c:Dt', 'c:BookgDt/c:DtTm']),
            $path.'/BookgDt',
        );
        $valueRaw = $this->firstValue($xpath, $entry, ['c:ValDt/c:Dt', 'c:ValDt/c:DtTm']);
        $references = $detail instanceof DOMElement ? $this->texts($xpath, $detail, 'c:RmtInf/c:Strd/c:CdtrRefInf/c:Ref') : [];
        $unstructured = $detail instanceof DOMElement ? $this->texts($xpath, $detail, 'c:RmtInf/c:Ustrd') : [];
        $symbols = SymbolExtractor::extract(
            $references,
            $unstructured,
            $detail instanceof DOMElement ? $this->value($xpath, $detail, 'c:Refs/c:EndToEndId') : null,
            $detail instanceof DOMElement ? $this->value($xpath, $detail, 'c:Refs/c:InstrId') : null,
            $detail instanceof DOMElement ? $this->value($xpath, $detail, 'c:Refs/c:PmtInfId') : null,
        );
        $counterparty = $detail instanceof DOMElement
            ? $this->counterparty($xpath, $detail, $credit ? 'Dbtr' : 'Cdtr')
            : ['name' => null, 'account' => null, 'bank' => null, 'iban' => null];
        $message = trim(implode(' ', $unstructured));

        return new Transaction(
            externalId: $this->value($xpath, $entry, 'c:AcctSvcrRef')
                ?? ($detail instanceof DOMElement ? $this->value($xpath, $detail, 'c:Refs/c:AcctSvcrRef') : null),
            bookedOn: $bookedOn,
            valueOn: $valueRaw === null ? null : $this->date($valueRaw, $path.'/ValDt'),
            amountMinor: $signed,
            currency: $amount['currency'] ?? $statementCurrency,
            direction: $credit ? Direction::Credit : Direction::Debit,
            status: $this->status($statusCode),
            isReversal: $this->reversal($this->value($xpath, $entry, 'c:RvslInd')),
            counterAccountNumber: $counterparty['account'],
            counterBankCode: $counterparty['bank'],
            counterIban: $counterparty['iban'],
            counterName: $counterparty['name'],
            variableSymbol: $symbols['variableSymbol'],
            constantSymbol: $symbols['constantSymbol'],
            specificSymbol: $symbols['specificSymbol'],
            message: $message === '' ? null : $message,
            type: $this->transactionType($xpath, $entry, $detail),
            raw: [
                'txDetailsCount' => count($details),
                'status' => $statusCode,
                'entryReference' => $this->value($xpath, $entry, 'c:NtryRef'),
                'endToEndId' => $detail instanceof DOMElement ? $this->value($xpath, $detail, 'c:Refs/c:EndToEndId') : null,
            ],
        );
    }

    /**
     * @return array{opening: int, closing: int, other: list<string>}
     */
    private function balances(DOMXPath $xpath, DOMElement $statement, string $path): array
    {
        $opening = null;
        $closing = null;
        $other = [];

        foreach ($this->elements($xpath, 'c:Bal', $statement) as $balance) {
            $code = strtoupper((string) $this->value($xpath, $balance, 'c:Tp/c:CdOrPrtry/c:Cd'));
            $amount = $this->amount($xpath, $balance, $path.'/Bal/Amt');
            $signed = $this->signed($amount['minor'], $this->value($xpath, $balance, 'c:CdtDbtInd'), $path.'/Bal/CdtDbtInd');

            if ($code === 'OPBD' && $opening === null) {
                $opening = $signed;
            } elseif ($code === 'CLBD' && $closing === null) {
                $closing = $signed;
            } elseif ($code !== '') {
                $other[] = $code;
            }
        }

        if ($opening === null) {
            throw new InvalidStatement('CAMT.053 opening balance OPBD is missing at '.$path.'/Bal.', path: $path.'/Bal');
        }

        if ($closing === null) {
            throw new InvalidStatement('CAMT.053 closing balance CLBD is missing at '.$path.'/Bal.', path: $path.'/Bal');
        }

        return ['opening' => $opening, 'closing' => $closing, 'other' => $other];
    }

    private function account(DOMXPath $xpath, DOMElement $statement, string $currency, string $path): AccountRef
    {
        $iban = $this->value($xpath, $statement, 'c:Acct/c:Id/c:IBAN');

        if ($iban !== null) {
            if (! Iban::isValid($iban)) {
                throw new InvalidStatement('CAMT.053 account IBAN is invalid at '.$path.'/Acct/Id/IBAN.', path: $path.'/Acct/Id/IBAN');
            }

            $parsed = (new Iban($iban))->toCzech();

            if ($parsed !== null) {
                return AccountRef::fromAccountNumber($parsed->format(), $currency);
            }

            return new AccountRef(null, null, (new Iban($iban))->value, $currency);
        }

        $other = $this->value($xpath, $statement, 'c:Acct/c:Id/c:Othr/c:Id');

        if ($other === null) {
            throw new InvalidStatement('CAMT.053 account is missing at '.$path.'/Acct/Id.', path: $path.'/Acct/Id');
        }

        try {
            AccountNumber::parse($other);

            return AccountRef::fromAccountNumber($other, $currency);
        } catch (InvalidArgumentException) {
            return new AccountRef($other, null, null, $currency);
        }
    }

    /**
     * @return array{name: ?string, account: ?string, bank: ?string, iban: ?string}
     */
    private function counterparty(DOMXPath $xpath, DOMElement $detail, string $role): array
    {
        $name = $this->value($xpath, $detail, 'c:RltdPties/c:'.$role.'/c:Nm');
        $iban = $this->value($xpath, $detail, 'c:RltdPties/c:'.$role.'Acct/c:Id/c:IBAN');
        $other = $this->value($xpath, $detail, 'c:RltdPties/c:'.$role.'Acct/c:Id/c:Othr/c:Id');

        if ($iban !== null && Iban::isValid($iban)) {
            $parsed = (new Iban($iban))->toCzech();

            return [
                'name' => $name,
                'account' => $parsed?->format(false),
                'bank' => $parsed?->bankCode,
                'iban' => (new Iban($iban))->value,
            ];
        }

        if ($other !== null) {
            try {
                $account = AccountNumber::parse($other);

                return [
                    'name' => $name,
                    'account' => $account->format(false),
                    'bank' => $account->bankCode,
                    'iban' => $account->isValid() ? $account->toIban() : null,
                ];
            } catch (InvalidArgumentException) {
                return ['name' => $name, 'account' => $other, 'bank' => null, 'iban' => null];
            }
        }

        return ['name' => $name, 'account' => null, 'bank' => null, 'iban' => null];
    }

    private function transactionType(DOMXPath $xpath, DOMElement $entry, ?DOMElement $detail): ?string
    {
        foreach ([$entry, $detail] as $context) {
            if (! $context instanceof DOMElement) {
                continue;
            }

            $proprietary = $this->value($xpath, $context, 'c:BkTxCd/c:Prtry/c:Cd');

            if ($proprietary !== null) {
                return $proprietary;
            }

            $parts = array_values(array_filter([
                $this->value($xpath, $context, 'c:BkTxCd/c:Domn/c:Cd'),
                $this->value($xpath, $context, 'c:BkTxCd/c:Domn/c:Fmly/c:Cd'),
                $this->value($xpath, $context, 'c:BkTxCd/c:Domn/c:Fmly/c:SubFmlyCd'),
            ], static fn (?string $part): bool => $part !== null && $part !== ''));

            if ($parts !== []) {
                return implode('/', $parts);
            }
        }

        return null;
    }

    private function statusCode(DOMXPath $xpath, DOMElement $entry): ?string
    {
        $status = $this->value($xpath, $entry, 'c:Sts');

        if ($status !== null) {
            return $status;
        }

        return $this->value($xpath, $entry, 'c:Sts/c:Cd');
    }

    private function status(?string $code): TransactionStatus
    {
        return strtoupper((string) $code) === 'PDNG' ? TransactionStatus::Pending : TransactionStatus::Booked;
    }

    private function reversal(?string $value): bool
    {
        return in_array(strtolower((string) $value), ['true', '1'], true);
    }

    /**
     * @param  list<Transaction>  $transactions
     * @return array{credits: int, debits: int}
     */
    private function totals(array $transactions): array
    {
        $credits = 0;
        $debits = 0;

        foreach ($transactions as $transaction) {
            if ($transaction->amountMinor > 0) {
                $credits += $transaction->amountMinor;
            } elseif ($transaction->amountMinor < 0) {
                $debits += -$transaction->amountMinor;
            }
        }

        return ['credits' => $credits, 'debits' => $debits];
    }

    private function summary(DOMXPath $xpath, DOMElement $statement, string $query): ?int
    {
        $value = $this->value($xpath, $statement, $query);

        if ($value === null) {
            return null;
        }

        $minor = $this->minor($value, 'Stmt/TxsSummry');

        return $minor < 0 ? -$minor : $minor;
    }

    /**
     * @return array{minor: int, currency: ?string}
     */
    private function amount(DOMXPath $xpath, DOMElement $context, string $path): array
    {
        $node = $this->elements($xpath, 'c:Amt', $context)[0] ?? null;

        if (! $node instanceof DOMElement) {
            throw new InvalidStatement('CAMT.053 amount is missing at '.$path.'.', path: $path);
        }

        $currency = $node->getAttribute('Ccy');

        return [
            'minor' => $this->minor($node->textContent, $path),
            'currency' => $currency === '' ? null : $currency,
        ];
    }

    private function minor(string $value, string $path): int
    {
        try {
            return MinorAmount::fromDecimal(trim($value));
        } catch (InvalidAmount) {
            throw new InvalidStatement('CAMT.053 amount is invalid at '.$path.'.', path: $path);
        }
    }

    private function signed(int $minor, ?string $indicator, string $path): int
    {
        $indicator = strtoupper((string) $indicator);

        if ($indicator !== 'CRDT' && $indicator !== 'DBIT') {
            throw new InvalidStatement('CAMT.053 credit or debit indicator is invalid at '.$path.'.', path: $path);
        }

        $absolute = $minor < 0 ? -$minor : $minor;

        return $indicator === 'CRDT' ? $absolute : -$absolute;
    }

    /**
     * @param  list<string>  $queries
     */
    private function firstValue(DOMXPath $xpath, DOMNode $context, array $queries): ?string
    {
        foreach ($queries as $query) {
            $value = $this->value($xpath, $context, $query);

            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }

    private function date(?string $value, string $path): CarbonImmutable
    {
        $day = $value === null ? '' : substr($value, 0, 10);
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1
            ? CarbonImmutable::createFromFormat('!Y-m-d', $day, 'Europe/Prague')
            : false;

        if ($date === false) {
            throw new InvalidStatement('CAMT.053 date is invalid at '.$path.'.', path: $path);
        }

        return $date;
    }

    private function value(DOMXPath $xpath, DOMNode $context, string $query): ?string
    {
        return $this->texts($xpath, $context, $query)[0] ?? null;
    }

    /**
     * @return list<string>
     */
    private function texts(DOMXPath $xpath, DOMNode $context, string $query): array
    {
        $values = [];

        foreach ($this->elements($xpath, $query, $context) as $element) {
            $text = trim($element->textContent);

            if ($text !== '') {
                $values[] = $text;
            }
        }

        return $values;
    }

    /**
     * @return list<DOMElement>
     */
    private function elements(DOMXPath $xpath, string $query, DOMNode $context): array
    {
        $nodes = $xpath->query($query, $context);

        if ($nodes === false) {
            return [];
        }

        $elements = [];

        foreach ($nodes as $node) {
            if ($node instanceof DOMElement) {
                $elements[] = $node;
            }
        }

        return $elements;
    }
}
