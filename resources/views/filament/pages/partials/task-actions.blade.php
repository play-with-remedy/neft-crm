<div class="crm-task-actions">
    <x-filament::icon-button icon="heroicon-o-pencil-square" color="gray" size="sm" label="Редактировать задачу" tooltip="Редактировать" wire:click="mountAction('editTask', { task: {{ $task->id }} })" />
    <x-filament::icon-button icon="heroicon-o-arrows-right-left" color="gray" size="sm" label="Изменить статус задачи" tooltip="Изменить статус" wire:click="mountAction('changeStatus', { task: {{ $task->id }} })" />
    <x-filament::icon-button icon="heroicon-o-archive-box" color="gray" size="sm" label="Архивировать задачу" tooltip="В архив" wire:click="mountAction('archiveTask', { task: {{ $task->id }} })" />
</div>
