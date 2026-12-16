<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Players\PlayerResource;
use App\Models\EveningParticipant;
use App\Models\Player;
use App\Models\Source;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Livewire\Attributes\Url;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use UnitEnum;

class PlayerFunnel extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFunnel;

    protected static ?string $slug = 'funnel';

    protected static ?string $navigationLabel = 'Воронки игроков';

    protected static UnitEnum|string|null $navigationGroup = 'Игроки';

    protected static ?int $navigationSort = 30;

    protected static ?string $title = 'Воронки игроков';

    protected string $view = 'filament.pages.player-funnel';

    /** @var array<int, string> */
    #[Url(as: 'months', history: true)]
    public array $periods = [];

    #[Url(as: 'unique')]
    public bool $uniquePlayers = false;

    public string $pendingPeriodFrom = '';

    public string $pendingPeriodUntil = '';

    public string $lossPlayersHeading = '';

    /** @var array<int, array{nickname: string, first_visit_at: string, evenings_count: int, url: string}> */
    public array $lossPlayers = [];

    /** @var array{stages: array<int, array{key: string, label: string, range: string}>, rows: array<int, array{month: string, label: string, counts: array<string, int>}>} */
    public array $playerDynamics = [];

    /** @var array<int, string> */
    public array $attractionSources = [];

    private ?EloquentCollection $periodPlayersCache = null;

    public function mount(): void
    {
        $this->periods = $this->normalizePeriods($this->periods);
        $this->setPendingPeriodRange();

        $this->playerDynamics = $this->getPlayerDynamicsStats();
        $this->attractionSources = Source::query()
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    public function selectFunnel(bool $unique): void
    {
        $this->uniquePlayers = $unique;
        $this->periodPlayersCache = null;
        $this->reset('lossPlayers', 'lossPlayersHeading');
        $this->playerDynamics = $this->getPlayerDynamicsStats();
    }

    public function applyPeriodRange(): void
    {
        $this->resetErrorBag();

        if (! $this->isValidPeriod($this->pendingPeriodFrom)
            || ! $this->isValidPeriod($this->pendingPeriodUntil)) {
            $this->addError('periodRange', 'Укажите начальный и конечный месяц.');

            return;
        }

        $start = Carbon::createFromFormat('!Y-m', $this->pendingPeriodFrom)->startOfMonth();
        $end = Carbon::createFromFormat('!Y-m', $this->pendingPeriodUntil)->startOfMonth();

        if ($start->greaterThan($end)) {
            $this->addError('periodRange', 'Начальный месяц не может быть позже конечного.');

            return;
        }

        if ($start->diffInMonths($end) >= 12) {
            $this->addError('periodRange', 'Можно выбрать период не более 12 месяцев.');

            return;
        }

        $periods = [];

        for ($month = $start->copy(); $month->lessThanOrEqualTo($end); $month->addMonth()) {
            $periods[] = $month->format('Y-m');
        }

        $this->periods = array_reverse($periods);

        $this->periodPlayersCache = null;
        $this->reset('lossPlayers', 'lossPlayersHeading');
        if ($this->uniquePlayers) {
            $this->playerDynamics = $this->getPlayerDynamicsStats();
        }
    }

    /**
     * @return array{
     *     total: int,
     *     stages: array<int, array{key: string, label: string, range: string, minimum: int, count: int, percentage: float}>,
     *     losses: array<int, array{key: string, label: string, transition: string, count: int, percentage: float}>
     * }
     */
    public function getFunnelStats(): array
    {
        $players = $this->getPeriodPlayers();

        $visitCounts = $players->map(
            fn (Player $player): int => max(1, (int) $player->evenings_count)
        );

        $stages = collect($this->stageDefinitions())
            ->map(function (array $stage) use ($players, $visitCounts): array {
                $count = $visitCounts
                    ->filter(fn (int $count): bool => $count >= $stage['minimum'])
                    ->count();

                return [
                    ...$stage,
                    'count' => $count,
                    'percentage' => $players->isEmpty()
                        ? 0
                        : round(($count / $players->count()) * 100, 1),
                ];
            });

        $lossLabels = $stages->pluck('lossLabel')->filter()->all();

        $losses = $stages
            ->take(count($lossLabels))
            ->values()
            ->map(function (array $stage, int $index) use ($lossLabels, $stages): array {
                $nextStage = $stages->values()->get($index + 1);
                $lostCount = max(0, $stage['count'] - $nextStage['count']);

                return [
                    'key' => $stage['key'],
                    'label' => $lossLabels[$index],
                    'transition' => $stage['label'].' → '.$nextStage['label'],
                    'count' => $lostCount,
                    'percentage' => $stage['count'] === 0
                        ? 0
                        : round(($lostCount / $stage['count']) * 100, 1),
                ];
            });

        return [
            'total' => $players->count(),
            'stages' => $stages->values()->all(),
            'losses' => $losses->all(),
        ];
    }

    public function openLossPlayers(string $stageKey): void
    {
        $range = collect($this->stageDefinitions())->firstWhere('key', $stageKey);
        if ($range === null || $range['maximum'] === null) {
            return;
        }

        $this->lossPlayers = $this->getPeriodPlayers()
            ->sortBy('nickname')
            ->filter(function (Player $player) use ($range): bool {
                $visits = max(1, (int) $player->evenings_count);

                return $visits >= $range['minimum'] && $visits <= $range['maximum'];
            })
            ->map(fn (Player $player): array => [
                'nickname' => $player->nickname,
                'first_visit_at' => $player->first_visit_at?->format('d.m.Y') ?? '—',
                'evenings_count' => max(1, (int) $player->evenings_count),
                'url' => PlayerResource::getUrl('view', ['record' => $player]),
            ])
            ->values()
            ->all();

        $this->lossPlayersHeading = $range['lossLabel'];
        $this->dispatch('open-modal', id: 'loss-players-modal');
    }

    /**
     * @return array{
     *     stages: array<int, array{key: string, label: string, range: string}>,
     *     rows: array<int, array{name: string, counts: array<string, int>}>
     * }
     */
    public function getAttractionSourceStats(): array
    {
        $stages = collect($this->stageDefinitions());

        $playersBySource = $this->getPeriodPlayers()
            ->whereNotNull('source_id')
            ->groupBy('source_id');

        $rows = collect($this->attractionSources)
            ->map(function (string $sourceName, int|string $sourceId) use ($playersBySource, $stages): array {
                $visitCounts = $playersBySource
                    ->get((int) $sourceId, collect())
                    ->map(fn (Player $player): int => max(1, (int) $player->evenings_count));

                return [
                    'name' => $sourceName,
                    'counts' => $stages->mapWithKeys(fn (array $stage): array => [
                        $stage['key'] => $visitCounts
                            ->filter(fn (int $count): bool => $count >= $stage['minimum'])
                            ->count(),
                    ])->all(),
                ];
            })
            ->sortByDesc(fn (array $row): int => $row['counts']['new'])
            ->values()
            ->all();

        return [
            'stages' => $stages
                ->map(fn (array $stage): array => [
                    'key' => $stage['key'],
                    'label' => $stage['label'],
                    'range' => $stage['range'],
                ])
                ->all(),
            'rows' => $rows,
        ];
    }

    /**
     * @return array<int, array{
     *     key: string,
     *     target: string,
     *     label: string,
     *     average_days: float|null,
     *     median_days: float|null
     * }>
     */
    public function getTransitionTimingStats(): array
    {
        $stages = $this->stageDefinitions();
        $milestones = array_column($stages, 'minimum');

        $rankedVisits = EveningParticipant::query()->occurred()
            ->join('evenings', 'evenings.id', '=', 'evening_participants.evening_id')
            ->join('players', 'players.id', '=', 'evening_participants.player_id')
            ->selectRaw('evening_participants.player_id')
            ->selectRaw('evenings.played_at')
            ->selectRaw(
                'ROW_NUMBER() OVER (PARTITION BY evening_participants.player_id ORDER BY evenings.played_at, evening_participants.id) AS visit_number'
            );

        $this->applyPeriodFilter($rankedVisits, $this->uniquePlayers ? 'evenings.played_at' : 'players.first_visit_at');

        $milestoneSelects = collect($milestones)
            ->map(fn (int $visit): string =>
                "MAX(CASE WHEN visit_number = {$visit} THEN played_at END) AS visit_{$visit}"
            )
            ->implode(', ');

        $players = DB::query()
            ->fromSub($rankedVisits, 'ranked_visits')
            ->select('player_id')
            ->selectRaw($milestoneSelects)
            ->groupBy('player_id')
            ->get();

        return collect($stages)->skip(1)->map(function (array $stage, int $index) use ($stages, $players): array {
            $previous = $stages[$index - 1];
            $transition = [
                'key' => $previous['key'].'_'.$stage['key'],
                'label' => $previous['label'].' → '.$stage['label'],
                'from' => $previous['minimum'],
                'to' => $stage['minimum'],
            ];
            $durations = $players
                ->filter(fn (object $player): bool =>
                    filled($player->{"visit_{$transition['from']}"})
                    && filled($player->{"visit_{$transition['to']}"})
                )
                ->map(fn (object $player): float => Carbon::parse(
                    $player->{"visit_{$transition['from']}"}
                )->diffInDays(Carbon::parse($player->{"visit_{$transition['to']}"})));

            return [
                'key' => $transition['key'],
                'target' => $stage['key'],
                'label' => $transition['label'],
                'average_days' => $durations->isEmpty() ? null : round($durations->average(), 1),
                'median_days' => $this->median($durations->all()),
            ];
        })->values()->all();
    }

    /**
     * @return array{
     *     stages: array<int, array{key: string, label: string, range: string}>,
     *     rows: array<int, array{month: string, label: string, counts: array<string, int>}>
     * }
     */
    private function getPlayerDynamicsStats(): array
    {
        $stages = collect($this->stageDefinitions());
        $date = $this->uniquePlayers ? 'evenings.played_at' : 'players.first_visit_at';
        [$visitYearExpression, $visitMonthExpression] = match (DB::connection()->getDriverName()) {
            'sqlite' => [
                "CAST(strftime('%Y', {$date}) AS INTEGER)",
                "CAST(strftime('%m', {$date}) AS INTEGER)",
            ],
            default => ["EXTRACT(YEAR FROM {$date})", "EXTRACT(MONTH FROM {$date})"],
        };

        if ($this->uniquePlayers) {
            $participationCounts = $this->periodVisits()
                ->selectRaw('player_id, COUNT(*) AS evenings_count')
                ->selectRaw("{$visitYearExpression} AS yr, {$visitMonthExpression} AS mo")
                ->groupByRaw("player_id, {$visitYearExpression}, {$visitMonthExpression}");
            $query = Player::query()->joinSub($participationCounts, 'player_visits', 'player_visits.player_id', '=', 'players.id');
            $visitYearExpression = 'player_visits.yr';
            $visitMonthExpression = 'player_visits.mo';
        } else {
            $participationCounts = EveningParticipant::query()->occurred()
                ->selectRaw('player_id, COUNT(*) AS evenings_count')
                ->groupBy('player_id');
            $query = Player::query()
                ->leftJoinSub($participationCounts, 'player_visits', 'player_visits.player_id', '=', 'players.id')
                ->whereNotNull('players.first_visit_at');
        }

        $query->selectRaw("{$visitYearExpression} AS visit_year")
            ->selectRaw("{$visitMonthExpression} AS visit_month")
            ->selectRaw('COUNT(*) AS new_count');

        $stages
            ->where('key', '!=', 'new')
            ->each(function (array $stage) use ($query): void {
                $query->selectRaw(
                    "SUM(CASE WHEN COALESCE(player_visits.evenings_count, 0) >= ? THEN 1 ELSE 0 END) AS {$stage['key']}_count",
                    [$stage['minimum']],
                );
            });

        $rows = $query
            ->groupByRaw("{$visitYearExpression}, {$visitMonthExpression}")
            ->orderByDesc('visit_year')
            ->orderByDesc('visit_month')
            ->get()
            ->map(function (Player $row) use ($stages): array {
                $month = sprintf('%04d-%02d', (int) $row->visit_year, (int) $row->visit_month);

                return [
                    'month' => $month,
                    'label' => Str::ucfirst(
                        Carbon::createFromFormat('!Y-m', $month)
                            ->locale('ru')
                            ->translatedFormat('F Y')
                    ),
                    'counts' => $stages->mapWithKeys(fn (array $stage): array => [
                        $stage['key'] => (int) $row->getAttribute("{$stage['key']}_count"),
                    ])->all(),
                ];
            })
            ->all();

        return [
            'stages' => $stages
                ->map(fn (array $stage): array => [
                    'key' => $stage['key'],
                    'label' => $stage['label'],
                    'range' => $stage['range'],
                ])
                ->all(),
            'rows' => $rows,
        ];
    }

    private function stageDefinitions(): array
    {
        $stages = [];
        foreach (Player::FUNNEL_STAGES as $key => $stage) {
            $min = $stage['minimum'];
            $max = $stage['maximum'];
            $range = match (true) {
                $max === null => "{$min}+ визит",
                $min === 1 => '1 визит',
                $min === $max => "{$min} визита",
                default => "{$min}–{$max} визитов",
            };
            $stages[] = [
                ...$stage,
                'key' => $key,
                'range' => $range,
                'lossLabel' => $max === null ? null : ($min === $max ? "После {$min}-го визита" : "После {$range}"),
            ];
        }

        return $stages;
    }

    /** @param array<int, float> $values */
    private function median(array $values): ?float
    {
        if ($values === []) {
            return null;
        }

        sort($values, SORT_NUMERIC);
        $middle = intdiv(count($values), 2);

        return round(count($values) % 2 === 1
            ? $values[$middle]
            : ($values[$middle - 1] + $values[$middle]) / 2, 1);
    }

    private function periodVisits(): Builder
    {
        $visits = EveningParticipant::query()->occurred()
            ->join('evenings', 'evenings.id', '=', 'evening_participants.evening_id');
        $this->applyPeriodFilter($visits, 'evenings.played_at');

        return $visits;
    }

    private function getPeriodPlayers(): EloquentCollection
    {
        if ($this->periodPlayersCache !== null) {
            return $this->periodPlayersCache;
        }

        $query = Player::query()
            ->select([
                'players.id',
                'players.nickname',
                'players.first_visit_at',
                'players.source_id',
            ]);

        if ($this->uniquePlayers) {
            $visits = $this->periodVisits()
                ->selectRaw('player_id, COUNT(*) AS evenings_count')
                ->groupBy('player_id');
            $query->joinSub($visits, 'visits', 'visits.player_id', '=', 'players.id')
                ->addSelect('visits.evenings_count');
        } else {
            $query->withCount(['participations as evenings_count']);
            $this->applyPeriodFilter($query, 'players.first_visit_at');
        }

        return $this->periodPlayersCache = $query->get();
    }

    /**
     * @param  array<int, mixed>  $periods
     * @return array<int, string>
     */
    private function normalizePeriods(array $periods): array
    {
        $normalized = collect($periods)
            ->filter(fn (mixed $period): bool => is_string($period)
                && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) === 1)
            ->unique()
            ->sortDesc()
            ->take(12)
            ->values()
            ->all();

        return $normalized === [] ? [now()->format('Y-m')] : $normalized;
    }

    private function setPendingPeriodRange(): void
    {
        $periods = collect($this->periods)->sort()->values();

        $this->pendingPeriodFrom = (string) $periods->first();
        $this->pendingPeriodUntil = (string) $periods->last();
    }

    private function isValidPeriod(string $period): bool
    {
        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) === 1;
    }

    /**
     * @return array<int, array{start: Carbon, end: Carbon}>
     */
    private function selectedPeriodRanges(): array
    {
        $months = collect($this->normalizePeriods($this->periods))
            ->map(fn (string $period): Carbon => Carbon::createFromFormat('!Y-m', $period)->startOfMonth())
            ->sortBy(fn (Carbon $month): int => $month->timestamp)
            ->values();

        $ranges = [];

        foreach ($months as $month) {
            $lastIndex = array_key_last($ranges);

            if ($lastIndex !== null && $ranges[$lastIndex]['end']->equalTo($month)) {
                $ranges[$lastIndex]['end'] = $month->copy()->addMonth();

                continue;
            }

            $ranges[] = [
                'start' => $month->copy(),
                'end' => $month->copy()->addMonth(),
            ];
        }

        return $ranges;
    }

    private function applyPeriodFilter(Builder $query, string $column): void
    {
        $ranges = $this->selectedPeriodRanges();

        $query->where(function (Builder $query) use ($column, $ranges): void {
            foreach ($ranges as $range) {
                $query->orWhere(function (Builder $query) use ($column, $range): void {
                    $query
                        ->where($column, '>=', $range['start']->toDateString())
                        ->where($column, '<', $range['end']->toDateString());
                });
            }
        });
    }
}
