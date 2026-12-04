<?php

namespace App\Filament\Resources\Evenings\Tables;

use App\Filament\Resources\Evenings\Actions\EveningLockActions;
use App\Filament\Resources\Evenings\EveningResource;
use App\Models\Evening;
use App\Services\EveningLockService;
use App\Support\EveningCsvExporter;
use App\Support\FilamentAccess;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EveningsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['eveningType', 'staff.host']))
            ->recordUrl(fn (Evening $record): string => EveningResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('played_at')
                    ->label('Дата и время')
                    ->url(fn (Evening $record): string => EveningResource::getUrl('view', ['record' => $record]))
                    ->dateTime('d.m.Y H:i')
                    ->icon(fn (Evening $record): ?string => app(EveningLockService::class)->isLocked($record)
                        ? 'heroicon-s-lock-closed'
                        : null)
                    ->iconPosition('after')
                    ->iconColor('warning')
                    ->tooltip(fn (Evening $record): ?string => app(EveningLockService::class)->description($record))
                    ->alignCenter()
                    ->sortable(),

                TextColumn::make('project.name')
                    ->label('Вечер')
                    ->default('—')
                    ->description(fn (Evening $record): string => $record->eveningType?->name ?? '—')
                    ->tooltip(fn (Evening $record): string => collect([$record->project?->name, $record->eveningType?->name])->filter()->join(' · '))
                    ->extraAttributes(['class' => 'crm-evening-summary'])
                    ->alignCenter(),

                ViewColumn::make('team')
                    ->label('Команда')
                    ->view('filament.tables.columns.evening-team')
                    ->alignCenter()
                    ->disabledClick()
                    ->width('170px'),

                TextColumn::make('participants_sum_paid_amount')
                    ->label('Оплата')
                    ->numeric(decimalPlaces: 2)
                    ->suffix(' BYN')
                    ->alignCenter()
                    ->sum('participants', 'paid_amount'),

                TextColumn::make('staff_sum_salary')
                    ->label('ЗП Команды')
                    ->numeric(decimalPlaces: 2)
                    ->suffix(' BYN')
                    ->alignCenter()
                    ->sum('staff', 'salary'),

                TextColumn::make('expenses_sum_amount')
                    ->label('Расходы')
                    ->numeric(decimalPlaces: 2)
                    ->suffix(' BYN')
                    ->alignCenter()
                    ->sum('expenses', 'amount'),

                TextColumn::make('profit')
                    ->label('Выручка')
                    ->numeric(decimalPlaces: 2)
                    ->alignCenter()
                    ->suffix(' BYN')
                    ->state(function ($record) {
                        $participants = (float) $record->participants_sum_paid_amount;
                        $staff = (float) $record->staff_sum_salary;
                        $expenses = (float) $record->expenses_sum_amount;

                        return $participants - $staff - $expenses;
                    }),
            ])
            ->filters([
                Filter::make('played_at')
                    ->label('Период')
                    ->form([
                        DatePicker::make('from')
                            ->label('С даты'),

                        DatePicker::make('until')
                            ->label('По дату'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['from'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('played_at', '>=', $date),
                            )
                            ->when(
                                $data['until'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('played_at', '<=', $date),
                            );
                    }),

                SelectFilter::make('evening_type_id')
                    ->label('Тип вечера')
                    ->relationship('eveningType', 'name')
                    ->preload(),

                SelectFilter::make('project_id')
                    ->label('Проект')
                    ->relationship('project', 'name')
                    ->preload(),
            ])
            ->defaultSort('played_at', 'desc')
            ->recordActionsAlignment('center')
            ->recordActions([
                EditAction::make()
                    ->label('Редактировать')
                    ->icon('heroicon-o-pencil-square')
                    ->iconButton()
                    ->size('sm')
                    ->tooltip('Редактировать'),
                Action::make('editPlaceholder')
                    ->label('Редактирование недоступно')
                    ->icon('heroicon-o-pencil-square')
                    ->iconButton()
                    ->size('sm')
                    ->color('gray')
                    ->tooltip(fn (Evening $record): ?string => app(EveningLockService::class)->description($record))
                    ->disabled()
                    ->visible(fn (Evening $record): bool => ! FilamentAccess::isSuperAdmin()
                        && app(EveningLockService::class)->isLocked($record)),
                EveningLockActions::lock(iconOnly: true),
                EveningLockActions::unlock(iconOnly: true),
                Action::make('lockPlaceholder')
                    ->label('Место для блокировки')
                    ->icon('heroicon-m-lock-closed')
                    ->iconButton()
                    ->size('sm')
                    ->disabled()
                    ->extraAttributes([
                        'style' => 'visibility: hidden;',
                    ])
                    ->visible(fn (Evening $record): bool => ! FilamentAccess::isSuperAdmin()
                        || (app(EveningLockService::class)->isLocked($record) && blank($record->locked_at))),
                Action::make('export')
                    ->label('Экспорт')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->iconButton()
                    ->size('sm')
                    ->tooltip('Экспорт вечера')
                    ->authorize(fn (): bool => FilamentAccess::isSuperAdmin())
                    ->action(fn (Evening $record) => EveningCsvExporter::download($record)),
                Action::make('exportPlaceholder')
                    ->label('Место для экспорта')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->iconButton()
                    ->size('sm')
                    ->disabled()
                    ->extraAttributes([
                        'style' => 'visibility: hidden;',
                    ])
                    ->visible(fn (): bool => ! FilamentAccess::isSuperAdmin()),
            ]);
    }
}
