<?php

declare(strict_types=1);

use SloukaPetr\BankStatements\Camt\Camt053Parser;
use SloukaPetr\BankStatements\Gpc\GpcParser;
use SloukaPetr\BankStatements\Mt940\Mt940Parser;

return [

    /*
    | Parsers tried by Bank::parse(), strictest detection first.
    | Replace the list to disable a parser or append an application parser.
    */
    'parsers' => [
        Camt053Parser::class,
        Mt940Parser::class,
        GpcParser::class,
    ],

];
