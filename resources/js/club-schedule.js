const app = document.querySelector('[data-schedule-app]');

if (app) {
    let data = JSON.parse(document.querySelector('#schedule-data').textContent);
    const state = { month: data.months[0].key, format: 'all', date: null, mode: 'calendar' };
    const calendar = document.querySelector('.calendar-card');
    const days = document.querySelector('#calendar-days');
    const list = document.querySelector('#games-list');
    const title = document.querySelector('#games-title');
    const count = document.querySelector('#games-count');
    const dialog = document.querySelector('#schedule-dialog');
    const dialogTitle = document.querySelector('#dialog-title');
    const dialogContent = document.querySelector('#dialog-content');
    const telegram = window.Telegram?.WebApp;
    const marks = { semi: '♠', city: '🎭', other: '•' };
    const formatNames = { semi: 'Полуспорт', city: 'Городская мафия' };
    const plurals = new Intl.PluralRules('ru');
    const gameCount = number => `${number} ${{ one: 'игра', few: 'игры', many: 'игр', other: 'игры' }[plurals.select(number)]}`;
    const dateFormatter = new Intl.DateTimeFormat('ru', { day: 'numeric', month: 'long', weekday: 'short', timeZone: 'UTC' });
    const fullDateFormatter = new Intl.DateTimeFormat('ru', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });
    const dateValue = value => new Date(`${value}T12:00:00Z`);

    function element(tag, text, className) {
        const node = document.createElement(tag);
        if (text !== undefined) node.textContent = text;
        if (className) node.className = className;
        return node;
    }

    function filteredEvents() {
        return data.events.filter(event => state.format === 'all' || event.format === state.format);
    }

    function renderCalendar() {
        document.querySelector('#calendar-title').textContent = data.months.find(month => month.key === state.month).label;
        document.querySelectorAll('[data-month]').forEach(button => button.setAttribute('aria-pressed', String(data.months[Number(button.dataset.month)].key === state.month)));
        document.querySelectorAll('[data-format]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.format === state.format)));
        const [year, month] = state.month.split('-').map(Number);
        const firstWeekday = (new Date(Date.UTC(year, month - 1, 1)).getUTCDay() + 6) % 7;
        const numberOfDays = new Date(Date.UTC(year, month, 0)).getUTCDate();
        const cells = Math.ceil((firstWeekday + numberOfDays) / 7) * 7;
        const events = filteredEvents();
        days.replaceChildren();

        for (let index = 0; index < cells; index++) {
            const day = index - firstWeekday + 1;
            if (day < 1 || day > numberOfDays) {
                const blank = element('div', undefined, 'day-blank');
                blank.setAttribute('aria-hidden', 'true');
                days.append(blank);
                continue;
            }
            const date = `${state.month}-${String(day).padStart(2, '0')}`;
            const games = events.filter(event => event.date === date);
            const button = element('button', undefined, `day${date === data.today ? ' today' : ''}`);
            button.type = 'button';
            button.dataset.date = date;
            button.disabled = games.length === 0;
            button.setAttribute('aria-pressed', String(date === state.date));
            button.setAttribute('aria-label', `${fullDateFormatter.format(dateValue(date))}: ${games.length ? `${gameCount(games.length)}, ${[...new Set(games.map(game => game.type))].join(', ')}` : 'нет предстоящих игр'}`);
            if (date === data.today) button.setAttribute('aria-current', 'date');
            button.append(element('span', String(day).padStart(2, '0'), 'day-number'));
            const badges = element('span', [...new Set(games.map(game => marks[game.format]))].join(''), 'day-marks');
            badges.setAttribute('aria-hidden', 'true');
            button.append(badges);
            button.addEventListener('click', () => {
                state.date = date;
                render();
                document.querySelector(`[data-date="${date}"]`)?.focus({ preventScroll: true });
                document.querySelector('.games-section').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            });
            days.append(button);
        }
    }

    function renderGames() {
        const events = filteredEvents();
        const games = state.mode === 'upcoming' ? events : events.filter(event => event.date === state.date);
        title.textContent = state.mode === 'upcoming' ? state.format === 'all' ? 'Ближайшие игры' : `Ближайшие: ${formatNames[state.format]}` : state.date ? dateFormatter.format(dateValue(state.date)) : 'Выбери отмеченную дату';
        count.textContent = games.length ? gameCount(games.length) : '';
        list.replaceChildren();

        if (!games.length) {
            const monthHasGames = events.some(event => event.date.startsWith(state.month));
            const message = state.mode === 'upcoming' ? 'Предстоящих игр этого формата пока нет. Загляни чуть позже.' : state.date ? 'На эту дату предстоящих игр выбранного формата нет.' : monthHasGames ? 'Нажми на отмеченную дату, чтобы увидеть время, площадку и стоимость.' : 'В этом месяце игр выбранного формата пока нет. Можно выбрать другой формат или месяц.';
            list.append(element('p', message, 'empty-state'));
            return;
        }

        for (const event of games) {
            const card = element('article', undefined, 'game-card');
            card.dataset.eventId = event.id;
            const meta = element('div', undefined, 'game-meta');
            meta.append(element('span', dateFormatter.format(dateValue(event.date))), element('strong', event.time));
            card.append(meta, element('h3', event.project), element('p', `${marks[event.format]} ${event.type}`, 'game-type'));
            if (!event.venues.length) card.append(element('p', 'Локация уточняется', 'game-venue'));
            for (const venue of event.venues) {
                const location = element('div', undefined, 'game-venue');
                location.append(element('strong', venue.name));
                if (venue.halls.length) location.append(element('p', `Залы: ${venue.halls.join('; ')}`));
                if (venue.address) location.append(element('p', venue.address, 'game-address'));
                card.append(location);
            }
            const price = event.price === null ? 'Стоимость уточняется' : event.price === 0 ? 'Бесплатно' : `${new Intl.NumberFormat('ru', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(event.price)} BYN`;
            card.append(element('p', price, 'game-price'));
            list.append(card);
        }
    }

    function render() {
        calendar.hidden = state.mode !== 'calendar';
        renderCalendar();
        renderGames();
        document.querySelector('[data-show-calendar]').setAttribute('aria-pressed', String(state.mode === 'calendar'));
        document.querySelector('[data-show-upcoming]').setAttribute('aria-pressed', String(state.mode === 'upcoming'));
    }

    function closeDialog() {
        dialog.close();
        telegram?.BackButton?.hide();
    }

    function openDialog(heading) {
        dialogTitle.textContent = heading;
        dialogContent.replaceChildren();
        if (!dialog.open) dialog.showModal();
        telegram?.BackButton?.show();
    }

    function showFormats() {
        openDialog('Чем отличаются форматы?');
        for (const [key, name] of [['semi', 'Полуспорт'], ['city', 'Городская мафия']]) {
            const section = element('section', undefined, 'format-description');
            const format = data.formats.find(item => item.key === key);
            section.append(element('h3', `${marks[key]} ${name}`), element('p', format?.description?.trim() || 'Описание формата скоро появится.'));
            dialogContent.append(section);
        }
    }

    function showMode(mode) {
        state.mode = mode;
        if (dialog.open) closeDialog();
        render();
        (mode === 'calendar' ? calendar : document.querySelector('.games-section')).scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    function showMenu() {
        openDialog('Мафия NEFT');
        for (const [label, action] of [['Календарь игр', () => showMode('calendar')], ['Ближайшие игры', () => showMode('upcoming')], ['Чем отличаются форматы?', showFormats]]) {
            const button = element('button', label, 'menu-item');
            button.type = 'button';
            button.addEventListener('click', action);
            dialogContent.append(button);
        }
        dialogContent.append(element('p', 'В расписании доступны текущий и следующий месяцы. Время указано для Минска.', 'menu-note'));
    }

    document.querySelectorAll('[data-month]').forEach(button => button.addEventListener('click', () => {
        state.month = data.months[Number(button.dataset.month)].key;
        state.date = null;
        render();
    }));
    document.querySelectorAll('[data-format]').forEach(button => button.addEventListener('click', () => {
        state.format = button.dataset.format;
        render();
    }));
    document.querySelectorAll('[data-open-menu]').forEach(button => button.addEventListener('click', showMenu));
    document.querySelectorAll('[data-open-formats]').forEach(button => button.addEventListener('click', showFormats));
    document.querySelector('[data-close-dialog]').addEventListener('click', closeDialog);
    document.querySelector('[data-show-calendar]').addEventListener('click', () => showMode('calendar'));
    document.querySelector('[data-show-upcoming]').addEventListener('click', () => showMode('upcoming'));
    dialog.addEventListener('click', event => { if (event.target === dialog) closeDialog(); });
    dialog.addEventListener('close', () => telegram?.BackButton?.hide());

    function syncTheme() {
        if (telegram?.initData) document.documentElement.dataset.theme = telegram.colorScheme;
    }
    telegram?.ready();
    telegram?.expand();
    telegram?.onEvent('themeChanged', syncTheme);
    telegram?.BackButton?.onClick(closeDialog);
    syncTheme();

    let refreshing = false;
    let lastRefresh = Date.now();
    async function refresh() {
        if (refreshing || document.hidden) return;
        refreshing = true;
        const status = document.querySelector('#refresh-status');
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 10_000);
        try {
            const response = await fetch(app.dataset.endpoint, { headers: { Accept: 'application/json' }, cache: 'no-store', signal: controller.signal });
            if (!response.ok) throw new Error('Schedule unavailable');
            data = await response.json();
            if (!data.months.some(month => month.key === state.month)) { state.month = data.months[0].key; state.date = null; }
            lastRefresh = Date.now();
            status.hidden = true;
            render();
        } catch {
            status.textContent = 'Не удалось обновить расписание. Показаны последние загруженные данные; попробуем ещё раз.';
            status.hidden = false;
        } finally { clearTimeout(timeout); refreshing = false; }
    }
    document.addEventListener('visibilitychange', () => { if (!document.hidden && Date.now() - lastRefresh > 30_000) refresh(); });
    setInterval(refresh, 60_000);
    render();
}
