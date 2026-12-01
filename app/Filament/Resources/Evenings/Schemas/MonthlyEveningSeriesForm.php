<?php

namespace App\Filament\Resources\Evenings\Schemas;

use App\Models\Evening;
use App\Services\MonthlyEveningSeries;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;

class MonthlyEveningSeriesForm
{
    public static function components(): array
    {
        return [
            TextInput::make('month')
                ->label('Месяц')
                ->type('month')
                ->default(fn (): string => Evening::clubNow()->format('Y-m'))
                ->rules(['date_format:Y-m', 'after_or_equal:2000-01', 'before_or_equal:2100-12'])
                ->extraInputAttributes(['min' => '2000-01', 'max' => '2100-12'])
                ->required()->live(onBlur: true),
            TextInput::make('time')
                ->label('Время начала')
                ->type('time')->default('19:00')
                ->rule('date_format:H:i')
                ->required()->live(onBlur: true),
            CheckboxList::make('weekdays')
                ->label('Дни недели')
                ->options([
                    1 => 'Понедельник', 2 => 'Вторник', 3 => 'Среда', 4 => 'Четверг',
                    5 => 'Пятница', 6 => 'Суббота', 7 => 'Воскресенье',
                ])
                ->required()->minItems(1)->maxItems(7)
                ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
                ->live()->columnSpanFull(),
            ...EveningDetailsForm::components(forSchedule: true, includeDate: false),
            Placeholder::make('series_preview')
                ->label('Даты серии')
                ->content(function (Get $get): View {
                    try {
                        $dates = app(MonthlyEveningSeries::class)->dates(
                            $get('month') ?? '', $get('weekdays') ?? [], $get('time') ?? '',
                        );
                    } catch (ValidationException) {
                        $dates = [];
                    }

                    return view('filament.forms.monthly-evening-series-preview', compact('dates'));
                })
                ->columnSpanFull(),
        ];
    }
}
