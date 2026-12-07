<?php

declare(strict_types=1);

namespace SloukaPetr\BankStatements\Tests;

use SloukaPetr\Bank\BankManager;
use SloukaPetr\Bank\Facades\Bank;
use SloukaPetr\BankStatements\Camt\Camt053Parser;
use SloukaPetr\BankStatements\Gpc\GpcParser;
use SloukaPetr\BankStatements\Mt940\Mt940Parser;

final class ServiceProviderTest extends TestCase
{
    public function test_provider_registers_parsers_in_detection_order(): void
    {
        $formats = array_map(
            static fn ($parser): string => $parser->format(),
            Bank::parsers()->all(),
        );

        $this->assertSame(['camt.053', 'mt940', 'gpc'], $formats);
    }

    public function test_parser_list_can_be_replaced_from_config(): void
    {
        config(['bank-statements.parsers' => [GpcParser::class]]);
        $this->app->forgetInstance(BankManager::class);
        $this->app->forgetInstance('bank');

        $formats = array_map(
            static fn ($parser): string => $parser->format(),
            Bank::parsers()->all(),
        );

        $this->assertSame(['gpc'], $formats);
        $this->assertInstanceOf(GpcParser::class, Bank::parsers()->all()[0]);
    }

    public function test_direct_parser_classes_are_available(): void
    {
        $this->assertSame('camt.053', (new Camt053Parser)->format());
        $this->assertSame('mt940', (new Mt940Parser)->format());
        $this->assertSame('gpc', (new GpcParser)->format());
    }
}
