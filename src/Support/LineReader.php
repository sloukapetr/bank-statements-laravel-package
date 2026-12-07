<?php

declare(strict_types=1);

namespace SloukaPetr\BankStatements\Support;

final class LineReader
{
    private function __construct() {}

    /**
     * @return list<array{number: int, text: string}>
     */
    public static function read(string $content): array
    {
        $content = str_replace("\r\n", "\n", $content);
        $content = str_replace("\r", "\n", $content);
        $rows = explode("\n", $content);
        $lines = [];

        foreach ($rows as $index => $row) {
            if (trim($row) === '') {
                continue;
            }

            $lines[] = [
                'number' => $index + 1,
                'text' => $row,
            ];
        }

        return $lines;
    }
}
