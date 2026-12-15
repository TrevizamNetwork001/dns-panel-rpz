<style>
    .endpoint-filters, .pending-review {
        display: flex; align-items: end; flex-wrap: wrap; gap: 12px; margin-bottom: 18px;
    }
    .endpoint-filters label { flex: 1 1 230px; min-width: 0; color: var(--text-soft); font-size: 13px; }
    .endpoint-filters .form-control { width: 100%; margin-top: 6px; min-height: 42px; }
    .endpoint-filters .button { min-height: 42px; }
    .pending-review { align-items: center; justify-content: space-between; margin: 0; width: 100%; overflow-wrap: anywhere; }
    .audit-filters summary { cursor: pointer; color: var(--text); font-weight: 600; padding: 12px 0; }
    .audit-filters[open] summary { margin-bottom: 12px; }
    #admin-navigation { margin: 0; padding: 0 16px 20px; width: min(340px, 94vw); height: 100dvh; max-height: 100dvh; border: 0; background: var(--surface); color: var(--text); }
    #admin-navigation::backdrop { background: rgb(0 0 0 / 55%); }
    #admin-navigation form { position: sticky; top: 0; background: var(--surface); padding: 12px 0; text-align: right; z-index: 1; }
    #admin-navigation #sidebar-navigation { display: block; }
    body:has(#admin-navigation[open]) { overflow: hidden; }
    @media (max-width: 800px) {
        .sidebar .sidebar-footer, .sidebar .brand-description { display: none; }
        .sidebar .sidebar-brand { min-height: 50px; padding-block: 8px; }
        .app-content .app-topbar { padding-block: 8px; }
        .app-topbar .mobile-menu-toggle { margin: 0 auto 0 0; }
    }
    @media (max-width: 1100px) {
        .page-content.admin-refined table.admin-fontes-table,
        .page-content.admin-refined .admin-fontes-table :is(tbody, tr, td) {
            display: block; width: 100%; min-width: 0; max-width: none; height: auto; white-space: normal;
        }
        .page-content.admin-refined .admin-fontes-table thead { display: none; }
        .page-content.admin-refined .admin-fontes-table tr { padding: 14px 16px; border-bottom: 1px solid var(--border); }
        .page-content.admin-refined .admin-fontes-table tr td {
            border: 0; padding: 6px 0; overflow-wrap: anywhere; text-align: left;
        }
        .page-content.admin-refined .admin-fontes-table tr td:not(:first-child)::before {
            content: attr(data-label); display: block; margin-bottom: 4px; font-size: 12px; color: var(--text-soft);
        }
    }
</style>
