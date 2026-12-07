<?php

namespace App\Livewire;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;
use Livewire\Component;

class UserNameColorPicker extends Component
{
    #[Locked]
    public ?string $selectedColor = null;

    public function mount(): void
    {
        $this->selectedColor = $this->user()->getNameColor();
    }

    public function selectColor(string $color): void
    {
        $user = $this->user();
        Validator::make(['color' => $color], [
            'color' => ['required', 'regex:'.User::NAME_COLOR_PATTERN],
        ], ['color.*' => 'Выберите цвет в формате #RRGGBB.'])->validate();

        $value = strtolower($color);
        $user->update(['name_color' => $value]);
        $this->selectedColor = $value;
        $this->dispatch('user-name-color-updated');
    }

    private function user(): User
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    public function render(): View
    {
        $this->user();

        return view('livewire.user-name-color-picker');
    }
}
