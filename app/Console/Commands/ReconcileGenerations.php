<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Generations\GenerationReconciler;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('generations:reconcile')]
#[Description('Re-send deferred Pixelforge submissions and poll generations with missing webhooks')]
final class ReconcileGenerations extends Command
{
    public function handle(GenerationReconciler $reconciler): int
    {
        $result = $reconciler->run();

        $this->info("Re-submitted {$result['submitted']}, polled {$result['polled']}.");

        return self::SUCCESS;
    }
}
