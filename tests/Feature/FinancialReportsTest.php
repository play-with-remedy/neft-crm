<?php

namespace Tests\Feature;

use App\Filament\Pages\CashBook;
use App\Filament\Pages\LtvAnalysis;
use App\Filament\Pages\MonthlyFinances;
use App\Filament\Pages\PlayerAnalytics;
use App\Filament\Pages\PlayerFunnel;
use App\Filament\Pages\StaffSalaries;
use App\Livewire\StaffSalaryEvenings;
use App\Models\Evening;
use App\Models\EveningParticipant;
use App\Models\EveningType;
use App\Models\ExpenseCategory;
use App\Models\FinancialCategory;
use App\Models\FinancialCategoryValue;
use App\Models\FinancialPeriodValue;
use App\Models\Host;
use App\Models\PaymentType;
use App\Models\Player;
use App\Models\Project;
use App\Support\PlayerCsvExporter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;
use PDO;
use Tests\TestCase;

class FinancialReportsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('Для тестов финансовых отчётов требуется PDO SQLite.');
        }

        Artisan::call('migrate:fresh', ['--force' => true]);
    }

    public function test_cash_book_calculates_totals_for_selected_period(): void
    {
        $cash = PaymentType::create(['type' => 'Наличные']);
        $card = PaymentType::create(['type' => 'Карта']);
        $host = Host::create(['nickname' => 'Ведущий']);
        $expenseCategory = ExpenseCategory::create(['name' => 'Аренда']);
        $januaryPlayer = $this->createPlayer('Январский игрок');
        $februaryPlayer = $this->createPlayer('Февральский игрок');
        $secondFebruaryPlayer = $this->createPlayer('Второй февральский игрок');

        $january = Evening::create([
            'played_at' => '2026-01-31 20:00:00',
            'other_expenses' => 5,
        ]);
        $january->participants()->create([
            'player_id' => $januaryPlayer->id,
            'payment_type_id' => $cash->id,
            'paid_amount' => 100,
        ]);
        $january->staff()->create([
            'host_id' => $host->id,
            'role' => 'host',
            'salary' => 20,
        ]);
        $january->expenses()->create([
            'expense_category_id' => $expenseCategory->id,
            'amount' => 10,
        ]);

        $february = Evening::create([
            'played_at' => '2026-02-01 00:00:00',
            'other_expenses' => 10.10,
        ]);
        $februaryParticipants = $february->participants()->createMany([
            [
                'player_id' => $februaryPlayer->id,
                'payment_type_id' => $cash->id,
                'paid_amount' => 200.15,
            ],
            [
                'player_id' => $secondFebruaryPlayer->id,
                'payment_type_id' => $card->id,
                'paid_amount' => 50.10,
            ],
        ]);
        $februaryParticipants->first()->payments()->create([
            'payment_type_id' => $card->id,
            'amount' => 30.25,
        ]);
        $february->staff()->create([
            'host_id' => $host->id,
            'role' => 'host',
            'salary' => 40.05,
        ]);
        $february->expenses()->create([
            'expense_category_id' => $expenseCategory->id,
            'amount' => 30.20,
        ]);

        $component = Livewire::test(CashBook::class)
            ->filterTable('played_at', [
                'from' => '2026-02-01',
                'until' => '2026-02-28',
            ])
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords([$february])
            ->assertCanNotSeeTableRecords([$january]);

        $totals = $component->instance()->getTotals();
        $paymentTotals = collect($totals['payment_types'])->keyBy('label');

        $this->assertEqualsWithDelta(280.50, $totals['revenue'], 0.001);
        $this->assertEqualsWithDelta(40.30, $totals['expenses'], 0.001);
        $this->assertEqualsWithDelta(40.05, $totals['staff_salary'], 0.001);
        $this->assertEqualsWithDelta(200.15, $totals['profit'], 0.001);
        $this->assertEqualsWithDelta(200.15, $paymentTotals['Наличные']['value'], 0.001);
        $this->assertEqualsWithDelta(80.35, $paymentTotals['Карта']['value'], 0.001);
    }

    public function test_monthly_finances_calculates_rows_and_revenue_change(): void
    {
        $paymentType = PaymentType::create(['type' => 'Наличные']);
        $host = Host::create(['nickname' => 'Ведущий']);
        $expenseCategory = ExpenseCategory::create(['name' => 'Аренда']);
        $player = $this->createPlayer('Игрок финансовой таблицы');
        $manualExpenseCategory = FinancialCategory::create([
            'name' => 'Реклама',
            'sort_order' => 1,
        ]);
        FinancialPeriodValue::create([
            'period' => '2026-01-01',
            'corporate_revenue' => 50,
        ]);
        FinancialPeriodValue::create([
            'period' => '2026-02-01',
            'corporate_revenue' => 50,
        ]);
        FinancialCategoryValue::create([
            'financial_category_id' => $manualExpenseCategory->id,
            'period' => '2026-01-01',
            'amount' => 40,
        ]);
        FinancialCategoryValue::create([
            'financial_category_id' => $manualExpenseCategory->id,
            'period' => '2026-02-01',
            'amount' => 25,
        ]);

        $january = Evening::create([
            'played_at' => '2026-01-15 19:00:00',
            'other_expenses' => 5,
        ]);
        $january->participants()->create([
            'player_id' => $player->id,
            'payment_type_id' => $paymentType->id,
            'paid_amount' => 100,
        ]);
        $january->staff()->create([
            'host_id' => $host->id,
            'role' => 'host',
            'salary' => 20,
        ]);
        $january->expenses()->create([
            'expense_category_id' => $expenseCategory->id,
            'amount' => 10,
        ]);

        $february = Evening::create([
            'played_at' => '2026-02-15 19:00:00',
            'other_expenses' => 10,
        ]);
        $february->participants()->create([
            'player_id' => $player->id,
            'payment_type_id' => $paymentType->id,
            'paid_amount' => 150,
        ]);
        $february->staff()->create([
            'host_id' => $host->id,
            'role' => 'host',
            'salary' => 30,
        ]);
        $february->expenses()->create([
            'expense_category_id' => $expenseCategory->id,
            'amount' => 20,
        ]);

        $component = Livewire::withQueryParams([
            'from' => '2026-01',
            'until' => '2026-02',
        ])->test(MonthlyFinances::class);

        $rows = collect($component->get('rows'))->keyBy('month');

        $this->assertSame(['2026-02', '2026-01'], collect($component->get('rows'))->pluck('month')->all());
        $this->assertSame('Январь 2026', $rows['2026-01']['label']);
        $this->assertSame(150.0, $rows['2026-01']['revenue']);
        $this->assertSame(75.0, $rows['2026-01']['expenses']);
        $this->assertSame(75.0, $rows['2026-01']['profit']);
        $this->assertSame(50.0, $rows['2026-01']['margin']);
        $this->assertNull($rows['2026-01']['revenue_change']);
        $this->assertSame(200.0, $rows['2026-02']['revenue']);
        $this->assertSame(85.0, $rows['2026-02']['expenses']);
        $this->assertSame(115.0, $rows['2026-02']['profit']);
        $this->assertSame(57.5, $rows['2026-02']['margin']);
        $this->assertSame(33.3, $rows['2026-02']['revenue_change']);

        $component
            ->set('comparisonMonthA', '2026-01')
            ->set('comparisonMonthB', '2026-02')
            ->call('applyComparison');

        $comparisonSummary = collect($component->get('comparisonSummaryRows'))->keyBy('label');
        $comparisonCategories = collect($component->get('comparisonCategoryRows'))->keyBy('id');

        $this->assertSame(150.0, $comparisonSummary['Общая выручка']['value_a']);
        $this->assertSame(200.0, $comparisonSummary['Общая выручка']['value_b']);
        $this->assertSame(50.0, $comparisonSummary['Общая выручка']['difference']);
        $this->assertSame(33.3, $comparisonSummary['Общая выручка']['change']);
        $this->assertSame(75.0, $comparisonSummary['Общие расходы']['value_a']);
        $this->assertSame(85.0, $comparisonSummary['Общие расходы']['value_b']);
        $this->assertSame(75.0, $comparisonSummary['Чистая прибыль']['value_a']);
        $this->assertSame(115.0, $comparisonSummary['Чистая прибыль']['value_b']);
        $this->assertSame(7.5, $comparisonSummary['Маржа']['difference']);
        $this->assertSame(40.0, $comparisonCategories[$manualExpenseCategory->id]['value_a']);
        $this->assertSame(25.0, $comparisonCategories[$manualExpenseCategory->id]['value_b']);
        $this->assertSame(-15.0, $comparisonCategories[$manualExpenseCategory->id]['difference']);
        $this->assertSame(-37.5, $comparisonCategories[$manualExpenseCategory->id]['change']);

        $component
            ->call('sortTable', 'revenue')
            ->assertSet('sortColumn', 'revenue')
            ->assertSet('sortDirection', 'desc')
            ->call('sortTable', 'revenue')
            ->assertSet('sortDirection', 'asc');

        $this->assertSame(
            ['2026-01', '2026-02'],
            collect($component->get('rows'))->pluck('month')->all(),
        );
    }

    public function test_monthly_finances_accepts_from_query_parameter_without_until(): void
    {
        Evening::create(['played_at' => '2026-02-15 19:00:00']);

        Livewire::withQueryParams(['from' => '2026-01'])
            ->test(MonthlyFinances::class)
            ->assertSet('periodFrom', '2026-01')
            ->assertSet('periodUntil', '2026-02');
    }

    public function test_monthly_finances_defaults_to_current_year(): void
    {
        $this->travelTo('2026-08-30 12:00:00');

        Livewire::test(MonthlyFinances::class)
            ->assertSet('periodFrom', '2026-01')
            ->assertSet('periodUntil', '2026-08');
    }

    public function test_staff_salary_date_range_filter_limits_sums_and_unique_evenings(): void
    {
        $host = Host::create(['nickname' => 'Сотрудник']);
        $january = Evening::create(['played_at' => '2026-01-20 19:00:00']);
        $februaryFirst = Evening::create(['played_at' => '2026-02-10 19:00:00']);
        $februarySecond = Evening::create(['played_at' => '2026-02-20 19:00:00']);

        $january->staff()->create([
            'host_id' => $host->id,
            'role' => 'host',
            'salary' => 50,
        ]);
        $februaryFirst->staff()->createMany([
            ['host_id' => $host->id, 'role' => 'host', 'salary' => 70],
            ['host_id' => $host->id, 'role' => 'manager', 'salary' => 30],
        ]);
        $februarySecond->staff()->create([
            'host_id' => $host->id,
            'role' => 'host',
            'salary' => 80,
        ]);

        $component = Livewire::test(StaffSalaries::class)
            ->filterTable('played_at', ['from' => '2026-02-01', 'until' => '2026-02-20'])
            ->assertCountTableRecords(1);

        $record = $component->instance()
            ->getFilteredTableQuery()
            ->findOrFail($host->id);

        $this->assertSame(150, (int) $record->host_salary);
        $this->assertSame(2, (int) $record->host_evenings_count);
        $this->assertSame(30, (int) $record->manager_salary);
        $this->assertSame(1, (int) $record->manager_evenings_count);
        $this->assertSame(180, (int) $record->total_salary);
        $this->assertSame(2, (int) $record->total_evenings_count);

        $component
            ->mountTableAction('view_host_salary_evenings', $host->getKey());

        $modal = $component->getMountedActionModalHtml();

        $this->assertStringContainsString('10.02.2026', $modal);
        $this->assertStringContainsString('20.02.2026', $modal);
        $this->assertStringNotContainsString('20.01.2026', $modal);
        $this->assertStringContainsString('150,00 BYN', $modal);
    }

    public function test_staff_salary_evenings_modal_paginates_by_five_evenings(): void
    {
        $host = Host::create(['nickname' => 'Сотрудник с историей']);

        foreach (range(1, 11) as $day) {
            Evening::create(['played_at' => "2026-03-{$day} 19:00:00"])
                ->staff()
                ->create([
                    'host_id' => $host->id,
                    'role' => 'host',
                    'salary' => 50,
                ]);
        }

        Livewire::test(StaffSalaryEvenings::class, [
            'hostId' => $host->id,
            'role' => 'host',
            'periodLabel' => 'За всё время',
        ])
            ->assertViewHas('evenings', fn ($evenings): bool => $evenings->count() === 5
                && $evenings->perPage() === 5
                && $evenings->currentPage() === 1)
            ->assertSee('№ 1')
            ->assertSee('№ 5')
            ->call('nextPage', 'staffEveningsPage')
            ->assertViewHas('evenings', fn ($evenings): bool => $evenings->count() === 5
                && $evenings->currentPage() === 2)
            ->assertSee('№ 6')
            ->assertSee('№ 10')
            ->call('nextPage', 'staffEveningsPage')
            ->assertViewHas('evenings', fn ($evenings): bool => $evenings->count() === 1
                && $evenings->currentPage() === 3)
            ->assertSee('№ 11');
    }

    public function test_staff_salary_evenings_modal_ignores_stale_page_from_url(): void
    {
        $host = Host::create(['nickname' => 'Employee with a short history']);

        Evening::create(['played_at' => '2026-03-01 19:00:00'])
            ->staff()
            ->create([
                'host_id' => $host->id,
                'role' => 'host',
                'salary' => 50,
            ]);

        Livewire::withQueryParams(['staffEveningsPage' => 5])
            ->test(StaffSalaryEvenings::class, [
                'hostId' => $host->id,
                'role' => 'host',
                'periodLabel' => 'За всё время',
            ])
            ->assertViewHas('evenings', fn ($evenings): bool => $evenings->count() === 1
                && $evenings->currentPage() === 1)
            ->assertSee('01.03.2026')
            ->assertSee('№ 1');
    }

    public function test_staff_salary_filters_limit_totals_and_details_by_project_type_and_project(): void
    {
        $host = Host::create(['nickname' => 'Filtered employee']);
        $wantedType = EveningType::create(['name' => 'Wanted type']);
        $otherType = EveningType::create(['name' => 'Other type']);
        $wantedProject = Project::create(['name' => 'Wanted project']);
        $otherProject = Project::create(['name' => 'Other project']);

        $matching = Evening::create([
            'played_at' => '2026-04-10 19:00:00',
            'evening_type_id' => $wantedType->id,
            'project_id' => $wantedProject->id,
        ]);
        $wrongProject = Evening::create([
            'played_at' => '2026-04-11 19:00:00',
            'evening_type_id' => $wantedType->id,
            'project_id' => $otherProject->id,
        ]);
        $wrongType = Evening::create([
            'played_at' => '2026-04-12 19:00:00',
            'evening_type_id' => $otherType->id,
            'project_id' => $wantedProject->id,
        ]);

        $matching->staff()->create(['host_id' => $host->id, 'role' => 'host', 'salary' => 100]);
        $wrongProject->staff()->create(['host_id' => $host->id, 'role' => 'host', 'salary' => 200]);
        $wrongType->staff()->create(['host_id' => $host->id, 'role' => 'host', 'salary' => 300]);

        $component = Livewire::test(StaffSalaries::class)
            ->filterTable('evening_type_id', $wantedType->id)
            ->filterTable('project_id', $wantedProject->id);

        $record = $component->instance()->getFilteredTableQuery()->findOrFail($host->id);

        $this->assertSame(100, (int) $record->total_salary);
        $this->assertSame(1, (int) $record->total_evenings_count);

        Livewire::test(StaffSalaryEvenings::class, [
            'hostId' => $host->id,
            'periodLabel' => 'All time',
            'eveningTypeId' => $wantedType->id,
            'projectId' => $wantedProject->id,
        ])
            ->assertViewHas('evenings', fn ($evenings): bool => $evenings->count() === 1
                && $evenings->first()->is($matching))
            ->assertViewHas('totalSalary', 100)
            ->assertViewHas('eveningsCount', 1);
    }

    public function test_player_funnel_calculates_stage_statistics_by_first_visit_month(): void
    {
        $paymentType = PaymentType::create(['type' => 'Наличные']);
        $januaryPlayer = Player::create([
            'nickname' => 'Январский новичок',
            'first_visit_at' => '2026-01-31',
        ]);
        $februaryPlayer = Player::create([
            'nickname' => 'Февральский новичок',
            'first_visit_at' => '2026-02-01',
        ]);
        Player::create([
            'nickname' => 'Февральский новичок без связанного вечера',
            'first_visit_at' => '2026-02-20',
        ]);
        $withoutFirstVisit = Player::create([
            'nickname' => 'Без даты',
            'first_visit_at' => null,
        ]);
        $firstEvening = Evening::create(['played_at' => '2026-02-01 19:00:00']);
        $secondEvening = Evening::create(['played_at' => '2026-04-10 19:00:00']);

        $firstEvening->participants()->create([
            'player_id' => $februaryPlayer->id,
            'payment_type_id' => $paymentType->id,
        ]);
        $secondEvening->participants()->create([
            'player_id' => $februaryPlayer->id,
            'payment_type_id' => $paymentType->id,
        ]);

        $component = Livewire::withQueryParams(['months' => ['2026-02']])
            ->test(PlayerFunnel::class)
            ->assertSet('periods', ['2026-02']);

        $stats = $component->instance()->getFunnelStats();
        $timings = collect($component->instance()->getTransitionTimingStats())->keyBy('key');
        $stages = collect($stats['stages'])->keyBy('key');
        $losses = collect($stats['losses'])->keyBy('label');
        $dynamics = collect($component->get('playerDynamics')['rows'])->keyBy('month');

        $this->assertSame(2, $stats['total']);
        $this->assertSame(1, $stages['returned']['count']);
        $this->assertSame(2, $stages['new']['count']);
        $this->assertSame(100.0, $stages['new']['percentage']);
        $this->assertSame(50.0, $stages['returned']['percentage']);
        $this->assertSame(0, $stages['interested']['count']);
        $this->assertSame(1, $losses['После 1-го визита']['count']);
        $this->assertSame(50.0, $losses['После 1-го визита']['percentage']);
        $this->assertSame(1, $losses['После 2-го визита']['count']);
        $this->assertSame(100.0, $losses['После 2-го визита']['percentage']);
        $this->assertSame(68.0, $timings['new_returned']['average_days']);
        $this->assertSame(68.0, $timings['new_returned']['median_days']);
        $this->assertSame(1, $dynamics['2026-01']['counts']['new']);
        $this->assertSame(2, $dynamics['2026-02']['counts']['new']);
        $this->assertSame(1, $dynamics['2026-02']['counts']['returned']);
    }

    public function test_unique_funnel_counts_only_occurred_visits_in_range_and_preserves_new_player_cohort(): void
    {
        Carbon::setTestNow('2026-12-16 12:00:00');
        try {
            $old = Player::create(['nickname' => 'Old', 'first_visit_at' => '2025-12-31']);
            $new = Player::create(['nickname' => 'New', 'first_visit_at' => '2026-01-01']);
            $undated = Player::create(['nickname' => 'Undated']);
            Player::create(['nickname' => 'No visits', 'first_visit_at' => '2026-02-01']);
            $payment = PaymentType::create(['type' => 'Cash']);
            foreach ([
                '2025-12-31' => [$old],
                '2026-01-01' => [$old, $new],
                '2026-02-28' => [$old, $undated],
                '2026-12-31' => [$old, $new],
            ] as $date => $players) {
                $evening = Evening::create(['played_at' => $date.' 19:00:00']);
                foreach ($players as $player) {
                    $evening->participants()->create(['player_id' => $player->id, 'payment_type_id' => $payment->id]);
                }
            }

            $page = Livewire::test(PlayerFunnel::class)
                ->set('pendingPeriodFrom', '2026-01')->set('pendingPeriodUntil', '2026-12')
                ->call('applyPeriodRange')->call('selectFunnel', true)
                ->assertSee('Доля от всех');
            $stats = $page->instance()->getFunnelStats();
            $this->assertSame(3, $stats['total']);
            $this->assertSame([3, 1, 0], array_slice(array_column($stats['stages'], 'count'), 0, 3));
            $this->assertSame(58.0, $page->instance()->getTransitionTimingStats()[0]['average_days']);
            $this->assertSame([2, 2], collect($page->get('playerDynamics')['rows'])->pluck('counts.new')->all());
            $page->call('openLossPlayers', 'returned')->assertSet('lossPlayers.0.nickname', 'Old')
                ->assertSet('lossPlayers.0.evenings_count', 2)->call('selectFunnel', false);
            $this->assertSame(2, $page->instance()->getFunnelStats()['total']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_late_funnel_stages_are_cumulative_but_status_filters_are_exclusive(): void
    {
        $payment = PaymentType::create(['type' => 'Cash']);
        $players = [];
        foreach (['regular' => 40, 'insider' => 50, 'legend' => 51] as $status => $visits) {
            $players[$status] = Player::create(['nickname' => $status, 'first_visit_at' => '2025-01-01']);
            for ($day = 0; $day < $visits; $day++) {
                $evening = Evening::firstOrCreate(['played_at' => Carbon::parse('2025-01-01 19:00')->addDays($day)]);
                $evening->participants()->create(['player_id' => $players[$status]->id, 'payment_type_id' => $payment->id]);
            }
        }

        $analytics = Livewire::test(PlayerAnalytics::class);
        foreach ($players as $status => $player) {
            $analytics->filterTable('funnel_status', $status)
                ->assertCountTableRecords(1)
                ->assertCanSeeTableRecords([$player]);
        }

        $funnel = Livewire::withQueryParams(['months' => ['2025-01']])->test(PlayerFunnel::class)
            ->assertSee('Свой')->assertSee('Легенда');
        $stats = $funnel->instance()->getFunnelStats();
        $counts = array_column($stats['stages'], 'count', 'key');
        $this->assertSame([3, 2, 1], [$counts['regular'], $counts['insider'], $counts['legend']]);
        $timings = array_column($funnel->instance()->getTransitionTimingStats(), 'average_days', 'key');
        $this->assertSame(20.0, $timings['regular_insider']);
        $this->assertSame(10.0, $timings['insider_legend']);
    }

    public function test_player_analytics_computed_columns_can_be_sorted(): void
    {
        Player::create([
            'nickname' => 'Игрок сезона',
            'manual_activity_status' => Player::MANUAL_ACTIVITY_STATUS_SEASON_PLAYER,
        ]);
        Player::create(['nickname' => 'Гость клуба']);

        Livewire::test(PlayerAnalytics::class)
            ->sortTable('status')
            ->assertCountTableRecords(2)
            ->sortTable('activity_status')
            ->assertCountTableRecords(2)
            ->sortTable('ltv_total')
            ->assertCountTableRecords(2)
            ->assertDontSee('Средний чек');
    }

    public function test_player_analytics_can_filter_by_both_status_types(): void
    {
        $seasonPlayer = Player::create([
            'nickname' => 'Игрок сезона',
            'manual_activity_status' => Player::MANUAL_ACTIVITY_STATUS_SEASON_PLAYER,
        ]);
        $clubGuest = Player::create(['nickname' => 'Гость клуба']);

        Livewire::test(PlayerAnalytics::class)
            ->filterTable('funnel_status', 'none')
            ->assertCountTableRecords(2);

        Livewire::test(PlayerAnalytics::class)
            ->filterTable('activity_status', 'season_player')
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords([$seasonPlayer])
            ->assertCanNotSeeTableRecords([$clubGuest]);

        Livewire::test(PlayerAnalytics::class)
            ->filterTable('activity_status', 'club_guest')
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords([$clubGuest])
            ->assertCanNotSeeTableRecords([$seasonPlayer]);
    }

    public function test_player_analytics_can_filter_by_visit_period_type_and_project(): void
    {
        $this->travelTo('2026-08-30 12:00:00');

        $paymentType = PaymentType::create(['type' => 'Наличные']);
        $wantedType = EveningType::create(['name' => 'Квиз']);
        $otherType = EveningType::create(['name' => 'Мафия']);
        $wantedProject = Project::create(['name' => 'Основной проект']);
        $otherProject = Project::create(['name' => 'Другой проект']);
        $wantedPlayer = Player::create(['nickname' => 'Подходящий игрок']);
        $otherPlayer = Player::create(['nickname' => 'Другой игрок']);

        $wantedEvening = Evening::create([
            'played_at' => '2026-05-15 19:00:00',
            'evening_type_id' => $wantedType->id,
            'project_id' => $wantedProject->id,
        ]);
        $secondWantedEvening = Evening::create([
            'played_at' => '2026-05-25 19:00:00',
            'evening_type_id' => $wantedType->id,
            'project_id' => $wantedProject->id,
        ]);
        $otherEvening = Evening::create([
            'played_at' => '2026-06-15 19:00:00',
            'evening_type_id' => $otherType->id,
            'project_id' => $otherProject->id,
        ]);
        $wantedEvening->participants()->create(['player_id' => $wantedPlayer->id, 'payment_type_id' => $paymentType->id, 'paid_amount' => 20]);
        $secondWantedEvening->participants()->create(['player_id' => $wantedPlayer->id, 'payment_type_id' => $paymentType->id, 'paid_amount' => 30]);
        $otherEvening->participants()->create(['player_id' => $otherPlayer->id, 'payment_type_id' => $paymentType->id, 'paid_amount' => 20]);

        for ($visit = 1; $visit <= 19; $visit++) {
            $outsideScopeEvening = Evening::create([
                'played_at' => "2026-06-{$visit} 19:00:00",
                'evening_type_id' => $otherType->id,
                'project_id' => $otherProject->id,
            ]);
            $outsideScopeEvening->participants()->create([
                'player_id' => $wantedPlayer->id,
                'payment_type_id' => $paymentType->id,
                'paid_amount' => 100,
            ]);
        }

        $component = Livewire::test(PlayerAnalytics::class)
            ->filterTable('played_at', ['from' => '2026-05-01', 'until' => '2026-05-31'])
            ->filterTable('evening_type_id', $wantedType->id)
            ->filterTable('project_id', $wantedProject->id)
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords([$wantedPlayer])
            ->assertCanNotSeeTableRecords([$otherPlayer]);

        $record = $component->instance()->getFilteredTableQuery()->findOrFail($wantedPlayer->id);

        $this->assertSame(2, (int) $record->visits_count);
        $this->assertSame(21, (int) $record->lifetime_visits_count);
        $this->assertSame(21, (int) $record->recent_visits_count);
        $this->assertSame(50, (int) $record->ltv_total);
        $this->assertSame('2026-05-15', $record->first_visit_at->format('Y-m-d'));
        $this->assertSame('2026-05-25', Carbon::parse($record->last_visit_at)->format('Y-m-d'));
        $this->assertSame('2026-05-15', Carbon::parse($record->lifetime_first_visit_at)->format('Y-m-d'));
        $this->assertSame('2026-06-19', Carbon::parse($record->lifetime_last_visit_at)->format('Y-m-d'));

        $table = $component->instance()->getTable();

        $this->assertSame('regular', $table->getColumn('status')->record($record)->getState());
        $this->assertSame('Клубный игрок', $table->getColumn('activity_status')->record($record)->getState());
        $this->assertSame('1 месяц 4 дня', $table->getColumn('duration')->record($record)->getState());
    }

    public function test_player_analytics_exports_filtered_top_200_in_player_import_csv_format(): void
    {
        $paymentType = PaymentType::create(['type' => 'Cash']);
        $wantedType = EveningType::create(['name' => 'Quiz']);
        $otherType = EveningType::create(['name' => 'Mafia']);
        $wantedProject = Project::create(['name' => 'Main project']);
        $topPlayer = Player::create([
            'nickname' => 'Top player',
            'first_name' => 'Top',
            'first_visit_at' => '2025-01-10',
        ]);
        $secondPlayer = Player::create(['nickname' => 'Second player']);
        $excludedPlayer = Player::create(['nickname' => 'Excluded player']);

        $wantedEvening = Evening::create([
            'played_at' => '2026-05-15 19:00:00',
            'evening_type_id' => $wantedType->id,
            'project_id' => $wantedProject->id,
        ]);
        $otherEvening = Evening::create([
            'played_at' => '2026-05-16 19:00:00',
            'evening_type_id' => $otherType->id,
            'project_id' => $wantedProject->id,
        ]);

        $wantedEvening->participants()->createMany([
            ['player_id' => $topPlayer->id, 'payment_type_id' => $paymentType->id, 'paid_amount' => 150],
            ['player_id' => $secondPlayer->id, 'payment_type_id' => $paymentType->id, 'paid_amount' => 100],
        ]);

        $timestamp = now();
        $additionalPlayers = collect(range(1, 199))->map(fn (int $index): array => [
            'nickname' => 'Additional player '.str_pad((string) $index, 3, '0', STR_PAD_LEFT),
            'first_name' => '',
            'gender' => 'male',
            'birth_day' => 1,
            'birth_month' => 1,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        Player::query()->insert($additionalPlayers->all());

        $additionalPlayerIds = Player::query()
            ->where('nickname', 'like', 'Additional player %')
            ->pluck('id');

        EveningParticipant::query()->insert(
            $additionalPlayerIds->map(fn (int $playerId): array => [
                'evening_id' => $wantedEvening->id,
                'player_id' => $playerId,
                'payment_type_id' => $paymentType->id,
                'paid_amount' => 10,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ])->all(),
        );

        $otherEvening->participants()->create([
            'player_id' => $excludedPlayer->id,
            'payment_type_id' => $paymentType->id,
            'paid_amount' => 500,
        ]);

        $component = Livewire::test(PlayerAnalytics::class)
            ->filterTable('played_at', ['from' => '2026-05-01', 'until' => '2026-05-31'])
            ->filterTable('evening_type_id', $wantedType->id)
            ->filterTable('project_id', $wantedProject->id)
            ->assertActionExists('exportTopPlayers');

        $modalDescription = (string) $component->instance()
            ->getAction('exportTopPlayers')
            ->getModalDescription();

        $this->assertStringContainsString('width:1rem;height:1rem', $modalDescription);
        $this->assertStringContainsString('color:#f59e0b', $modalDescription);

        $players = $component->instance()->topPlayersForExport(200);

        $this->assertCount(200, $players);
        $this->assertTrue($players->first()->is($topPlayer));
        $this->assertTrue($players->get(1)->is($secondPlayer));
        $this->assertFalse($players->contains($excludedPlayer));
        $this->assertSame('2025-01-10', $players->first()->first_visit_at->format('Y-m-d'));

        $component
            ->callAction('exportTopPlayers', ['limit' => 200])
            ->assertFileDownloaded();

        $path = tempnam(sys_get_temp_dir(), 'player-analytics-');

        try {
            PlayerCsvExporter::write($players, $path);

            $handle = fopen($path, 'r');
            $rows = [];
            $bom = fread($handle, 3);

            if ($bom !== "\xEF\xBB\xBF") {
                rewind($handle);
            }

            while (($row = fgetcsv($handle, separator: ';')) !== false) {
                $rows[] = $row;
            }

            fclose($handle);

            $this->assertSame([
                'Игровой ник',
                'Имя',
                'Фамилия',
                'Телефон',
                'Telegram',
                'Дата рождения',
                'Пол',
                'Источник',
                'Дата первого посещения',
                'Ведущий',
            ], $rows[0]);
            $this->assertSame('Top player', $rows[1][0]);
            $this->assertSame('Top', $rows[1][1]);
            $this->assertSame('10.01.2025', $rows[1][8]);
            $this->assertSame('Second player', $rows[2][0]);
            $this->assertCount(201, $rows);
        } finally {
            @unlink($path);
        }
    }

    public function test_ltv_analysis_calculates_metrics_for_first_visit_cohort(): void
    {
        $paymentType = PaymentType::create(['type' => 'Наличные']);
        $firstPlayer = Player::create([
            'nickname' => 'Первый новичок',
            'first_visit_at' => '2026-01-05',
        ]);
        $secondPlayer = Player::create([
            'nickname' => 'Второй новичок',
            'first_visit_at' => '2026-01-10',
        ]);
        $firstEvening = Evening::create(['played_at' => '2026-01-05 19:00:00']);
        $secondEvening = Evening::create(['played_at' => '2026-01-10 19:00:00']);
        $laterEvening = Evening::create(['played_at' => '2026-02-04 19:00:00']);

        $firstEvening->participants()->create([
            'player_id' => $firstPlayer->id,
            'payment_type_id' => $paymentType->id,
            'paid_amount' => 100,
        ]);
        $laterEvening->participants()->create([
            'player_id' => $firstPlayer->id,
            'payment_type_id' => $paymentType->id,
            'paid_amount' => 200,
        ]);
        $secondEvening->participants()->create([
            'player_id' => $secondPlayer->id,
            'payment_type_id' => $paymentType->id,
            'paid_amount' => 50,
        ]);

        $component = Livewire::withQueryParams([
            'from' => '2026-01',
            'until' => '2026-01',
        ])->test(LtvAnalysis::class);

        $this->assertSame(2, $component->get('summary')['new_players_count']);
        $this->assertSame(350.0, $component->get('summary')['revenue']);
        $this->assertSame(175.0, $component->get('summary')['average_ltv']);
        $this->assertSame(1.5, $component->get('summary')['average_visits']);
        $this->assertSame(15.0, $component->get('summary')['average_lifetime_days']);
        $this->assertSame('2026-01', $component->get('rows')[0]['month']);

        foreach ([
            'new_players_count',
            'revenue',
            'average_ltv',
            'average_visits',
            'average_lifetime_days',
        ] as $column) {
            $component
                ->call('sortTable', $column)
                ->assertSet('sortColumn', $column);
        }
    }

    public function test_ltv_analysis_paginates_month_rows_on_the_server(): void
    {
        $component = Livewire::withQueryParams([
            'from' => '2026-01',
            'until' => '2026-08',
        ])->test(LtvAnalysis::class);

        $this->assertCount(6, $component->instance()->getVisibleRows());
        $this->assertSame(2, $component->instance()->getTablePages());

        $component->call('nextTablePage')->assertSet('tablePage', 2);

        $this->assertCount(2, $component->instance()->getVisibleRows());

        $component->set('tablePerPage', '3')->assertSet('tablePage', 1);

        $this->assertCount(3, $component->instance()->getVisibleRows());
        $this->assertSame(3, $component->instance()->getTablePages());
    }

    private function createPlayer(string $nickname): Player
    {
        return Player::create([
            'nickname' => $nickname,
            'first_name' => null,
            'gender' => null,
            'birth_day' => null,
            'birth_month' => null,
        ]);
    }
}
