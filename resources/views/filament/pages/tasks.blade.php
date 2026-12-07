<x-filament-panels::page>
    @php
        $tasks = $this->tasks;
        $statuses = \App\Enums\TaskStatus::cases();
    @endphp

    <div class="crm-tasks" x-data="crmTasksBoard" wire:poll.30s.visible>
        <div class="crm-tasks-toolbar">
            <div class="crm-tasks-toolbar-start">
                @unless ($this->showArchive)
                    <div class="crm-tasks-switch" role="group" aria-label="Вид задач">
                        <button type="button" wire:click="setLayout('board')" aria-pressed="{{ $this->taskView === 'board' ? 'true' : 'false' }}">Доска</button>
                        <button type="button" wire:click="setLayout('list')" aria-pressed="{{ $this->taskView === 'list' ? 'true' : 'false' }}">Список</button>
                    </div>
                @endunless
                <span class="crm-tasks-total">Всего: {{ $tasks->count() }}</span>
            </div>
        </div>

        <p class="crm-tasks-error" role="alert" x-show="error" x-text="error" x-cloak></p>
        @error('task')
            <p class="crm-tasks-error" role="alert">{{ $message }}</p>
        @enderror

        @if ($this->taskView === 'board' && ! $this->showArchive)
            <div class="crm-task-board-scroll">
                <div class="crm-task-board" aria-label="Доска задач">
                    @foreach ($statuses as $status)
                        @php
                            $columnTasks = $tasks->where('status', $status);
                            if ($status === \App\Enums\TaskStatus::Done) {
                                $columnTasks = $columnTasks->sortByDesc('completed_at');
                            }
                        @endphp
                        <section
                            class="crm-task-column"
                            data-task-status="{{ $status->value }}"
                            aria-label="{{ $status->label() }}"
                            :class="{ 'crm-task-column-drop': hoveredStatus === '{{ $status->value }}' }"
                            x-on:dragover.prevent="if (draggingId !== null) hoveredStatus = '{{ $status->value }}'"
                            x-on:dragleave="if (!$el.contains($event.relatedTarget)) hoveredStatus = null"
                            x-on:drop.prevent="move('{{ $status->value }}')"
                        >
                            <header class="crm-task-column-heading"><h2>{{ $status->label() }}</h2><span>{{ $columnTasks->count() }}</span></header>
                            <div class="crm-task-column-cards">
                                @forelse ($columnTasks as $task)
                                    <article
                                        class="crm-task-card"
                                        wire:key="board-task-{{ $task->id }}"
                                        data-task-id="{{ $task->id }}"
                                        draggable="true"
                                        :class="{ 'crm-task-card-dragging': draggingId === {{ $task->id }} }"
                                        x-on:dragstart="draggingId = {{ $task->id }}; $event.dataTransfer.effectAllowed = 'move'; $event.dataTransfer.setData('text/plain', '{{ $task->id }}')"
                                        x-on:dragend="draggingId = null; hoveredStatus = null"
                                    >
                                        <button type="button" class="crm-task-card-open" wire:click="mountAction('viewTask', { task: {{ $task->id }} })">
                                            <span class="crm-task-card-title">{{ $task->title }}</span>
                                            @if (filled($task->description))
                                                <span class="crm-task-card-description">{{ $task->description }}</span>
                                            @endif
                                        </button>
                                        <div class="crm-task-card-assignee"><x-filament::icon icon="heroicon-o-user" /> <span>{{ $task->assignee?->name ?? 'Не назначен' }}</span></div>
                                        <div class="crm-task-card-footer">
                                            <span @class(['crm-task-due', 'crm-task-overdue' => $task->isOverdue()])>
                                                @if ($task->due_date)
                                                    {{ $task->due_date->format('d.m.Y') }}{{ $task->isOverdue() ? ' · Просрочено' : '' }}
                                                @else
                                                    Без срока
                                                @endif
                                            </span>
                                            @include('filament.pages.partials.task-actions', ['task' => $task])
                                        </div>
                                        @if ($task->completed_at)
                                            <p class="crm-task-completed">Выполнено {{ $task->completed_at->timezone(\App\Models\Task::TIMEZONE)->format('d.m.Y') }} · {{ $task->completedBy?->name ?? 'Пользователь удалён' }}</p>
                                        @endif
                                    </article>
                                @empty
                                    <p class="crm-task-column-empty">Пока нет задач</p>
                                @endforelse
                            </div>
                        </section>
                    @endforeach
                </div>
            </div>
        @else
            <div class="crm-task-list-scroll">
                <table class="crm-task-list" aria-label="{{ $this->showArchive ? 'Архив задач' : 'Список задач' }}">
                    <thead><tr><th>Задача</th><th>Ответственный</th><th>Статус</th><th>Срок</th><th><span class="sr-only">Действия</span></th></tr></thead>
                    <tbody>
                        @forelse ($tasks as $task)
                            <tr wire:key="list-task-{{ $task->id }}" data-task-id="{{ $task->id }}">
                                <td><button type="button" class="crm-task-list-title" wire:click="mountAction('viewTask', { task: {{ $task->id }} })">{{ $task->title }}</button></td>
                                <td>{{ $task->assignee?->name ?? 'Не назначен' }}</td>
                                <td><span class="crm-task-status" data-status="{{ $task->status->value }}">{{ $task->status->label() }}</span></td>
                                <td><span @class(['crm-task-due', 'crm-task-overdue' => $task->isOverdue()])>{{ $task->due_date?->format('d.m.Y') ?? 'Без срока' }}{{ $task->isOverdue() ? ' · Просрочено' : '' }}</span></td>
                                <td>
                                    @if ($this->showArchive)
                                        <x-filament::button color="gray" size="sm" icon="heroicon-o-arrow-uturn-left" wire:click="mountAction('restoreTask', { task: {{ $task->id }} })">Восстановить</x-filament::button>
                                    @else
                                        @include('filament.pages.partials.task-actions', ['task' => $task])
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="crm-task-list-empty">{{ $this->showArchive ? 'В архиве пока нет задач.' : 'Пока нет задач. Создайте первую кнопкой «Новая задача».' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-filament-panels::page>
