<?php

namespace Tests\Feature;

use App\Models\Evening;
use App\Models\EveningType;
use App\Models\Host;
use App\Models\Location;
use App\Models\Player;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ClubScheduleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-04 12:00:00', 'Europe/Minsk'));
    }

    public function test_calendar_is_public_and_embeds_safe_initial_data(): void
    {
        $this->withoutVite();
        $project = Project::create(['name' => '</script><script>window.attacked=true</script>']);
        Evening::create(['project_id' => $project->id, 'played_at' => '2026-12-05 19:00:00']);

        $this->get('/schedule')->assertOk()
            ->assertSee('Расписание клуба')
            ->assertSee('data-schedule-app', false)
            ->assertSee('Городская')
            ->assertDontSee('</script><script>window.attacked=true</script>', false);
    }

    public function test_only_future_games_in_the_current_and_next_minsk_months_are_exposed(): void
    {
        foreach (['2026-11-30 20:00:00', '2026-12-04 11:59:59', '2027-02-01 00:00:00'] as $date) {
            Evening::create(['played_at' => $date]);
        }
        foreach (['2026-12-04 12:00:00', '2026-12-31 23:59:59', '2027-01-01 00:00:00', '2027-01-31 23:59:59'] as $date) {
            Evening::create(['played_at' => $date]);
        }

        $this->getJson('/schedule/data')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('today', '2026-12-04')
            ->assertJsonPath('months.0.key', '2026-12')
            ->assertJsonPath('months.1.key', '2027-01')
            ->assertJsonPath('months.0.label', 'Декабрь 2026')
            ->assertJsonCount(4, 'events')
            ->assertJsonPath('events.0.date', '2026-12-04')
            ->assertJsonPath('events.0.time', '12:00')
            ->assertJsonPath('events.0.starts_at', '2026-12-04T12:00:00+03:00')
            ->assertJsonPath('events.3.date', '2027-01-31');
    }

    public function test_minsk_midnight_changes_month_even_when_utc_is_still_in_previous_year(): void
    {
        $this->travelTo(Carbon::parse('2026-12-31 21:30:00', 'UTC'));
        Evening::create(['played_at' => '2027-01-01 00:31:00']);
        Evening::create(['played_at' => '2027-02-28 23:59:59']);
        Evening::create(['played_at' => '2027-03-01 00:00:00']);

        $this->getJson('/schedule/data')->assertOk()
            ->assertJsonPath('today', '2027-01-01')
            ->assertJsonPath('months.0.key', '2027-01')
            ->assertJsonPath('months.1.key', '2027-02')
            ->assertJsonCount(2, 'events');
    }

    public function test_formats_venues_prices_and_updated_descriptions_are_public_but_internal_data_is_not(): void
    {
        $semi = EveningType::create(['name' => 'Полуспорт', 'description' => 'Утверждённое описание формата']);
        $city = EveningType::where('name', 'Городская мафия')->sole();
        $project = Project::create(['name' => 'Мафия NEFT']);
        $evening = Evening::create(['played_at' => '2026-12-05 19:00:00', 'project_id' => $project->id, 'evening_type_id' => $semi->id, 'price' => 32.5]);
        Evening::create(['played_at' => '2026-12-05 20:00:00', 'evening_type_id' => $city->id, 'price' => 0]);
        Evening::create(['played_at' => '2026-12-05 21:00:00']);
        $location = Location::create(['name' => 'Neft', 'address' => 'Аранская 8']);
        $hall = $location->halls()->create(['name' => 'Manhattan']);
        $evening->syncVenueSelections([['location_id' => $location->id, 'hall_ids' => [$hall->id]]]);
        $host = Host::create(['nickname' => 'Секретный сотрудник']);
        $player = Player::create(['nickname' => 'Секретный игрок', 'phone' => '+375290000001']);
        $evening->staff()->create(['host_id' => $host->id, 'role' => 'host', 'salary' => 999]);
        $evening->participants()->create(['player_id' => $player->id, 'paid_amount' => 40]);

        $response = $this->getJson('/schedule/data')->assertOk()
            ->assertJsonPath('events.0.format', 'semi')
            ->assertJsonPath('events.0.price', 32.5)
            ->assertJsonPath('events.0.venues.0.address', 'Аранская 8')
            ->assertJsonPath('events.0.venues.0.halls', ['Manhattan'])
            ->assertJsonPath('events.1.format', 'city')
            ->assertJsonPath('events.1.price', 0)
            ->assertJsonPath('events.2.format', 'other')
            ->assertJsonPath('events.2.price', null)
            ->assertJsonMissingPath('events.0.staff')
            ->assertJsonMissingPath('events.0.participants')
            ->assertJsonMissingPath('events.0.profit');
        $this->assertStringNotContainsString('Секретный', $response->getContent());
        $this->assertStringNotContainsString('+375290000001', $response->getContent());
        $this->assertTrue(collect($response->json('formats'))->contains('description', 'Утверждённое описание формата'));

        $semi->update(['description' => 'Новое описание']);
        $evening->update(['price' => 45]);
        $response = $this->getJson('/schedule/data')->assertOk()->assertJsonPath('events.0.price', 45);
        $this->assertTrue(collect($response->json('formats'))->contains('description', 'Новое описание'));
    }

    public function test_city_type_migration_preserves_existing_type_and_customer_text(): void
    {
        $city = EveningType::where('name', 'Городская мафия')->sole();
        $city->update(['description' => 'Текст заказчика']);
        $migration = require database_path('migrations/2026_12_04_120000_add_city_mafia_evening_type.php');
        $migration->up();
        $migration->up();

        $this->assertSame(1, EveningType::where('name', 'Городская мафия')->count());
        $this->assertSame('Текст заказчика', $city->fresh()->description);
    }
}
