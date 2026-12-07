<?php

namespace App\Models;

use App\Enums\TaskStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Task extends Model
{
    public const TIMEZONE = 'Europe/Minsk';

    protected $fillable = ['title', 'description', 'status', 'assigned_to', 'due_date'];

    protected $attributes = ['status' => 'todo'];

    protected function casts(): array
    {
        return [
            'status' => TaskStatus::class,
            'due_date' => 'date',
            'completed_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function archivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    public function isOverdue(): bool
    {
        return $this->archived_at === null
            && $this->status !== TaskStatus::Done
            && $this->due_date !== null
            && $this->due_date->format('Y-m-d') < now(self::TIMEZONE)->toDateString();
    }
}
