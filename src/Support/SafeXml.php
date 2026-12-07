<?php

declare(strict_types=1);

namespace SloukaPetr\BankStatements\Support;

use DOMDocument;
use SloukaPetr\Bank\Exceptions\InvalidStatement;

final class SafeXml
{
    public const int MAX_BYTES = 20 * 1024 * 1024;

    private function __construct() {}

    public static function load(string $content): DOMDocument
    {
        if (strlen($content) > self::MAX_BYTES) {
            throw new InvalidStatement('Statement XML exceeds the 20 MB limit.');
        }

        if (preg_match('/<!DOCTYPE/i', $content) === 1) {
            throw new InvalidStatement('Statement XML must not contain a document type definition.');
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        $loaded = $document->loadXML($content, LIBXML_NONET | LIBXML_NOCDATA);
        $error = libxml_get_errors()[0] ?? null;
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($loaded === false || $document->documentElement === null) {
            $line = $error !== null && $error->line > 0 ? $error->line : null;

            throw new InvalidStatement(
                $line === null
                    ? 'Statement XML is not well formed.'
                    : 'Statement XML is not well formed on line '.$line.'.',
                $line,
            );
        }

        return $document;
    }
}
