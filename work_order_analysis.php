<?php
date_default_timezone_set('Asia/Kolkata');

include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";
require_once "./config/wo_analysis_functions.php";

// Session messages
$alert_message = isset($_SESSION['alert_message']) ? htmlspecialchars($_SESSION['alert_message']) : '';
$alert_type = isset($_SESSION['alert_type']) ? $_SESSION['alert_type'] : '';
unset($_SESSION['alert_message'], $_SESSION['alert_type']);

// Filters. No work_order_id = Level 1 (portfolio); work_order_id = Level 2 (one work order).
$filters = [
    'client_id' => isset($_GET['client_id']) ? intval($_GET['client_id']) : '',
    'site_id'   => isset($_GET['site_id']) ? intval($_GET['site_id']) : '',
    'from_date' => $_GET['from_date'] ?? '',
    'to_date'   => $_GET['to_date'] ?? '',
    'status'    => isset($_GET['status'], wo_status_labels()[$_GET['status']]) ? $_GET['status'] : '',
    'view'      => isset($_GET['view'], wo_view_labels()[$_GET['view']]) ? $_GET['view'] : '',   // dashboard "View all" lists
];
require_once "./config/date_range.php"; [$filters['from_date'], $filters['to_date']] = report_date_range($filters['from_date'], $filters['to_date']);  // valid dates only, reversed range swapped
$work_order_id = isset($_GET['work_order_id']) ? intval($_GET['work_order_id']) : 0;

$detail = $work_order_id ? wo_detail($conn, $work_order_id) : null;
$is_detail = $detail !== null;
if (!$is_detail) {
    // Load without the status filter so every status tab can show its count, then narrow.
    $all_rows = wo_portfolio($conn, array_merge($filters, ['status' => '']));
    $status_counts = array_count_values(array_column($all_rows, 'status'));
    $rows = $filters['status'] === '' ? $all_rows : array_values(array_filter($all_rows, fn($r) => $r['status'] === $filters['status']));
    $totals = wo_portfolio_totals($rows);
    // Once a site is chosen every row has the same client/site - show it once above the table instead.
    $show_party = !($filters['client_id'] && $filters['site_id']);

    // Pagination
    $per_page  = in_array((int)($_GET['per_page'] ?? 0), [25, 50, 100]) ? (int)$_GET['per_page'] : 25;
    $total_rows = count($rows);
    $total_pages = max(1, (int)ceil($total_rows / $per_page));
    $page   = max(1, min((int)($_GET['page'] ?? 1), $total_pages));
    $offset = ($page - 1) * $per_page;
    $paged_rows = array_slice($rows, $offset, $per_page);
}

// Chart data (drawn by Chart.js from this JSON - no calculations in the browser).
if ($is_detail) {
    $chart_data = ['type' => 'stage'] + wo_chart_stage_billing($detail);
} else {
    $chart_data = ['type' => 'portfolio'] + wo_chart_portfolio($rows);
    $chart_data['links'] = array_map(function ($id) use ($filters) {
        return $id === null ? null : 'work_order_analysis.php?' . http_build_query(array_merge(array_filter($filters, fn($v) => $v !== '' && $v !== 0), ['work_order_id' => $id]));
    }, $chart_data['ids']);
    if (!$show_party) {
        $chart_data['sub'] = array_fill(0, count($chart_data['labels']), ''); // client/site already shown above
    }
}
$chart_has_data = array_sum($chart_data['billed']) + array_sum($chart_data['ready']) + array_sum($chart_data['not_done']) > 0;
$chart_height = 70 + 40 * count($chart_data['labels']);

// Query string of the portfolio filters, carried into drill-down links and back again.
$portfolio_query = http_build_query(array_filter($filters, fn($v) => $v !== '' && $v !== 0));

$status_labels = wo_status_labels();
$status_badge = [
    'not_started'       => 'secondary',
    'running'           => 'primary',
    'dispatch_complete' => 'info',
    'site_complete'     => 'warning',
    'fully_billed'      => 'success',
];

/** Centered % cell with a thin progress bar, or a grey dash when not applicable. */
function an_pct_cell($p, $cls = '')
{
    if ($p === null) {
        return "<td class='tc na {$cls}'>—</td>";
    }
    $w = max(0, min(100, $p));
    return "<td class='tc {$cls}'>" . number_format($p, 1) . "%<div class='pbar'><span style='width:{$w}%'></span></div></td>";
}

/**
 * Stacked labelled mini progress bars for one group of tracks ('dispatch' or 'site'),
 * e.g. Frame ▓▓▓░ 90%. A track that isn't contracted shows its label with "—".
 */
function an_mini_bars(array $tracks, $group)
{
    $html = '';
    foreach (wo_tracks() as $track => $def) {
        if ($def['group'] !== $group) {
            continue;
        }
        $p = $tracks[$track] ?? null;
        if ($p === null) {
            $html .= "<div class='mini na'><span class='mini-lbl'>{$def['label']}</span><span class='mini-bar'></span><span class='mini-val'>—</span></div>";
            continue;
        }
        $w = max(0, min(100, $p));
        $done = $p >= 99.95 ? ' done' : '';
        $html .= "<div class='mini mini-{$group}{$done}'><span class='mini-lbl'>{$def['label']}</span>"
            . "<span class='mini-bar'><i style='width:{$w}%'></i></span><span class='mini-val'>" . number_format($p, 0) . "%</span></div>";
    }
    return $html;
}

/** A single bar with its % above it (used for Billed %). */
function an_bar_block($p, $group)
{
    if ($p === null) {
        return "<div class='tc na'>—</div>";
    }
    $w = max(0, min(100, $p));
    return "<div class='bar-block mini-{$group}'><div class='bar-val'>" . number_format($p, 1) . "%</div>"
        . "<span class='mini-bar'><i style='width:{$w}%'></i></span></div>";
}

/** Right-aligned number cell, or a grey dash for null. */
function an_num_cell($text, $cls = '')
{
    return $text === null ? "<td class='tc na {$cls}'>—</td>" : "<td class='tr {$cls}'>{$text}</td>";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Work Order Analysis</title>
    <?php include "./plugins/header_links.php"; ?>
    <!-- Same Chart.js build the dashboard (home.php) uses -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
    <style>
        body { margin: 0; }

        /* ---------- Charts ---------- */
        .chart-head { display: flex; justify-content: space-between; align-items: baseline; flex-wrap: wrap; gap: 6px; }
        .chart-sub { font-size: 12.5px; color: #6c757d; margin: 2px 0 8px; }
        .chart-actions { display: flex; gap: 14px; font-size: 13px; }
        .chart-actions a, .chart-actions button { color: #507596; font-weight: 600; text-decoration: none; background: none; border: 0; padding: 0; }
        .chart-actions a:hover, .chart-actions button:hover { text-decoration: underline; }
        .chart-box { position: relative; width: 100%; }
        .chart-empty { padding: 28px 0; text-align: center; color: #6c757d; font-size: 14px; }

        /* ---------- Filter bar (same as the summary reports) ---------- */
        .filter-table { width: 100%; border-collapse: collapse; border: 1px solid #dee2e6; }
        .filter-table td { padding: 4px 8px; vertical-align: middle; border: 1px solid #dee2e6; }
        .filter-table .label-cell { width: 1%; background-color: #f1f3f5; font-weight: 600; font-size: 15px; white-space: nowrap; }
        .filter-table .form-control, .filter-table .form-select { padding: 5px 9px; font-size: 15px; height: auto; }
        .date-range-wrap { display: flex; align-items: center; gap: 4px; }
        .date-range-wrap input { flex: 1; min-width: 0; }

        /* ---------- KPI strip ---------- */
        .kpi-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin-bottom: 14px; }
        .kpi { background: #fff; border: 1px solid #dee2e6; border-left: 4px solid #507596; border-radius: 6px; padding: 8px 12px; }
        .kpi .kpi-label { font-size: 12px; font-weight: 600; text-transform: uppercase; color: #6c757d; letter-spacing: .03em; }
        .kpi .kpi-value { font-size: 20px; font-weight: 700; color: #212529; }
        .kpi.k-order { border-left-color: #6ea8fe; }
        .kpi.k-disp  { border-left-color: #e08a8f; }
        .kpi.k-site  { border-left-color: #7cc4a0; }
        .kpi.k-bill  { border-left-color: #a15c1f; }
        .kpi.k-ready { border-left-color: #198754; background: #f1faf4; }

        /* ---------- Analysis tables ---------- */
        .an-table { width: 100%; border-collapse: collapse; font-size: 13.5px; margin-bottom: 0; }
        .an-table th, .an-table td { border: 1px solid #c9ced6; padding: 5px 7px; vertical-align: middle; }
        .an-table thead th { background-color: #507596; color: #fff; text-transform: uppercase; font-size: 12.5px; text-align: center; white-space: nowrap; position: sticky; top: 0; z-index: 2; }
        .an-table thead tr:nth-child(2) th { top: 29px; }
        .an-table thead th.g-id    { background-color: #8a92a0; }
        .an-table thead th.g-order { background-color: #6ea8fe; }
        .an-table thead th.g-disp  { background-color: #e08a8f; }
        .an-table thead th.g-site  { background-color: #7cc4a0; }
        .an-table thead th.g-bill  { background-color: #a15c1f; }
        .an-table thead th.g-kg    { background-color: #fde5cc; color: #6b3f12; }
        .an-table td.c-order { background-color: #e7f0ff; }
        .an-table td.c-disp  { background-color: #fcebec; }
        .an-table td.c-site  { background-color: #e6f4ec; }
        .an-table td.c-bill  { background-color: #fdf3e8; }
        .an-table td.c-kg    { background-color: #fef3e8; }
        .an-table tbody tr:hover td { filter: brightness(0.96); }
        .an-table .total-row td { background-color: #e0e0e0 !important; font-weight: 700; }
        .tl { text-align: left !important; }
        .tc { text-align: center !important; }
        .tr { text-align: right !important; white-space: nowrap; }
        .na { color: #adb5bd; }
        .strong { font-weight: 700; }
        .pbar { height: 4px; background: #e9ecef; border-radius: 2px; margin-top: 3px; overflow: hidden; }
        .pbar span { display: block; height: 100%; background: #507596; }
        .table-scroll { max-height: 70vh; overflow: auto; }
        .section-title { font-size: 15px; font-weight: 700; color: #507596; text-transform: uppercase; margin: 0 0 8px; letter-spacing: .03em; }
        .an-link { color: #0d6efd; text-decoration: none; font-weight: 600; }
        .an-link:hover { text-decoration: underline; }
        .clickable { cursor: pointer; color: #0d6efd; }
        .clickable:hover { text-decoration: underline; }

        /* ---------- Level 2 header card ---------- */
        .info-table { width: 100%; border-collapse: collapse; font-size: 14px; }
        .info-table td { border: 1px solid #dee2e6; padding: 5px 9px; }
        .info-table .lbl { background: #f1f3f5; font-weight: 600; white-space: nowrap; width: 1%; }
        /* Values here can be long (e.g. the Billing Terms list) - let them wrap instead of
           inheriting .tr's nowrap, which pushed the table past the card edge. */
        .info-table td.tr { white-space: normal; overflow-wrap: anywhere; }
        .nav-tabs .nav-link { font-weight: 600; font-size: 14px; }

        /* ---------- Portfolio ---------- */
        .portfolio-table td { padding: 8px 9px; }
        .portfolio-table thead th { position: static; }
        .sub-text { font-size: 12px; color: #6c757d; font-weight: 400; margin-top: 1px; }
        .context-line { font-size: 14px; }
        .mini { display: grid; grid-template-columns: 66px 1fr 36px; align-items: center; gap: 6px; font-size: 12px; line-height: 1.5; }
        .mini-lbl { color: #495057; }
        .mini-val { text-align: right; font-weight: 600; }
        .mini-bar { display: block; height: 6px; background: rgba(0,0,0,.08); border-radius: 3px; overflow: hidden; }
        .mini-bar i { display: block; height: 100%; border-radius: 3px; }
        .mini-dispatch .mini-bar i { background: #c9545c; }
        .mini-site .mini-bar i     { background: #3f9b6e; }
        .mini-bill .mini-bar i     { background: #a15c1f; }
        .mini.done .mini-val { color: #198754; }
        .mini.na .mini-lbl, .mini.na .mini-val { color: #adb5bd; }
        .bar-block .bar-val { text-align: right; font-weight: 600; font-size: 13px; margin-bottom: 3px; }
        .status-tabs { display: flex; flex-wrap: wrap; gap: 6px; }
        .status-tab { display: inline-flex; align-items: center; gap: 6px; padding: 4px 12px; border: 1px solid #ced4da; border-radius: 16px; font-size: 13px; font-weight: 600; color: #495057; text-decoration: none; background: #fff; }
        .status-tab .cnt { background: #e9ecef; border-radius: 10px; padding: 0 7px; font-size: 12px; }
        .status-tab:hover { background: #f1f3f5; color: #212529; }
        .status-tab.active { background: #507596; border-color: #507596; color: #fff; }
        .status-tab.active .cnt { background: rgba(255,255,255,.25); color: #fff; }
        .view-chip { display: inline-flex; align-items: center; gap: 8px; padding: 4px 12px; border: 1px solid #b6d4c4; border-radius: 16px; background: #eef8f2; font-size: 13px; color: #212529; }
        .view-chip a { color: #6c757d; text-decoration: none; }
        .view-chip a:hover { color: #dc3545; }
        .status-tab.st-secondary { border-left: 4px solid #6c757d; }
        .status-tab.st-primary   { border-left: 4px solid #0d6efd; }
        .status-tab.st-info      { border-left: 4px solid #0dcaf0; }
        .status-tab.st-warning   { border-left: 4px solid #ffc107; }
        .status-tab.st-success   { border-left: 4px solid #198754; }

        /* ---------- Challan / bill lists ---------- */
        .list-table td { padding: 7px 9px; }
        .nowrap { white-space: nowrap; }
        .grp-row td { font-weight: 700; text-transform: uppercase; font-size: 12.5px; letter-spacing: .04em; padding: 6px 10px !important; }
        .grp-row .grp-count { font-weight: 500; text-transform: none; letter-spacing: 0; }
        .grp-disp td  { background-color: #f6d5d7 !important; color: #8a2f36; }
        .grp-glass td { background-color: #d6e4ff !important; color: #1d4e9e; }
        .grp-site td  { background-color: #d3ecdf !important; color: #1e6b45; }
        .grp-other td { background-color: #e9ecef !important; color: #495057; }
        .sub-row td { background-color: #f8f9fa !important; font-weight: 600; font-size: 12.5px; color: #495057; }
        .chip { display: inline-block; padding: 1px 8px; margin: 1px 3px 1px 0; border: 1px solid; border-radius: 10px; font-size: 12px; font-weight: 600; white-space: nowrap; text-decoration: none; }
        a.chip:hover { filter: brightness(0.93); }
        .chip-bill  { border-color: #198754; color: #146c43; background: #e8f5ee; }
        .chip-term  { border-color: #a15c1f; color: #6b3f12; background: #fdf3e8; }
        .chip-disp  { border-color: #e08a8f; color: #8a2f36; background: #fcebec; }
        .chip-glass { border-color: #6ea8fe; color: #1d4e9e; background: #e7f0ff; }
        .chip-site  { border-color: #7cc4a0; color: #1e6b45; background: #e6f4ec; }
        .chip-other { border-color: #adb5bd; color: #495057; background: #f1f3f5; }

        /* ---------- Pagination ---------- */
        .row-count-label { font-size: 13px; color: #6c757d; }
        .pagination-bar { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; }
        .pag-left, .pag-right { display: flex; align-items: center; gap: 4px; font-size: 13px; }
        .pag-btn { display: inline-block; padding: 3px 9px; border: 1px solid #ced4da; border-radius: 4px; font-size: 13px; font-weight: 600; color: #495057; text-decoration: none; background: #fff; line-height: 1.5; }
        .pag-btn:hover:not(.active):not(.disabled) { background: #f1f3f5; color: #212529; }
        .pag-btn.active { background: #507596; border-color: #507596; color: #fff; }
        .pag-btn.disabled { color: #adb5bd; border-color: #e9ecef; pointer-events: none; }

        /* Focus / full-screen mode: hides the sidebar so the tables get full width */
        body.wo-full-screen .app-sidebar { display: none !important; }
        body.wo-full-screen .app-main { margin-left: 0 !important; }
        body.wo-full-screen .app-header { margin-left: 0 !important; }
    </style>
</head>
<body class="layout-fixed sidebar-expand-lg sidebar-mini bg-body-tertiary">
    <div class="app-wrapper">
        <?php include "./includes/sidebar.php"; ?>
        <?php include "./includes/navbar.php"; ?>

        <main class="app-main pt-2">
            <div class="app-content pt-3">
                <div class="container-fluid">
                    <?php if ($alert_message): ?>
                        <div class="alert alert-<?php echo $alert_type; ?> alert-dismissible fade show" role="alert">
                            <?php echo $alert_message; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>

<?php if (!$is_detail): ?>
                    <!-- ======================= LEVEL 1 : PORTFOLIO ======================= -->
                    <?php if ($work_order_id): ?>
                        <div class="alert alert-warning py-2">Work order not found. Showing all work orders.</div>
                    <?php endif; ?>
                    <div class="card mb-3">
                        <div class="card-body">
                            <form method="GET" action="" id="reportFilterForm">
                                <?php if ($filters['view']): ?><input type="hidden" name="view" value="<?php echo htmlspecialchars($filters['view']); ?>"><?php endif; ?>
                                <table class="filter-table mb-2">
                                    <colgroup>
                                        <col style="width:12%"><col style="width:38%"><col style="width:12%"><col style="width:38%">
                                    </colgroup>
                                    <tbody>
                                        <tr>
                                            <td class="label-cell">Client</td>
                                            <td>
                                                <select class="form-select" name="client_id" id="client_id">
                                                    <option value="">All Clients</option>
                                                    <?php
                                                    $client_result = $conn->query("SELECT client_id, name FROM client_master ORDER BY name");
                                                    while ($c = $client_result->fetch_assoc()) {
                                                        $sel = $filters['client_id'] == $c['client_id'] ? 'selected' : '';
                                                        echo "<option value='{$c['client_id']}' {$sel}>" . htmlspecialchars($c['name']) . "</option>";
                                                    }
                                                    ?>
                                                </select>
                                            </td>
                                            <td class="label-cell">W.O. Date</td>
                                            <td>
                                                <div class="date-range-wrap">
                                                    <input type="date" class="form-control" name="from_date" value="<?php echo htmlspecialchars($filters['from_date']); ?>">
                                                    <span>&ndash;</span>
                                                    <input type="date" class="form-control" name="to_date" value="<?php echo htmlspecialchars($filters['to_date']); ?>">
                                                </div>
                                            </td>
                                        </tr>
                                        <tr>
                                            <td class="label-cell">Site</td>
                                            <td>
                                                <select class="form-select" name="site_id" id="site_id">
                                                    <option value="">All Sites</option>
                                                </select>
                                            </td>
                                            <td class="label-cell">Status</td>
                                            <td>
                                                <select class="form-select" name="status">
                                                    <option value="">All</option>
                                                    <?php foreach ($status_labels as $key => $label): ?>
                                                        <option value="<?php echo $key; ?>" <?php echo $filters['status'] === $key ? 'selected' : ''; ?>><?php echo $label; ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                                <div class="d-flex justify-content-end gap-2">
                                    <a href="work_order_analysis.php" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-rotate-left"></i> Reset</a>
                                    <button type="button" class="btn btn-sm btn-primary js-print"><i class="fa-solid fa-print"></i> Print</button>
                                    <button type="button" class="btn btn-sm btn-outline-success js-excel"><i class="fa-solid fa-file-excel"></i> Export to Excel</button>
                                    <button type="submit" class="btn btn-sm btn-success"><i class="fa-solid fa-search"></i> Search</button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <div class="kpi-row">
                        <div class="kpi"><div class="kpi-label">Work Orders</div><div class="kpi-value"><?php echo $totals['count']; ?></div></div>
                        <div class="kpi k-order"><div class="kpi-label">Order Value ₹</div><div class="kpi-value"><?php echo wo_money($totals['value']); ?></div></div>
                        <div class="kpi k-bill"><div class="kpi-label">Billed ₹ (Stages)</div><div class="kpi-value"><?php echo wo_money($totals['billed']); ?></div></div>
                        <div class="kpi k-bill"><div class="kpi-label">Pending Billing ₹</div><div class="kpi-value"><?php echo wo_money($totals['pending']); ?></div></div>
                        <div class="kpi k-disp"><div class="kpi-label">Dispatch</div><div class="kpi-value"><?php echo wo_pct_text($totals['dispatch_pct']); ?></div></div>
                        <div class="kpi k-site"><div class="kpi-label">Site Work</div><div class="kpi-value"><?php echo wo_pct_text($totals['site_pct']); ?></div></div>
                    </div>

                    <!-- Chart: billing position per work order (Billed | Ready to Bill | Not Yet Done) -->
                    <div class="card mb-3">
                        <div class="card-body">
                            <div class="chart-head">
                                <p class="section-title mb-0">Billing Position by Work Order</p>
                                <div class="chart-actions">
                                    <a href="#portfolioTable">View as table</a>
                                    <button type="button" data-bs-toggle="collapse" data-bs-target="#chartCollapse" aria-expanded="true">Hide chart</button>
                                </div>
                            </div>
                            <div class="collapse show" id="chartCollapse">
                                <div class="chart-sub">Largest pending first<?php echo count($rows) > 10 ? ' · top 10, the rest grouped as Others' : ''; ?> · click a bar to open that work order</div>
                                <?php if ($chart_has_data): ?>
                                    <div class="chart-box" style="height: <?php echo $chart_height; ?>px;">
                                        <canvas id="analysisChart" role="img" aria-label="Stacked bar chart of billed, ready to bill and not yet done value for each work order. The same figures are in the table below."></canvas>
                                    </div>
                                <?php else: ?>
                                    <div class="chart-empty">No order value to chart for these filters.</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="card" id="portfolioTable">
                        <div class="card-body">
                            <!-- Row count label -->
                            <?php
                                $from_r = $total_rows ? $offset + 1 : 0;
                                $to_r   = min($offset + $per_page, $total_rows);
                            ?>
                            <div class="row-count-label mb-2">
                                Showing <?php echo $from_r; ?>–<?php echo $to_r; ?> of <?php echo $total_rows; ?> work order<?php echo $total_rows === 1 ? '' : 's'; ?>
                            </div>

                            <?php if ($filters['view']): ?>
                                <?php $no_view = http_build_query(array_filter(array_diff_key($filters, ['view' => 1]), fn($v) => $v !== '' && $v !== 0)); ?>
                                <div class="mb-2">
                                    <span class="view-chip">Showing: <b><?php echo htmlspecialchars(wo_view_labels()[$filters['view']]); ?></b>
                                        <a href="work_order_analysis.php<?php echo $no_view ? '?' . htmlspecialchars($no_view) : ''; ?>" title="Show all work orders" aria-label="Show all work orders"><i class="fa-solid fa-xmark"></i></a></span>
                                </div>
                            <?php endif; ?>

                            <!-- Status tabs: counts across the current client/site/date filters; click to narrow the list -->
                            <div class="status-tabs mb-3">
                                <?php $base = array_filter(array_diff_key($filters, ['status' => 1, 'page' => 1, 'per_page' => 1]), fn($v) => $v !== '' && $v !== 0); ?>
                                <a href="work_order_analysis.php<?php echo $base ? '?' . htmlspecialchars(http_build_query($base)) : ''; ?>" class="status-tab <?php echo $filters['status'] === '' ? 'active' : ''; ?>">
                                    All <span class="cnt"><?php echo count($all_rows); ?></span>
                                </a>
                                <?php foreach ($status_labels as $key => $label): ?>
                                    <?php if (empty($status_counts[$key])) continue; ?>
                                    <a href="work_order_analysis.php?<?php echo htmlspecialchars(http_build_query(array_merge($base, ['status' => $key]))); ?>"
                                       class="status-tab st-<?php echo $status_badge[$key]; ?> <?php echo $filters['status'] === $key ? 'active' : ''; ?>">
                                        <?php echo $label; ?> <span class="cnt"><?php echo $status_counts[$key]; ?></span>
                                    </a>
                                <?php endforeach; ?>
                            </div>

                            <?php if (!$show_party && !empty($rows)): ?>
                                <div class="context-line mb-2">
                                    <i class="fa-solid fa-building text-muted"></i> <b><?php echo htmlspecialchars($rows[0]['client_name'] ?? ''); ?></b>
                                    <span class="text-muted mx-1">›</span>
                                    <i class="fa-solid fa-location-dot text-muted"></i> <?php echo htmlspecialchars($rows[0]['site_name'] ?? ''); ?>
                                </div>
                            <?php endif; ?>

                            <div class="table-responsive">
                                <table class="an-table portfolio-table">
                                    <thead>
                                        <tr>
                                            <th class="g-id" style="width:40px;">#</th>
                                            <th class="g-id">Work Order</th>
                                            <?php if ($show_party): ?><th class="g-id">Client / Site</th><?php endif; ?>
                                            <th class="g-order">Sets</th>
                                            <th class="g-order">Order ₹</th>
                                            <th class="g-disp" style="min-width:170px;">Dispatch</th>
                                            <th class="g-site" style="min-width:170px;">Site Work</th>
                                            <th class="g-bill">Billed ₹</th>
                                            <th class="g-bill">Pending ₹</th>
                                            <th class="g-bill" style="min-width:110px;">Billed</th>
                                            <th class="g-bill">Last Bill</th>
                                            <th class="g-id">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $col_count = $show_party ? 12 : 11; ?>
                                        <?php if (empty($rows)): ?>
                                            <tr><td colspan="<?php echo $col_count; ?>" class="tc py-3">No work orders match the filters.</td></tr>
                                        <?php endif; ?>
                                        <?php foreach ($paged_rows as $i => $r): ?>
                                            <?php $link = 'work_order_analysis.php?' . http_build_query(array_merge(array_filter($filters, fn($v) => $v !== '' && $v !== 0), ['work_order_id' => $r['work_order_id']])); ?>
                                            <tr>
                                                <td class="tc"><?php echo $offset + $i + 1; ?></td>
                                                <td class="tl nowrap">
                                                    <a class="an-link" href="<?php echo htmlspecialchars($link); ?>"><?php echo htmlspecialchars($r['work_order_no']); ?> ▸</a>
                                                    <div class="sub-text"><?php echo wo_date($r['work_order_date']); ?> · <?php echo $r['items']; ?> item<?php echo $r['items'] == 1 ? '' : 's'; ?></div>
                                                </td>
                                                <?php if ($show_party): ?>
                                                    <td class="tl">
                                                        <div class="fw-semibold"><?php echo htmlspecialchars($r['client_name'] ?? ''); ?></div>
                                                        <div class="sub-text"><?php echo htmlspecialchars($r['site_name'] ?? ''); ?></div>
                                                    </td>
                                                <?php endif; ?>
                                                <td class="tr c-order"><?php echo wo_qty($r['sets']); ?></td>
                                                <td class="tr c-order strong"><?php echo wo_money($r['value']); ?></td>
                                                <td class="c-disp"><?php echo an_mini_bars($r['tracks'], 'dispatch'); ?></td>
                                                <td class="c-site"><?php echo an_mini_bars($r['tracks'], 'site'); ?></td>
                                                <td class="tr c-bill"><?php echo wo_money($r['billed']); ?></td>
                                                <td class="tr c-bill strong"><?php echo wo_money($r['pending']); ?></td>
                                                <td class="c-bill"><?php echo an_bar_block($r['billed_pct'], 'bill'); ?></td>
                                                <td class="tc c-bill nowrap"><?php echo $r['last_bill_date'] ? wo_date($r['last_bill_date']) . '<div class="sub-text">' . $r['bills'] . ' bill' . ($r['bills'] == 1 ? '' : 's') . '</div>' : '<span class="na">No bills</span>'; ?></td>
                                                <td class="tc nowrap"><span class="badge text-bg-<?php echo $status_badge[$r['status']]; ?>"><?php echo $status_labels[$r['status']]; ?></span></td>
                                            </tr>
                                        <?php endforeach; ?>
                                        <?php if (!empty($rows)): ?>
                                            <tr class="total-row">
                                                <td colspan="<?php echo $show_party ? 3 : 2; ?>" class="tl">TOTAL · <?php echo $totals['count']; ?> work order<?php echo $totals['count'] == 1 ? '' : 's'; ?></td>
                                                <td class="tr"><?php echo wo_qty($totals['sets']); ?></td>
                                                <td class="tr"><?php echo wo_money($totals['value']); ?></td>
                                                <td><?php echo an_mini_bars($totals['tracks'], 'dispatch'); ?></td>
                                                <td><?php echo an_mini_bars($totals['tracks'], 'site'); ?></td>
                                                <td class="tr"><?php echo wo_money($totals['billed']); ?></td>
                                                <td class="tr"><?php echo wo_money($totals['pending']); ?></td>
                                                <td><?php echo an_bar_block($totals['billed_pct'], 'bill'); ?></td>
                                                <td colspan="2"></td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                            <div class="text-muted mt-2" style="font-size:12px;">
                                Bars show done ÷ contracted sets per stage; "—" = stage not contracted on the work order.
                                Billed / Pending ₹ are basic (pre-GST) stage values; bill taxable totals also include charges / discounts.
                            </div>

                            <!-- Pagination controls -->
                            <?php if ($total_pages > 1 || $per_page !== 25): ?>
                            <?php
                                $pag_base = array_filter(array_merge($filters, $per_page !== 25 ? ['per_page' => $per_page] : []), fn($v) => $v !== '' && $v !== 0);
                                $pag_link = fn($p) => 'work_order_analysis.php?' . http_build_query(array_merge($pag_base, ['page' => $p]));
                            ?>
                            <div class="pagination-bar mt-3">
                                <div class="pag-left">
                                    <?php if ($page > 1): ?>
                                        <a class="pag-btn" href="<?php echo htmlspecialchars($pag_link(1)); ?>">«</a>
                                        <a class="pag-btn" href="<?php echo htmlspecialchars($pag_link($page - 1)); ?>">‹</a>
                                    <?php else: ?>
                                        <span class="pag-btn disabled">«</span>
                                        <span class="pag-btn disabled">‹</span>
                                    <?php endif; ?>
                                    <?php
                                        $start = max(1, $page - 2);
                                        $end   = min($total_pages, $page + 2);
                                        for ($p = $start; $p <= $end; $p++):
                                    ?>
                                        <a class="pag-btn <?php echo $p === $page ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($pag_link($p)); ?>"><?php echo $p; ?></a>
                                    <?php endfor; ?>
                                    <?php if ($page < $total_pages): ?>
                                        <a class="pag-btn" href="<?php echo htmlspecialchars($pag_link($page + 1)); ?>">›</a>
                                        <a class="pag-btn" href="<?php echo htmlspecialchars($pag_link($total_pages)); ?>">»</a>
                                    <?php else: ?>
                                        <span class="pag-btn disabled">›</span>
                                        <span class="pag-btn disabled">»</span>
                                    <?php endif; ?>
                                </div>
                                <div class="pag-right">
                                    Rows per page:
                                    <?php foreach ([25, 50, 100] as $pp): ?>
                                        <?php $pp_link = 'work_order_analysis.php?' . http_build_query(array_filter(array_merge($filters, ['per_page' => $pp]), fn($v) => $v !== '' && $v !== 0)); ?>
                                        <a class="pag-btn <?php echo $pp === $per_page ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($pp_link); ?>"><?php echo $pp; ?></a>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

<?php else: ?>
                    <!-- ======================= LEVEL 2 : SINGLE WORK ORDER ======================= -->
                    <?php
                    $h = $detail['header'];
                    $ht = $h['totals'];
                    $kpi = $detail['kpi'];
                    $matrix_terms = $detail['matrix_terms'];
                    $contracted = $detail['contracted'];
                    $windows = $detail['windows'];
                    ?>
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <a href="work_order_analysis.php<?php echo $portfolio_query ? '?' . htmlspecialchars($portfolio_query) : ''; ?>" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left"></i> Back to portfolio</a>
                        <div class="d-flex gap-2">
                            <a href="work_order_details.php?id=<?php echo $work_order_id; ?>" class="btn btn-sm btn-outline-primary" target="_blank"><i class="fa-regular fa-file-lines"></i> Open Work Order</a>
                            <button type="button" class="btn btn-sm btn-primary js-print"><i class="fa-solid fa-print"></i> Print</button>
                            <button type="button" class="btn btn-sm btn-outline-success js-excel"><i class="fa-solid fa-file-excel"></i> Export to Excel</button>
                        </div>
                    </div>

                    <!-- A. Header card -->
                    <div class="card mb-3">
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-lg-6">
                                    <table class="info-table">
                                        <tr><td class="lbl">W.O. No / Date</td><td><b><?php echo htmlspecialchars($h['work_order_no']); ?></b> &nbsp;/&nbsp; <?php echo wo_date($h['work_order_date']); ?>
                                            <span class="badge text-bg-<?php echo $status_badge[$kpi['status']]; ?> ms-2"><?php echo $status_labels[$kpi['status']]; ?></span></td></tr>
                                        <?php if (!empty($h['revised_work_order_no1']) || !empty($h['revised_work_order_no2'])): ?>
                                            <tr><td class="lbl">Revised</td><td>
                                                <?php if (!empty($h['revised_work_order_no1'])) echo htmlspecialchars($h['revised_work_order_no1']) . ' / ' . wo_date($h['revised_work_order_date']); ?>
                                                <?php if (!empty($h['revised_work_order_no2'])) echo ' &nbsp;·&nbsp; ' . htmlspecialchars($h['revised_work_order_no2']) . ' / ' . wo_date($h['revised_work_order_date2']); ?>
                                            </td></tr>
                                        <?php endif; ?>
                                        <tr><td class="lbl">Client</td><td><?php echo htmlspecialchars($h['client_name'] ?? ''); ?></td></tr>
                                        <tr><td class="lbl">Site</td><td><?php echo htmlspecialchars($h['site_name'] ?? ''); ?></td></tr>
                                        <tr><td class="lbl">Bill Header</td><td><?php echo htmlspecialchars($h['bill_header'] ?? ''); ?></td></tr>
                                        <tr><td class="lbl">Notes</td><td><?php echo htmlspecialchars($h['work_order_notes'] ?? ''); ?></td></tr>
                                    </table>
                                </div>
                                <div class="col-lg-6">
                                    <table class="info-table">
                                        <tr><td class="lbl">Items / Sets</td><td class="tr"><?php echo $ht['items']; ?> items &nbsp;/&nbsp; <?php echo wo_qty($ht['sets']); ?> sets</td></tr>
                                        <tr><td class="lbl">Area</td><td class="tr"><?php echo number_format($ht['area'], 2); ?> sqft</td></tr>
                                        <tr><td class="lbl">Aluminium Weight</td><td class="tr"><?php echo wo_kg($ht['kg_ordered']); ?> kg ordered &nbsp;/&nbsp; <?php echo wo_kg($ht['kg_delivered']); ?> kg delivered</td></tr>
                                        <tr><td class="lbl">Basic Value (Items)</td><td class="tr"><b>₹ <?php echo wo_money($ht['value']); ?></b></td></tr>
                                        <tr><td class="lbl">Charges / Discounts</td><td class="tr">₹ <?php echo wo_money($ht['charges']); ?></td></tr>
                                        <tr><td class="lbl">Billing Terms</td><td class="tr"><?php echo htmlspecialchars(implode(' · ', array_map(fn($p) => $p['short_form'] . ' ' . rtrim(rtrim(number_format($p['pct'], 2), '0'), '.') . '%', $detail['pipeline']))); ?></td></tr>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- B. KPI strip -->
                    <div class="kpi-row">
                        <div class="kpi k-order"><div class="kpi-label">Order ₹</div><div class="kpi-value"><?php echo wo_money($kpi['order_value']); ?></div></div>
                        <div class="kpi k-bill"><div class="kpi-label">Billed ₹</div><div class="kpi-value"><?php echo wo_money($kpi['billed']); ?></div></div>
                        <div class="kpi k-bill"><div class="kpi-label">Pending ₹</div><div class="kpi-value"><?php echo wo_money($kpi['pending']); ?></div></div>
                        <div class="kpi k-bill"><div class="kpi-label">Billed %</div><div class="kpi-value"><?php echo wo_pct_text($kpi['billed_pct']); ?></div></div>
                        <div class="kpi k-disp"><div class="kpi-label">Dispatch</div><div class="kpi-value"><?php echo wo_pct_text($kpi['dispatch_pct']); ?></div></div>
                        <div class="kpi k-site"><div class="kpi-label">Site Work</div><div class="kpi-value"><?php echo wo_pct_text($kpi['site_pct']); ?></div></div>
                        <div class="kpi k-ready"><div class="kpi-label">Ready to Bill ₹</div><div class="kpi-value"><?php echo wo_money($kpi['ready_val']); ?></div></div>
                    </div>

                    <!-- Chart: billing position per stage (Billed | Ready to Bill | Not Yet Done) -->
                    <div class="card mb-3">
                        <div class="card-body">
                            <div class="chart-head">
                                <p class="section-title mb-0">Billing Position by Stage</p>
                                <div class="chart-actions">
                                    <a href="#stagePipeline">View as table</a>
                                    <button type="button" data-bs-toggle="collapse" data-bs-target="#chartCollapse" aria-expanded="true">Hide chart</button>
                                </div>
                            </div>
                            <div class="collapse show" id="chartCollapse">
                                <div class="chart-sub">Each bar is that stage's share of the order value · <b>Ready to Bill</b> is done on challans but not yet billed</div>
                                <?php if ($chart_has_data): ?>
                                    <div class="chart-box" style="height: <?php echo $chart_height; ?>px;">
                                        <canvas id="analysisChart" role="img" aria-label="Stacked bar chart of billed, ready to bill and not yet done value for each billing stage. The same figures are in the Stage Pipeline table below."></canvas>
                                    </div>
                                <?php else: ?>
                                    <div class="chart-empty">No billing stages with value on this work order.</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- C. Stage pipeline -->
                    <div class="card mb-3" id="stagePipeline">
                        <div class="card-body">
                            <p class="section-title">Stage Pipeline — Order → Challan → Bill</p>
                            <div class="table-responsive">
                                <table class="an-table">
                                    <thead>
                                        <tr>
                                            <th class="g-id" colspan="3">Billing Term</th>
                                            <th class="g-order" colspan="2">Order</th>
                                            <th class="g-disp" colspan="2">Challans (Sets)</th>
                                            <th class="g-bill" colspan="5">Billing</th>
                                        </tr>
                                        <tr>
                                            <th class="g-id">Term</th>
                                            <th class="g-id">Challan Type</th>
                                            <th class="g-id">Term %</th>
                                            <th class="g-order">Entitlement ₹</th>
                                            <th class="g-order">Sets</th>
                                            <th class="g-disp">Done</th>
                                            <th class="g-disp">Pending</th>
                                            <th class="g-bill">Billed Sets</th>
                                            <th class="g-bill">Ready to Bill</th>
                                            <th class="g-bill">Billed ₹</th>
                                            <th class="g-bill">Pending ₹</th>
                                            <th class="g-bill">Progress</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($detail['pipeline'])): ?>
                                            <tr><td colspan="12" class="tc py-3">No billing terms on this work order.</td></tr>
                                        <?php endif; ?>
                                        <?php foreach ($detail['pipeline'] as $p): ?>
                                            <?php $site_cls = $p['related_to'] === 'SITE WORK' ? 'c-site' : 'c-disp'; ?>
                                            <tr>
                                                <td class="tl"><b><?php echo htmlspecialchars($p['short_form']); ?></b><br><small class="text-muted"><?php echo htmlspecialchars($p['term']); ?></small></td>
                                                <td class="tl"><?php echo htmlspecialchars($p['challan_for'] ?? ''); ?></td>
                                                <td class="tc"><?php echo rtrim(rtrim(number_format($p['pct'], 2), '0'), '.'); ?>%</td>
                                                <td class="tr c-order"><?php echo wo_money($p['entitlement']); ?></td>
                                                <td class="tr c-order"><?php echo wo_qty($p['order_sets']); ?></td>
                                                <?php echo an_num_cell($p['done'] === null ? null : wo_qty($p['done']), $site_cls); ?>
                                                <?php echo an_num_cell($p['pending'] === null ? null : wo_qty($p['pending']), $site_cls); ?>
                                                <td class="tr c-bill"><?php echo wo_qty($p['billed_sets']); ?></td>
                                                <?php echo an_num_cell($p['ready_sets'] === null ? null : '<b>' . wo_qty($p['ready_sets']) . '</b>', 'c-bill'); ?>
                                                <td class="tr c-bill"><?php echo wo_money($p['billed_val']); ?></td>
                                                <?php if ($p['folded']): ?>
                                                    <td class="tc na c-bill" title="Included in FRAMES / SHUTTERS pending">incl.</td>
                                                <?php else: ?>
                                                    <td class="tr c-bill"><?php echo wo_money($p['pending_val']); ?></td>
                                                <?php endif; ?>
                                                <?php echo an_pct_cell($p['progress'], 'c-bill'); ?>
                                            </tr>
                                        <?php endforeach; ?>
                                        <?php if (!empty($detail['pipeline'])): ?>
                                            <tr class="total-row">
                                                <td colspan="2" class="tl">TOTAL</td>
                                                <td class="tc"><?php echo rtrim(rtrim(number_format($detail['totals']['pct'], 2), '0'), '.'); ?>%</td>
                                                <td class="tr"><?php echo wo_money($detail['totals']['entitlement']); ?></td>
                                                <td colspan="5"></td>
                                                <td class="tr"><?php echo wo_money($detail['totals']['billed_val']); ?></td>
                                                <td class="tr"><?php echo wo_money($detail['totals']['pending_val']); ?></td>
                                                <?php echo an_pct_cell($kpi['billed_pct']); ?>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                            <div class="text-muted mt-2" style="font-size:12px;">
                                <b>Ready to Bill</b> = sets done on challans but not yet billed under that term. Billed ₹ is the value saved on the bills; Pending ₹ follows the Pending Value report.
                            </div>
                        </div>
                    </div>

                    <!-- D. Window matrix -->
                    <div class="card mb-3">
                        <div class="card-body">
                            <p class="section-title">Window Matrix</p>
                            <ul class="nav nav-tabs mb-2" role="tablist">
                                <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-work" type="button">Work Progress</button></li>
                                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-bqty" type="button">Billed Qty</button></li>
                                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-bval" type="button">Billed / Pending ₹</button></li>
                                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-kg" type="button">Weight</button></li>
                            </ul>
                            <?php
                            // Identity columns shared by every tab.
                            $id_head = '<th class="g-id" rowspan="2">No.</th><th class="g-id" rowspan="2">W.No.</th><th class="g-id" rowspan="2">W × H</th>'
                                . '<th class="g-id" rowspan="2">Description</th><th class="g-order" rowspan="2">Rate</th><th class="g-order" rowspan="2">Qty</th>';
                            $id_cells = function ($n, $w) {
                                return "<td class='tc'>{$n}</td><td class='tl'>" . htmlspecialchars($w['window_no']) . "</td>"
                                    . "<td class='tc' style='white-space:nowrap'>" . htmlspecialchars($w['width']) . " × " . htmlspecialchars($w['height']) . "</td>"
                                    . "<td class='tl'>" . htmlspecialchars($w['description']) . "</td>"
                                    . "<td class='tr c-order'>" . wo_money($w['unit_rate']) . "</td><td class='tr c-order'>" . wo_qty($w['quantity']) . "</td>";
                            };
                            $sum_qty = array_sum(array_map(fn($w) => (float)$w['quantity'], $windows));
                            ?>
                            <div class="tab-content">
                                <!-- D1 Work progress -->
                                <div class="tab-pane fade show active" id="tab-work">
                                    <div class="table-responsive table-scroll">
                                        <table class="an-table">
                                            <thead>
                                                <tr>
                                                    <?php echo $id_head; ?>
                                                    <?php foreach (wo_tracks() as $track => $def): ?>
                                                        <th class="<?php echo $def['group'] === 'dispatch' ? 'g-disp' : 'g-site'; ?>" colspan="2"><?php echo $def['label']; ?></th>
                                                    <?php endforeach; ?>
                                                </tr>
                                                <tr>
                                                    <?php foreach (wo_tracks() as $track => $def): ?>
                                                        <?php $g = $def['group'] === 'dispatch' ? 'g-disp' : 'g-site'; ?>
                                                        <th class="<?php echo $g; ?>"><?php echo $def['group'] === 'dispatch' ? 'Dlvd.' : 'Done'; ?></th>
                                                        <th class="<?php echo $g; ?>">Pend.</th>
                                                    <?php endforeach; ?>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php $n = 0; $tsum = []; ?>
                                                <?php foreach ($windows as $w): ?>
                                                    <tr>
                                                        <?php echo $id_cells(++$n, $w); ?>
                                                        <?php foreach (wo_tracks() as $track => $def): ?>
                                                            <?php
                                                            $cls = $def['group'] === 'dispatch' ? 'c-disp' : 'c-site';
                                                            $tsum[$track]['d'] = ($tsum[$track]['d'] ?? 0) + (float)$w[$track . '_dispatched'];
                                                            $tsum[$track]['p'] = ($tsum[$track]['p'] ?? 0) + (float)$w[$track . '_pending'];
                                                            if (empty($contracted[$track])) {
                                                                echo "<td class='tc na {$cls}'>—</td><td class='tc na {$cls}'>—</td>";
                                                            } else {
                                                                echo "<td class='tr {$cls}'>" . wo_qty($w[$track . '_dispatched']) . "</td><td class='tr {$cls}'>" . wo_qty($w[$track . '_pending']) . "</td>";
                                                            }
                                                            ?>
                                                        <?php endforeach; ?>
                                                    </tr>
                                                <?php endforeach; ?>
                                                <tr class="total-row">
                                                    <td colspan="5" class="tl">TOTAL</td>
                                                    <td class="tr"><?php echo wo_qty($sum_qty); ?></td>
                                                    <?php foreach (wo_tracks() as $track => $def): ?>
                                                        <?php if (empty($contracted[$track])): ?>
                                                            <td class="tc na">—</td><td class="tc na">—</td>
                                                        <?php else: ?>
                                                            <td class="tr"><?php echo wo_qty($tsum[$track]['d'] ?? 0); ?></td><td class="tr"><?php echo wo_qty($tsum[$track]['p'] ?? 0); ?></td>
                                                        <?php endif; ?>
                                                    <?php endforeach; ?>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                <!-- D2 Billed qty -->
                                <div class="tab-pane fade" id="tab-bqty">
                                    <div class="table-responsive table-scroll">
                                        <table class="an-table">
                                            <thead>
                                                <tr>
                                                    <?php echo $id_head; ?>
                                                    <th class="g-bill" colspan="<?php echo max(1, count($matrix_terms)); ?>">Billed Sets per Term</th>
                                                </tr>
                                                <tr>
                                                    <?php foreach ($matrix_terms as $t): ?>
                                                        <th class="g-bill"><?php echo htmlspecialchars($t['short_form']); ?></th>
                                                    <?php endforeach; ?>
                                                    <?php if (empty($matrix_terms)): ?><th class="g-bill">—</th><?php endif; ?>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php
                                                $n = 0;
                                                $qsum = [];
                                                $alu_ids = array_diff(array_keys($detail['terms']), array_keys($matrix_terms));
                                                ?>
                                                <?php foreach ($windows as $w): ?>
                                                    <tr>
                                                        <?php echo $id_cells(++$n, $w); ?>
                                                        <?php foreach ($matrix_terms as $tid => $t): ?>
                                                            <?php
                                                            $q = $w['billed_qty'][$tid] ?? 0;
                                                            $qsum[$tid] = ($qsum[$tid] ?? 0) + $q;
                                                            $ids = in_array($t['short_upper'], ['FRAMES', 'SHUTTERS'], true) && $alu_ids ? implode(',', array_merge([$tid], $alu_ids)) : $tid;
                                                            ?>
                                                            <?php if ($q > 0): ?>
                                                                <td class="tr c-bill"><span class="clickable" data-billing-terms-ids="<?php echo $ids; ?>" data-window-id="<?php echo (int)$w['work_order_detail_id']; ?>"><?php echo wo_qty($q); ?></span></td>
                                                            <?php else: ?>
                                                                <td class="tr c-bill">0</td>
                                                            <?php endif; ?>
                                                        <?php endforeach; ?>
                                                        <?php if (empty($matrix_terms)): ?><td class="tc na">—</td><?php endif; ?>
                                                    </tr>
                                                <?php endforeach; ?>
                                                <tr class="total-row">
                                                    <td colspan="5" class="tl">TOTAL</td>
                                                    <td class="tr"><?php echo wo_qty($sum_qty); ?></td>
                                                    <?php foreach ($matrix_terms as $tid => $t): ?>
                                                        <td class="tr"><?php echo wo_qty($qsum[$tid] ?? 0); ?></td>
                                                    <?php endforeach; ?>
                                                    <?php if (empty($matrix_terms)): ?><td></td><?php endif; ?>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                    <div class="text-muted mt-1" style="font-size:12px;">Click a billed quantity to see the bills behind it.</div>
                                </div>

                                <!-- D3 Billed / pending value -->
                                <div class="tab-pane fade" id="tab-bval">
                                    <div class="table-responsive table-scroll">
                                        <table class="an-table">
                                            <thead>
                                                <tr>
                                                    <?php echo $id_head; ?>
                                                    <th class="g-order" rowspan="2">Value ₹</th>
                                                    <?php foreach ($matrix_terms as $t): ?>
                                                        <th class="g-bill" colspan="2"><?php echo htmlspecialchars($t['short_form']); ?></th>
                                                    <?php endforeach; ?>
                                                    <th class="g-id" colspan="2">Total</th>
                                                </tr>
                                                <tr>
                                                    <?php foreach ($matrix_terms as $t): ?>
                                                        <th class="g-bill">Billed</th><th class="g-bill">Pending</th>
                                                    <?php endforeach; ?>
                                                    <th class="g-id">Billed</th><th class="g-id">Pending</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php $n = 0; $vsum = []; $sum_value = 0; $gb = 0; $gp = 0; ?>
                                                <?php foreach ($windows as $w): ?>
                                                    <?php $val = (float)$w['quantity'] * (float)$w['unit_rate']; $sum_value += $val; $rb = 0; $rp = 0; ?>
                                                    <tr>
                                                        <?php echo $id_cells(++$n, $w); ?>
                                                        <td class="tr c-order"><?php echo wo_money($val); ?></td>
                                                        <?php foreach ($matrix_terms as $tid => $t): ?>
                                                            <?php
                                                            $b = $w['billed_val'][$tid] ?? 0;
                                                            $p = $w['pending_val'][$tid] ?? 0;
                                                            $rb += $b; $rp += $p;
                                                            $vsum[$tid]['b'] = ($vsum[$tid]['b'] ?? 0) + $b;
                                                            $vsum[$tid]['p'] = ($vsum[$tid]['p'] ?? 0) + $p;
                                                            ?>
                                                            <td class="tr c-bill"><?php echo wo_money($b); ?></td>
                                                            <td class="tr"><?php echo wo_money($p); ?></td>
                                                        <?php endforeach; ?>
                                                        <?php $gb += $rb; $gp += $rp; ?>
                                                        <td class="tr strong c-bill"><?php echo wo_money($rb); ?></td>
                                                        <td class="tr strong"><?php echo wo_money($rp); ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                                <tr class="total-row">
                                                    <td colspan="5" class="tl">TOTAL</td>
                                                    <td class="tr"><?php echo wo_qty($sum_qty); ?></td>
                                                    <td class="tr"><?php echo wo_money($sum_value); ?></td>
                                                    <?php foreach ($matrix_terms as $tid => $t): ?>
                                                        <td class="tr"><?php echo wo_money($vsum[$tid]['b'] ?? 0); ?></td>
                                                        <td class="tr"><?php echo wo_money($vsum[$tid]['p'] ?? 0); ?></td>
                                                    <?php endforeach; ?>
                                                    <td class="tr"><?php echo wo_money($gb); ?></td>
                                                    <td class="tr"><?php echo wo_money($gp); ?></td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                <!-- D4 Weight -->
                                <div class="tab-pane fade" id="tab-kg">
                                    <div class="table-responsive table-scroll">
                                        <table class="an-table">
                                            <thead>
                                                <tr>
                                                    <?php echo $id_head; ?>
                                                    <th class="g-kg" colspan="4">Aluminium Weight (kg)</th>
                                                </tr>
                                                <tr>
                                                    <th class="g-kg">kg / Set</th><th class="g-kg">Ordered</th><th class="g-kg">Delivered</th><th class="g-kg">Pending</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php $n = 0; ?>
                                                <?php foreach ($windows as $w): ?>
                                                    <tr>
                                                        <?php echo $id_cells(++$n, $w); ?>
                                                        <td class="tr c-kg"><?php echo wo_kg($w['frame_shutter']); ?></td>
                                                        <td class="tr c-kg"><?php echo wo_kg($w['kg_ordered']); ?></td>
                                                        <td class="tr c-kg"><?php echo wo_kg($w['kg_delivered']); ?></td>
                                                        <td class="tr c-kg strong"><?php echo wo_kg($w['kg_pending']); ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                                <tr class="total-row">
                                                    <td colspan="5" class="tl">TOTAL</td>
                                                    <td class="tr"><?php echo wo_qty($sum_qty); ?></td>
                                                    <td></td>
                                                    <td class="tr"><?php echo wo_kg($ht['kg_ordered']); ?></td>
                                                    <td class="tr"><?php echo wo_kg($ht['kg_delivered']); ?></td>
                                                    <td class="tr"><?php echo wo_kg(array_sum(array_column($windows, 'kg_pending'))); ?></td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                    <div class="text-muted mt-1" style="font-size:12px;">Delivered kg is summed from Materials challans across every version of the window, as in the Weight Consumption report.</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <?php
                    $groups = wo_challan_groups();
                    $challans_by_group = [];
                    foreach ($detail['challans'] as $c) {
                        $g = isset($groups[$c['challan_related_to']]) ? $c['challan_related_to'] : 'OTHERS';
                        $challans_by_group[$g][] = $c;
                    }
                    $billed_count = count(array_filter($detail['challans'], fn($c) => !empty($c['bills'])));
                    $pending_count = count($detail['challans']) - $billed_count;
                    ?>
                    <!-- E. Challans: full width, grouped by challan type, each traced to its bill(s) -->
                    <div class="card mb-3">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                                <p class="section-title mb-0">Challans (<?php echo count($detail['challans']); ?>)</p>
                                <?php if (!empty($detail['challans'])): ?>
                                    <div>
                                        <span class="badge text-bg-success">Billed: <?php echo $billed_count; ?></span>
                                        <span class="badge text-bg-warning">Not Billed: <?php echo $pending_count; ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="table-responsive">
                                <table class="an-table list-table">
                                    <thead>
                                        <tr>
                                            <th style="width:45px;">#</th>
                                            <th>Challan No</th>
                                            <th>Date</th>
                                            <th>Challan Type</th>
                                            <th>Sets</th>
                                            <th>kg</th>
                                            <th>sqft</th>
                                            <th>Billing Status</th>
                                            <th>Billed In</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($detail['challans'])): ?>
                                            <tr><td colspan="9" class="tc py-3">No challans yet.</td></tr>
                                        <?php endif; ?>
                                        <?php $n = 0; $cs = ['sets' => 0, 'kg' => 0, 'sqft' => 0]; ?>
                                        <?php foreach ($groups as $gkey => $g): ?>
                                            <?php if (empty($challans_by_group[$gkey])) continue; ?>
                                            <?php $is_mat = $gkey === 'MATERIALS'; $gs = ['sets' => 0, 'kg' => 0, 'sqft' => 0]; ?>
                                            <tr class="grp-row grp-<?php echo $g['cls']; ?>">
                                                <td colspan="9"><?php echo $g['label']; ?> <span class="grp-count">· <?php echo count($challans_by_group[$gkey]); ?> challan<?php echo count($challans_by_group[$gkey]) > 1 ? 's' : ''; ?></span></td>
                                            </tr>
                                            <?php foreach ($challans_by_group[$gkey] as $c): ?>
                                                <?php
                                                $kg = $is_mat ? (float)$c['grand_total_frame_shutter_qty'] : 0;
                                                $gs['sets'] += (float)$c['total_this_challan'];
                                                $gs['kg'] += $kg;
                                                $gs['sqft'] += (float)$c['grand_total_area_sqft'];
                                                ?>
                                                <tr>
                                                    <td class="tc"><?php echo ++$n; ?></td>
                                                    <td class="tl nowrap"><a class="an-link" href="<?php echo wo_challan_link($c); ?>" target="_blank"><?php echo htmlspecialchars($c['challan_no']); ?></a></td>
                                                    <td class="tc nowrap"><?php echo wo_date($c['challan_date']); ?></td>
                                                    <td class="tl"><?php echo htmlspecialchars($c['challan_for'] ?? ''); ?></td>
                                                    <td class="tr"><?php echo wo_qty($c['total_this_challan']); ?></td>
                                                    <?php echo an_num_cell($is_mat ? wo_kg($kg) : null); ?>
                                                    <td class="tr"><?php echo number_format((float)$c['grand_total_area_sqft'], 2); ?></td>
                                                    <td class="tc">
                                                        <?php if (!empty($c['bills'])): ?>
                                                            <span class="badge text-bg-success"><i class="fa-solid fa-check"></i> Billed</span>
                                                        <?php else: ?>
                                                            <span class="badge text-bg-warning"><i class="fa-regular fa-clock"></i> Not Billed</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="tl">
                                                        <?php foreach ($c['bills'] as $bl): ?>
                                                            <a class="chip chip-bill" href="wo_bill_details.php?id=<?php echo $bl['bill_entry_id']; ?>" target="_blank"><?php echo htmlspecialchars($bl['bill_no']); ?></a>
                                                        <?php endforeach; ?>
                                                        <?php if (empty($c['bills'])): ?><span class="na">—</span><?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                            <tr class="sub-row">
                                                <td colspan="4" class="tr">Subtotal · <?php echo $g['label']; ?></td>
                                                <td class="tr"><?php echo wo_qty($gs['sets']); ?></td>
                                                <?php echo an_num_cell($is_mat ? wo_kg($gs['kg']) : null); ?>
                                                <td class="tr"><?php echo number_format($gs['sqft'], 2); ?></td>
                                                <td colspan="2"></td>
                                            </tr>
                                            <?php foreach ($gs as $k => $v) $cs[$k] += $v; ?>
                                        <?php endforeach; ?>
                                        <?php if (!empty($detail['challans'])): ?>
                                            <tr class="total-row">
                                                <td colspan="4" class="tr">TOTAL</td>
                                                <td class="tr"><?php echo wo_qty($cs['sets']); ?></td>
                                                <td class="tr"><?php echo wo_kg($cs['kg']); ?></td>
                                                <td class="tr"><?php echo number_format($cs['sqft'], 2); ?></td>
                                                <td colspan="2"></td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                            <div class="text-muted mt-1" style="font-size:12px;">Sets are per challan type — a combined Frames &amp; Shutters challan counts once here. kg applies to Materials challans only.</div>
                        </div>
                    </div>

                    <?php
                    // Only show IGST / UTGST columns when some bill actually carries them.
                    $tax_cols = ['cgst_value' => 'CGST', 'sgst_value' => 'SGST', 'igst_value' => 'IGST', 'utgst_value' => 'UTGST'];
                    foreach (['igst_value', 'utgst_value'] as $k) {
                        if (array_sum(array_map(fn($b) => (float)$b[$k], $detail['bills'])) == 0) {
                            unset($tax_cols[$k]);
                        }
                    }
                    $bill_cols = 6 + count($tax_cols);
                    ?>
                    <!-- F. Bills: full width, with the stages and challans each bill covers -->
                    <div class="card mb-3">
                        <div class="card-body">
                            <p class="section-title">Bills (<?php echo count($detail['bills']); ?>)</p>
                            <div class="table-responsive">
                                <table class="an-table list-table">
                                    <thead>
                                        <tr>
                                            <th style="width:45px;">#</th>
                                            <th>Bill No</th>
                                            <th>Date</th>
                                            <th>Stages Billed</th>
                                            <th>Challans Covered</th>
                                            <th>Taxable ₹</th>
                                            <?php foreach ($tax_cols as $label): ?><th><?php echo $label; ?> ₹</th><?php endforeach; ?>
                                            <th>Bill Value ₹</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($detail['bills'])): ?>
                                            <tr><td colspan="<?php echo $bill_cols + 1; ?>" class="tc py-3">No bills yet.</td></tr>
                                        <?php endif; ?>
                                        <?php $n = 0; $bs = array_fill_keys(array_merge(['taxable_value_for_gst', 'bill_value'], array_keys($tax_cols)), 0); ?>
                                        <?php foreach ($detail['bills'] as $b): ?>
                                            <?php foreach ($bs as $k => $v) $bs[$k] += (float)$b[$k]; ?>
                                            <tr>
                                                <td class="tc"><?php echo ++$n; ?></td>
                                                <td class="tl nowrap"><a class="an-link" href="wo_bill_details.php?id=<?php echo (int)$b['bill_entry_id']; ?>" target="_blank"><?php echo htmlspecialchars($b['bill_no']); ?></a></td>
                                                <td class="tc nowrap"><?php echo wo_date($b['bill_date']); ?></td>
                                                <td class="tl">
                                                    <?php foreach (array_filter(array_map('trim', explode(',', (string)$b['terms_billed']))) as $term): ?>
                                                        <span class="chip chip-term"><?php echo htmlspecialchars($term); ?></span>
                                                    <?php endforeach; ?>
                                                </td>
                                                <td class="tl">
                                                    <?php foreach ($b['challans'] as $bc): ?>
                                                        <?php $gcls = $groups[$bc['challan_related_to']]['cls'] ?? 'other'; ?>
                                                        <a class="chip chip-<?php echo $gcls; ?>" href="<?php echo wo_challan_link($bc); ?>" target="_blank" title="<?php echo htmlspecialchars($bc['challan_for']); ?>"><?php echo htmlspecialchars($bc['challan_no']); ?></a>
                                                    <?php endforeach; ?>
                                                    <?php if (empty($b['challans'])): ?><span class="na">—</span><?php endif; ?>
                                                </td>
                                                <td class="tr c-bill"><?php echo wo_money($b['taxable_value_for_gst']); ?></td>
                                                <?php foreach ($tax_cols as $k => $label): ?><td class="tr"><?php echo wo_money($b[$k]); ?></td><?php endforeach; ?>
                                                <td class="tr strong"><?php echo wo_money($b['bill_value']); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                        <?php if (!empty($detail['bills'])): ?>
                                            <tr class="total-row">
                                                <td colspan="5" class="tr">TOTAL</td>
                                                <td class="tr"><?php echo wo_money($bs['taxable_value_for_gst']); ?></td>
                                                <?php foreach ($tax_cols as $k => $label): ?><td class="tr"><?php echo wo_money($bs[$k]); ?></td><?php endforeach; ?>
                                                <td class="tr"><?php echo wo_money($bs['bill_value']); ?></td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>

                            <?php if (!empty($detail['charges'])): ?>
                                <p class="section-title mt-4">Additional Charges / Discounts</p>
                                <div class="table-responsive">
                                    <table class="an-table list-table" style="max-width: 900px;">
                                        <thead><tr><th style="width:45px;">#</th><th>Type</th><th>Description</th><th>Amount ₹</th><th>Billed In</th></tr></thead>
                                        <tbody>
                                            <?php $n = 0; $ch_total = 0; ?>
                                            <?php foreach ($detail['charges'] as $ch): ?>
                                                <?php $ch_total += (float)$ch['total_amount']; ?>
                                                <tr>
                                                    <td class="tc"><?php echo ++$n; ?></td>
                                                    <td class="tc"><span class="badge text-bg-<?php echo $ch['row_type'] === 'DISCOUNT' ? 'danger' : 'secondary'; ?>"><?php echo $ch['row_type'] === 'DISCOUNT' ? 'Discount' : 'Charge'; ?></span></td>
                                                    <td class="tl"><?php echo htmlspecialchars($ch['description'] ?? ''); ?></td>
                                                    <td class="tr <?php echo (float)$ch['total_amount'] < 0 ? 'text-danger' : ''; ?>"><?php echo wo_money($ch['total_amount']); ?></td>
                                                    <td class="tl">
                                                        <?php if ($ch['bill_no']): ?>
                                                            <a class="chip chip-bill" href="wo_bill_details.php?id=<?php echo (int)$ch['billed_bill_entry_id']; ?>" target="_blank"><?php echo htmlspecialchars($ch['bill_no']); ?></a>
                                                        <?php else: ?>
                                                            <span class="badge text-bg-warning">Not Billed</span>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                            <tr class="total-row">
                                                <td colspan="3" class="tr">NET</td>
                                                <td class="tr"><?php echo wo_money($ch_total); ?></td>
                                                <td></td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Bill details modal (billed qty drill-down) -->
                    <div class="modal fade" id="billModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">Bill Details</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <table class="table table-bordered mb-0">
                                        <thead><tr><th>Bill No</th><th>Bill Date</th><th class="text-end">Quantity</th></tr></thead>
                                        <tbody id="bill-details"></tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
<?php endif; ?>
                </div>
            </div>
        </main>
        <?php include "./includes/footer.php"; ?>
        <?php include "./plugins/footer_links.php"; ?>
        <script type="application/json" id="chartData"><?php echo json_encode($chart_data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
        <script src="./includes/wo_charts.js?v=<?= filemtime(__DIR__ . '/includes/wo_charts.js') ?>"></script>
        <script>
            // ---------- Billing position chart (both levels) - drawn by the shared includes/wo_charts.js ----------
            WOCharts.renderStackedBar(document.getElementById('analysisChart'), JSON.parse(document.getElementById('chartData').textContent));
            WOCharts.bindCollapseToggle('#chartCollapse');

            // Remember chart collapse state across page loads (pagination, filters).
            (function() {
                const KEY = 'wo_chart_collapsed';
                const el = document.getElementById('chartCollapse');
                if (!el) return;
                try {
                    if (localStorage.getItem(KEY) === '1') {
                        el.classList.remove('show');
                        const btn = document.querySelector('[data-bs-target="#chartCollapse"]');
                        if (btn) btn.textContent = 'Show chart';
                    }
                } catch(e) {}
                el.addEventListener('hidden.bs.collapse', function(e) {
                    if (e.target !== el) return;
                    try { localStorage.setItem(KEY, '1'); } catch(e) {}
                });
                el.addEventListener('shown.bs.collapse', function(e) {
                    if (e.target !== el) return;
                    try { localStorage.removeItem(KEY); } catch(e) {}
                });
            })();

            $(document).ready(function() {
                setTimeout(() => $('.alert-dismissible').alert('close'), 5000);

                // ---------- Focus / full-screen mode (hides sidebar) ----------

                // Print / Excel reuse the current filters (and work_order_id on Level 2).
                $('.js-print').on('click', function() {
                    window.open('work_order_analysis_print.php' + window.location.search, '_blank');
                });
                $('.js-excel').on('click', function() {
                    window.open('work_order_analysis_excel.php' + window.location.search, '_blank');
                });

                // ---------- Client -> Site cascade (portfolio filters, both optional) ----------
                const selectedSite = '<?php echo (int)$filters['site_id']; ?>';
                function loadSites(clientId) {
                    $('#site_id').html('<option value="">All Sites</option>');
                    if (!clientId) return;
                    $.ajax({
                        url: 'get_sites.php',
                        type: 'POST',
                        data: { client_id: clientId },
                        dataType: 'json',
                        success: function(data) {
                            data.forEach(site => {
                                $('#site_id').append($('<option>', { value: site.site_id, text: site.site_name, selected: String(site.site_id) === selectedSite }));
                            });
                        }
                    });
                }
                $('#client_id').on('change', function() { loadSites($(this).val()); });
                if ($('#client_id').length) loadSites($('#client_id').val());

                // ---------- Billed qty drill-down ----------
                $(document).on('click', '.clickable[data-billing-terms-ids]', function() {
                    $.ajax({
                        url: 'get_challan_details_for_bill_summary.php',
                        type: 'POST',
                        data: {
                            billing_terms_ids: $(this).data('billing-terms-ids'),
                            window_detail_id: $(this).data('window-id'),
                            work_order_id: <?php echo (int)$work_order_id; ?>
                        },
                        dataType: 'json',
                        success: function(data) {
                            let html = '';
                            if (data.length > 0) {
                                data.forEach(item => {
                                    html += '<tr><td>' + $('<div>').text(item.bill_no).html() + '</td><td>' + $('<div>').text(item.bill_date).html() + '</td><td class="text-end">' + $('<div>').text(item.quantity).html() + '</td></tr>';
                                });
                            } else {
                                html = '<tr><td colspan="3">No bill details found.</td></tr>';
                            }
                            $('#bill-details').html(html);
                            $('#billModal').modal('show');
                        },
                        error: function() {
                            $('#bill-details').html('<tr><td colspan="3">Error loading bill details.</td></tr>');
                            $('#billModal').modal('show');
                        }
                    });
                });
            });
        </script>
    </div>
</body>
</html>
