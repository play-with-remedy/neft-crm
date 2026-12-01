<?php

namespace App\Services;

use App\Models\Evening;
use App\Models\Project;
use App\Support\FilamentAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class MonthlyEveningSeries
{
    /** @return array<int, CarbonImmutable> */
    public function dates(string $month, array $weekdays, string $time): array
    {
        Validator::make(compact('month', 'weekdays', 'time'), [
            'month' => ['required', 'date_format:Y-m', 'after_or_equal:2000-01', 'before_or_equal:2100-12'],
            'weekdays' => ['required', 'array', 'min:1', 'max:7'],
            'weekdays.*' => ['required', 'integer', 'between:1,7', 'distinct'],
            'time' => ['required', 'date_format:H:i'],
        ], [
            'month.*' => 'Выберите месяц с января 2000 по декабрь 2100 года.',
            'weekdays.*' => 'Выберите хотя бы один день недели.',
            'weekdays.*.*' => 'Выберите дни недели без повторений.',
            'time.*' => 'Укажите время в формате ЧЧ:ММ.',
        ])->validate();

        $weekdays = array_map('intval', $weekdays);
        $start = CarbonImmutable::createFromFormat('!Y-m', $month, Evening::CLUB_TIMEZONE);
        $dates = [];

        for ($date = $start; $date->month === $start->month; $date = $date->addDay()) {
            if (in_array($date->isoWeekday(), $weekdays, true)) {
                $dates[] = $date->setTimeFromTimeString($time);
            }
        }

        return $dates;
    }

    /** @return array{created: int, skipped: int} */
    public function create(array $data): array
    {
        Gate::authorize('create', Evening::class);

        $dates = $this->dates($data['month'] ?? '', $data['weekdays'] ?? [], $data['time'] ?? '');
        $details = Validator::make($data, [
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'evening_type_id' => ['required', 'integer', 'exists:evening_types,id'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'venues' => ['sometimes', 'array'],
        ])->validate();

        return DB::transaction(function () use ($dates, $details): array {
            // Concurrent series for the same project must see each other's new dates.
            Project::query()->whereKey($details['project_id'])->lockForUpdate()->firstOrFail();
            $existing = Evening::query()
                ->where('project_id', $details['project_id'])
                ->where('evening_type_id', $details['evening_type_id'])
                ->whereIn('played_at', array_map(fn (CarbonImmutable $date): string => $date->format('Y-m-d H:i:s'), $dates))
                ->get(['played_at'])
                ->keyBy(fn (Evening $evening): string => $evening->played_at->format('Y-m-d H:i:s'));
            $newDates = array_values(array_filter($dates, fn (CarbonImmutable $date): bool => ! $existing->has($date->format('Y-m-d H:i:s'))));

            if (! FilamentAccess::isSuperAdmin()) {
                foreach ($newDates as $date) {
                    if (app(EveningLockService::class)->isDateLocked($date)) {
                        throw ValidationException::withMessages([
                            'month' => 'Дата '.$date->format('d.m.Y').' входит в закрытый период. Серия не создана.',
                        ]);
                    }
                }
            }

            foreach ($newDates as $date) {
                $evening = Evening::create([
                    'played_at' => $date->format('Y-m-d H:i:s'),
                    'project_id' => $details['project_id'],
                    'evening_type_id' => $details['evening_type_id'],
                    'price' => $details['price'] ?? null,
                ]);
                $evening->syncVenueSelections($details['venues'] ?? []);
            }

            return ['created' => count($newDates), 'skipped' => count($dates) - count($newDates)];
        });
    }
}
