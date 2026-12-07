<?php

namespace App\Filament\Pages;

use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Models\Task;
use App\Models\User;
use App\Services\TaskManager;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use UnitEnum;

class Tasks extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $navigationLabel = 'Задачи';

    protected static ?string $title = 'Задачи';

    protected static UnitEnum|string|null $navigationGroup = 'Клуб';

    protected static ?int $navigationSort = 6;

    protected string $view = 'filament.pages.tasks';

    #[Locked]
    public string $taskView = 'board';

    #[Locked]
    public bool $showArchive = false;

    public static function canAccess(): bool
    {
        return Gate::allows('viewAny', Task::class);
    }

    public function getTitle(): string
    {
        return $this->showArchive ? 'Архив задач' : 'Задачи';
    }

    #[Computed]
    public function tasks(): Collection
    {
        Gate::authorize('viewAny', Task::class);

        return Task::query()
            ->when($this->showArchive, fn ($query) => $query->whereNotNull('archived_at'), fn ($query) => $query->whereNull('archived_at'))
            ->with(['assignee', 'author', 'completedBy', 'archivedBy'])
            ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('due_date')->orderByDesc('created_at')->orderByDesc('id')
            ->get();
    }

    public function setLayout(string $layout): void
    {
        Gate::authorize('viewAny', Task::class);
        abort_unless(in_array($layout, ['board', 'list'], true), 422);
        $this->taskView = $layout;
    }

    public function toggleArchive(): void
    {
        Gate::authorize('viewAny', Task::class);
        $this->showArchive = ! $this->showArchive;
        unset($this->tasks);
    }

    #[On('user-name-color-updated')]
    public function refreshNameColors(): void
    {
        Gate::authorize('viewAny', Task::class);
        unset($this->tasks);
    }

    public function moveTask(int $taskId, string $status): void
    {
        app(TaskManager::class)->move($taskId, $status);
        $this->updatedTasks('Статус задачи обновлён');
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->createTaskAction()->visible(fn (): bool => ! $this->showArchive),
            Action::make('archiveOverview')
                ->label(fn (): string => $this->showArchive ? 'К задачам' : 'Архив')
                ->icon(fn (): string => $this->showArchive ? 'heroicon-o-arrow-uturn-left' : 'heroicon-o-archive-box')
                ->color('gray')
                ->action(fn () => $this->toggleArchive()),
        ];
    }

    public function createTaskAction(): Action
    {
        return Action::make('createTask')
            ->label('Новая задача')
            ->icon('heroicon-o-plus')
            ->authorize(fn (): bool => Gate::allows('create', Task::class))
            ->modalHeading('Новая задача')
            ->modalWidth('3xl')
            ->modalSubmitActionLabel('Создать')
            ->modalCancelActionLabel('Отмена')
            ->schema($this->taskFields())
            ->action(function (array $data): void {
                app(TaskManager::class)->create($data);
                $this->updatedTasks('Задача создана');
            });
    }

    public function editTaskAction(): Action
    {
        return Action::make('editTask')
            ->label('Редактировать')
            ->modalHeading('Редактирование задачи')
            ->modalWidth('3xl')
            ->modalSubmitActionLabel('Сохранить')
            ->modalCancelActionLabel('Отмена')
            ->fillForm(function (array $arguments): array {
                $task = $this->taskFromArguments($arguments);

                return [
                    'title' => $task->title,
                    'description' => $task->description,
                    'assigned_to' => $task->assigned_to,
                    'status' => $task->status->value,
                    'due_date' => $task->due_date?->format('Y-m-d'),
                ];
            })
            ->schema($this->taskFields())
            ->action(function (array $arguments, array $data): void {
                $task = $this->taskFromArguments($arguments);
                app(TaskManager::class)->update($task->id, $data);
                $this->updatedTasks('Задача сохранена');
            });
    }

    public function viewTaskAction(): Action
    {
        return Action::make('viewTask')
            ->label('Открыть задачу')
            ->modalHeading(fn (array $arguments): string => $this->taskFromArguments($arguments)->title)
            ->modalContent(fn (array $arguments): View => view('filament.pages.partials.task-details', ['task' => $this->taskFromArguments($arguments)]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Закрыть');
    }

    public function changeStatusAction(): Action
    {
        return Action::make('changeStatus')
            ->label('Изменить статус')
            ->modalHeading('Статус задачи')
            ->modalSubmitActionLabel('Сохранить')
            ->modalCancelActionLabel('Отмена')
            ->fillForm(fn (array $arguments): array => ['status' => $this->taskFromArguments($arguments)->status->value])
            ->schema([Select::make('status')->label('Статус')->options(TaskStatus::options())->required()->native(false)])
            ->action(function (array $arguments, array $data): void {
                app(TaskManager::class)->move($this->taskFromArguments($arguments)->id, $data['status']);
                $this->updatedTasks('Статус задачи обновлён');
            });
    }

    public function archiveTaskAction(): Action
    {
        return Action::make('archiveTask')
            ->label('В архив')
            ->requiresConfirmation()
            ->modalHeading('Архивировать задачу?')
            ->modalDescription('Задача исчезнет с доски и из списка. Её можно будет восстановить из архива.')
            ->modalSubmitActionLabel('Архивировать')
            ->modalCancelActionLabel('Отмена')
            ->action(function (array $arguments): void {
                app(TaskManager::class)->archive($this->taskFromArguments($arguments)->id);
                $this->updatedTasks('Задача в архиве');
            });
    }

    public function restoreTaskAction(): Action
    {
        return Action::make('restoreTask')
            ->label('Восстановить')
            ->action(function (array $arguments): void {
                app(TaskManager::class)->restore($this->taskFromArguments($arguments)->id);
                $this->updatedTasks('Задача восстановлена');
            });
    }

    private function taskFields(): array
    {
        return [
            TextInput::make('title')->label('Название')->required()->maxLength(200)->autofocus()->columnSpanFull(),
            Grid::make(['default' => 1, 'sm' => 3])->schema([
                Select::make('assigned_to')->label('Ответственный')
                    ->options(fn (): array => User::query()->where('role', UserRole::SuperAdmin->value)->orderBy('name')->pluck('name', 'id')->all())
                    ->preload()
                    ->dynamicOptions(false)
                    ->default(fn (): ?int => Auth::id())
                    ->rules([Rule::exists('users', 'id')->where('role', UserRole::SuperAdmin->value)])
                    ->required()->native(false),
                Select::make('status')->label('Статус')->options(TaskStatus::options())->default(TaskStatus::Todo->value)->required()->native(false),
                DatePicker::make('due_date')->label('Срок')
                    ->placeholder('Выберите дату')
                    ->prefixIcon('heroicon-o-calendar-days')
                    ->displayFormat('d.m.Y')->native(false),
            ])->columnSpanFull(),
            Textarea::make('description')->label('Описание')->rows(4)->maxLength(20000)->columnSpanFull(),
        ];
    }

    private function taskFromArguments(array $arguments): Task
    {
        Gate::authorize('viewAny', Task::class);
        $id = filter_var($arguments['task'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);
        $task = Task::query()->with(['assignee', 'author', 'completedBy', 'archivedBy'])->findOrFail($id);
        Gate::authorize('view', $task);

        return $task;
    }

    private function updatedTasks(string $message): void
    {
        unset($this->tasks);
        Notification::make()->title($message)->success()->send();
    }
}
