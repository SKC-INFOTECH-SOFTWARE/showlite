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

// Plain numbers for Excel (no lakh commas) so cells stay numeric.
function xl_num($n, $dec = 0)
{
    return number_format((float)$n, $dec, '.', '');
}
function xl_pct($p)
{
    return $p === null ? '—' : number_format($p, 1, '.', '');
}

$filename = 'work_order_analysis';
if ($detail) {
    $filename .= '_' . preg_replace('/[^A-Za-z0-9]+/', '_', $detail['header']['work_order_no']);
}
$filename .= '.xls';

header("Content-Disposition: attachment; filename=\"$filename\"");
header("Content-Type: application/vnd.ms-excel; charset=utf-8");
header("Pragma: no-cache");
header("Expires: 0");
echo "\xEF\xBB\xBF"; // UTF-8 BOM so ₹ and — render in Excel
?>
<?php if (!$detail): ?>
<table border="1" cellspacing="0" cellpadding="4">
    <tr><td colspan="18" align="center" style="font-size:16px; font-weight:bold;"><?php echo htmlspecialchars($company['company_name'] ?? 'COMPANY NAME'); ?></td></tr>
    <tr><td colspan="18" align="center" style="font-weight:bold;">Work Order Analysis - Portfolio<?php echo $filters['view'] ? ' - ' . htmlspecialchars(wo_view_labels()[$filters['view']]) : ''; ?></td></tr>
    <tr><td colspan="18" align="center" style="font-size:11px;">Exported: <?php echo date('d-m-Y h:i:s A'); ?></td></tr>
    <tr>
        <th colspan="5" style="background-color:#dfe6ec;">WORK ORDER</th><th colspan="2" style="background-color:#d6e4ff;">ORDER</th><th colspan="3" style="background-color:#f6d5d7;">DISPATCH %</th><th colspan="3" style="background-color:#d3ecdf;">SITE WORK %</th><th colspan="4" style="background-color:#ecd9c4;">BILLING</th><th rowspan="2" style="background-color:#dfe6ec;">STATUS</th>
    </tr>
    <tr>
        <th style="background-color:#dfe6ec;">#</th><th style="background-color:#dfe6ec;">W.O. NO</th><th style="background-color:#dfe6ec;">DATE</th><th style="background-color:#dfe6ec;">CLIENT</th><th style="background-color:#dfe6ec;">SITE</th><th style="background-color:#d6e4ff;">SETS</th><th style="background-color:#d6e4ff;">VALUE</th>
        <?php foreach (wo_tracks() as $track => $def): ?>
            <?php $grp = (strpos($track,'dispatch')!==false||strpos($track,'frame')!==false||strpos($track,'shutter')!==false||strpos($track,'glass')!==false) ? '#f6d5d7' : '#d3ecdf'; ?>
            <th style="background-color:<?php echo $grp; ?>"><?php echo strtoupper($def['label']); ?></th>
        <?php endforeach; ?>
        <th style="background-color:#ecd9c4;">BILLED</th><th style="background-color:#ecd9c4;">PENDING</th><th style="background-color:#ecd9c4;">BILLED %</th><th style="background-color:#ecd9c4;">LAST BILL</th>
    </tr>
    <?php foreach ($rows as $i => $r): ?>
        <tr>
            <td><?php echo $i + 1; ?></td>
            <td><?php echo htmlspecialchars($r['work_order_no']); ?></td>
            <td><?php echo wo_date($r['work_order_date']); ?></td>
            <td><?php echo htmlspecialchars($r['client_name'] ?? ''); ?></td>
            <td><?php echo htmlspecialchars($r['site_name'] ?? ''); ?></td>
            <td align="right"><?php echo xl_num($r['sets'], 2); ?></td>
            <td align="right"><?php echo xl_num($r['value']); ?></td>
            <?php foreach (array_keys(wo_tracks()) as $track): ?><td align="center"><?php echo xl_pct($r['tracks'][$track]); ?></td><?php endforeach; ?>
            <td align="right"><?php echo xl_num($r['billed']); ?></td>
            <td align="right"><?php echo xl_num($r['pending']); ?></td>
            <td align="center"><?php echo xl_pct($r['billed_pct']); ?></td>
            <td><?php echo $r['last_bill_date'] ? wo_date($r['last_bill_date']) : ''; ?></td>
            <td><?php echo $status_labels[$r['status']]; ?></td>
        </tr>
    <?php endforeach; ?>
    <tr style="font-weight:bold; background-color:#f1f3f5;">
        <td colspan="5">TOTAL (<?php echo $totals['count']; ?> work orders)</td>
        <td align="right"><?php echo xl_num($totals['sets'], 2); ?></td>
        <td align="right"><?php echo xl_num($totals['value']); ?></td>
        <?php foreach (array_keys(wo_tracks()) as $track): ?><td align="center"><?php echo xl_pct($totals['tracks'][$track]); ?></td><?php endforeach; ?>
        <td align="right"><?php echo xl_num($totals['billed']); ?></td>
        <td align="right"><?php echo xl_num($totals['pending']); ?></td>
        <td align="center"><?php echo xl_pct($totals['billed_pct']); ?></td>
        <td></td><td></td>
    </tr>
</table>
<?php else: ?>
<?php
$h = $detail['header'];
$ht = $h['totals'];
$kpi = $detail['kpi'];
$matrix_terms = $detail['matrix_terms'];
$w_cols = 9 + 2 * count($matrix_terms);
?>
<table border="1" cellspacing="0" cellpadding="4">
    <tr><td colspan="<?php echo $w_cols; ?>" align="center" style="font-size:16px; font-weight:bold;"><?php echo htmlspecialchars($company['company_name'] ?? 'COMPANY NAME'); ?></td></tr>
    <tr><td colspan="<?php echo $w_cols; ?>" align="center" style="font-weight:bold;">Work Order Analysis - <?php echo htmlspecialchars($h['work_order_no']); ?></td></tr>
    <tr><td colspan="<?php echo $w_cols; ?>" align="center" style="font-size:11px;">Exported: <?php echo date('d-m-Y h:i:s A'); ?></td></tr>

    <tr><th colspan="2" align="left">W.O. No / Date</th><td colspan="<?php echo $w_cols - 2; ?>"><?php echo htmlspecialchars($h['work_order_no']) . ' / ' . wo_date($h['work_order_date']) . ' (' . $status_labels[$kpi['status']] . ')'; ?></td></tr>
    <tr><th colspan="2" align="left">Client / Site</th><td colspan="<?php echo $w_cols - 2; ?>"><?php echo htmlspecialchars(($h['client_name'] ?? '') . ' / ' . ($h['site_name'] ?? '')); ?></td></tr>
    <tr><th colspan="2" align="left">Items / Sets / Area</th><td colspan="<?php echo $w_cols - 2; ?>"><?php echo $ht['items'] . ' / ' . xl_num($ht['sets'], 2) . ' / ' . xl_num($ht['area'], 2) . ' sqft'; ?></td></tr>
    <tr><th colspan="2" align="left">Order / Billed / Pending</th><td colspan="<?php echo $w_cols - 2; ?>"><?php echo xl_num($kpi['order_value']) . ' / ' . xl_num($kpi['billed']) . ' / ' . xl_num($kpi['pending']); ?></td></tr>
    <tr><th colspan="2" align="left">Dispatch / Site / Billed %</th><td colspan="<?php echo $w_cols - 2; ?>"><?php echo xl_pct($kpi['dispatch_pct']) . ' / ' . xl_pct($kpi['site_pct']) . ' / ' . xl_pct($kpi['billed_pct']); ?></td></tr>
    <tr><th colspan="2" align="left">Ready to Bill</th><td colspan="<?php echo $w_cols - 2; ?>"><?php echo xl_num($kpi['ready_val']); ?></td></tr>

    <tr><td colspan="<?php echo $w_cols; ?>" style="font-weight:bold; background:#dfe6ec;">STAGE PIPELINE</td></tr>
    <tr>
        <th>TERM</th><th>CHALLAN TYPE</th><th>TERM %</th><th>ENTITLEMENT</th><th>SETS</th><th>DONE</th><th>PENDING</th>
        <th>BILLED SETS</th><th>READY TO BILL</th><th>BILLED</th><th>PENDING VALUE</th><th>PROGRESS %</th>
    </tr>
    <?php foreach ($detail['pipeline'] as $p): ?>
        <tr>
            <td><?php echo htmlspecialchars($p['short_form']); ?></td>
            <td><?php echo htmlspecialchars($p['challan_for'] ?? ''); ?></td>
            <td align="center"><?php echo xl_num($p['pct'], 2); ?></td>
            <td align="right"><?php echo xl_num($p['entitlement']); ?></td>
            <td align="right"><?php echo xl_num($p['order_sets'], 2); ?></td>
            <td align="right"><?php echo $p['done'] === null ? '—' : xl_num($p['done'], 2); ?></td>
            <td align="right"><?php echo $p['pending'] === null ? '—' : xl_num($p['pending'], 2); ?></td>
            <td align="right"><?php echo xl_num($p['billed_sets'], 2); ?></td>
            <td align="right"><?php echo $p['ready_sets'] === null ? '—' : xl_num($p['ready_sets'], 2); ?></td>
            <td align="right"><?php echo xl_num($p['billed_val']); ?></td>
            <td align="right"><?php echo $p['folded'] ? 'incl.' : xl_num($p['pending_val']); ?></td>
            <td align="center"><?php echo xl_pct($p['progress']); ?></td>
        </tr>
    <?php endforeach; ?>
    <tr style="font-weight:bold;">
        <td colspan="2">TOTAL</td>
        <td align="center"><?php echo xl_num($detail['totals']['pct'], 2); ?></td>
        <td align="right"><?php echo xl_num($detail['totals']['entitlement']); ?></td>
        <td colspan="5"></td>
        <td align="right"><?php echo xl_num($detail['totals']['billed_val']); ?></td>
        <td align="right"><?php echo xl_num($detail['totals']['pending_val']); ?></td>
        <td align="center"><?php echo xl_pct($kpi['billed_pct']); ?></td>
    </tr>

    <tr><td colspan="<?php echo $w_cols; ?>" style="font-weight:bold; background:#dfe6ec;">WINDOW-WISE BILLED / PENDING VALUE</td></tr>
    <tr>
        <th>NO.</th><th>W.NO.</th><th>WIDTH</th><th>HEIGHT</th><th>DESCRIPTION</th><th>RATE</th><th>QTY</th>
        <?php foreach ($matrix_terms as $t): ?>
            <th><?php echo htmlspecialchars($t['short_form']); ?> BILLED</th><th><?php echo htmlspecialchars($t['short_form']); ?> PENDING</th>
        <?php endforeach; ?>
        <th>TOTAL BILLED</th><th>TOTAL PENDING</th>
    </tr>
    <?php $n = 0; ?>
    <?php foreach ($detail['windows'] as $w): ?>
        <?php $rb = 0; $rp = 0; ?>
        <tr>
            <td><?php echo ++$n; ?></td>
            <td><?php echo htmlspecialchars($w['window_no']); ?></td>
            <td align="right"><?php echo htmlspecialchars($w['width']); ?></td>
            <td align="right"><?php echo htmlspecialchars($w['height']); ?></td>
            <td><?php echo htmlspecialchars($w['description']); ?></td>
            <td align="right"><?php echo xl_num($w['unit_rate'], 2); ?></td>
            <td align="right"><?php echo xl_num($w['quantity'], 2); ?></td>
            <?php foreach ($matrix_terms as $tid => $t): ?>
                <?php $b = $w['billed_val'][$tid] ?? 0; $p = $w['pending_val'][$tid] ?? 0; $rb += $b; $rp += $p; ?>
                <td align="right"><?php echo xl_num($b); ?></td>
                <td align="right"><?php echo xl_num($p); ?></td>
            <?php endforeach; ?>
            <td align="right"><b><?php echo xl_num($rb); ?></b></td>
            <td align="right"><b><?php echo xl_num($rp); ?></b></td>
        </tr>
    <?php endforeach; ?>

    <tr><td colspan="<?php echo $w_cols; ?>" style="font-weight:bold; background:#dfe6ec;">BILLS</td></tr>
    <tr><th>BILL NO</th><th>DATE</th><th>TERMS BILLED</th><th>TAXABLE</th><th>CGST</th><th>SGST</th><th>IGST</th><th>UTGST</th><th>BILL VALUE</th></tr>
    <?php foreach ($detail['bills'] as $b): ?>
        <tr>
            <td><?php echo htmlspecialchars($b['bill_no']); ?></td>
            <td><?php echo wo_date($b['bill_date']); ?></td>
            <td><?php echo htmlspecialchars($b['terms_billed'] ?? ''); ?></td>
            <td align="right"><?php echo xl_num($b['taxable_value_for_gst'], 2); ?></td>
            <td align="right"><?php echo xl_num($b['cgst_value'], 2); ?></td>
            <td align="right"><?php echo xl_num($b['sgst_value'], 2); ?></td>
            <td align="right"><?php echo xl_num($b['igst_value'], 2); ?></td>
            <td align="right"><?php echo xl_num($b['utgst_value'], 2); ?></td>
            <td align="right"><?php echo xl_num($b['bill_value'], 2); ?></td>
        </tr>
    <?php endforeach; ?>

    <tr><td colspan="<?php echo $w_cols; ?>" style="font-weight:bold; background:#dfe6ec;">CHALLANS</td></tr>
    <tr><th>CHALLAN NO</th><th>DATE</th><th>TYPE</th><th>GROUP</th><th>SETS</th><th>KG</th><th>SQFT</th><th colspan="2">BILLED IN</th></tr>
    <?php foreach ($detail['challans'] as $c): ?>
        <tr>
            <td><?php echo htmlspecialchars($c['challan_no']); ?></td>
            <td><?php echo wo_date($c['challan_date']); ?></td>
            <td><?php echo htmlspecialchars($c['challan_for'] ?? ''); ?></td>
            <td><?php echo htmlspecialchars($c['challan_related_to'] ?? ''); ?></td>
            <td align="right"><?php echo xl_num($c['total_this_challan'], 2); ?></td>
            <td align="right"><?php echo $c['challan_related_to'] === 'MATERIALS' ? xl_num($c['grand_total_frame_shutter_qty'], 3) : ''; ?></td>
            <td align="right"><?php echo xl_num($c['grand_total_area_sqft'], 2); ?></td>
            <td colspan="2"><?php echo $c['billed_in'] ? htmlspecialchars($c['billed_in']) : 'Pending'; ?></td>
        </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>
