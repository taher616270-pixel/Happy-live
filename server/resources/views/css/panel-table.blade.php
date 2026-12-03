{{-- The kit table's rules (x-panel.table, .pnl-table): one block, included by the panel's theme and by every standalone document (panel/document). --}}
<style>
/* The kit table (x-panel.table): the one table, defined here with .data-table */
.pnl-table{width:100%;border-collapse:collapse;font-size:var(--fs-sm)}
.pnl-table th{padding:10px 16px;background:var(--table-head-bg);color:var(--text-secondary);font-size:var(--fs-xs);font-weight:var(--fw-semibold);text-align:start;white-space:nowrap;border-bottom:1px solid var(--border)}
.pnl-table td{padding:12px 16px;border-bottom:1px solid var(--border);vertical-align:middle}
.pnl-table tbody tr:hover td{background:var(--row-hover)}
.pnl-table tbody tr:last-child td{border-bottom:0}
.pnl-table .w-check{width:44px;padding-inline-end:0}
.pnl-table .w-act{width:56px;text-align:end}
.pnl-table th.is-sort{color:var(--text-primary)}
.pnl-table--compact .pnl-table td{padding:6px 16px}
.pnl-table--compact .pnl-table th{padding:8px 16px}
.pnl-table th[aria-sort]{cursor:pointer;user-select:none}
.pnl-table th[aria-sort]::after{content:"\f0dc";font-family:FontAwesome;font-size:10px;margin-inline-start:6px;opacity:.5}
.pnl-table th[aria-sort=ascending]::after{content:"\f0de";opacity:1;color:var(--accent-text)}
.pnl-table th[aria-sort=descending]::after{content:"\f0dd";opacity:1;color:var(--accent-text)}
.pnl-table th[aria-sort=ascending],.pnl-table th[aria-sort=descending]{color:var(--text-primary)}
.pnl-table tbody tr.is-selected td{background:var(--accent-pill)}
.pnl-table tbody tr.is-selected td:first-child{box-shadow:inset 3px 0 0 var(--accent-edge)}
[dir=rtl] .pnl-table tbody tr.is-selected td:first-child{box-shadow:inset -3px 0 0 var(--accent-edge)}
.pnl-table input[type=checkbox]{width:18px;height:18px;accent-color:var(--accent);cursor:pointer}
.pnl-table .pnl-skel{height:14px}
.pnl-table td.is-num,.pnl-table th.is-num{text-align:end;font-variant-numeric:tabular-nums}
/* the id column of a grid (laravel-admin names it column-id) is as wide as its number, never a share of the table; the start edge, so it reads right in RTL too */
@media (min-width:721px){.pnl-table th.column-id,.pnl-table td.column-id{width:1%;min-width:4rem;white-space:nowrap;text-align:start}}
.pnl-table--stack tr.is-selected{background:var(--accent-pill)}
@media (max-width:720px) {
  .pnl-table--stack thead{display:none}
  .pnl-table--stack,.pnl-table--stack tbody,.pnl-table--stack tr,.pnl-table--stack td{display:block;width:100%}
  .pnl-table--stack tr{position:relative;padding:12px 16px;border-bottom:1px solid var(--border)}
  .pnl-table--stack tbody tr:last-child{border-bottom:0}
  .pnl-table--stack td{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:6px 0;border:0}
  .pnl-table--stack tbody tr:hover td{background:none}
  .pnl-table--stack td[data-label]::before{content:attr(data-label);flex:0 0 auto;white-space:nowrap;font-size:var(--fs-xs);color:var(--text-secondary)}
  .pnl-table--stack td[data-label]{min-width:0}
  .pnl-table--stack td[data-label]>*{min-width:0;overflow-wrap:anywhere;text-align:end}
  .pnl-table--stack td.w-act .pnl-pop>button{width:var(--ctl-h);height:var(--ctl-h)}
  .pnl-table--stack td.w-check,.pnl-table--stack td.cell-id{display:none}
  .pnl-table--stack td.cell-user{padding:0 44px 8px 0}
  [dir=rtl] .pnl-table--stack td.cell-user{padding:0 0 8px 44px}
  .pnl-table--stack td.w-act{position:absolute;top:8px;inset-inline-end:8px;width:auto;padding:0}
  .pnl-table--stack td.w-check{display:flex;position:absolute;top:22px;inset-inline-end:60px;width:auto;padding:0}
  .pnl-table--stack td.cell-user{padding:0 100px 8px 0}
  [dir=rtl] .pnl-table--stack td.cell-user{padding:0 0 8px 100px}
  .pnl-table--stack tbody tr.is-selected td{background:none}
  .pnl-table--stack tbody tr.is-selected{background:var(--accent-pill);box-shadow:inset 3px 0 0 var(--accent-edge)}
  [dir=rtl] .pnl-table--stack tbody tr.is-selected{box-shadow:inset -3px 0 0 var(--accent-edge)}
  .pnl-table--stack tbody tr.is-selected td:first-child{box-shadow:none}
  .pnl-table--stack .pnl-btn--icon.pnl-btn--sm{width:44px;height:44px}
}
</style>
