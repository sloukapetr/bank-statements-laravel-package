<?php

declare(strict_types=1);

namespace SloukaPetr\BankStatements;

use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use SloukaPetr\Bank\BankManager;
use SloukaPetr\Bank\Contracts\StatementParser;

final class BankStatementsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/bank-statements.php', 'bank-statements');
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/bank-statements.php' => config_path('bank-statements.php'),
        ], 'bank-statements-config');

        $this->callAfterResolving(BankManager::class, function (BankManager $bank): void {
            $parsers = config('bank-statements.parsers');

            if (! is_array($parsers)) {
                throw new InvalidArgumentException('Config bank-statements.parsers must be a list of parser classes.');
            }

            foreach ($parsers as $parser) {
                if (! is_string($parser) || ! is_a($parser, StatementParser::class, true)) {
                    throw new InvalidArgumentException('Config bank-statements.parsers must be a list of parser classes.');
                }

                $instance = $this->app->make($parser);

                if (! $instance instanceof StatementParser) {
                    throw new InvalidArgumentException('Config bank-statements.parsers must be a list of parser classes.');
                }

                $bank->parsers()->register($instance);
            }
        });
    }
}
