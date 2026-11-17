<?php

declare(strict_types=1);

namespace App\Domain\Generations;

/**
 * Status only moves to a higher rank; terminal states are final.
 */
enum GenerationStatus: string
{
    case PendingSubmission = 'pending_submission';
    case Queued = 'queued';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Rejected = 'rejected';

    public function rank(): int
    {
        return match ($this) {
            self::PendingSubmission => 0,
            self::Queued => 1,
            self::Processing => 2,
            self::Succeeded, self::Failed, self::Rejected => 3,
        };
    }

    public function isTerminal(): bool
    {
        return $this->rank() === 3;
    }

    public function canAdvanceTo(self $next): bool
    {
        return ! $this->isTerminal() && $next->rank() > $this->rank();
    }

    /**
     * @return list<self>
     */
    public static function inFlight(): array
    {
        return [self::PendingSubmission, self::Queued, self::Processing];
    }
}
