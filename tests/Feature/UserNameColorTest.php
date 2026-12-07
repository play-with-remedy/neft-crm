<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\Tasks;
use App\Livewire\UserNameColorPicker;
use App\Models\User;
use App\Services\TaskManager;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UserNameColorTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('roles')]
    public function test_user_can_choose_their_color_from_the_menu_without_a_profile_page(UserRole $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $other = User::factory()->create(['name_color' => '#16a34a']);
        $password = $user->password;
        $this->actingAs($user);

        $this->get('/admin')->assertOk()->assertSee('Цвет имени')->assertSee('fi-theme-switcher', false);
        $this->assertFalse(Filament::getPanel('admin')->hasProfile());
        $this->assertFalse(Route::has('filament.admin.auth.profile'));
        Livewire::test(UserNameColorPicker::class)
            ->assertSet('selectedColor', null)
            ->call('selectColor', '#1A73E8')->assertHasNoErrors()
            ->assertSet('selectedColor', '#1a73e8')->assertDispatched('user-name-color-updated');

        $this->assertSame('#1a73e8', $user->fresh()->name_color);
        $this->assertSame($role, $user->fresh()->role);
        $this->assertSame($password, $user->fresh()->password);
        $this->assertSame($user->name, $user->fresh()->name);
        $this->assertSame($user->email, $user->fresh()->email);
        $this->assertSame('#16a34a', $other->fresh()->name_color);
        Livewire::test(UserNameColorPicker::class)->assertSet('selectedColor', '#1a73e8');
    }

    public static function roles(): array
    {
        return [[UserRole::Admin], [UserRole::SuperAdmin]];
    }

    public function test_migration_sets_the_requested_initial_colors_only_for_named_users(): void
    {
        $remedy = User::factory()->create(['name' => 'Remedy', 'name_color' => '#0ff549']);
        $wife = User::factory()->create(['name' => 'Жена']);
        $violet = User::factory()->create(['name' => 'Фиалка']);
        $other = User::factory()->create(['name' => 'Другой пользователь', 'name_color' => '#123456']);
        $migration = require database_path('migrations/2026_12_07_150000_set_default_user_name_colors.php');

        $migration->up();

        $this->assertSame('#a3e635', $remedy->fresh()->name_color);
        $this->assertSame('#facc15', $wife->fresh()->name_color);
        $this->assertSame('#c026ff', $violet->fresh()->name_color);
        $this->assertSame('#123456', $other->fresh()->name_color);
        $this->actingAs($remedy);
        Livewire::test(UserNameColorPicker::class)->call('selectColor', '#abcdef')->assertHasNoErrors();
        $migration->down();
        $this->assertSame('#abcdef', $remedy->fresh()->name_color);
    }

    #[DataProvider('invalidColors')]
    public function test_picker_rejects_invalid_color_codes(string $color): void
    {
        $user = User::factory()->create(['name_color' => '#0d9488']);
        $this->actingAs($user);

        Livewire::test(UserNameColorPicker::class)->call('selectColor', $color)
            ->assertHasErrors(['color']);

        $this->assertSame('#0d9488', $user->fresh()->name_color);
    }

    public static function invalidColors(): array
    {
        return [['blue'], ['#fff'], ['#12345678'], ['#gggggg'], ['#123456;display:none'], ['default'], ['']];
    }

    #[DataProvider('customColors')]
    public function test_picker_saves_any_rgb_color_without_changing_the_shade(string $color): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(UserNameColorPicker::class)->call('selectColor', $color)->assertHasNoErrors();

        $this->assertSame(strtolower($color), $user->fresh()->name_color);
        $html = view('components.user-name', ['user' => $user->fresh()])->render();
        $this->assertStringContainsString('--user-name-color: '.strtolower($color), $html);
        $this->assertStringNotContainsString('--user-name-dark', $html);
    }

    public static function customColors(): array
    {
        return [['#000000'], ['#ffffff'], ['#12a4e7'], ['#Ab12Cd']];
    }

    public function test_logged_out_user_cannot_save_color(): void
    {
        $user = User::factory()->create(['name_color' => '#2563eb']);
        $this->actingAs($user);
        $component = Livewire::test(UserNameColorPicker::class);
        Auth::logout();

        $component->call('selectColor', '#dc2626')->assertStatus(401);
        $this->assertSame('#2563eb', $user->fresh()->name_color);
    }

    public function test_selected_color_cannot_be_forged_as_public_state(): void
    {
        $this->actingAs(User::factory()->create());
        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::test(UserNameColorPicker::class)->set('selectedColor', '#dc2626');
    }

    public function test_existing_tasks_refresh_color_on_board_list_and_details(): void
    {
        $user = User::factory()->create(['name' => 'Ответственный', 'role' => UserRole::SuperAdmin]);
        $this->actingAs($user);
        $task = app(TaskManager::class)->create(['title' => 'Задача с личным цветом', 'assigned_to' => $user->id, 'status' => 'todo']);
        $updatedAt = $task->getRawOriginal('updated_at');
        $component = Livewire::test(Tasks::class)->assertDontSee('crm-user-name-colored', false);

        Livewire::test(UserNameColorPicker::class)->call('selectColor', '#12a4e7')->assertHasNoErrors();

        $style = '--user-name-color: #12a4e7';
        $component->dispatch('user-name-color-updated')->assertSee($style, false)
            ->call('setLayout', 'list')->assertSee($style, false)
            ->mountAction('viewTask', arguments: ['task' => $task->id])->assertSee($style, false);

        $this->assertSame($updatedAt, $task->fresh()->getRawOriginal('updated_at'));
    }

    public function test_name_component_escapes_names_and_ignores_invalid_stored_colors(): void
    {
        $user = new User(['name' => '<script>alert(1)</script>', 'name_color' => '#2563eb;display:none']);
        $html = view('components.user-name', ['user' => $user])->render();

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('display:none', $html);
        $this->assertStringNotContainsString('crm-user-name-colored', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }
}
