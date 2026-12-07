<div class="crm-name-color-picker">
    <label class="crm-name-color-field">
        <span>Цвет имени</span>
        <input
            type="color"
            value="{{ $selectedColor ?? '#d97706' }}"
            wire:change="selectColor($event.target.value)"
            wire:loading.attr="disabled"
            aria-label="Цвет имени в задачах"
        />
    </label>
    @error('color') <p class="crm-name-color-error" role="alert">{{ $message }}</p> @enderror
</div>
