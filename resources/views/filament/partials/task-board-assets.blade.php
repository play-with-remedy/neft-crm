<style>
    .crm-tasks,
    .crm-task-details {
        --task-surface: #fff;
        --task-column: #f5f5f4;
        --task-border: #e4e4e7;
        --task-muted: #71717a;
        --task-text: #18181b;
        color: var(--task-text);
    }

    .dark .crm-tasks,
    .dark .crm-task-details {
        --task-surface: #202022;
        --task-column: #151516;
        --task-border: #353538;
        --task-muted: #a1a1aa;
        --task-text: #f4f4f5;
    }

    .crm-tasks { min-width: 0; }

    .crm-tasks-toolbar,
    .crm-tasks-toolbar-start {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
    }

    .crm-tasks-toolbar-start { justify-content: flex-start; }
    .crm-tasks-total { color: var(--task-muted); font-size: 14px; }
    .crm-tasks-switch { display: inline-flex; padding: 3px; border: 1px solid var(--task-border); border-radius: 10px; background: var(--task-column); }
    .crm-tasks-switch button { padding: 7px 16px; border-radius: 7px; font-size: 14px; cursor: pointer; }
    .crm-tasks-switch button[aria-pressed="true"] { background: var(--task-surface); box-shadow: 0 1px 3px #00000012; font-weight: 600; }
    .crm-tasks-error { margin: 12px 0; color: #b91c1c; font-size: 14px; }
    .dark .crm-tasks-error { color: #fda4af; }
    .crm-task-board-scroll { overflow-x: auto; padding-bottom: 10px; margin-top: 18px; }
    .crm-task-board { display: grid; grid-template-columns: repeat(4, minmax(240px, 1fr)); gap: 14px; align-items: start; }
    .crm-task-column { background: var(--task-column); border: 1px solid var(--task-border); border-radius: 12px; min-height: 300px; }
    .crm-task-column-drop { outline: 2px solid #d97706; outline-offset: -2px; }
    .crm-task-column-heading { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 16px 14px; }
    .crm-task-column-heading h2 { font-size: 14px; font-weight: 600; display: flex; align-items: center; gap: 7px; }
    .crm-task-column-heading h2::before,
    .crm-task-status::before { content: ''; display: inline-block; width: 7px; height: 7px; flex: none; border-radius: 50%; background: #a1a1aa; }
    [data-task-status="in_progress"] h2::before,
    .crm-task-status[data-status="in_progress"]::before { background: #d97706; }
    [data-task-status="review"] h2::before,
    .crm-task-status[data-status="review"]::before { background: #3b82f6; }
    [data-task-status="done"] h2::before,
    .crm-task-status[data-status="done"]::before { background: #16a34a; }
    .crm-task-column-heading > span { min-width: 24px; padding: 1px 6px; border: 1px solid var(--task-border); border-radius: 6px; text-align: center; font-size: 12px; color: var(--task-muted); }
    .crm-task-column-cards { display: grid; gap: 10px; padding: 0 10px 12px; min-height: 220px; align-content: start; }
    .crm-task-card { background: var(--task-surface); border: 1px solid var(--task-border); border-radius: 9px; padding: 13px; box-shadow: 0 1px 2px #00000005; cursor: grab; min-width: 0; }
    .crm-task-card-dragging { opacity: .45; }
    .crm-task-card-open { display: block; width: 100%; text-align: start; cursor: pointer; }
    .crm-task-card-title { display: block; font-size: 14px; line-height: 1.5; font-weight: 600; overflow-wrap: anywhere; }
    .crm-task-card-description { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; overflow-wrap: anywhere; margin-top: 6px; font-size: 13px; line-height: 1.5; color: var(--task-muted); }
    .crm-task-card-assignee { display: flex; align-items: center; gap: 5px; font-size: 13px; margin-top: 14px; color: var(--task-muted); min-width: 0; }
    .crm-task-card-assignee svg { width: 15px; height: 15px; flex: none; }
    .crm-task-card-assignee span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .crm-task-card-footer { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: 7px; margin-top: 12px; border-top: 1px solid var(--task-border); padding-top: 10px; }
    .crm-task-due { color: var(--task-muted); font-size: 12px; line-height: 1.5; }
    .crm-task-overdue { color: #b91c1c; }
    .dark .crm-task-overdue { color: #fda4af; }
    .crm-task-actions { display: flex; align-items: center; justify-content: flex-end; gap: 5px; flex: none; }
    .crm-task-completed { margin-top: 9px; color: var(--task-muted); font-size: 12px; line-height: 1.5; overflow-wrap: anywhere; }
    .crm-task-column-empty { padding: 20px 8px; text-align: center; color: var(--task-muted); font-size: 13px; border: 1px dashed var(--task-border); border-radius: 8px; }
    .crm-task-list-scroll { overflow-x: auto; margin-top: 18px; border: 1px solid var(--task-border); border-radius: 12px; background: var(--task-surface); }
    .crm-task-list { width: 100%; min-width: 700px; border-collapse: collapse; text-align: center; font-size: 14px; }
    .crm-task-list th { background: var(--task-column); padding: 13px 16px; font-size: 13px; font-weight: 600; white-space: nowrap; text-align: center; }
    .crm-task-list td { padding: 14px 16px; border-top: 1px solid var(--task-border); vertical-align: middle; text-align: center; }
    .crm-task-list td:first-child { width: 40%; min-width: 220px; }
    .crm-task-list-title { text-align: center; font-weight: 500; overflow-wrap: anywhere; cursor: pointer; }
    .crm-task-list .crm-task-actions { justify-content: center; }
    .crm-task-status { display: inline-flex; align-items: center; gap: 6px; white-space: nowrap; font-size: 13px; }
    .crm-task-list-empty { text-align: center; color: var(--task-muted); padding: 32px 16px !important; }
    .crm-task-details-description { white-space: pre-wrap; overflow-wrap: anywhere; line-height: 1.7; margin-bottom: 22px; font-size: 14px; }
    .crm-task-details dl { display: grid; gap: 14px; }
    .crm-task-details dl > div { display: grid; grid-template-columns: 130px minmax(0, 1fr); gap: 12px; font-size: 14px; }
    .crm-task-details dt { color: var(--task-muted); }
    .crm-task-details dd { overflow-wrap: anywhere; }
    @media (max-width: 639px) {
        .crm-task-board { grid-template-columns: repeat(4, 260px); }
        .crm-task-details dl > div { grid-template-columns: 1fr; gap: 3px; }
        .crm-tasks-switch button { padding-inline: 12px; }
    }
</style>
<script>
    window.crmTasksBoard = () => ({
        draggingId: null,
        hoveredStatus: null,
        moving: false,
        error: '',
        async move(status) {
            if (this.draggingId === null || this.moving) return;
            const id = this.draggingId;
            this.moving = true;
            this.error = '';
            this.draggingId = null;
            this.hoveredStatus = null;
            try {
                await this.$wire.moveTask(id, status);
            } catch {
                this.error = 'Не удалось изменить статус. Обновите страницу и попробуйте ещё раз.';
            } finally {
                this.moving = false;
            }
        },
    });
</script>
