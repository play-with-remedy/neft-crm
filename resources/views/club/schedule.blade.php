<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#eeece7">
    <title>Расписание — Мафия NEFT</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <script src="https://telegram.org/js/telegram-web-app.js?65"></script>
    @vite(['resources/css/club-schedule.css', 'resources/js/club-schedule.js'])
</head>
<body>
    <main class="schedule-app" data-schedule-app data-endpoint="{{ route('club.schedule.data') }}">
        <header class="club-header">
            <a class="club-brand" href="{{ route('club.schedule') }}" aria-label="Мафия NEFT — расписание">
                <span class="club-logo" aria-hidden="true">NEFT</span>
                <span><strong>Мафия NEFT</strong><small>Расписание игр</small></span>
            </a>
            <button type="button" class="header-menu" data-open-menu aria-label="Открыть меню">•••</button>
        </header>

        <section class="intro-card" aria-labelledby="schedule-title">
            <p class="eyebrow">МАФИЯ NEFT · МИНСК</p>
            <h1 id="schedule-title">Расписание клуба</h1>
            <p class="intro-copy">Выбери формат и удобный день.<br>Все предстоящие игры — в календаре.</p>
            <div class="format-legend" aria-label="Обозначения форматов">
                <span><b aria-hidden="true">♠</b> Полуспорт</span>
                <span><b aria-hidden="true">🎭</b> Городская мафия</span>
            </div>
            <button type="button" class="text-button" data-open-formats>Чем отличаются форматы?</button>
        </section>

        <section class="calendar-card" aria-labelledby="calendar-title">
            <div class="month-tabs" aria-label="Выбор месяца">
                <button type="button" data-month="0" aria-pressed="true">Текущий месяц</button>
                <button type="button" data-month="1" aria-pressed="false">Следующий месяц</button>
            </div>
            <div class="calendar-heading">
                <div><p class="eyebrow">ВЫБЕРИ ДАТУ</p><h2 id="calendar-title">{{ $schedule['months'][0]['label'] }}</h2></div>
                <span class="calendar-mark" aria-hidden="true">♠</span>
            </div>
            <div class="weekdays" aria-hidden="true"><span>Пн</span><span>Вт</span><span>Ср</span><span>Чт</span><span>Пт</span><span>Сб</span><span>Вс</span></div>
            <div class="calendar-grid" id="calendar-days" role="group" aria-label="Даты игр"></div>
            <div class="format-filters" aria-label="Фильтр формата">
                <button type="button" data-format="all" aria-pressed="true">Все</button>
                <button type="button" data-format="semi" aria-pressed="false">♠ Полуспорт</button>
                <button type="button" data-format="city" aria-pressed="false">🎭 Городская</button>
            </div>
            <p class="calendar-note">Текущий и следующий месяцы · Время Минска</p>
        </section>

        <section class="games-section" aria-labelledby="games-title" aria-live="polite" aria-atomic="false">
            <div class="section-heading"><h2 id="games-title">Выбери отмеченную дату</h2><span id="games-count"></span></div>
            <div id="games-list"><p class="empty-state">На календаре отмечены дни с предстоящими играми.</p></div>
        </section>
        <p class="refresh-status" id="refresh-status" role="status" hidden></p>
        <nav class="bottom-nav" aria-label="Навигация">
            <button type="button" data-show-calendar aria-pressed="true"><span aria-hidden="true">▦</span> Календарь</button>
            <button type="button" data-show-upcoming aria-pressed="false"><span aria-hidden="true">◷</span> Ближайшие</button>
            <button type="button" data-open-menu><span aria-hidden="true">☰</span> Меню</button>
        </nav>
        <footer class="club-footer">Мафия NEFT · Минск</footer>
        <noscript><p class="empty-state">Для интерактивного календаря включите JavaScript. В Telegram также доступна команда /schedule.</p></noscript>
    </main>

    <dialog id="schedule-dialog" class="schedule-dialog" aria-labelledby="dialog-title">
        <div class="dialog-header"><h2 id="dialog-title">Меню</h2><button type="button" data-close-dialog aria-label="Закрыть">×</button></div>
        <div id="dialog-content"></div>
    </dialog>
    <script id="schedule-data" type="application/json">{!! json_encode($schedule, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !!}</script>
</body>
</html>
