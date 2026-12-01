<div class="monthly-evening-series-preview">
    <style>
        .monthly-evening-series-preview { font-size: 14px; line-height: 1.6; }
        .monthly-evening-series-preview ul { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 6px 20px; margin: 10px 0; padding: 0; list-style: none; }
        .monthly-evening-series-preview__note { color: #6b7280; font-size: 13px; }
        .dark .monthly-evening-series-preview__note { color: #a1a1aa; }
    </style>

    @if (count($dates))
        <p>Вечеров в серии: <strong>{{ count($dates) }}</strong></p>
        <ul>
            @foreach ($dates as $date)
                <li>{{ $date->locale('ru')->translatedFormat('d.m.Y, D') }} · {{ $date->format('H:i') }}</li>
            @endforeach
        </ul>
        <p class="monthly-evening-series-preview__note">Уже существующие вечера с тем же проектом, типом, датой и временем будут пропущены.</p>
    @else
        <p class="monthly-evening-series-preview__note">Выберите месяц, дни недели и время начала.</p>
    @endif
</div>
