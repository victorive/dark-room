<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Billing\LedgerVerifier;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Psr\Log\LoggerInterface;

#[Signature('ledger:verify')]
#[Description('Check that balances, holds and charges are internally consistent')]
final class VerifyLedger extends Command
{
    public function handle(LedgerVerifier $verifier, LoggerInterface $log): int
    {
        $result = $verifier->verify();

        if ($result['breaches'] === []) {
            $this->info('Ledger consistent.');

            return self::SUCCESS;
        }

        foreach ($result['breaches'] as $breach) {
            $this->error($breach);
        }

        $log->critical('Ledger verification failed.', ['breaches' => $result['breaches']]);

        return self::FAILURE;
    }
}
