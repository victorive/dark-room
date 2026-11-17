<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

final class ReportRangeRequest extends FormRequest
{
    public const int MAX_DAYS = 92;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /**
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    public function range(): array
    {
        $to = $this->filled('to') ? CarbonImmutable::parse((string) $this->string('to'), 'UTC') : CarbonImmutable::now('UTC');
        $from = $this->filled('from') ? CarbonImmutable::parse((string) $this->string('from'), 'UTC') : $to->subDays(6);

        if ($from->diffInDays($to) >= self::MAX_DAYS) {
            $from = $to->subDays(self::MAX_DAYS - 1);
        }

        return [$from->startOfDay(), $to->startOfDay()];
    }
}
