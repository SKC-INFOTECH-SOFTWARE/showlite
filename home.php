<?php
date_default_timezone_set('Asia/Kolkata');

include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";
require_once "./config/dashboard_functions.php";

// ---------- Filters: one bar scopes the whole dashboard ----------
$client_id = isset($_GET['client_id']) ? intval($_GET['client_id']) : 0;
$period = dash_period($_GET);
$fy_label = dash_fy(date('Y-m-d'))['label'];

// ---------- Data (all pre-GST; open book matches W.O. Analysis) ----------
$book = dash_open_book($conn, $client_id);
$flow = dash_flow($conn, $period, $client_id);
$monthly = dash_monthly_billing($conn, $period, $client_id);
$attention = dash_attention($conn, $book['open']);
$recent = dash_recent($conn, $client_id);

$position = wo_chart_portfolio($book['open'], 8);
$analysis_base = 'work_order_analysis.php' . ($client_id ? '?client_id=' . $client_id : '');
$position['links'] = array_map(fn($id) => $id === null ? null : 'work_order_analysis.php?' . http_build_query(array_filter(['client_id' => $client_id, 'work_order_id' => $id])), $position['ids']);
$chart_data = ['monthly' => $monthly, 'position' => $position];
$monthly_has_data = array_sum($monthly['wo']) + array_sum($monthly['direct']) + array_sum($monthly['scrap']) > 0;
$position_has_data = array_sum($position['billed']) + array_sum($position['ready']) + array_sum($position['not_done']) > 0;
// At least as tall as the Monthly Billing chart beside it, so the two cards line up.
$position_height = max(300, 70 + 40 * count($position['labels']));

/** URL for a period button, keeping the client filter. */
function dash_period_url($key, $client_id)
{
    return 'home.php?' . http_build_query(array_filter(['period' => $key, 'client_id' => $client_id]));
}

$client_name = '';
$clients = $conn->query("SELECT client_id, name FROM client_master ORDER BY name")->fetch_all(MYSQLI_ASSOC);
foreach ($clients as $c) {
    if ((int)$c['client_id'] === $client_id) {
        $client_name = $c['name'];
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
  <title>ShowLite - Home</title>
  <?php include "./plugins/header_links.php"; ?>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap">
  <style>
    :root {
      --dash-ink: #0f1b2a;
      --dash-ink-soft: #5b6b7d;
      --dash-ink-faint: #93a1b0;
      --dash-ground: #f3f6f9;
      --dash-surface: #ffffff;
      --dash-border: #e5eaf0;
      --dash-accent: #507596;
      --dash-accent-soft: #eaf0f5;
      --dash-shadow: 0 1px 2px rgba(15, 27, 42, 0.04), 0 8px 24px -12px rgba(15, 27, 42, 0.12);
    }
    .app-main, .app-content { background: var(--dash-ground); }
    .app-content { padding-top: 20px; padding-bottom: 8px; }
    .dash-font { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; }

    /* ---------- A. Filter bar: title left, period + client right, one line ---------- */
    .dash-filter { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px 20px; margin: 0 0 22px; }
    .dash-filter h4 { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; font-weight: 800; font-size: 22px; color: var(--dash-ink); margin: 0; letter-spacing: -0.01em; line-height: 1.25; }
    .dash-filter .as-of { font-size: 13px; color: var(--dash-ink-faint); font-weight: 500; margin-top: 2px; }
    .filter-controls { display: flex; align-items: center; justify-content: flex-end; flex-wrap: wrap; gap: 10px; margin-left: auto; }
    .seg { display: inline-flex; background: #fff; border: 1px solid var(--dash-border); border-radius: 10px; padding: 3px; }
    .seg a { padding: 5px 12px; border-radius: 7px; font-size: 13px; font-weight: 600; color: var(--dash-ink-soft); text-decoration: none; white-space: nowrap; }
    .seg a:hover { color: var(--dash-ink); background: var(--dash-accent-soft); }
    .seg a.active { background: var(--dash-accent); color: #fff; }
    .filter-controls .form-select, .filter-controls .form-control { font-size: 13px; padding: 5px 10px; border-radius: 8px; border-color: var(--dash-border); }
    /* Bootstrap makes .form-select full width, which pushed it onto its own line */
    .filter-controls .form-select { width: auto; min-width: 220px; max-width: 320px; height: 38px; }
    .seg { height: 38px; align-items: center; }
    .custom-range { display: none; align-items: center; gap: 6px; }
    .custom-range.show { display: inline-flex; }

    /* ---------- B/C. KPI tiles ---------- */
    .tile-section { font-size: 11.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: var(--dash-ink-soft); margin: 0 0 10px; }
    .tile-section span { font-weight: 500; text-transform: none; letter-spacing: 0; color: var(--dash-ink-faint); }
    .tile-row { display: grid; gap: 14px; margin-bottom: 20px; }
    .tile-row.cols-5 { grid-template-columns: repeat(5, 1fr); }
    .tile-row.cols-3 { grid-template-columns: repeat(3, 1fr); }
    .tile { position: relative; background: var(--dash-surface); border: 1px solid var(--dash-border); border-radius: 14px; box-shadow: var(--dash-shadow); padding: 14px 16px 14px 20px; overflow: hidden; display: flex; flex-direction: column; min-width: 0; }
    /* Bottom-align the sub-line (and progress bar) so they sit on one line across a row */
    .tile > .tile-sub { margin-top: auto; padding-top: 4px; }
    .tile > .pbar { margin-top: auto; }
    .tile > .pbar + .tile-sub { margin-top: 0; padding-top: 6px; }
    .tile::before { content: ''; position: absolute; left: 0; top: 0; bottom: 0; width: 4px; background: var(--tile-accent, var(--dash-accent)); }
    .tile-label { font-size: 11.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--dash-ink-soft); }
    .tile-value { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; font-size: 24px; font-weight: 800; color: var(--dash-ink); margin-top: 2px; line-height: 1.2; }
    .tile-value small { font-size: 14px; font-weight: 600; color: var(--dash-ink-soft); }
    .tile-sub { font-size: 12.5px; color: var(--dash-ink-soft); margin-top: 4px; }
    .tile-sub b { color: var(--dash-ink); font-weight: 600; white-space: nowrap; }   /* never split "₹ 1,25,102" */
    .tile a.tile-link { position: absolute; inset: 0; }
    .tile.highlight { background: #f1faf4; border-color: #cbe9d6; }
    .tile .pbar { height: 5px; background: #edf0f3; border-radius: 3px; margin-top: 8px; overflow: hidden; }
    .tile .pbar i { display: block; height: 100%; background: var(--tile-accent); border-radius: 3px; }

    /* ---------- Cards ---------- */
    .dash-card { border: 1px solid var(--dash-border); border-radius: 14px; box-shadow: var(--dash-shadow); background: var(--dash-surface); margin-bottom: 22px; }
    .dash-card .card-header { background: transparent; border-bottom: 1px solid var(--dash-border); border-radius: 14px 14px 0 0 !important; padding: 14px 20px 12px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 6px 12px; }
    /* AdminLTE's clearfix ::after became a third flex item and pushed "View as table" to the middle */
    .dash-card .card-header::after { display: none; }
    .dash-card .card-header .card-actions { margin-left: auto; }
    .dash-card .card-header h5 { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; font-weight: 700; font-size: 15px; color: var(--dash-ink); margin: 0; }
    .dash-card .card-header .hint { font-size: 12.5px; color: var(--dash-ink-faint); }
    .dash-card .card-body { padding: 14px 20px 16px; }
    .card-actions { display: flex; gap: 14px; font-size: 12.5px; }
    .card-actions a, .card-actions button { color: var(--dash-accent); font-weight: 600; text-decoration: none; background: none; border: 0; padding: 0; }
    .card-actions a:hover, .card-actions button:hover { text-decoration: underline; }
    .chart-box { position: relative; width: 100%; }
    .chart-empty { height: 300px; display: flex; align-items: center; justify-content: center; text-align: center; color: var(--dash-ink-faint); font-size: 14px; }
    .chart-row { margin-bottom: 22px; }
    .chart-note { font-size: 12px; color: var(--dash-ink-faint); margin: 8px 0 0; }

    /* ---------- E. Needs attention ---------- */
    .attn-row { display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; margin-bottom: 22px; }
    .attn-card { background: var(--dash-surface); border: 1px solid var(--dash-border); border-radius: 14px; box-shadow: var(--dash-shadow); padding: 14px 16px; display: flex; flex-direction: column; }
    .attn-card h6 { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; font-weight: 700; font-size: 14px; color: var(--dash-ink); margin: 0; display: flex; align-items: center; gap: 8px; }
    .attn-card h6 .cnt { margin-left: auto; font-size: 12px; font-weight: 700; background: var(--dash-accent-soft); color: var(--dash-accent); border-radius: 10px; padding: 1px 9px; }
    .attn-desc { font-size: 12px; color: var(--dash-ink-faint); margin: 3px 0 10px; }
    .attn-item { display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 7px 0; border-top: 1px solid #f0f3f6; }
    .attn-item:first-of-type { border-top: 0; }
    .attn-item .who { min-width: 0; }
    .attn-item .who a { font-weight: 700; font-size: 13px; color: #0d6efd; text-decoration: none; white-space: nowrap; }
    .attn-item .who a:hover { text-decoration: underline; }
    .attn-item .who div { font-size: 12px; color: var(--dash-ink-faint); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .attn-item .amt { text-align: right; font-weight: 700; font-size: 13.5px; color: var(--dash-ink); white-space: nowrap; }
    .attn-item .amt small { display: block; font-weight: 500; font-size: 11.5px; color: var(--dash-ink-faint); }
    .attn-empty { font-size: 13px; color: var(--dash-ink-faint); padding: 14px 0; text-align: center; }
    .attn-card .attn-empty { flex: 1; display: flex; align-items: center; justify-content: center; flex-direction: column; gap: 6px; min-height: 90px; }
    .attn-card .attn-empty i { font-size: 18px; color: #c5ced8; }
    .attn-more { margin-top: auto; padding-top: 8px; font-size: 12.5px; font-weight: 600; }
    .attn-more a { color: var(--dash-accent); text-decoration: none; }
    .attn-more a:hover { text-decoration: underline; }
    .dot { width: 9px; height: 9px; border-radius: 50%; display: inline-block; }

    /* ---------- F. Recent activity ---------- */
    .act-item { display: grid; grid-template-columns: 90px 96px minmax(0, 1fr) minmax(120px, 260px); align-items: center; gap: 14px; padding: 9px 0; border-top: 1px solid #f0f3f6; font-size: 13px; }
    .act-item:first-child { border-top: 0; padding-top: 2px; }
    .act-when { color: var(--dash-ink-soft); white-space: nowrap; font-variant-numeric: tabular-nums; }
    .act-tag { font-size: 11.5px; font-weight: 700; border-radius: 10px; padding: 2px 10px; text-align: center; white-space: nowrap; width: 88px; }
    .act-label { min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .act-tag.k-challan { color: #8a2f36; background: #fcebec; }
    .act-tag.k-bill { color: #1d4e9e; background: #e7f0ff; }
    .act-tag.k-work_order { color: #6b3f12; background: #fdf3e8; }
    .act-label a { font-weight: 700; color: #0d6efd; text-decoration: none; }
    .act-label a:hover { text-decoration: underline; }
    .act-label span { color: var(--dash-ink-faint); margin-left: 6px; }
    .act-client { color: var(--dash-ink-soft); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; text-align: right; }

    .foot-note { font-size: 12px; color: var(--dash-ink-faint); margin: -10px 0 22px; }

    /* Five open-book tiles stay on one row on laptop screens; below that 3 + 2, then 2, then 1 */
    @media (max-width: 1199.98px) {
      .tile-row.cols-5 { grid-template-columns: repeat(6, 1fr); }
      .tile-row.cols-5 > .tile { grid-column: span 2; }
      .tile-row.cols-5 > .tile:nth-child(n+4) { grid-column: span 3; }
    }
    @media (max-width: 991.98px) {
      .tile-row.cols-5, .tile-row.cols-3 { grid-template-columns: repeat(2, 1fr); }
      .tile-row.cols-5 > .tile, .tile-row.cols-5 > .tile:nth-child(n+4) { grid-column: auto; }
      .attn-row { grid-template-columns: 1fr; }
      .act-item { grid-template-columns: 90px minmax(0, 1fr); }
      .act-tag, .act-client { display: none; }
      .dash-filter .filter-controls { margin-left: 0; justify-content: flex-start; }
    }
    @media (max-width: 575.98px) { .tile-row.cols-5, .tile-row.cols-3 { grid-template-columns: 1fr; } }
  </style>
</head>

<body class="layout-fixed sidebar-expand-lg sidebar-mini bg-body-tertiary">
  <div class="app-wrapper">
    <?php include "./includes/sidebar.php"; ?>
    <?php include "./includes/navbar.php"; ?>
    <main class="app-main">
      <div class="app-content">
        <div class="container-fluid">

          <!-- A. Filter bar: one row, scopes every figure below -->
          <form method="GET" action="home.php" class="dash-filter" id="dashFilter">
            <div>
              <h4>Overview<?php echo $client_name !== '' ? ' · ' . htmlspecialchars($client_name) : ''; ?></h4>
              <div class="as-of">As of <?php echo date('d-m-Y'); ?> · <?php echo $fy_label; ?></div>
            </div>
            <div class="filter-controls">
              <div class="seg" role="group" aria-label="Period">
                <?php foreach (dash_period_options() as $key => $label): ?>
                  <?php if ($key === 'custom'): ?>
                    <a href="#" id="customToggle" class="<?php echo $period['key'] === 'custom' ? 'active' : ''; ?>"><?php echo $label; ?></a>
                  <?php else: ?>
                    <a href="<?php echo htmlspecialchars(dash_period_url($key, $client_id)); ?>" class="<?php echo $period['key'] === $key ? 'active' : ''; ?>"><?php echo $label; ?></a>
                  <?php endif; ?>
                <?php endforeach; ?>
              </div>
              <span class="custom-range <?php echo $period['key'] === 'custom' ? 'show' : ''; ?>" id="customRange">
                <input type="hidden" name="period" value="<?php echo htmlspecialchars($period['key']); ?>" id="periodInput">
                <input type="date" class="form-control" name="from_date" value="<?php echo htmlspecialchars($period['from']); ?>">
                <span>–</span>
                <input type="date" class="form-control" name="to_date" value="<?php echo htmlspecialchars($period['to']); ?>">
                <button type="submit" class="btn btn-sm btn-primary" style="border-radius:8px;">Apply</button>
              </span>
              <select name="client_id" class="form-select" id="clientSelect" aria-label="Client">
                <option value="">All Clients</option>
                <?php foreach ($clients as $c): ?>
                  <option value="<?php echo (int)$c['client_id']; ?>" <?php echo (int)$c['client_id'] === $client_id ? 'selected' : ''; ?>><?php echo htmlspecialchars($c['name']); ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </form>

          <!-- B. Open book: as of today -->
          <p class="tile-section">Open Book <span>· as of today</span></p>
          <div class="tile-row cols-5">
            <div class="tile" style="--tile-accent:#507596;">
              <div class="tile-label">Open Work Orders</div>
              <div class="tile-value"><?php echo $book['open_count']; ?> <small>of <?php echo count($book['rows']); ?></small></div>
              <div class="tile-sub"><b>₹ <?php echo wo_money($book['open_value']); ?></b> order value</div>
              <a class="tile-link" href="<?php echo htmlspecialchars($analysis_base); ?>" aria-label="Open W.O. Analysis"></a>
            </div>
            <div class="tile" style="--tile-accent:#d97706;">
              <div class="tile-label">Pending Billing</div>
              <div class="tile-value">₹ <?php echo wo_money($book['pending']); ?></div>
              <div class="tile-sub">order value not yet billed</div>
              <a class="tile-link" href="<?php echo htmlspecialchars($analysis_base); ?>" aria-label="Open W.O. Analysis"></a>
            </div>
            <div class="tile highlight" style="--tile-accent:#198754;">
              <div class="tile-label">Ready to Bill</div>
              <div class="tile-value">₹ <?php echo wo_money($book['ready']); ?></div>
              <div class="tile-sub">done on challans, not yet billed</div>
              <a class="tile-link" href="#attnReady" aria-label="See work orders ready to bill"></a>
            </div>
            <div class="tile" style="--tile-accent:#2a78d6;">
              <div class="tile-label">Dispatch</div>
              <div class="tile-value"><?php echo wo_pct_text($book['dispatch_pct']); ?></div>
              <div class="pbar"><i style="width:<?php echo (float)($book['dispatch_pct'] ?? 0); ?>%"></i></div>
              <div class="tile-sub">frames, shutters &amp; glass delivered</div>
              <a class="tile-link" href="<?php echo htmlspecialchars($analysis_base); ?>" aria-label="Open W.O. Analysis"></a>
            </div>
            <div class="tile" style="--tile-accent:#6f42c1;">
              <div class="tile-label">Site Work</div>
              <div class="tile-value"><?php echo wo_pct_text($book['site_pct']); ?></div>
              <div class="pbar"><i style="width:<?php echo (float)($book['site_pct'] ?? 0); ?>%"></i></div>
              <div class="tile-sub">erection, glazing &amp; completion done</div>
              <a class="tile-link" href="<?php echo htmlspecialchars($analysis_base); ?>" aria-label="Open W.O. Analysis"></a>
            </div>
          </div>

          <!-- C. Flow: in the chosen period -->
          <p class="tile-section"><?php echo htmlspecialchars($period['label']); ?> <span>· <?php echo $period['range']; ?></span></p>
          <div class="tile-row cols-3">
            <div class="tile" style="--tile-accent:#507596;">
              <div class="tile-label">New Work Orders</div>
              <div class="tile-value"><?php echo $flow['new_wo_count']; ?></div>
              <div class="tile-sub"><b>₹ <?php echo wo_money($flow['new_wo_value']); ?></b> order value</div>
            </div>
            <div class="tile" style="--tile-accent:#2a78d6;">
              <div class="tile-label">Sets Dispatched</div>
              <div class="tile-value"><?php echo wo_qty($flow['dispatch_sets']); ?> <small><?php echo $flow['challan_count']; ?> challan<?php echo $flow['challan_count'] == 1 ? '' : 's'; ?></small></div>
              <div class="tile-sub">Frames/Shutters <b><?php echo wo_qty($flow['dispatch']['FRAMES/SHUTTERS']); ?></b> · Glass <b><?php echo wo_qty($flow['dispatch']['GLASS']); ?></b><br>Site Work done <b><?php echo wo_qty($flow['dispatch']['SITE WORK']); ?></b> <span style="color:var(--dash-ink-faint);">(<?php echo $flow['site_challan_count']; ?> challan<?php echo $flow['site_challan_count'] == 1 ? '' : 's'; ?>, not in total)</span></div>
            </div>
            <div class="tile" style="--tile-accent:#198754;">
              <div class="tile-label">Billed (Taxable)</div>
              <div class="tile-value">₹ <?php echo wo_money($flow['billed_total']); ?> <small><?php echo $flow['bill_count']; ?> bill<?php echo $flow['bill_count'] == 1 ? '' : 's'; ?></small></div>
              <div class="tile-sub">W.O. <b>₹ <?php echo wo_money($flow['billed']['WORK ORDER']); ?></b> · Direct <b>₹ <?php echo wo_money($flow['billed']['DIRECT']); ?></b> · Scrap <b>₹ <?php echo wo_money($flow['billed']['SCRAP']); ?></b><br>incl. GST <b>₹ <?php echo wo_money($flow['billed_total'] + $flow['gst']); ?></b></div>
            </div>
          </div>
          <p class="foot-note">All ₹ are basic (pre-GST). Billed (Taxable) is the bill value before GST, including charges/discounts, direct bills and scrap bills (same as the Bill Register), so it can differ from the stage-billed figure on W.O. Analysis.</p>

          <!-- D. Charts -->
          <div class="row g-3 chart-row">
            <div class="col-xl-6">
              <div class="dash-card h-100" style="margin-bottom:0;">
                <div class="card-header">
                  <h5>Monthly Billing <span class="hint">· taxable value</span></h5>
                  <div class="card-actions"><a href="bill_register_report.php?<?php echo htmlspecialchars(http_build_query(array_filter(['from_date' => $period['from'], 'to_date' => $period['to'], 'client_id' => $client_id]))); ?>">View as table</a></div>
                </div>
                <div class="card-body">
                  <?php if ($monthly_has_data): ?>
                    <div class="chart-box" style="height: 300px;">
                      <canvas id="monthlyChart" role="img" aria-label="Stacked column chart of billed taxable value per month, work order bills, direct bills and scrap bills. The same figures are in the Bill Register."></canvas>
                    </div>
                  <?php else: ?>
                    <div class="chart-empty">No bills in <?php echo htmlspecialchars(strtolower($period['label'])); ?>.</div>
                  <?php endif; ?>
                </div>
              </div>
            </div>
            <div class="col-xl-6">
              <div class="dash-card h-100" style="margin-bottom:0;">
                <div class="card-header">
                  <h5>Open Work Orders <span class="hint">· billing position</span></h5>
                  <div class="card-actions">
                    <?php if ($position_has_data): ?><button type="button" id="posMode" title="Switch between rupee value and share of each order">Show as %</button><?php endif; ?>
                    <a href="<?php echo htmlspecialchars($analysis_base); ?>">View as table</a>
                  </div>
                </div>
                <div class="card-body">
                  <?php if ($position_has_data): ?>
                    <div class="chart-box" style="height: <?php echo $position_height; ?>px;">
                      <canvas id="positionChart" role="img" aria-label="Stacked bar chart of billed, ready to bill and not yet done value for each open work order. The same figures are on the W.O. Analysis page."></canvas>
                    </div>
                    <div class="chart-note">Largest pending first<?php echo count($book['open']) > 8 ? ' · top 8, the rest grouped as Others' : ''; ?> · the label at the end of each bar is the share billed · click a bar to open that work order</div>
                  <?php else: ?>
                    <div class="chart-empty">No open work orders.</div>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          </div>

          <!-- E. Needs attention -->
          <p class="tile-section">Needs Attention</p>
          <div class="attn-row">
            <?php
            $attn_cards = [
                'ready'   => ['id' => 'attnReady', 'title' => 'Ready to Bill', 'dot' => '#198754', 'desc' => 'Done on challans but not yet billed.', 'more' => 'work_order_analysis.php?' . http_build_query(array_filter(['client_id' => $client_id, 'view' => 'ready']))],
                'stalled' => ['id' => 'attnStalled', 'title' => 'Stalled', 'dot' => '#fd7e14', 'desc' => 'Open work orders with no challan for 30+ days.', 'more' => 'work_order_analysis.php?' . http_build_query(array_filter(['client_id' => $client_id, 'view' => 'stalled']))],
                'close'   => ['id' => 'attnClose', 'title' => 'Ready to Close', 'dot' => '#507596', 'desc' => 'Site work complete, billing not finished.', 'more' => 'work_order_analysis.php?' . http_build_query(array_filter(['client_id' => $client_id, 'status' => 'site_complete']))],
            ];
            ?>
            <?php foreach ($attn_cards as $key => $card): ?>
              <div class="attn-card" id="<?php echo $card['id']; ?>">
                <h6><span class="dot" style="background:<?php echo $card['dot']; ?>;"></span><?php echo $card['title']; ?><span class="cnt"><?php echo $attention[$key]['count']; ?></span></h6>
                <div class="attn-desc"><?php echo $card['desc']; ?></div>
                <?php if (empty($attention[$key]['rows'])): ?>
                  <div class="attn-empty"><i class="fa-regular fa-circle-check"></i>Nothing here right now.</div>
                <?php endif; ?>
                <?php foreach ($attention[$key]['rows'] as $r): ?>
                  <?php $link = 'work_order_analysis.php?' . http_build_query(array_filter(['client_id' => $client_id, 'work_order_id' => $r['work_order_id']])); ?>
                  <div class="attn-item">
                    <div class="who">
                      <a href="<?php echo htmlspecialchars($link); ?>"><?php echo htmlspecialchars($r['work_order_no']); ?></a>
                      <div><?php echo htmlspecialchars(trim(($r['client_name'] ?? '') . ' · ' . ($r['site_name'] ?? ''), ' ·')); ?></div>
                    </div>
                    <div class="amt">
                      <?php if ($key === 'ready'): ?>
                        ₹ <?php echo wo_money($r['ready']); ?><small>ready</small>
                      <?php elseif ($key === 'stalled'): ?>
                        <?php echo $r['idle_days']; ?> days<small>since <?php echo htmlspecialchars($r['idle_basis']); ?></small>
                      <?php else: ?>
                        ₹ <?php echo wo_money($r['pending']); ?><small>to bill</small>
                      <?php endif; ?>
                    </div>
                  </div>
                <?php endforeach; ?>
                <?php if ($attention[$key]['count'] > count($attention[$key]['rows'])): ?>
                  <div class="attn-more"><a href="<?php echo htmlspecialchars($card['more']); ?>">View all <?php echo $attention[$key]['count']; ?> →</a></div>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>

          <!-- F. Recent activity -->
          <div class="dash-card">
            <div class="card-header"><h5>Recent Activity</h5></div>
            <div class="card-body">
              <?php if (empty($recent)): ?>
                <div class="attn-empty">No activity yet.</div>
              <?php endif; ?>
              <?php foreach ($recent as $a): ?>
                <div class="act-item">
                  <div class="act-when"><?php echo wo_date($a['ts']); ?></div>
                  <div class="act-tag k-<?php echo $a['kind']; ?>"><?php echo $a['type_label']; ?></div>
                  <div class="act-label">
                    <a href="<?php echo htmlspecialchars($a['link']); ?>"><?php echo htmlspecialchars($a['label'] ?? ''); ?></a>
                    <span><?php echo htmlspecialchars($a['detail']); ?></span>
                  </div>
                  <div class="act-client"><?php echo htmlspecialchars($a['client_name'] ?? ''); ?></div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>

        </div>
      </div>
    </main>
    <?php include "./includes/footer.php"; ?>
  </div>
  <?php include "./plugins/footer_links.php"; ?>
  <script type="application/json" id="dashChartData"><?php echo json_encode($chart_data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
  <script src="./includes/wo_charts.js?v=<?= filemtime(__DIR__ . '/includes/wo_charts.js') ?>"></script>
  <script>
    (function () {
      // Charts draw pre-computed figures only (config/dashboard_functions.php).
      const data = JSON.parse(document.getElementById('dashChartData').textContent);
      // Home-page-only labels drawn on the shared charts (wo_charts.js itself is used by W.O. Analysis too):
      //  - Monthly Billing: the month's total above each column, so small direct bills still read.
      //  - Open Work Orders: the share billed (or the order total in % view) at the end of each bar, so a small
      //    work order next to a very large one can still be read.
      Chart.register({
        id: 'homeLabels',
        afterDatasetsDraw: function (chart) {
          const id = chart.canvas.id;
          if (id !== 'monthlyChart' && id !== 'positionChart') return;
          const dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
          const ctx = chart.ctx;
          ctx.save();
          ctx.fillStyle = dark ? '#c3c2b7' : '#52514e';
          ctx.font = '600 11px ' + Chart.defaults.font.family;
          const sets = chart.data.datasets;
          const n = chart.data.labels.length;
          for (let i = 0; i < n; i++) {
            let total = 0, last = -1;
            sets.forEach(function (ds, k) { const v = chart.$raw ? chart.$raw[k][i] : ds.data[i]; total += v; if (ds.data[i] > 0) last = k; });
            if (last < 0 || total <= 0) continue;
            const el = chart.getDatasetMeta(last).data[i];
            if (id === 'monthlyChart') {
              ctx.textAlign = 'center'; ctx.textBaseline = 'bottom';
              ctx.fillText('₹ ' + WOCharts.inrShort(total), el.x, el.y - 4);
            } else {
              const billed = chart.$raw ? chart.$raw[0][i] : sets[0].data[i];
              const text = chart.$mode === 'pct' ? '₹ ' + WOCharts.inrShort(total) : Math.round(billed * 100 / total) + '% billed';
              ctx.textAlign = 'left'; ctx.textBaseline = 'middle';
              ctx.fillText(text, el.x + 6, el.y);
            }
          }
          ctx.restore();
        }
      });

      const monthlyChart = WOCharts.renderMonthlyColumns(document.getElementById('monthlyChart'), data.monthly);
      if (monthlyChart) { monthlyChart.options.layout = { padding: { top: 14 } }; monthlyChart.update(); }

      const positionChart = WOCharts.renderStackedBar(document.getElementById('positionChart'), data.position);
      if (positionChart) {
        const pos = data.position;
        const raw = [pos.billed, pos.ready, pos.not_done];
        positionChart.$raw = raw;
        positionChart.$mode = 'value';
        const tipCb = positionChart.options.plugins.tooltip.callbacks;
        const valueTick = positionChart.options.scales.x.ticks.callback;
        const valueLabel = tipCb.label;
        const valueFooter = tipCb.footer;
        // room at the end of the bars for the labels
        positionChart.options.layout = { padding: { right: 78 } };
        positionChart.update();

        const modeBtn = document.getElementById('posMode');
        if (modeBtn) modeBtn.addEventListener('click', function () {
          const pct = positionChart.$mode !== 'pct';
          positionChart.$mode = pct ? 'pct' : 'value';
          positionChart.data.datasets.forEach(function (ds, k) {
            ds.data = raw[k].map(function (v, i) {
              const t = raw[0][i] + raw[1][i] + raw[2][i];
              return pct ? (t > 0 ? v * 100 / t : 0) : v;
            });
          });
          positionChart.options.scales.x.max = pct ? 100 : undefined;
          positionChart.options.scales.x.ticks.callback = pct ? function (v) { return v + '%'; } : valueTick;
          tipCb.label = pct ? function (item) {
            const v = raw[item.datasetIndex][item.dataIndex];
            return ' ' + item.dataset.label + ': ' + Math.round(item.raw) + '%  (₹ ' + WOCharts.inrFull(v) + ')';
          } : valueLabel;
          tipCb.footer = valueFooter;   // the total is the same in both views
          modeBtn.textContent = pct ? 'Show as ₹' : 'Show as %';
          positionChart.update();
        });
      }

      // Client change reloads with the current period kept.
      document.getElementById('clientSelect').addEventListener('change', function () {
        const form = document.getElementById('dashFilter');
        if (document.getElementById('periodInput').value !== 'custom') {
          form.querySelectorAll('input[type=date]').forEach(el => el.disabled = true);
        }
        form.submit();
      });

      // "Custom" reveals the date range; Apply submits it.
      document.getElementById('customToggle').addEventListener('click', function (e) {
        e.preventDefault();
        document.getElementById('customRange').classList.add('show');
        document.getElementById('periodInput').value = 'custom';
        document.querySelectorAll('.seg a').forEach(a => a.classList.toggle('active', a === this));
      });
    })();
  </script>
</body>
</html>
