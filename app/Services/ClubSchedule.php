<?php

namespace App\Services;

use App\Models\Evening;
use App\Models\EveningType;
use App\Models\EveningVenue;

class ClubSchedule
{
    public function data(): array
    {
        $now = Evening::clubNow();
        $month = $now->copy()->startOfMonth();
        $until = $month->copy()->addMonths(2);

        $events = Evening::query()
            ->where('played_at', '>=', $now->format('Y-m-d H:i:s'))
            ->where('played_at', '<', $until->format('Y-m-d H:i:s'))
            ->with(['project', 'eveningType', 'venues.location', 'venues.halls'])
            ->orderBy('played_at')->orderBy('id')
            ->get()
            ->map(fn (Evening $evening): array => [
                'id' => $evening->id,
                'date' => $evening->played_at->format('Y-m-d'),
                'time' => $evening->played_at->format('H:i'),
                // The database stores club-local wall time, not UTC timestamps.
                'starts_at' => $evening->played_at->copy()->shiftTimezone(Evening::CLUB_TIMEZONE)->toIso8601String(),
                'project' => $evening->project?->name ?? 'Игра клуба',
                'type' => $evening->eveningType?->name ?? 'Тип игры уточняется',
                'format' => $this->format($evening->eveningType?->name),
                'price' => $evening->price === null ? null : (float) $evening->price,
                'venues' => $evening->venues->map(fn (EveningVenue $venue): array => [
                    'name' => $venue->location?->name ?? 'Локация уточняется',
                    'address' => $venue->location?->address,
                    'halls' => $venue->halls->pluck('name')->values()->all(),
                ])->values()->all(),
            ])->all();

        return [
            'today' => $now->format('Y-m-d'),
            'now' => $now->toIso8601String(),
            'timezone' => Evening::CLUB_TIMEZONE,
            'months' => collect([0, 1])->map(function (int $offset) use ($month): array {
                $date = $month->copy()->addMonths($offset);

                return [
                    'key' => $date->format('Y-m'),
                    'label' => mb_convert_case($date->locale('ru')->translatedFormat('F Y'), MB_CASE_TITLE, 'UTF-8'),
                ];
            })->all(),
            'formats' => EveningType::query()->whereIn('name', ['Полуспорт', 'Городская мафия'])
                ->get(['name', 'description'])
                ->map(fn (EveningType $type): array => [
                    'key' => $this->format($type->name),
                    'name' => $type->name,
                    'description' => $type->description,
                ])->all(),
            'events' => $events,
        ];
    }

    private function format(?string $name): string
    {
        return match (mb_strtolower(trim($name ?? ''))) {
            'полуспорт' => 'semi',
            'городская мафия' => 'city',
            default => 'other',
        };
    }
}
