<?php

namespace App\CoachServices;

use App\Coach\Support\CoachText;
use App\Enums\ServiceStatus;
use App\Models\CoachProfile;
use App\Models\CoachService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * My Services: the Coach's own services, searched, filtered and paged by the backend (Feature 004 FR-049 to FR-051;
 * research R11).
 */
final class ServiceList
{
    public const PER_PAGE = 12;

    /**
     * The number of saved services in each status, whatever the search, filter or page. `all` excludes Archived.
     *
     * @return array<string, int>
     */
    public function counts(CoachProfile $profile): array
    {
        $saved = CoachService::query()->where('coach_profile_id', $profile->getKey())
            ->toBase()->select('status')->selectRaw('COUNT(*) AS total')->groupBy('status')
            ->pluck('total', 'status');

        $counts = ['all' => 0];
        foreach (ServiceStatus::cases() as $status) {
            $counts[$status->value] = (int) ($saved[$status->value] ?? 0);
            $counts['all'] += $status === ServiceStatus::Archived ? 0 : $counts[$status->value];
        }

        return $counts;
    }

    /**
     * One page, most recently updated first with the ID as a fixed tie-break. A page beyond the last gives the last.
     *
     * @return array{services: Collection<int, CoachService>, page: int, total: int, last_page: int}
     */
    public function page(CoachProfile $profile, ?ServiceStatus $status, ?string $search, int $page): array
    {
        $search = CoachText::normalize((string) $search);
        $query = CoachService::query()
            ->where('coach_profile_id', $profile->getKey())
            ->when($status === null,
                fn (Builder $query) => $query->where('status', '!=', ServiceStatus::Archived->value),
                fn (Builder $query) => $query->where('status', $status->value))
            ->when($search !== '', fn (Builder $query) => $query->whereRaw(
                "title LIKE ? ESCAPE '!'", ['%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%'],
            ));

        $total = $query->count();
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($page, $lastPage);

        return [
            'services' => $query->orderByDesc('updated_at')->orderByDesc('id')->forPage($page, self::PER_PAGE)->get(),
            'page' => $page,
            'total' => $total,
            'last_page' => $lastPage,
        ];
    }
}
