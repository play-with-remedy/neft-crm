<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Evenings\EveningResource;
use App\Filament\Resources\Evenings\Schemas\EveningDetailsForm;
use App\Filament\Resources\Evenings\Schemas\MonthlyEveningSeriesForm;
use App\Models\Evening;
use App\Services\MonthlyEveningSeries;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class Schedule extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $navigationLabel = 'Расписание';

    protected static ?string $title = 'Расписание';

    protected static UnitEnum|string|null $navigationGroup = 'Клуб';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.schedule';

    public function boot(): void
    {
        app()->setLocale('ru');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->databaseTransaction()
                ->label('Добавить вечер')
                ->modalHeading('Новый вечер в расписании')
                ->modalWidth('3xl')
                ->modalSubmitActionLabel('Создать')
                ->modalCancelActionLabel('Отмена')
                ->createAnotherAction(fn (Action $action): Action => $action->label('Создать и добавить ещё'))
                ->model(Evening::class)
                ->modelLabel('вечер')
                ->schema(fn (Schema $schema): Schema => $schema
                    ->components(EveningDetailsForm::components(forSchedule: true))
                    ->columns(['default' => 1, 'sm' => 2]))
                ->authorize(fn (): bool => EveningResource::canCreate())
                ->successNotificationTitle('Вечер добавлен в расписание'),
            Action::make('create_monthly_series')
                ->label('Создать серию')
                ->icon('heroicon-o-calendar-days')
                ->color('gray')
                ->modalHeading('Создать серию вечеров на месяц')
                ->modalDescription('Выберите дни недели и общие параметры. Каждый вечер можно будет изменить отдельно.')
                ->modalWidth('3xl')
                ->modalSubmitActionLabel('Создать вечера')
                ->modalCancelActionLabel('Отмена')
                ->model(Evening::class)
                ->schema(fn (Schema $schema): Schema => $schema
                    ->components(MonthlyEveningSeriesForm::components())
                    ->columns(['default' => 1, 'sm' => 2]))
                ->authorize(fn (): bool => EveningResource::canCreate())
                ->action(function (array $data, Schema $schema): void {
                    try {
                        $result = app(MonthlyEveningSeries::class)->create([
                            ...$data, 'venues' => $schema->getRawState()['venues'] ?? [],
                        ]);
                    } catch (ValidationException $exception) {
                        throw ValidationException::withMessages(collect($exception->errors())
                            ->mapWithKeys(fn (array $messages, string $field): array => [
                                $schema->getStatePath().'.'.$field => $messages,
                            ])->all());
                    }
                    $notification = Notification::make()->title('Создано вечеров: '.$result['created']);

                    if ($result['skipped']) {
                        $notification->body('Уже существующих вечеров пропущено: '.$result['skipped']);
                    }

                    if ($result['created']) {
                        $notification->success();
                    } else {
                        $notification->info();
                    }

                    $notification->send();
                    $this->resetTable();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Evening::query()->with(['project', 'eveningType', 'venues.location', 'venues.halls']))
            ->defaultSort('played_at', 'asc')
            ->recordUrl(fn (Evening $record): string => EveningResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('project.name')->label('Проект')->placeholder('Не указан')->searchable(),
                TextColumn::make('eveningType.name')->label('Тип вечера')->placeholder('Не указан')->searchable(),
                TextColumn::make('played_at')->label('Дата')->date('d.m.Y')->sortable(),
                TextColumn::make('start_time')->label('Время')
                    ->state(fn (Evening $record): string => $record->played_at->format('H:i')),
                TextColumn::make('venue_labels')->label('Локации')->placeholder('Не указаны')->wrap()->listWithLineBreaks()
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(function (Builder $query) use ($search): void {
                        $query->whereHas('venues.location', fn (Builder $query): Builder => $query->where('name', 'like', "%{$search}%"))
                            ->orWhereHas('venues.halls', fn (Builder $query): Builder => $query->where('name', 'like', "%{$search}%"));
                    })),
                TextColumn::make('price')->label('Стоимость')->numeric(decimalPlaces: 2)->suffix(' руб.')->placeholder('Не указана'),
            ])
            ->filters([
                Filter::make('period')
                    ->label('Период')
                    ->schema([
                        DatePicker::make('from')->label('С даты')->native(false)->locale('ru')->displayFormat('d.m.Y')
                            ->default(fn (): string => Evening::clubNow()->toDateString()),
                        DatePicker::make('until')->label('По дату')->native(false)->locale('ru')->displayFormat('d.m.Y'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('played_at', '>=', Carbon::parse($date)->toDateString()))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('played_at', '<=', Carbon::parse($date)->toDateString()))),
                SelectFilter::make('project_id')->label('Проект')->relationship('project', 'name')->preload(),
                SelectFilter::make('evening_type_id')->label('Тип вечера')->relationship('eveningType', 'name')->preload(),
            ])
            ->recordActions([
                EditAction::make()->label('Изменить')
                    ->databaseTransaction()
                    ->iconButton()
                    ->icon('heroicon-o-pencil-square')
                    ->tooltip('Изменить вечер')
                    ->modalHeading('Изменить вечер')
                    ->modalWidth('3xl')
                    ->modalSubmitActionLabel('Сохранить')
                    ->modalCancelActionLabel('Отмена')
                    ->successNotificationTitle('Изменения сохранены')
                    ->schema(fn (Schema $schema): Schema => $schema
                        ->components(EveningDetailsForm::components(forSchedule: true))
                        ->columns(['default' => 1, 'sm' => 2]))
                    ->authorize(fn (Evening $record): bool => EveningResource::canEdit($record)),
                DeleteAction::make()->label('Удалить')
                    ->databaseTransaction()
                    ->iconButton()
                    ->icon('heroicon-o-trash')
                    ->tooltip('Удалить вечер')
                    ->modalHeading('Удалить вечер?')
                    ->modalDescription('Вечер будет удалён из расписания и списка вечеров.')
                    ->modalSubmitActionLabel('Удалить')
                    ->modalCancelActionLabel('Отмена')
                    ->successNotificationTitle('Вечер удалён')
                    ->authorize(fn (Evening $record): bool => EveningResource::canDelete($record)),
            ])
            ->emptyStateHeading('В расписании пока нет вечеров')
            ->emptyStateDescription('Добавьте игру или выберите другой период.')
            ->defaultPaginationPageOption(25);
    }
}
