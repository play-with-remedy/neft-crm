<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Filament\Pages\Tasks;
use App\Models\Task;
use App\Models\User;
use App\Services\TaskManager;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TasksTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;

    private User $otherSuperadmin;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-07 12:00:00', 'Europe/Minsk'));
        $this->superadmin = User::factory()->create(['name' => 'Руководитель', 'role' => UserRole::SuperAdmin]);
        $this->otherSuperadmin = User::factory()->create(['name' => 'Второй руководитель', 'role' => UserRole::SuperAdmin]);
        $this->admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($this->superadmin);
    }

    public function test_superadmin_has_board_with_four_columns_and_list_without_filters(): void
    {
        $this->assertTrue(Tasks::canAccess());
        $this->get(Tasks::getUrl(panel: 'admin'))->assertOk()
            ->assertSee('К выполнению')->assertSee('В работе')->assertSee('На проверке')->assertSee('Готово')
            ->assertSee('Новая задача')->assertSee('Доска')->assertSee('Список')
            ->assertDontSee('Фильтры');

        Livewire::test(Tasks::class)->call('setLayout', 'list')
            ->assertSet('taskView', 'list')->assertSee('Список задач')->assertSee('Ответственный');
    }

    public function test_admin_cannot_see_tasks_navigation_or_open_page(): void
    {
        $task = $this->makeTask(['title' => 'Закрытая задача руководителя']);
        $this->actingAs($this->admin);

        $this->assertFalse(Tasks::canAccess());
        $this->get('/admin')->assertOk()->assertDontSee('Задачи')->assertDontSee($task->title);
        $this->get(Tasks::getUrl(panel: 'admin'))->assertForbidden()->assertDontSee($task->title);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        Auth::logout();
        $this->get(Tasks::getUrl(panel: 'admin'))->assertRedirect(route('filament.admin.auth.login'));
    }

    public function test_task_can_be_created_and_edited_with_another_superadmin_as_assignee(): void
    {
        $component = Livewire::test(Tasks::class)->callAction('createTask', data: $this->formData())
            ->assertHasNoFormErrors()->assertSee('Подтвердить команду');
        $task = Task::query()->sole();
        $this->assertSame($this->superadmin->id, $task->created_by);
        $this->assertSame($this->otherSuperadmin->id, $task->assigned_to);
        $this->assertSame(TaskStatus::Todo, $task->status);
        $this->assertNull($task->completed_at);

        $component->callAction('editTask', arguments: ['task' => $task->id], data: $this->formData([
            'title' => 'Обновлённая задача', 'due_date' => null, 'status' => 'review',
        ]))->assertHasNoFormErrors()->assertSee('Обновлённая задача');
        $task->refresh();
        $this->assertSame('Обновлённая задача', $task->title);
        $this->assertSame(TaskStatus::Review, $task->status);
        $this->assertNull($task->due_date);
        $this->assertSame($this->superadmin->id, $task->created_by);
    }

    public function test_creation_rejects_empty_title_and_an_ordinary_admin_as_assignee(): void
    {
        Livewire::test(Tasks::class)->callAction('createTask', data: $this->formData([
            'title' => '', 'assigned_to' => $this->admin->id,
        ]))->assertHasFormErrors(['title' => 'required', 'assigned_to']);
        try {
            app(TaskManager::class)->create($this->formData(['assigned_to' => $this->admin->id]));
            $this->fail('An ordinary admin must not be assigned to a task.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('assigned_to', $exception->errors());
        }
        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_status_changes_record_completion_and_reopening_clears_it(): void
    {
        $task = $this->makeTask();
        $component = Livewire::test(Tasks::class);
        foreach (['in_progress', 'review', 'done'] as $status) {
            $component->call('moveTask', $task->id, $status)->assertHasNoErrors();
            $this->assertSame($status, $task->fresh()->status->value);
        }
        $task->refresh();
        $completedAt = $task->completed_at->toISOString();
        $this->assertNotNull($task->completed_at);
        $this->assertSame($this->superadmin->id, $task->completed_by);

        $this->travel(1)->hours();
        $component->call('moveTask', $task->id, 'done');
        $this->assertSame($completedAt, $task->fresh()->completed_at->toISOString());
        $component->call('moveTask', $task->id, 'in_progress');
        $this->assertNull($task->fresh()->completed_at);
        $this->assertNull($task->fresh()->completed_by);
    }

    public function test_status_can_be_changed_with_a_modal_without_dragging(): void
    {
        $task = $this->makeTask();
        Livewire::test(Tasks::class)->callAction('changeStatus', arguments: ['task' => $task->id], data: ['status' => 'review'])
            ->assertHasNoFormErrors();
        $this->assertSame(TaskStatus::Review, $task->fresh()->status);
    }

    public function test_archive_hides_task_and_restore_returns_it_with_completion_metadata(): void
    {
        $task = $this->makeTask(['status' => 'done']);
        $completedAt = $task->completed_at->toISOString();
        $component = Livewire::test(Tasks::class)->assertSee($task->title)
            ->callAction('archiveTask', arguments: ['task' => $task->id])->assertDontSee($task->title);
        $this->assertSame($this->superadmin->id, $task->fresh()->archived_by);
        $this->assertNotNull($task->fresh()->archived_at);

        $component->call('toggleArchive')->assertSet('showArchive', true)->assertSee($task->title)
            ->callAction('restoreTask', arguments: ['task' => $task->id])->assertDontSee($task->title)
            ->call('toggleArchive')->assertSee($task->title);
        $task->refresh();
        $this->assertNull($task->archived_at);
        $this->assertSame(TaskStatus::Done, $task->status);
        $this->assertSame($completedAt, $task->completed_at->toISOString());
    }

    #[DataProvider('mutations')]
    public function test_all_mutations_are_forbidden_for_ordinary_admins(string $operation): void
    {
        $task = $this->makeTask();
        $this->actingAs($this->admin);
        $manager = app(TaskManager::class);

        try {
            match ($operation) {
                'create' => $manager->create($this->formData()),
                'update' => $manager->update($task->id, $this->formData(['title' => 'Взлом'])),
                'move' => $manager->move($task->id, 'done'),
                'archive' => $manager->archive($task->id),
                'restore' => $manager->restore($task->id),
            };
            $this->fail('The ordinary admin mutation must be denied.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('tasks', 1);
            $this->assertSame(TaskStatus::Todo, $task->fresh()->status);
            $this->assertSame('Подтвердить команду', $task->fresh()->title);
            $this->assertNull($task->fresh()->archived_at);
        }
    }

    public static function mutations(): array
    {
        return array_map(fn (string $operation): array => [$operation], ['create', 'update', 'move', 'archive', 'restore']);
    }

    public function test_a_stale_livewire_page_cannot_move_tasks_after_role_is_revoked(): void
    {
        $task = $this->makeTask();
        $component = Livewire::test(Tasks::class);
        $this->superadmin->update(['role' => UserRole::Admin]);
        $this->actingAs($this->superadmin->fresh());
        $component->call('moveTask', $task->id, 'done')->assertForbidden();
        $this->assertSame(TaskStatus::Todo, $task->fresh()->status);
    }

    public function test_archived_task_cannot_be_moved_and_invalid_status_is_rejected(): void
    {
        $task = $this->makeTask();
        $manager = app(TaskManager::class);
        try {
            $manager->move($task->id, 'invalid');
            $this->fail('Invalid status must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }
        $manager->archive($task->id);
        try {
            $manager->move($task->id, 'done');
            $this->fail('Archived task must not be changed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('task', $exception->errors());
        }
        $this->assertSame(TaskStatus::Todo, $task->fresh()->status);
    }

    public function test_author_and_completion_actor_cannot_be_spoofed(): void
    {
        $task = $this->makeTask(['status' => 'done', 'created_by' => $this->admin->id, 'completed_by' => $this->admin->id]);
        $this->assertSame($this->superadmin->id, $task->created_by);
        $this->assertSame($this->superadmin->id, $task->completed_by);
    }

    public function test_description_is_escaped_in_cards_and_details(): void
    {
        $task = $this->makeTask(['description' => '<script>alert("task")</script>']);
        Livewire::test(Tasks::class)->assertDontSee('<script>alert("task")</script>', false)
            ->mountAction('viewTask', arguments: ['task' => $task->id])
            ->assertDontSee('<script>alert("task")</script>', false)->assertSee('alert');
    }

    public function test_overdue_uses_minsk_date_and_does_not_change_status(): void
    {
        $this->travelTo(Carbon::parse('2026-12-06 21:30:00', 'UTC'));
        $task = $this->makeTask(['due_date' => '2026-12-06']);
        $this->assertTrue($task->isOverdue());
        $this->assertSame(TaskStatus::Todo, $task->status);
        $task = $this->makeTask(['due_date' => '2026-12-07']);
        $this->assertFalse($task->isOverdue());
        app(TaskManager::class)->move($task->id, 'done');
        $this->travel(2)->days();
        $this->assertFalse($task->fresh()->isOverdue());
    }

    private function formData(array $overrides = []): array
    {
        return array_replace([
            'title' => 'Подтвердить команду',
            'description' => 'Связаться с ведущим и админом.',
            'status' => 'todo',
            'assigned_to' => $this->otherSuperadmin->id,
            'due_date' => '2026-12-11',
        ], $overrides);
    }

    private function makeTask(array $overrides = []): Task
    {
        return app(TaskManager::class)->create($this->formData($overrides));
    }
}
