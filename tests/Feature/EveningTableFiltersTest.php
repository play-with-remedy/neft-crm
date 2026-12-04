<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\Evenings\Pages\ListEvenings;
use App\Models\Evening;
use App\Models\EveningType;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EveningTableFiltersTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('roles')]
    public function test_type_and_project_filters_work_separately_together_and_after_reset(UserRole $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]));

        $projectA = Project::create(['name' => 'Первый проект']);
        $projectB = Project::create(['name' => 'Второй проект']);
        $emptyProject = Project::create(['name' => 'Проект без вечеров']);
        $typeA = EveningType::create(['name' => 'Первый тип']);
        $typeB = EveningType::create(['name' => 'Второй тип']);
        $emptyType = EveningType::create(['name' => 'Тип без вечеров']);

        $records = collect([
            [$projectA->id, $typeA->id],
            [$projectA->id, $typeB->id],
            [$projectB->id, $typeA->id],
            [$projectB->id, $typeB->id],
            [null, $typeA->id],
            [$projectA->id, null],
        ])->map(fn (array $pair): Evening => Evening::create([
            'played_at' => '2026-12-01 19:00:00',
            'project_id' => $pair[0],
            'evening_type_id' => $pair[1],
        ]));

        $component = Livewire::test(ListEvenings::class);

        foreach ([
            [null, null, [0, 1, 2, 3, 4, 5]],
            [$typeA->id, null, [0, 2, 4]],
            [$typeB->id, null, [1, 3]],
            [null, $projectA->id, [0, 1, 5]],
            [null, $projectB->id, [2, 3]],
            [$typeA->id, $projectA->id, [0]],
            [$typeA->id, $projectB->id, [2]],
            [$typeB->id, $projectA->id, [1]],
            [$typeB->id, $projectB->id, [3]],
            [$emptyType->id, null, []],
            [null, $emptyProject->id, []],
        ] as [$typeId, $projectId, $indexes]) {
            $component->resetTableFilters();

            if ($typeId !== null) {
                $component->filterTable('evening_type_id', $typeId);
            }

            if ($projectId !== null) {
                $component->filterTable('project_id', $projectId);
            }

            $visible = $records->only($indexes)->values();
            $hidden = $records->except($indexes)->values();

            $component
                ->assertCountTableRecords($visible->count())
                ->assertCanSeeTableRecords($visible)
                ->assertCanNotSeeTableRecords($hidden);
        }

        $component
            ->resetTableFilters()
            ->filterTable('evening_type_id', $typeA->id)
            ->filterTable('project_id', $projectA->id)
            ->removeTableFilter('evening_type_id')
            ->assertCountTableRecords(3)
            ->assertCanSeeTableRecords($records->only([0, 1, 5]))
            ->removeTableFilter('project_id')
            ->assertCountTableRecords(6)
            ->assertCanSeeTableRecords($records);
    }

    public static function roles(): array
    {
        return [
            'admin' => [UserRole::Admin],
            'superadmin' => [UserRole::SuperAdmin],
        ];
    }
}
