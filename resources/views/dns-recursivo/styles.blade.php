<style>
    .recursive-dns { --dns-accent: #55dfaa; max-width: 1160px; margin-inline: auto; }
    .recursive-dns .dns-heading { border-inline-start: 3px solid var(--dns-accent); padding-inline-start: 16px; }
    .recursive-dns .dns-kicker { color: var(--dns-accent); font: 12px ui-monospace, monospace; letter-spacing: .12em; }
    .recursive-dns .dns-primary { background: var(--dns-accent); border-color: var(--dns-accent); color: #072419; }
    .recursive-dns .dns-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr)); gap: 18px; }
    .recursive-dns .dns-field { display: grid; align-content: start; gap: 6px; margin-bottom: 14px; }
    .recursive-dns .dns-field input, .recursive-dns .dns-field select { width: 100%; min-width: 0; }
    .recursive-dns .dns-scroll { overflow-x: auto; }
    .recursive-dns .dns-status { overflow-wrap: anywhere; }
    .recursive-dns .dns-section { margin-bottom: 18px; padding: 20px; border: 1px solid var(--border-soft); border-radius: 12px; background: var(--surface); }
    .recursive-dns .dns-section h2 { margin: 0 0 12px; font-size: 17px; }
    .recursive-dns .dns-section dt { color: var(--text-soft); font-size: 12px; }
    .recursive-dns .dns-section dd { margin: 0; }
    .dns-server-editor { --cyan: var(--dns-accent); --cyan-soft: color-mix(in srgb, var(--dns-accent) 20%, transparent); }
    .dns-server-grid { display: grid; grid-template-columns: minmax(0, 2fr) minmax(245px, 1fr); align-items: start; gap: 16px; }
    .dns-server-create { max-width: 760px; }
    .recursive-dns .dns-server-connection .dns-field { margin: 0; min-width: 0; font-size: 13px; font-weight: 550; }
    .recursive-dns .dns-server-connection .dns-field small { color: var(--text-soft); font-weight: normal; }
    .recursive-dns .dns-server-connection input[name="ipv4"], .recursive-dns .dns-server-connection input[name="ipv6"] {
        font-family: ui-monospace, monospace;
    }
    .recursive-dns .dns-server-tools form, .recursive-dns .dns-tool-install { display: grid; justify-items: start; gap: 6px; }
    .recursive-dns .dns-server-tools .dns-help { margin: 0; }
    .recursive-dns .dns-tool-install { margin-top: 16px; padding-top: 16px; border-top: 1px solid var(--border-soft); }
    @media (max-width: 920px) {
        .dns-server-grid { grid-template-columns: minmax(0, 1fr); }
    }
    .recursive-dns .dns-fieldset { border: 0; min-width: 0; padding: 0; margin: 0 0 24px; }
    .recursive-dns .dns-fieldset legend { padding: 0; margin-bottom: 8px; font-weight: 650; }
    .recursive-dns .dns-help { margin: 0 0 12px; color: var(--text-soft); font-size: 13px; }
    .recursive-dns .dns-address-fields, .recursive-dns .dns-credential-fields { display: grid; gap: 12px 16px; }
    .recursive-dns .dns-address-fields { grid-template-columns: minmax(0, 1fr) minmax(0, 1.35fr) minmax(96px, .55fr); }
    .recursive-dns .dns-credential-fields { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .recursive-dns .dns-actions { display: flex; flex-wrap: wrap; gap: 10px; padding-top: 16px; border-top: 1px solid var(--border-soft); }
    .recursive-dns .dns-feedback { margin: 14px 0 0; }
    .recursive-dns .dns-toast {
        position: fixed;
        z-index: 1200;
        inset-block-start: max(16px, env(safe-area-inset-top));
        inset-inline-end: max(16px, env(safe-area-inset-right));
        width: min(390px, calc(100vw - 32px));
        box-sizing: border-box;
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 12px 14px;
        border: 1px solid var(--border-soft);
        border-inline-start: 4px solid var(--dns-accent);
        border-radius: 10px;
        background: var(--surface);
        box-shadow: 0 8px 26px rgb(0 0 0 / 22%);
    }
    .recursive-dns .dns-toast p { flex: 1; margin: 0; }
    .recursive-dns .dns-toast button { margin: 0; padding: 2px 8px; flex: none; }
    .recursive-dns .dns-install-dialog {
        width: min(620px, calc(100% - 32px));
        max-height: calc(100% - 32px);
        box-sizing: border-box;
        padding: clamp(16px, 4vw, 24px);
        border: 1px solid var(--border-soft);
        border-radius: 12px;
        background: var(--surface);
        color: inherit;
    }
    .recursive-dns .dns-install-dialog [hidden] { display: none; }
    .recursive-dns .dns-install-dialog::backdrop { background: rgb(0 0 0 / 55%); }
    .recursive-dns .dns-install-dialog h2 { margin: 0 0 12px; font-size: 19px; }
    .recursive-dns .dns-install-dialog p, .recursive-dns .dns-install-dialog .dns-feedback { margin: 0 0 16px; }
    .recursive-dns .dns-install-dialog .dns-grid { grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr)); }
    .recursive-dns .dns-install-options { display: grid; gap: 8px; margin-bottom: 20px; }
    .recursive-dns .dns-install-option {
        grid-template-columns: minmax(0, 1fr) minmax(180px, 1fr);
        align-items: center;
        gap: 6px 12px;
        margin: 0;
        padding: 10px 12px;
        border: 1px solid var(--border-soft);
        border-radius: 8px;
    }
    .recursive-dns .dns-install-option > span { font-weight: 650; }
    .recursive-dns .dns-install-option > select {
        appearance: none;
        box-sizing: border-box;
        width: 100%;
        min-width: 0;
        min-height: 42px;
        margin: 0;
        padding: 8px 34px 8px 12px;
        border: 1px solid var(--border-soft);
        border-radius: 9px;
        background-color: color-mix(in srgb, var(--dns-accent) 4%, var(--surface));
        background-image: linear-gradient(45deg, transparent 50%, var(--dns-accent) 50%),
            linear-gradient(135deg, var(--dns-accent) 50%, transparent 50%);
        background-position: calc(100% - 17px) center, calc(100% - 12px) center;
        background-size: 5px 5px;
        background-repeat: no-repeat;
        color: inherit;
        font: inherit;
        cursor: pointer;
    }
    .recursive-dns .dns-install-option > select:hover { border-color: var(--dns-accent); }
    .recursive-dns .dns-install-option > select:focus-visible {
        outline: 2px solid var(--dns-accent);
        outline-offset: 2px;
    }
    .recursive-dns .dns-install-option option { background: var(--surface); color: var(--text); }
    .recursive-dns .dns-install-option > small { grid-column: 1 / -1; color: var(--text-soft); }
    .recursive-dns .dns-install-detail { margin: 0; padding-inline: 12px; }
    .recursive-dns .dns-install-detail .dns-memory-hint { color: var(--text-soft); font-size: 12px; }
    .recursive-dns .dns-install-detail .dns-memory-hint strong { color: var(--dns-accent); }
    .recursive-dns .dns-install-detail #dns-memory-range { color: var(--dns-accent); }
    .recursive-dns .dns-acl {
        padding: 14px;
        border: 1px solid var(--border-soft);
        border-radius: 12px;
        background: color-mix(in srgb, var(--dns-accent) 4%, var(--surface));
    }
    .recursive-dns .dns-acl legend { padding-inline: 5px; }
    .recursive-dns .dns-acl legend svg { margin-inline-end: 6px; vertical-align: text-bottom; color: var(--dns-accent); }
    .recursive-dns .dns-acl p { color: var(--text-soft); font-size: 13px; margin: 0 0 10px; }
    .recursive-dns .dns-acl-label { display: block; margin: 0 0 6px; font-size: 13px; font-weight: 650; }
    .recursive-dns .dns-acl-add {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        align-items: center;
        gap: 5px;
        padding: 4px;
        border: 1px solid var(--border-soft);
        border-radius: 10px;
        background: var(--surface);
    }
    .recursive-dns .dns-acl-add:focus-within {
        border-color: var(--dns-accent);
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--dns-accent) 22%, transparent);
    }
    .recursive-dns .dns-acl-add input {
        width: 100%;
        min-width: 0;
        min-height: 42px;
        box-sizing: border-box;
        padding: 8px 10px;
        margin: 0;
        border: 0;
        border-radius: 6px;
        outline: 0;
        box-shadow: none;
        background: transparent;
        color: inherit;
        font: 13px ui-monospace, monospace;
    }
    .recursive-dns .dns-acl-add input::placeholder { color: var(--text-soft); opacity: 1; }
    .recursive-dns .dns-acl-add button {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        min-height: 42px;
        margin: 0;
        padding: 6px 12px;
        border-radius: 7px;
    }
    .recursive-dns .dns-acl p.dns-acl-feedback { margin: 8px 0 0; }
    .recursive-dns .dns-acl-groups { display: grid; gap: 12px; margin-top: 12px; }
    .recursive-dns .dns-acl-groups h3 { margin: 0 0 6px; font-size: 13px; color: var(--dns-accent); }
    .recursive-dns .dns-acl-groups ul { display: grid; gap: 5px; list-style: none; margin: 0; padding: 0; }
    .recursive-dns .dns-acl-groups li {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding: 5px 8px;
        border: 1px solid var(--border-soft);
        border-radius: 6px;
    }
    .recursive-dns .dns-acl-groups code { overflow-wrap: anywhere; }
    .recursive-dns .dns-acl-groups button { padding: 3px 8px; }
    .recursive-dns .dns-acl-default {
        color: var(--text-soft);
        font-size: 11px;
        border: 1px solid var(--border-soft);
        border-radius: 999px;
        padding: 1px 5px;
    }
    .recursive-dns .dns-acl-groups .dns-acl-default { margin-inline-end: auto; }
    .recursive-dns .dns-review-block { border-top: 1px solid var(--border-soft); margin-top: 12px; padding-top: 12px; }
    .recursive-dns .dns-review-block h3 { margin: 0 0 7px; font-size: 13px; }
    .recursive-dns .dns-review-values strong, .recursive-dns .dns-review-mode strong { color: var(--dns-accent); }
    .recursive-dns .dns-install-detail small { color: var(--text-soft); }
    .recursive-dns .dns-review-addresses { display: grid; gap: 5px; padding: 0; margin: 0; list-style: none; }
    .recursive-dns .dns-review-addresses li { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 8px; }
    .recursive-dns .dns-review-addresses span { color: var(--text-soft); font-size: 11px; }
    .recursive-dns .dns-review-addresses code {
        padding: 2px 6px;
        border-radius: 5px;
        background: color-mix(in srgb, var(--dns-accent) 9%, var(--surface));
        overflow-wrap: anywhere;
    }
    .recursive-dns .dns-review-mode { display: flex; flex-wrap: wrap; gap: 4px 8px; margin: 0; }
    .recursive-dns .dns-review-mode span, .recursive-dns .dns-review-note { color: var(--text-soft); font-size: 12px; }
    .recursive-dns .dns-review-note { margin: 6px 0 0; }
    .dns-inventory { --cyan: var(--dns-accent); }
    .dns-inventory.admin-endpoints-compact .admin-compact-table th:first-child { width: 31%; }
    .dns-inventory.admin-endpoints-compact .admin-compact-table th:nth-child(2) { width: 13%; }
    .dns-inventory.admin-endpoints-compact .admin-compact-table th:nth-child(3) { width: 30%; }
    .dns-inventory.admin-endpoints-compact .admin-compact-table th:last-child { width: 26%; }
    .dns-inventory .dns-inventory-install { white-space: nowrap; }
    @media (601px <= width <= 1000px) {
        .dns-inventory.admin-endpoints-compact .admin-compact-table { min-width: 620px; }
    }
    .recursive-dns .dns-install-execution { max-width: 860px; }
    .recursive-dns .dns-install-execution[hidden] { display: none; }
    .recursive-dns .dns-install-target { display: grid; gap: 8px; overflow-wrap: anywhere; }
    .recursive-dns .dns-install-consent { display: flex; align-items: flex-start; gap: 8px; margin: 16px 0; }
    .recursive-dns .dns-execution-progress { display: flex; align-items: center; gap: 12px; }
    .recursive-dns .dns-execution-progress progress { flex: 1; min-width: 0; accent-color: var(--dns-accent); }
    .recursive-dns .dns-execution-log { list-style: none; padding: 0; }
    .recursive-dns .dns-execution-log li { display: grid; grid-template-columns: 72px 1fr; gap: 10px; padding: 8px 0; border-top: 1px solid var(--border-soft); }
    .recursive-dns .dns-execution-log time { color: var(--text-soft); font-variant-numeric: tabular-nums; }
    @media (max-width: 640px) {
        .recursive-dns .dns-install-option { grid-template-columns: minmax(0, 1fr); }
        .recursive-dns .dns-acl-add { grid-template-columns: minmax(0, 1fr); }
        .recursive-dns .dns-address-fields, .recursive-dns .dns-credential-fields { grid-template-columns: minmax(0, 1fr); }
    }
    .dns-management-nav { display: flex; flex-wrap: wrap; gap: .5rem; margin-bottom: 1rem; }
    .dns-management-nav [aria-current="page"] { border-color: var(--dns-accent); color: var(--dns-accent); }
    .dns-management-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem; margin-bottom: 1rem; }
    .dns-management-grid h2 { margin: 0 0 .85rem; font-size: 1rem; }
    .dns-management-form { display: grid; gap: .5rem; }
    .dns-management-form textarea { resize: vertical; font-family: monospace; }
    .dns-management-form .button { justify-self: start; }
    .dns-confirm-adjust { display: flex; align-items: flex-start; gap: .5rem; font-size: .875rem; }
    .dns-management-config pre { max-height: 34rem; overflow: auto; margin-bottom: 0; }
    .dns-management-config summary { cursor: pointer; }
    .dns-dashboard-counts { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem; align-items: center; }
    .dns-dashboard-counts strong, .dns-dashboard-counts span { display: block; }
    .dns-dashboard-counts strong { font-size: 1.65rem; }
    .dns-dashboard-counts span, .dns-recent-row time { color: var(--text-soft); font-size: .875rem; }
    .dns-recent-row { display: flex; align-items: baseline; justify-content: space-between; gap: .75rem; padding: .3rem 0; }
    @media (max-width: 700px) { .dns-management-grid { grid-template-columns: minmax(0, 1fr); } }

    .dns-manage-breadcrumb, .dns-manage-identity, .dns-manage-card-head { display: flex; align-items: center; gap: .75rem; min-width: 0; }
    .dns-manage-breadcrumb { gap: .4rem; font-size: .84rem; color: var(--text-soft); }
    .dns-manage-heading { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: 1rem 0 1.2rem; }
    .dns-manage-heading h1 { margin: 0; font-size: clamp(1.5rem, 3vw, 2rem); overflow-wrap: anywhere; }
    .dns-manage-heading p { margin: .15rem 0 0; color: var(--text-soft); overflow-wrap: anywhere; }
    .dns-manage-icon { display: grid; flex: none; place-items: center; width: 2.5rem; height: 2.5rem; border-radius: .65rem; color: var(--dns-accent); background: color-mix(in srgb, currentColor 12%, transparent); }
    .dns-manage-status { display: inline-flex; align-items: center; gap: .45rem; flex: none; padding: .35rem .65rem; border-radius: 2rem; color: #f0bf78; background: color-mix(in srgb, currentColor 12%, transparent); font-size: .82rem; }
    .dns-manage-status[data-active="true"] { color: var(--dns-accent); }
    .dns-manage-status::before { content: ''; width: .45rem; height: .45rem; border-radius: 50%; background: currentColor; }
    .dns-manage-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); margin: 0 0 1rem; border: 1px solid var(--border-soft); border-radius: 12px; background: var(--surface); }
    .dns-manage-stats > div { padding: .8rem 1rem; }
    .dns-manage-stats > div + div { border-inline-start: 1px solid var(--border-soft); }
    .dns-manage-stats dt { color: var(--text-soft); font-size: .8rem; }
    .dns-manage-stats dd { margin: .3rem 0 0; font-size: 1.25rem; font-weight: 650; font-variant-numeric: tabular-nums; }
    .dns-manage-stats small { color: var(--text-soft); font-size: .75rem; font-weight: 500; }
    .dns-manage .dns-manage-card { display: flex; flex-direction: column; min-width: 0; padding: 1rem; }
    .dns-manage .dns-manage-card h2 { margin: 0; }
    .dns-manage-card-head { padding-bottom: .85rem; margin-bottom: .85rem; border-bottom: 1px solid var(--border-soft); }
    .dns-manage-memory .dns-manage-icon { color: #87c8fa; }
    .dns-manage-card .dns-management-form { display: flex; flex: 1; flex-direction: column; gap: .55rem; }
    .dns-manage-card .dns-management-form > label { font-size: .86rem; font-weight: 600; }
    .recursive-dns {
        --dns-input-bg: #102b26;
        --dns-input-border: #437e6d;
        --dns-input-text: #e6fff6;
        --dns-input-focus: #55dfaa;
    }
    [data-theme="light"] .recursive-dns {
        --dns-input-bg: #f0fbf6;
        --dns-input-border: #5a907f;
        --dns-input-text: #143c31;
        --dns-input-focus: #16725a;
    }
    .dns-manage .dns-manage-card :is(input[type="text"], textarea):enabled,
    .dns-server-editor .dns-server-connection input.form-control:enabled {
        background: var(--dns-input-bg);
        border-color: var(--dns-input-border);
        color: var(--dns-input-text);
        caret-color: var(--dns-input-focus);
    }
    .dns-manage .dns-manage-card :is(input[type="text"], textarea):enabled:focus,
    .dns-server-editor .dns-server-connection input.form-control:enabled:focus {
        border-color: var(--dns-input-focus);
        outline: 2px solid color-mix(in srgb, var(--dns-input-focus) 45%, transparent);
        outline-offset: 2px;
    }
    .dns-server-editor .dns-server-connection input.form-control::placeholder {
        color: color-mix(in srgb, var(--dns-input-text) 76%, var(--dns-input-bg));
        opacity: 1;
    }
    .dns-server-editor .dns-server-connection input.form-control[aria-invalid="true"] { border-color: var(--red, #df6269); }
    .dns-manage-card textarea { width: 100%; }
    .dns-manage-card input[type="text"] { width: min(100%, 16rem); }
    .dns-manage-card-actions { display: grid; align-items: start; gap: .75rem; margin-top: auto; padding-top: .8rem; border-top: 1px solid var(--border-soft); }
    .dns-manage-card-actions input { margin-top: .2rem; flex: none; }
    .dns-manage-notice { margin: 0 0 1rem; padding: .7rem .85rem; border-inline-start: 3px solid var(--dns-accent); background: var(--surface); }
    .dns-manage-alert { border-inline-start-color: #f0bf78; }
    .dns-manage-notice p { margin: 0; }
    .dns-manage .dns-management-config { padding: .85rem 1rem; }
    .dns-manage .dns-management-config summary, .dns-manage .dns-management-config summary span { display: flex; align-items: center; gap: .55rem; }
    .dns-manage .dns-management-config summary { justify-content: space-between; list-style: none; }
    .dns-manage .dns-management-config summary::-webkit-details-marker { display: none; }
    .dns-manage .dns-management-config details[open] summary > svg { transform: rotate(90deg); }
    @media (max-width: 420px) {
        .dns-manage-heading { flex-wrap: wrap; gap: .6rem; }
        .dns-manage-stats > div { padding: .65rem .5rem; }
        .dns-manage-stats dd { font-size: 1rem; }
    }
    .dns-manage-cache { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 6rem); align-items: center; gap: .5rem .75rem; margin-top: .25rem; padding: .65rem .75rem; border: 1px solid var(--border-soft); border-radius: .6rem; font-size: .85rem; }
    .dns-manage-cache label { overflow-wrap: anywhere; }
    .dns-manage .dns-manage-cache input { min-width: 0; width: 100%; }
</style>
