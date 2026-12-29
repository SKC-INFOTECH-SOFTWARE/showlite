<?php
date_default_timezone_set('Asia/Kolkata');

include "./config/db.php";
include "./config/session.php";
require_once "./config/wo_analysis_functions.php";

// Same GET filters as work_order_analysis.php; figures come from the same functions.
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
if (!$detail) {
    $rows = wo_portfolio($conn, $filters);
    $totals = wo_portfolio_totals($rows);
}
$status_labels = wo_status_labels();

$company = $conn->query("SELECT company_name FROM company_details_master LIMIT 1")->fetch_assoc() ?: [];

// Filter labels for the portfolio header
$filter_client_name = '';
$filter_site_name = '';
if ($filters['client_id']) {
    $st = $conn->prepare("SELECT name FROM client_master WHERE client_id = ?");
    $st->bind_param("i", $filters['client_id']);
    $st->execute();
    $filter_client_name = $st->get_result()->fetch_assoc()['name'] ?? '';
}
if ($filters['site_id']) {
    $st = $conn->prepare("SELECT site_name FROM site_master WHERE site_id = ?");
    $st->bind_param("i", $filters['site_id']);
    $st->execute();
    $filter_site_name = $st->get_result()->fetch_assoc()['site_name'] ?? '';
}

function pr_pct($p)
{
    return $p === null ? '—' : number_format($p, 1) . '%';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Work Order Analysis - Print</title>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; font-size: 12px; color: #000; background-color: #000; margin: 0; }
        .a4-page { width: 297mm; min-height: 210mm; margin: 10mm auto; padding: 12mm 15mm; background-color: #fff; box-sizing: border-box; }
        .header-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .header-table td { border: none; padding: 0; vertical-align: top; }
        .company-title { font-size: 16px; font-weight: bold; text-transform: uppercase; }
        .report-meta-box { text-align: right; font-size: 12px; }
        .filter-section { border: 1px double #000; padding: 8px 10px; margin-bottom: 12px; font-size: 12px; }
        .filter-section span { margin-right: 18px; }
        h3 { font-size: 13px; text-transform: uppercase; margin: 14px 0 6px; }
        .data-table { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
        .data-table th, .data-table td { border: 1px solid #000; padding: 4px 5px; vertical-align: middle; font-size: 11px; }
        .data-table th { background-color: #dfe6ec; font-weight: bold; text-transform: uppercase; text-align: center; font-size: 10px; }
        .data-table th.g-disp { background-color: #f6d5d7; }
        .data-table th.g-site { background-color: #d3ecdf; }
        .data-table th.g-bill { background-color: #ecd9c4; }
        .data-table th.g-order { background-color: #d6e4ff; }
        .data-table tfoot td, .data-table tr.total-row td { font-weight: bold; background-color: #f1f3f5; }
        .tl { text-align: left; }
        .tc { text-align: center; }
        .tr { text-align: right; white-space: nowrap; }
        .kpis { display: table; width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        .kpis div { display: table-cell; border: 1px solid #000; padding: 5px 8px; font-size: 11px; }
        .kpis b { display: block; font-size: 14px; }
        .info { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        .info td { border: 1px solid #000; padding: 4px 6px; font-size: 11px; }
        .info .lbl { background: #f1f3f5; font-weight: bold; white-space: nowrap; width: 1%; }
        .info td.tr { white-space: normal; }
        .print-toolbar { width: 297mm; margin: 10mm auto 0; text-align: right; }
        .print-toolbar button { background-color: #0056b3; color: #fff; border: none; padding: 8px 16px; font-size: 13px; font-weight: 600; border-radius: 6px; cursor: pointer; }
        @page { size: A4 landscape; margin: 10mm; }
        @media print {
            body { background-color: #fff !important; }
            .a4-page { width: auto; min-height: auto; margin: 0; padding: 0; }
            .print-toolbar { display: none; }
            tr { page-break-inside: avoid; }
        }

        /* Company name / report name / time block: it is the <thead> of this wrapper table, so the browser
           repeats it at the top of every printed page (the report itself sits in the <tbody>). */
        .page-frame { width: 100%; border-collapse: collapse; border: none; }
        .page-frame > thead > tr > td,
        .page-frame > tbody > tr > td { border: none; padding: 0; vertical-align: top; text-align: left; background: none; }
        .page-frame > tbody > tr { page-break-inside: auto; break-inside: auto; }
    </style>
</head>
<body>
    <div class="print-toolbar"><button onclick="window.print()">PRINT REPORT</button></div>
    <div class="a4-page">
<table class="page-frame"><thead><tr><td>
        <table class="header-table">
            <tr>
                <td>
                    <div class="company-title">
                        <img src="./dist/assets/img/logo.jpg" alt="Company Logo" style="height: 30px; vertical-align: middle; margin-right: 10px;">
                        <?php echo htmlspecialchars($company['company_name'] ?? 'COMPANY NAME'); ?>
                    </div>
                </td>
                <td class="report-meta-box">
                    <strong>Work Order Analysis<?php echo $detail ? '' : ' - Portfolio'; ?></strong><br>
                    <?php echo date("d-m-Y h:i:s A"); ?>
                </td>
            </tr>
        </table>

</td></tr></thead>
<tbody><tr><td>

<?php if (!$detail): ?>
        <div class="filter-section">
            <span><strong>Client:</strong> <?php echo $filter_client_name !== '' ? htmlspecialchars($filter_client_name) : 'All'; ?></span>
            <span><strong>Site:</strong> <?php echo $filter_site_name !== '' ? htmlspecialchars($filter_site_name) : 'All'; ?></span>
            <?php if ($filters['from_date']): ?><span><strong>W.O. From:</strong> <?php echo wo_date($filters['from_date']); ?></span><?php endif; ?>
            <?php if ($filters['to_date']): ?><span><strong>W.O. To:</strong> <?php echo wo_date($filters['to_date']); ?></span><?php endif; ?>
            <span><strong>Status:</strong> <?php echo $filters['status'] ? $status_labels[$filters['status']] : 'All'; ?></span>
            <?php if ($filters['view']): ?><span><strong>Showing:</strong> <?php echo htmlspecialchars(wo_view_labels()[$filters['view']]); ?></span><?php endif; ?>
        </div>

        <div class="kpis">
            <div>Work Orders<b><?php echo $totals['count']; ?></b></div>
            <div>Order Value ₹<b><?php echo wo_money($totals['value']); ?></b></div>
            <div>Billed ₹ (Stages)<b><?php echo wo_money($totals['billed']); ?></b></div>
            <div>Pending Billing ₹<b><?php echo wo_money($totals['pending']); ?></b></div>
            <div>Dispatch<b><?php echo pr_pct($totals['dispatch_pct']); ?></b></div>
            <div>Site Work<b><?php echo pr_pct($totals['site_pct']); ?></b></div>
        </div>

        <table class="data-table">
            <thead>
                <tr>
                    <th colspan="5">Work Order</th>
                    <th class="g-order" colspan="2">Order</th>
                    <th class="g-disp" colspan="3">Dispatch %</th>
                    <th class="g-site" colspan="3">Site Work %</th>
                    <th class="g-bill" colspan="4">Billing</th>
                    <th rowspan="2">Status</th>
                </tr>
                <tr>
                    <th>#</th><th>W.O. No</th><th>Date</th><th>Client</th><th>Site</th>
                    <th class="g-order">Sets</th><th class="g-order">Value ₹</th>
                    <?php foreach (wo_tracks() as $def): ?>
                        <th class="<?php echo $def['group'] === 'dispatch' ? 'g-disp' : 'g-site'; ?>"><?php echo $def['label']; ?></th>
                    <?php endforeach; ?>
                    <th class="g-bill">Billed ₹</th><th class="g-bill">Pending ₹</th><th class="g-bill">Billed %</th><th class="g-bill">Last Bill</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="18" class="tc">No work orders match the filters.</td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $i => $r): ?>
                    <tr>
                        <td class="tc"><?php echo $i + 1; ?></td>
                        <td class="tl"><?php echo htmlspecialchars($r['work_order_no']); ?></td>
                        <td class="tc"><?php echo wo_date($r['work_order_date']); ?></td>
                        <td class="tl"><?php echo htmlspecialchars($r['client_name'] ?? ''); ?></td>
                        <td class="tl"><?php echo htmlspecialchars($r['site_name'] ?? ''); ?></td>
                        <td class="tr"><?php echo wo_qty($r['sets']); ?></td>
                        <td class="tr"><?php echo wo_money($r['value']); ?></td>
                        <?php foreach (array_keys(wo_tracks()) as $track): ?>
                            <td class="tc"><?php echo pr_pct($r['tracks'][$track]); ?></td>
                        <?php endforeach; ?>
                        <td class="tr"><?php echo wo_money($r['billed']); ?></td>
                        <td class="tr"><?php echo wo_money($r['pending']); ?></td>
                        <td class="tc"><?php echo pr_pct($r['billed_pct']); ?></td>
                        <td class="tc"><?php echo $r['last_bill_date'] ? wo_date($r['last_bill_date']) : '—'; ?></td>
                        <td class="tc"><?php echo $status_labels[$r['status']]; ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <?php if (!empty($rows)): ?>
                <tfoot>
                    <tr>
                        <td colspan="5" class="tl">TOTAL (<?php echo $totals['count']; ?> work orders)</td>
                        <td class="tr"><?php echo wo_qty($totals['sets']); ?></td>
                        <td class="tr"><?php echo wo_money($totals['value']); ?></td>
                        <?php foreach (array_keys(wo_tracks()) as $track): ?>
                            <td class="tc"><?php echo pr_pct($totals['tracks'][$track]); ?></td>
                        <?php endforeach; ?>
                        <td class="tr"><?php echo wo_money($totals['billed']); ?></td>
                        <td class="tr"><?php echo wo_money($totals['pending']); ?></td>
                        <td class="tc"><?php echo pr_pct($totals['billed_pct']); ?></td>
                        <td></td><td></td>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
        <div style="font-size:10px;">% = done ÷ contracted sets for that stage; "—" = stage not contracted. ₹ values are basic (pre-GST).</div>

<?php else: ?>
        <?php
        $h = $detail['header'];
        $ht = $h['totals'];
        $kpi = $detail['kpi'];
        $matrix_terms = $detail['matrix_terms'];
        ?>
        <!-- A. Header -->
        <table class="info">
            <tr>
                <td class="lbl">W.O. No / Date</td><td><b><?php echo htmlspecialchars($h['work_order_no']); ?></b> / <?php echo wo_date($h['work_order_date']); ?> (<?php echo $status_labels[$kpi['status']]; ?>)</td>
                <td class="lbl">Items / Sets</td><td class="tr"><?php echo $ht['items']; ?> / <?php echo wo_qty($ht['sets']); ?></td>
                <td class="lbl">Basic Value</td><td class="tr">₹ <?php echo wo_money($ht['value']); ?></td>
            </tr>
            <tr>
                <td class="lbl">Client</td><td><?php echo htmlspecialchars($h['client_name'] ?? ''); ?></td>
                <td class="lbl">Area</td><td class="tr"><?php echo number_format($ht['area'], 2); ?> sqft</td>
                <td class="lbl">Charges / Discounts</td><td class="tr">₹ <?php echo wo_money($ht['charges']); ?></td>
            </tr>
            <tr>
                <td class="lbl">Site</td><td><?php echo htmlspecialchars($h['site_name'] ?? ''); ?></td>
                <td class="lbl">Weight</td><td class="tr"><?php echo wo_kg($ht['kg_ordered']); ?> kg ordered / <?php echo wo_kg($ht['kg_delivered']); ?> kg delivered</td>
                <td class="lbl">Bill Header</td><td><?php echo htmlspecialchars($h['bill_header'] ?? ''); ?></td>
            </tr>
        </table>

        <!-- B. KPIs -->
        <div class="kpis">
            <div>Order ₹<b><?php echo wo_money($kpi['order_value']); ?></b></div>
            <div>Billed ₹<b><?php echo wo_money($kpi['billed']); ?></b></div>
            <div>Pending ₹<b><?php echo wo_money($kpi['pending']); ?></b></div>
            <div>Billed %<b><?php echo pr_pct($kpi['billed_pct']); ?></b></div>
            <div>Dispatch<b><?php echo pr_pct($kpi['dispatch_pct']); ?></b></div>
            <div>Site Work<b><?php echo pr_pct($kpi['site_pct']); ?></b></div>
            <div>Ready to Bill ₹<b><?php echo wo_money($kpi['ready_val']); ?></b></div>
        </div>

        <!-- C. Stage pipeline -->
        <h3>Stage Pipeline — Order → Challan → Bill</h3>
        <table class="data-table">
            <thead>
                <tr>
                    <th colspan="3">Billing Term</th>
                    <th class="g-order" colspan="2">Order</th>
                    <th class="g-disp" colspan="2">Challans (Sets)</th>
                    <th class="g-bill" colspan="5">Billing</th>
                </tr>
                <tr>
                    <th>Term</th><th>Challan Type</th><th>Term %</th>
                    <th class="g-order">Entitlement ₹</th><th class="g-order">Sets</th>
                    <th class="g-disp">Done</th><th class="g-disp">Pending</th>
                    <th class="g-bill">Billed Sets</th><th class="g-bill">Ready to Bill</th><th class="g-bill">Billed ₹</th><th class="g-bill">Pending ₹</th><th class="g-bill">Progress</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($detail['pipeline'] as $p): ?>
                    <tr>
                        <td class="tl"><b><?php echo htmlspecialchars($p['short_form']); ?></b></td>
                        <td class="tl"><?php echo htmlspecialchars($p['challan_for'] ?? ''); ?></td>
                        <td class="tc"><?php echo rtrim(rtrim(number_format($p['pct'], 2), '0'), '.'); ?>%</td>
                        <td class="tr"><?php echo wo_money($p['entitlement']); ?></td>
                        <td class="tr"><?php echo wo_qty($p['order_sets']); ?></td>
                        <td class="tr"><?php echo $p['done'] === null ? '—' : wo_qty($p['done']); ?></td>
                        <td class="tr"><?php echo $p['pending'] === null ? '—' : wo_qty($p['pending']); ?></td>
                        <td class="tr"><?php echo wo_qty($p['billed_sets']); ?></td>
                        <td class="tr"><b><?php echo $p['ready_sets'] === null ? '—' : wo_qty($p['ready_sets']); ?></b></td>
                        <td class="tr"><?php echo wo_money($p['billed_val']); ?></td>
                        <td class="tr"><?php echo $p['folded'] ? 'incl.' : wo_money($p['pending_val']); ?></td>
                        <td class="tc"><?php echo pr_pct($p['progress']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="2" class="tl">TOTAL</td>
                    <td class="tc"><?php echo rtrim(rtrim(number_format($detail['totals']['pct'], 2), '0'), '.'); ?>%</td>
                    <td class="tr"><?php echo wo_money($detail['totals']['entitlement']); ?></td>
                    <td colspan="5"></td>
                    <td class="tr"><?php echo wo_money($detail['totals']['billed_val']); ?></td>
                    <td class="tr"><?php echo wo_money($detail['totals']['pending_val']); ?></td>
                    <td class="tc"><?php echo pr_pct($kpi['billed_pct']); ?></td>
                </tr>
            </tfoot>
        </table>

        <!-- D3. Billed / pending value per window -->
        <h3>Window-wise Billed / Pending ₹</h3>
        <table class="data-table">
            <thead>
                <tr>
                    <th rowspan="2">No.</th><th rowspan="2">W.No.</th><th rowspan="2">W × H</th><th rowspan="2">Description</th>
                    <th class="g-order" rowspan="2">Rate</th><th class="g-order" rowspan="2">Qty</th><th class="g-order" rowspan="2">Value ₹</th>
                    <?php foreach ($matrix_terms as $t): ?>
                        <th class="g-bill" colspan="2"><?php echo htmlspecialchars($t['short_form']); ?></th>
                    <?php endforeach; ?>
                    <th colspan="2">Total</th>
                </tr>
                <tr>
                    <?php foreach ($matrix_terms as $t): ?>
                        <th class="g-bill">Billed</th><th class="g-bill">Pending</th>
                    <?php endforeach; ?>
                    <th>Billed</th><th>Pending</th>
                </tr>
            </thead>
            <tbody>
                <?php $n = 0; $vsum = []; $sq = 0; $sv = 0; $gb = 0; $gp = 0; ?>
                <?php foreach ($detail['windows'] as $w): ?>
                    <?php $val = (float)$w['quantity'] * (float)$w['unit_rate']; $sq += (float)$w['quantity']; $sv += $val; $rb = 0; $rp = 0; ?>
                    <tr>
                        <td class="tc"><?php echo ++$n; ?></td>
                        <td class="tl"><?php echo htmlspecialchars($w['window_no']); ?></td>
                        <td class="tc"><?php echo htmlspecialchars($w['width']) . ' × ' . htmlspecialchars($w['height']); ?></td>
                        <td class="tl"><?php echo htmlspecialchars($w['description']); ?></td>
                        <td class="tr"><?php echo wo_money($w['unit_rate']); ?></td>
                        <td class="tr"><?php echo wo_qty($w['quantity']); ?></td>
                        <td class="tr"><?php echo wo_money($val); ?></td>
                        <?php foreach ($matrix_terms as $tid => $t): ?>
                            <?php
                            $b = $w['billed_val'][$tid] ?? 0;
                            $p = $w['pending_val'][$tid] ?? 0;
                            $rb += $b; $rp += $p;
                            $vsum[$tid]['b'] = ($vsum[$tid]['b'] ?? 0) + $b;
                            $vsum[$tid]['p'] = ($vsum[$tid]['p'] ?? 0) + $p;
                            ?>
                            <td class="tr"><?php echo wo_money($b); ?></td>
                            <td class="tr"><?php echo wo_money($p); ?></td>
                        <?php endforeach; ?>
                        <?php $gb += $rb; $gp += $rp; ?>
                        <td class="tr"><b><?php echo wo_money($rb); ?></b></td>
                        <td class="tr"><b><?php echo wo_money($rp); ?></b></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5" class="tl">TOTAL</td>
                    <td class="tr"><?php echo wo_qty($sq); ?></td>
                    <td class="tr"><?php echo wo_money($sv); ?></td>
                    <?php foreach ($matrix_terms as $tid => $t): ?>
                        <td class="tr"><?php echo wo_money($vsum[$tid]['b'] ?? 0); ?></td>
                        <td class="tr"><?php echo wo_money($vsum[$tid]['p'] ?? 0); ?></td>
                    <?php endforeach; ?>
                    <td class="tr"><?php echo wo_money($gb); ?></td>
                    <td class="tr"><?php echo wo_money($gp); ?></td>
                </tr>
            </tfoot>
        </table>

        <!-- F. Bills -->
        <h3>Bills (<?php echo count($detail['bills']); ?>)</h3>
        <table class="data-table">
            <thead>
                <tr><th>Bill No</th><th>Date</th><th>Terms Billed</th><th>Taxable ₹</th><th>CGST</th><th>SGST</th><th>IGST</th><th>UTGST</th><th>Bill Value ₹</th></tr>
            </thead>
            <tbody>
                <?php if (empty($detail['bills'])): ?>
                    <tr><td colspan="9" class="tc">No bills yet.</td></tr>
                <?php endif; ?>
                <?php $bs = ['taxable' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'utgst' => 0, 'value' => 0]; ?>
                <?php foreach ($detail['bills'] as $b): ?>
                    <?php
                    $bs['taxable'] += (float)$b['taxable_value_for_gst'];
                    $bs['cgst'] += (float)$b['cgst_value'];
                    $bs['sgst'] += (float)$b['sgst_value'];
                    $bs['igst'] += (float)$b['igst_value'];
                    $bs['utgst'] += (float)$b['utgst_value'];
                    $bs['value'] += $b['bill_value'];
                    ?>
                    <tr>
                        <td class="tl"><?php echo htmlspecialchars($b['bill_no']); ?></td>
                        <td class="tc"><?php echo wo_date($b['bill_date']); ?></td>
                        <td class="tl"><?php echo htmlspecialchars($b['terms_billed'] ?? ''); ?></td>
                        <td class="tr"><?php echo wo_money($b['taxable_value_for_gst']); ?></td>
                        <td class="tr"><?php echo wo_money($b['cgst_value']); ?></td>
                        <td class="tr"><?php echo wo_money($b['sgst_value']); ?></td>
                        <td class="tr"><?php echo wo_money($b['igst_value']); ?></td>
                        <td class="tr"><?php echo wo_money($b['utgst_value']); ?></td>
                        <td class="tr"><b><?php echo wo_money($b['bill_value']); ?></b></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <?php if (!empty($detail['bills'])): ?>
                <tfoot>
                    <tr>
                        <td colspan="3" class="tl">TOTAL</td>
                        <td class="tr"><?php echo wo_money($bs['taxable']); ?></td>
                        <td class="tr"><?php echo wo_money($bs['cgst']); ?></td>
                        <td class="tr"><?php echo wo_money($bs['sgst']); ?></td>
                        <td class="tr"><?php echo wo_money($bs['igst']); ?></td>
                        <td class="tr"><?php echo wo_money($bs['utgst']); ?></td>
                        <td class="tr"><?php echo wo_money($bs['value']); ?></td>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
<?php endif; ?>
</td></tr></tbody></table>

    </div>
</body>
</html>
