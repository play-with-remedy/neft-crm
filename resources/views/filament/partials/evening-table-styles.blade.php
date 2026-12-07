<style>
    .crm-evening-summary {
        width: 140px;
        max-width: 140px;
        margin-inline: auto;
    }

    .crm-evening-summary .fi-ta-text-item,
    .crm-evening-summary .fi-ta-text-description {
        display: block;
        max-width: 140px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .crm-evening-team {
        box-sizing: border-box;
        width: 170px;
        max-width: 170px;
        margin-inline: auto;
        padding: 8px 12px;
        font-size: 0.875rem;
        line-height: 1.25rem;
        text-align: center;
    }

    .crm-evening-team-content {
        position: relative;
    }

    .crm-evening-team-content-has-more {
        padding-inline: 24px;
    }

    .crm-evening-team-members {
        width: 100%;
        min-width: 0;
    }

    .crm-evening-team-row {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 4px;
        height: 20px;
    }

    .crm-evening-team-role {
        flex: none;
    }

    .crm-evening-team-content > .fi-dropdown {
        position: absolute;
        inset-inline-end: -10px;
        top: 0;
        bottom: 0;
        display: flex;
        align-items: center;
    }

    .crm-evening-team-name {
        flex: 0 1 auto;
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .crm-evening-team-more {
        display: grid;
        place-items: center;
        width: 32px;
        height: 32px;
        padding: 0;
        border: 0;
        background: transparent;
        color: inherit;
        font: inherit;
        font-size: 20px;
        line-height: 1;
        cursor: pointer;
    }

    .crm-evening-team-panel {
        padding: 12px;
        font-size: 0.875rem;
        line-height: 1.25rem;
        text-align: start;
    }

    .crm-evening-team-heading {
        margin-bottom: 8px;
        font-weight: 600;
    }

    .crm-evening-team-person {
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: 12px;
        padding-block: 4px;
    }

    .crm-evening-team-person > :first-child {
        min-width: 0;
        overflow-wrap: anywhere;
    }

    .crm-evening-team-person > :last-child {
        flex: none;
    }
</style>
