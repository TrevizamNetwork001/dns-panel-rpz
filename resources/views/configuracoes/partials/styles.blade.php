<style>
    .admin-settings .r2-usage { --used:#79b8ff; margin-top:22px; padding:20px; border:1px solid var(--border-soft); background:var(--surface-soft); border-radius:12px; font-variant-numeric:tabular-nums; scroll-margin:84px; }
    html[data-theme="light"] .admin-settings .r2-usage { --used:#205bb1; }
    .admin-settings .r2-usage.is-warning { --used:var(--danger); }
    .admin-settings .r2-header, .admin-settings .r2-legend { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px 16px; }
    .admin-settings .r2-header h3 { margin:0 0 4px; font-size:16px; }
    .admin-settings .r2-header form { margin:0; max-width:100%; }
    .admin-settings .r2-header small, .admin-settings .r2-usage dt, .admin-settings .r2-legend { color:var(--text-muted); font-size:13px; }
    .admin-settings .r2-usage dl { margin:20px 0; display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:16px; }
    .admin-settings .r2-usage dd { font-size:22px; margin-top:6px; font-weight:600; }
    .admin-settings .r2-usage dd small { font-size:14px; }
    .admin-settings .r2-usage dl > div:first-child dd, .admin-settings .r2-legend strong, .admin-settings .r2-usage [role="alert"] { color:var(--used); }
    .admin-settings .r2-usage dl > div:nth-child(2) dd { color:var(--green); }
    .admin-settings .r2-track { height:9px; position:relative; border-radius:9px; background:var(--green); }
    .admin-settings .r2-track div { background:var(--used); height:100%; border-radius:inherit; }
    .admin-settings .r2-track i { position:absolute; top:-3px; height:15px; width:2px; background:var(--text); box-shadow:0 0 0 1px var(--surface); }
    .admin-settings .r2-legend { margin-top:12px; }
    .admin-settings .r2-usage .settings-note { margin:16px 0 0; padding-top:12px; border-top:1px solid var(--border-soft); }
    @media(max-width:680px) {
        .admin-settings .r2-usage { padding:14px; }
        .admin-settings .r2-usage dl { grid-template-columns:1fr; gap:12px; }
        .admin-settings .r2-usage dl > div { display:flex; align-items:baseline; flex-wrap:wrap; justify-content:space-between; gap:4px; }
        .admin-settings .r2-usage dd { font-size:17px; margin:0; }
        .admin-settings .r2-header .button { white-space:normal; max-width:100%; }
    }
    .admin-settings { max-width:1400px; margin:0 auto; display:grid; grid-template-columns:190px minmax(0,1fr); gap:20px; align-items:start; }
    .admin-settings [hidden] { display:none!important; }
    .admin-settings > .page-heading { grid-column:1/-1; margin-bottom:0; }
    .admin-settings .settings-tabs { display:grid; gap:5px; padding:10px; border:1px solid var(--border-soft); border-radius:12px; background:var(--surface); min-width:0; }
    .admin-settings .settings-tab { display:flex; align-items:center; gap:9px; text-align:left; padding:11px 12px; border:1px solid transparent; border-radius:7px; background:transparent; color:var(--text-muted); font:inherit; font-size:13px; cursor:pointer; }
    .admin-settings .settings-tab:hover { background:var(--surface-soft); color:var(--text); }
    .admin-settings .settings-tab.is-active { color:var(--cyan); background:var(--cyan-soft); border-color:color-mix(in srgb,var(--cyan) 25%,transparent); }
    .admin-settings :focus-visible { outline:2px solid var(--cyan); outline-offset:3px; }
    .admin-settings [data-settings-panel] { grid-column:2; grid-row:2; min-width:0; display:grid; gap:18px; }
    .admin-settings .settings-section { padding:22px; border:1px solid var(--border-soft); border-radius:12px; background:var(--surface); min-width:0; }
    .admin-settings .settings-heading { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; padding-bottom:16px; margin-bottom:18px; border-bottom:1px solid var(--border-soft); }
    .admin-settings h2 { font-size:15px; margin:0; font-weight:500; }
    .admin-settings .settings-heading p { font-size:12px; color:var(--text-muted); margin:6px 0 0; line-height:1.7; }
    .admin-settings .settings-status { display:inline-flex; align-items:center; padding:4px 8px; border:1px solid currentColor; border-radius:5px; color:var(--text-muted); font-size:11px; }
    .admin-settings .settings-status.is-enabled { color:#6ee7b7; }
    html[data-theme="light"] .admin-settings .settings-status.is-enabled { color:#167047; }
    .admin-settings .settings-inventory { margin:0; }
    .admin-settings .settings-inventory > div { display:grid; grid-template-columns:minmax(150px,.7fr) minmax(0,1fr); gap:16px; padding:13px 0; border-bottom:1px solid var(--border-soft); font-size:13px; line-height:1.8; }
    .admin-settings .settings-inventory > div:first-child { padding-top:0; }
    .admin-settings .settings-inventory > div:last-child { border:0; }
    .admin-settings dt { color:var(--text-muted); }
    .admin-settings dd { margin:0; color:var(--text); overflow-wrap:anywhere; }
    .admin-settings .settings-mono,.admin-settings code { font-family:ui-monospace,SFMono-Regular,Consolas,monospace; font-size:12px; overflow-wrap:anywhere; }
    .admin-settings .settings-note { display:block; color:var(--text-muted); font-size:12px; line-height:1.8; margin:10px 0 0; }
    .admin-settings .settings-copy { color:var(--text-soft); font-size:13px; line-height:1.9; margin:0; max-width:78ch; }
    .admin-settings .settings-steps { display:grid; gap:10px; padding-left:20px; margin:14px 0; color:var(--text-soft); font-size:13px; line-height:1.8; }
    .admin-settings .settings-callout { padding:13px 15px; margin:14px 0 0; border:1px solid var(--border-soft); border-radius:8px; background:var(--surface-soft); color:var(--text-soft); font-size:12px; line-height:1.8; }
    .admin-settings .settings-links { list-style:none; display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:10px; margin:0; padding:0; }
    .admin-settings .settings-links a { display:block; padding:15px; border:1px solid var(--border-soft); border-radius:9px; background:var(--surface-soft); height:100%; }
    .admin-settings .settings-links strong { display:block; font-size:13px; font-weight:500; }
    .admin-settings .settings-links span { display:block; font-size:12px; line-height:1.8; color:var(--text-muted); margin-top:6px; }
    .admin-settings .settings-links a:hover,.admin-settings .settings-shortcut:hover { border-color:var(--cyan); color:var(--cyan); }
    .admin-settings .settings-form { display:grid; gap:16px; margin-top:18px; }
    .admin-settings .settings-form .field-group { min-width:0; margin:0; }
    .admin-settings .settings-form .form-control { width:100%; min-height:42px; padding:10px 12px; border-radius:8px; font-size:14px; }
    .admin-settings .settings-form label { font-size:13px; }
    .admin-settings .settings-check { display:flex; justify-content:space-between; align-items:center; gap:16px; padding:14px; border:1px solid var(--border-soft); border-radius:9px; background:var(--surface-soft); cursor:pointer; }
    .admin-settings .settings-check strong { display:block; font-size:13px; font-weight:500; }
    .admin-settings .settings-check small { display:block; color:var(--text-muted); font-size:12px; line-height:1.7; margin-top:5px; }
    .admin-settings .settings-check input { width:18px; height:18px; flex-shrink:0; accent-color:var(--cyan); }
    .admin-settings .settings-fields { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:16px; }
    .admin-settings .settings-actions { display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin:20px 0 0; padding-top:18px; border-top:1px solid var(--border-soft); }
    .admin-settings .settings-actions form { margin:0; }
    .admin-settings .settings-actions .button { box-shadow:none; }
    .admin-settings .settings-help { margin-top:18px; padding:14px; border:1px solid var(--border-soft); border-radius:8px; color:var(--text-soft); font-size:12px; line-height:1.8; background:var(--surface-soft); }
    .admin-settings .settings-help summary { cursor:pointer; color:var(--text); }
    .admin-settings .settings-help h3 { font-size:13px; font-weight:500; margin:0 0 12px; }
    .admin-settings .settings-help p { margin:10px 0 0; overflow-wrap:anywhere; }
    .admin-settings .settings-shortcut { display:inline-flex; align-items:center; gap:8px; padding:9px 12px; margin-top:14px; border:1px solid var(--border); border-radius:7px; color:var(--cyan); font-size:12px; }
    .admin-settings .settings-summary { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:12px; margin:0; }
    .admin-settings .settings-summary > div { display:flex; flex-direction:column; gap:8px; padding:18px; border:1px solid var(--border-soft); border-radius:10px; background:var(--surface); }
    .admin-settings .settings-summary dt { font-size:12px; }
    .admin-settings .settings-summary dd:not(.settings-summary-note) { order:-1; font-size:28px; font-variant-numeric:tabular-nums; }
    .admin-settings .settings-summary-value { display:flex; align-items:center; justify-content:space-between; gap:12px; }
    .admin-settings .settings-summary-icon { display:grid; place-items:center; flex:none; width:36px; height:36px; border:1px solid var(--border-soft); border-radius:8px; background:var(--surface-soft); color:var(--cyan); }
    .admin-settings .settings-summary-note { color:var(--text-muted); font-size:11px; line-height:1.7; }
    @media(max-width:1050px) { .admin-settings { grid-template-columns:minmax(0,1fr); } .admin-settings .settings-tabs { display:flex; flex-wrap:wrap; gap:5px; } .admin-settings [data-settings-panel] { grid-column:1; grid-row:3; } }
    @media(max-width:650px) { .admin-settings .settings-section { padding:16px; } .admin-settings .settings-fields,.admin-settings .settings-links,.admin-settings .settings-summary { grid-template-columns:minmax(0,1fr); } .admin-settings .settings-inventory > div { grid-template-columns:minmax(0,1fr); gap:4px; } .admin-settings .settings-tab { padding:9px; font-size:12px; } .admin-settings .settings-tabs { padding:7px; } }
    .admin-settings .settings-health { --disk-blue:#79b8ff; --disk-color:var(--disk-blue); --disk-free:var(--green); padding:16px; margin-bottom:16px; background:var(--surface-soft); border-radius:8px; font-size:14px; font-variant-numeric:tabular-nums; }
    .admin-settings .settings-health.is-warning { --disk-color:var(--danger); }
    .admin-settings .settings-health-heading, .admin-settings .settings-disk-heading { display:flex; align-items:center; justify-content:space-between; gap:6px 16px; flex-wrap:wrap; }
    .admin-settings .settings-health-heading strong, .admin-settings .settings-health dd { display:flex; align-items:center; gap:8px; }
    .admin-settings .settings-health i { width:8px; height:8px; border-radius:50%; background:var(--green); }
    .admin-settings .settings-health.is-warning .settings-health-heading i, .admin-settings .settings-disk-track > div { background:var(--disk-color); }
    .admin-settings .settings-health time, .admin-settings .settings-health dt { font-size:13px; color:var(--text-muted); }
    html[data-theme="light"] .admin-settings .settings-health { --disk-blue:#205bb1; }
    .admin-settings .settings-disk-heading { margin:18px 0 8px; gap:6px; font-weight:600; }
    .admin-settings .settings-disk-heading strong { color:var(--disk-color); }
    .admin-settings .settings-disk-heading span { color:var(--disk-free); }
    .admin-settings .settings-disk-heading > *::before { content:""; display:inline-block; width:7px; height:7px; margin-right:6px; vertical-align:middle; border-radius:50%; background:currentColor; }
    .admin-settings .settings-disk-track { height:8px; background:var(--disk-free); border-radius:8px; overflow:hidden; }
    .admin-settings .settings-disk-track > div { height:100%; }
    @media(max-width:360px) {
        .admin-settings .settings-disk-heading { font-size:13px; }
        .admin-settings .settings-disk-heading > *::before { display:none; }
    }
    .admin-settings .settings-health dl { margin:16px 0 0; display:flex; flex-wrap:wrap; gap:12px 32px; }
    .admin-settings .settings-health dt { margin-bottom:4px; }
    @media(max-width:600px) { .admin-settings .settings-health dl { flex-direction:column; } }
    .admin-settings .settings-installation .settings-note { margin:8px 0 0; font-size:13px; line-height:1.65; color:var(--text-soft); }
    .admin-settings .settings-installation .settings-inventory > div { align-items:baseline; padding:11px 0; font-size:14px; }
    .admin-settings .settings-installation dd { font-weight:500; }
    .admin-settings .settings-installation .settings-mono { font-size:13px; }
    .admin-settings .settings-installation .settings-note { border-top:1px solid var(--border-soft); margin:0; padding-top:14px; }
    .admin-settings .settings-fold > summary { display:grid; grid-template-columns:minmax(0,1fr) auto auto; cursor:pointer; list-style:none; min-height:44px; }
    .admin-settings .settings-fold > summary::-webkit-details-marker { display:none; }
    .admin-settings .settings-fold > summary::after { content:""; width:8px; height:8px; border:solid currentColor; border-width:0 2px 2px 0; transform:rotate(45deg); margin:0 4px 4px; }
    .admin-settings .settings-fold[open] > summary::after { transform:rotate(225deg); margin:4px 4px 0; }
    .admin-settings .settings-fold:not([open]) > summary { margin:0; padding:0; border:0; }
    .admin-settings .settings-fold > summary:hover h2 { color:var(--cyan); }
    @media(max-width:480px) {
        .admin-settings .settings-fold > summary { grid-template-columns:minmax(0,1fr) auto; gap:8px; }
        .admin-settings .settings-fold > summary::after { grid-area:1/2; }
        .admin-settings .settings-fold .settings-status { justify-self:start; }
    }
</style>
