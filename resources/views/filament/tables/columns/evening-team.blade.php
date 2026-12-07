@php
    $roles = [
        'host' => ['label' => 'Ведущий', 'short' => 'В'],
        'admin' => ['label' => 'Админ', 'short' => 'А'],
        'manager' => ['label' => 'Менеджер', 'short' => 'М'],
        'supervisor' => ['label' => 'Супервайзер', 'short' => 'С'],
    ];
    $priority = array_flip(array_keys($roles));
    $members = $getRecord()->staff
        ->sortBy(fn ($member) => $priority[$member->role] ?? count($roles))
        ->values();
    $preview = $members->unique('role')->take(2);
    $preview = $preview->concat($members->diff($preview)->take(2 - $preview->count()));
    $remaining = $members->count() - $preview->count();
@endphp

<div class="fi-ta-text crm-evening-team">
    @if ($preview->isNotEmpty())
        <div @class(['crm-evening-team-content', 'crm-evening-team-content-has-more' => $remaining > 0])>
            <div class="crm-evening-team-members">
                @foreach ($preview as $member)
                    <div class="crm-evening-team-row">
                        <span class="crm-evening-team-role" title="{{ $roles[$member->role]['label'] ?? $member->role }}">{{ $roles[$member->role]['short'] ?? '—' }}:</span>
                        <span class="crm-evening-team-name" title="{{ $member->host?->nickname ?? 'Не указан' }}">{{ $member->host?->nickname ?? 'Не указан' }}</span>
                    </div>
                @endforeach
            </div>

            @if ($remaining > 0)
                <x-filament::dropdown placement="bottom-end" width="xs" max-height="20rem" teleport shift>
                    <x-slot name="trigger">
                        <button
                            type="button"
                            class="crm-evening-team-more"
                            aria-label="Показать всю команду вечера ({{ $members->count() }})"
                            title="Вся команда ({{ $members->count() }})"
                        ><span aria-hidden="true">⋯</span></button>
                    </x-slot>

                    <div class="crm-evening-team-panel">
                        <p class="crm-evening-team-heading">Команда вечера</p>
                        <ul aria-label="Вся команда вечера">
                            @foreach ($members as $person)
                                <li class="crm-evening-team-person">
                                    <span>{{ $person->host?->nickname ?? 'Не указан' }}</span>
                                    <span>{{ $roles[$person->role]['label'] ?? $person->role }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </x-filament::dropdown>
            @endif
        </div>
    @else
        <span>—</span>
    @endif
</div>
