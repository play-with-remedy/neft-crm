<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\Schedule;
use App\Models\Evening;
use App\Models\EveningLockPeriod;
use App\Models\EveningType;
use App\Models\Location;
use App\Models\Project;
use App\Models\User;
use App\Services\MonthlyEveningSeries;
use Database\Seeders\LocationSeeder;
use Filament\Forms\Components\Repeater;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class MonthlyEveningSeriesTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private EveningType $type;

    protected function setUp(): void
    {
        parent::setUp();
        $this->beforeApplicationDestroyed(Repeater::fake());
        $this->travelTo(Carbon::parse('2026-12-01 09:00:00', Evening::CLUB_TIMEZONE));
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $this->seed(LocationSeeder::class);
        $this->project = Project::create(['name' => 'Клуб']);
        $this->type = EveningType::create(['name' => 'Классическая мафия']);
    }

    public function test_schedule_creates_all_tuesdays_with_the_same_time_price_and_venues(): void
    {
        Livewire::test(Schedule::class)
            ->callAction('create_monthly_series', data: $this->details())
            ->assertHasNoActionErrors();

        $evenings = Evening::query()->orderBy('played_at')->get();
        $this->assertSame([
            '2026-12-01 19:30:00', '2026-12-08 19:30:00', '2026-12-15 19:30:00',
            '2026-12-22 19:30:00', '2026-12-29 19:30:00',
        ], $evenings->map(fn (Evening $evening): string => $evening->played_at->format('Y-m-d H:i:s'))->all());

        foreach ($evenings as $evening) {
            $this->assertSame($this->project->id, $evening->project_id);
            $this->assertSame($this->type->id, $evening->evening_type_id);
            $this->assertSame('30.50', $evening->price);
            $this->assertSame(['Neft — Manhattan; Neft'], $evening->venue_labels);
            $this->assertCount(0, $evening->participants);
            $this->assertCount(0, $evening->staff);
            $this->assertCount(0, $evening->expenses);
        }

        Livewire::test(Schedule::class)->assertCanSeeTableRecords($evenings);
    }

    public function test_preview_does_not_create_records_and_lists_the_selected_dates(): void
    {
        $component = Livewire::test(Schedule::class)
            ->mountAction('create_monthly_series')
            ->fillForm($this->details(), 'mountedActionSchema0')
            ->assertActionMounted('create_monthly_series');
        $preview = strip_tags($component->instance()->getSchema('mountedActionSchema0')->toHtml());
        $this->assertStringContainsString('Вечеров в серии:', $preview);
        $this->assertStringContainsString('01.12.2026', $preview);
        $this->assertStringContainsString('29.12.2026', $preview);

        $this->assertDatabaseCount('evenings', 0);
    }

    public function test_multiple_weekdays_include_sundays_and_leap_day_without_spilling_into_another_month(): void
    {
        $dates = app(MonthlyEveningSeries::class)->dates('2028-02', [2, 7], '20:15');

        $this->assertCount(9, $dates);
        $this->assertSame('2028-02-01 20:15:00', $dates[0]->format('Y-m-d H:i:s'));
        $this->assertSame('2028-02-29 20:15:00', $dates[8]->format('Y-m-d H:i:s'));
        foreach ($dates as $date) {
            $this->assertSame('2028-02', $date->format('Y-m'));
            $this->assertContains($date->isoWeekday(), [2, 7]);
            $this->assertSame(Evening::CLUB_TIMEZONE, $date->timezoneName);
        }
    }

    public function test_existing_matches_are_preserved_and_repeating_the_request_does_not_duplicate_evenings(): void
    {
        $existing = Evening::create([
            'played_at' => '2026-12-08 19:30:00', 'project_id' => $this->project->id,
            'evening_type_id' => $this->type->id, 'price' => 99,
        ]);
        $otherProject = Project::create(['name' => 'Другой проект']);
        Evening::create([
            'played_at' => '2026-12-15 19:30:00', 'project_id' => $otherProject->id,
            'evening_type_id' => $this->type->id,
        ]);
        $service = app(MonthlyEveningSeries::class);

        $this->assertSame(['created' => 4, 'skipped' => 1], $service->create($this->details()));
        $this->assertSame(['created' => 0, 'skipped' => 5], $service->create($this->details()));
        $this->assertSame('99.00', $existing->fresh()->price);
        $this->assertCount(0, $existing->fresh()->venues);
        $this->assertDatabaseCount('evenings', 6);
    }

    public function test_invalid_parameters_do_not_create_a_partial_series(): void
    {
        Livewire::test(Schedule::class)
            ->callAction('create_monthly_series', data: [
                ...$this->details(), 'month' => '2026-13', 'weekdays' => [], 'time' => '25:70',
                'project_id' => null, 'evening_type_id' => null, 'price' => -1,
            ])
            ->assertHasActionErrors(['month', 'weekdays', 'time', 'project_id', 'evening_type_id', 'price']);

        $this->assertDatabaseCount('evenings', 0);
    }

    public function test_a_closed_date_prevents_the_entire_series_for_an_admin(): void
    {
        EveningLockPeriod::create(['starts_on' => '2026-12-15', 'ends_on' => '2026-12-15']);

        Livewire::test(Schedule::class)
            ->callAction('create_monthly_series', data: $this->details())
            ->assertHasActionErrors(['month']);

        $this->assertDatabaseCount('evenings', 0);
    }

    public function test_a_superadmin_can_create_in_a_closed_period_and_venues_are_optional(): void
    {
        EveningLockPeriod::create(['starts_on' => '2026-12-01', 'ends_on' => '2026-12-31']);
        $this->actingAs(User::factory()->create(['role' => UserRole::SuperAdmin]));

        Livewire::test(Schedule::class)
            ->callAction('create_monthly_series', data: [...$this->details(), 'venues' => [], 'price' => 0])
            ->assertHasNoActionErrors();

        $this->assertDatabaseCount('evenings', 5);
        $this->assertDatabaseCount('evening_venues', 0);
        $this->assertSame(['0.00'], Evening::all()->pluck('price')->unique()->values()->all());
    }

    public function test_invalid_venue_relations_roll_back_the_inserted_evening(): void
    {
        $location = Location::where('name', 'Neft')->sole();
        $otherLocation = Location::where('name', 'Кибитка')->sole();

        try {
            app(MonthlyEveningSeries::class)->create([
                ...$this->details(), 'venues' => [[
                    'location_id' => $location->id, 'hall_ids' => [$otherLocation->halls()->first()->id],
                ]],
            ]);
            $this->fail('Invalid venue relations must not create evenings.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('evenings', 0);
            $this->assertDatabaseCount('evening_venues', 0);
        }
    }

    public function test_create_permission_is_required_in_the_interface_and_the_service(): void
    {
        Gate::before(fn ($user, string $ability): ?bool => $ability === 'create' ? false : null);
        Livewire::test(Schedule::class)->assertActionHidden('create_monthly_series');

        $this->expectException(AuthorizationException::class);
        app(MonthlyEveningSeries::class)->create($this->details());
    }

    private function details(): array
    {
        $location = Location::where('name', 'Neft')->sole();

        return [
            'month' => '2026-12', 'weekdays' => [2], 'time' => '19:30',
            'project_id' => $this->project->id, 'evening_type_id' => $this->type->id, 'price' => 30.50,
            'venues' => [[
                'location_id' => $location->id, 'hall_ids' => $location->halls()->limit(2)->pluck('id')->all(),
            ]],
        ];
    }
}
