<div class="crm-task-details">
    @if (filled($task->description))
        <p class="crm-task-details-description">{{ $task->description }}</p>
    @endif
    <dl>
        <div><dt>Статус</dt><dd>{{ $task->status->label() }}</dd></div>
        <div><dt>Ответственный</dt><dd>{{ $task->assignee?->name ?? 'Не назначен' }}</dd></div>
        <div><dt>Срок</dt><dd>{{ $task->due_date?->format('d.m.Y') ?? 'Без срока' }}</dd></div>
        <div><dt>Создал</dt><dd>{{ $task->author?->name ?? 'Пользователь удалён' }} · {{ $task->created_at->timezone(\App\Models\Task::TIMEZONE)->format('d.m.Y H:i') }}</dd></div>
        @if ($task->completed_at)
            <div><dt>Выполнил</dt><dd>{{ $task->completedBy?->name ?? 'Пользователь удалён' }} · {{ $task->completed_at->timezone(\App\Models\Task::TIMEZONE)->format('d.m.Y H:i') }}</dd></div>
        @endif
        @if ($task->archived_at)
            <div><dt>Архивировал</dt><dd>{{ $task->archivedBy?->name ?? 'Пользователь удалён' }} · {{ $task->archived_at->timezone(\App\Models\Task::TIMEZONE)->format('d.m.Y H:i') }}</dd></div>
        @endif
    </dl>
</div>
