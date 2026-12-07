<?php

declare(strict_types=1);

namespace SloukaPetr\BankStatements\Support;

use SloukaPetr\Bank\Exceptions\InvalidStatement;

final class Encoding
{
    private function __construct() {}

    public static function stripBom(string $content): string
    {
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            return substr($content, 3);
        }

        return $content;
    }

    public static function isUtf8(string $content): bool
    {
        return mb_check_encoding($content, 'UTF-8');
    }

    public static function toUtf8(string $content, string $fallback = 'Windows-1250'): string
    {
        $content = self::stripBom($content);

        if ($content === '' || self::isUtf8($content)) {
            return $content;
        }

        $converted = iconv($fallback, 'UTF-8//IGNORE', $content);

        if ($converted === false) {
            throw new InvalidStatement('Statement encoding could not be converted to UTF-8.');
        }

        return $converted;
    }
}
