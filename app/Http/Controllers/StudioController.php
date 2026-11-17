<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Generations\GenerationStatus;
use App\Domain\Generations\ImageQuality;
use App\Domain\Generations\ImageSize;
use App\Http\Resources\GenerationResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class StudioController extends Controller
{
    private const int PER_PAGE = 12;

    private const array FILTERS = ['all', 'active', 'succeeded', 'failed'];

    public function __invoke(Request $request, #[CurrentUser] User $user): Response
    {
        $filter = in_array($request->query('status'), self::FILTERS, true) ? (string) $request->query('status') : 'all';

        $generations = $user->generations()
            ->when($filter === 'active', fn ($query) => $query->inFlight())
            ->when($filter === 'succeeded', fn ($query) => $query->where('status', GenerationStatus::Succeeded))
            ->when($filter === 'failed', fn ($query) => $query->whereIn('status', [GenerationStatus::Failed, GenerationStatus::Rejected]))
            ->latest()
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('Studio', [
            'sizes' => array_map(fn (ImageSize $size): array => ['value' => $size->value, 'label' => $size->label()], ImageSize::cases()),
            'qualities' => array_map(fn (ImageQuality $quality): array => ['value' => $quality->value, 'label' => $quality->label()], ImageQuality::cases()),
            'filter' => $filter,
            'generations' => GenerationResource::collection($generations),
            'hasInFlight' => $user->generations()->inFlight()->exists(),
        ]);
    }
}
