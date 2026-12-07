<?php

namespace App\Services;

use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Models\Task;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TaskManager
{
    public function create(array $attributes): Task
    {
        Gate::authorize('create', Task::class);
        $data = $this->validate($attributes);
        $task = new Task($data);
        $task->forceFill(['created_by' => Auth::id()]);
        $this->applyStatus($task, TaskStatus::from($data['status']));
        $task->save();

        return $task;
    }

    public function update(int $id, array $attributes): Task
    {
        Gate::authorize('viewAny', Task::class);

        return DB::transaction(function () use ($id, $attributes): Task {
            $task = Task::query()->lockForUpdate()->findOrFail($id);
            Gate::authorize('update', $task);
            $this->assertActive($task);
            $data = $this->validate($attributes);
            $status = TaskStatus::from($data['status']);
            unset($data['status']);
            $task->fill($data);
            $this->applyStatus($task, $status);
            $task->save();

            return $task;
        });
    }

    public function move(int $id, string $status): Task
    {
        Gate::authorize('viewAny', Task::class);
        Validator::make(['status' => $status], ['status' => ['required', Rule::enum(TaskStatus::class)]])->validate();

        return DB::transaction(function () use ($id, $status): Task {
            $task = Task::query()->lockForUpdate()->findOrFail($id);
            Gate::authorize('update', $task);
            $this->assertActive($task);
            $this->applyStatus($task, TaskStatus::from($status));
            $task->save();

            return $task;
        });
    }

    public function archive(int $id): Task
    {
        Gate::authorize('viewAny', Task::class);

        return DB::transaction(function () use ($id): Task {
            $task = Task::query()->lockForUpdate()->findOrFail($id);
            Gate::authorize('archive', $task);
            if ($task->archived_at === null) {
                $task->forceFill(['archived_at' => now(), 'archived_by' => Auth::id()])->save();
            }

            return $task;
        });
    }

    public function restore(int $id): Task
    {
        Gate::authorize('viewAny', Task::class);

        return DB::transaction(function () use ($id): Task {
            $task = Task::query()->lockForUpdate()->findOrFail($id);
            Gate::authorize('restore', $task);
            $task->forceFill(['archived_at' => null, 'archived_by' => null])->save();

            return $task;
        });
    }

    private function validate(array $attributes): array
    {
        if (is_string($attributes['title'] ?? null)) {
            $attributes['title'] = trim($attributes['title']);
        }

        return Validator::make($attributes, [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:20000'],
            'status' => ['required', Rule::enum(TaskStatus::class)],
            'assigned_to' => ['required', 'integer', Rule::exists('users', 'id')->where('role', UserRole::SuperAdmin->value)],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
        ], [
            'title.required' => 'Укажите название задачи.',
            'assigned_to.exists' => 'Ответственным может быть только суперадмин.',
        ])->validate();
    }

    private function applyStatus(Task $task, TaskStatus $status): void
    {
        if ($status === TaskStatus::Done) {
            if ($task->status !== TaskStatus::Done || $task->completed_at === null) {
                $task->forceFill(['completed_at' => now(), 'completed_by' => Auth::id()]);
            }
        } else {
            $task->forceFill(['completed_at' => null, 'completed_by' => null]);
        }

        $task->status = $status;
    }

    private function assertActive(Task $task): void
    {
        if ($task->archived_at !== null) {
            throw ValidationException::withMessages(['task' => 'Задача в архиве. Сначала восстановите её.']);
        }
    }
}
