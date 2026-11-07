<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";
require_once "./config/format_helpers.php";
require_once "./config/wo_payment_functions.php";

// W.O. Payment Details - the client's Excel payment sheet for one work order:
// order value + advances, billing terms, advance recovery %, and the per-bill grid
// (BILL DETAILS | ADVANCE DETAILS | NORMAL PAYMENT DAYS, columns A-M).
// Formulas: config/wo_payment_functions.php (mirrored in the script below).

$work_order_id = filter_var($_GET['work_order_id'] ?? '', FILTER_VALIDATE_INT) ?: 0;
$sheet = $work_order_id ? wop_load($conn, $work_order_id) : null;

// Filter values: taken from the work order itself when one is open.
$client_id = $sheet ? (int)$sheet['wo']['client_id'] : (filter_var($_GET['client_id'] ?? '', FILTER_VALIDATE_INT) ?: 0);
$site_id = $sheet ? (int)$sheet['wo']['site_id'] : (filter_var($_GET['site_id'] ?? '', FILTER_VALIDATE_INT) ?: 0);

// Buttons follow the same rule as the rest of the UI: trimmed only in enforce mode.
$ui_trim = rbac_ui_active();
$can_add = !$ui_trim || Rbac::can('wo_payment', 'add');
$can_edit = !$ui_trim || Rbac::can('wo_payment', 'edit');

$clients = $conn->query("SELECT client_id, name FROM client_master ORDER BY name")->fetch_all(MYSQLI_ASSOC);
$sites = [];
if ($client_id) {
    $stmt = $conn->prepare("SELECT site_id, site_name FROM site_master WHERE client_id = ? ORDER BY site_name");
    $stmt->bind_param("i", $client_id);
    $stmt->execute();
    $sites = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}
$work_orders = [];
if ($site_id) {
    $stmt = $conn->prepare("SELECT work_order_id, work_order_no FROM work_orders WHERE site_id = ? ORDER BY work_order_id");
    $stmt->bind_param("i", $site_id);
    $stmt->execute();
    $work_orders = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

function wop_money($n)
{
    return inr_format($n, 2);
}
function wop_input_value($n)
{
    return number_format((float)$n, 2, '.', '');
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Work Order Payment Details</title>
    <?php include "./plugins/header_links.php"; ?>
    <style>
        body { margin: 0; }

        /* ---------- Filter bar (same as the report pages) ---------- */
        .filter-table { width: 100%; border-collapse: collapse; border: 1px solid #dee2e6; }
        .filter-table td { padding: 4px 8px; vertical-align: middle; border: 1px solid #dee2e6; }
        .filter-table .label-cell { width: 1%; background-color: #f1f3f5; font-weight: 600; font-size: 15px; white-space: nowrap; }
        .filter-table .form-select { padding: 5px 9px; font-size: 15px; height: auto; }

        .context-line { font-size: 14px; display: flex; flex-wrap: wrap; gap: 6px 28px; }
        .context-line b { color: #507596; }
        .section-title { font-size: 14px; font-weight: 700; color: #507596; text-transform: uppercase; margin: 0 0 8px; letter-spacing: .03em; }

        /* ---------- Sheet tables ---------- */
        .ws-table { width: 100%; border-collapse: collapse; font-size: 13px; margin: 0; }
        .ws-table th, .ws-table td { border: 1px solid #c9ced6; padding: 4px 6px; vertical-align: middle; }
        .ws-table thead th { background-color: #507596; color: #fff; text-align: center; font-size: 12px; text-transform: uppercase; }
        .ws-table .tr { text-align: right; white-space: nowrap; }
        .ws-table .tc { text-align: center; }
        .ws-table .row-order td { background: #e7f0ff; font-weight: 600; }
        .ws-table .total-row td { background: #e0e0e0; font-weight: 700; }
        .ws-table input.form-control { font-size: 13px; padding: 3px 6px; height: auto; }
        .ws-table input.num { text-align: right; }
        .btn-del { border: 0; background: none; color: #dc3545; padding: 0 4px; font-size: 15px; line-height: 1; }
        .btn-del:hover { color: #a71d2a; }

        /* Bill grid: the Excel layout - three groups, columns A-M */
        #billDetailsTable { font-size: 12.5px; }
        #billDetailsTable thead th { text-transform: none; font-weight: 600; font-size: 12px; }
        #billDetailsTable thead tr.grp th { text-transform: uppercase; font-size: 12.5px; }
        #billDetailsTable thead .g-bill { background-color: #6c8fb3; }
        #billDetailsTable thead .g-adv  { background-color: #a15c1f; }
        #billDetailsTable thead .g-pay  { background-color: #3f9b6e; }
        #billDetailsTable thead tr.letters th { background-color: #f1f3f5; color: #212529; font-weight: 700; }
        #billDetailsTable thead tr.letters th small { font-weight: 400; color: #6c757d; }
        #billDetailsTable thead tr.names th { background-color: #f8f9fa; color: #343a40; }
        #billDetailsTable td.c-adv { background: #fdf6ee; }
        #billDetailsTable td.c-pay { background: #eef7f2; }
        #billDetailsTable td.inp { padding: 2px 4px; }
        #billDetailsTable input { width: 95px; }
        #billDetailsTable tr.unsaved td:first-child { box-shadow: inset 3px 0 0 #ffc107; }
        #billDetailsTable input.is-invalid { background-image: none; padding-right: 6px; }
        .legend { font-size: 12px; color: #6c757d; }
        .legend .sw { display: inline-block; width: 10px; height: 10px; background: #ffc107; margin-right: 4px; vertical-align: middle; }

        /* Summary under the grid */
        .kpi-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 10px; }
        .kpi { background: #fff; border: 1px solid #dee2e6; border-left: 4px solid #507596; border-radius: 6px; padding: 7px 12px; }
        .kpi .kpi-label { font-size: 11.5px; font-weight: 600; text-transform: uppercase; color: #6c757d; letter-spacing: .03em; }
        .kpi .kpi-value { font-size: 18px; font-weight: 700; color: #212529; }
        .kpi.k-adv { border-left-color: #a15c1f; }
        .kpi.k-pay { border-left-color: #3f9b6e; }
        .kpi.k-due { border-left-color: #dc3545; }

        .recovery-text { font-size: 13px; line-height: 1.5; }
        .recovery-text input { width: 72px; display: inline-block; text-align: right; font-size: 13px; padding: 2px 6px; }
        .table-scroll { overflow-x: auto; }
    </style>
</head>

<body class="layout-fixed sidebar-expand-lg sidebar-mini bg-body-tertiary">
    <div class="app-wrapper">
        <?php include "./includes/sidebar.php"; ?>
        <?php include "./includes/navbar.php"; ?>
        <main class="app-main">
            <div class="app-content pt-3">
                <div class="container-fluid">

                    <!-- Filter: client -> site -> work order -->
                    <div class="card mb-3">
                        <div class="card-body">
                            <form method="GET" action="" id="woFilterForm">
                                <table class="filter-table mb-2">
                                    <tbody>
                                        <tr>
                                            <td class="label-cell">Client <span class="text-danger">*</span></td>
                                            <td>
                                                <select class="form-select" id="client_id" name="client_id" required>
                                                    <option value="">Select Client</option>
                                                    <?php foreach ($clients as $c): ?>
                                                        <option value="<?= (int)$c['client_id'] ?>" <?= (int)$c['client_id'] === $client_id ? 'selected' : '' ?>><?= htmlspecialchars($c['name']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </td>
                                            <td class="label-cell">Site <span class="text-danger">*</span></td>
                                            <td>
                                                <select class="form-select" id="site_id" name="site_id" required>
                                                    <option value="">Select Site</option>
                                                    <?php foreach ($sites as $s): ?>
                                                        <option value="<?= (int)$s['site_id'] ?>" <?= (int)$s['site_id'] === $site_id ? 'selected' : '' ?>><?= htmlspecialchars($s['site_name']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </td>
                                            <td class="label-cell">Work Order <span class="text-danger">*</span></td>
                                            <td>
                                                <select class="form-select" id="work_order_id" name="work_order_id" required>
                                                    <option value="">Select Work Order</option>
                                                    <?php foreach ($work_orders as $w): ?>
                                                        <option value="<?= (int)$w['work_order_id'] ?>" <?= (int)$w['work_order_id'] === $work_order_id ? 'selected' : '' ?>><?= htmlspecialchars($w['work_order_no']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                                <div class="d-flex justify-content-end gap-2">
                                    <a href="work_order_payment_details.php" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-rotate-left"></i> Reset</a>
                                    <button type="submit" class="btn btn-sm btn-success"><i class="fa-solid fa-search"></i> Search</button>
                                </div>
                            </form>
                        </div>
                    </div>

<?php if (!$sheet): ?>
                    <div class="card">
                        <div class="card-body text-center text-muted py-5">
                            <?= $work_order_id ? 'Work order not found.' : 'Select a client, site and work order to see its payment details.' ?>
                        </div>
                    </div>
<?php else: ?>
                    <div class="card mb-3">
                        <div class="card-body py-2 context-line">
                            <span>CLIENT: <b><?= htmlspecialchars($sheet['wo']['client_name'] ?? '') ?></b></span>
                            <span>SITE: <b><?= htmlspecialchars($sheet['wo']['site_name'] ?? '') ?></b></span>
                            <span>WORK ORDER NO: <b><?= htmlspecialchars($sheet['wo']['work_order_no']) ?></b></span>
                        </div>
                    </div>

                    <form id="advanceDetailsForm" action="save_advance_details.php" method="POST">
                        <input type="hidden" name="work_order_id" value="<?= $work_order_id ?>">
                    </form>

                    <div class="row g-3 mb-3">
                        <!-- Order value + advances -->
                        <div class="col-lg-7">
                            <div class="card h-100">
                                <div class="card-body">
                                    <p class="section-title">Order Value &amp; Advance</p>
                                    <table class="ws-table" id="advanceDetailsTable">
                                        <thead>
                                            <tr>
                                                <th>DESCRIPTION</th>
                                                <th style="width:18%">BASIC</th>
                                                <th style="width:16%">GST</th>
                                                <th style="width:18%">TOTAL</th>
                                                <th style="width:34px"></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr class="row-order">
                                                <td>ORDER VALUE</td>
                                                <td class="tr" id="order-value-basic" data-value="<?= $sheet['order']['basic'] ?>"><?= wop_money($sheet['order']['basic']) ?></td>
                                                <td class="tr"><?= wop_money($sheet['order']['gst']) ?></td>
                                                <td class="tr"><?= wop_money($sheet['order']['total']) ?></td>
                                                <td></td>
                                            </tr>
                                            <?php foreach ($sheet['advances'] as $a): $aid = (int)$a['advance_id']; ?>
                                                <tr class="adv-row" data-advance-id="<?= $aid ?>"
                                                    data-init-description="<?= htmlspecialchars($a['description']) ?>"
                                                    data-init-basic="<?= wop_input_value($a['basic_amount']) ?>">
                                                    <td><input type="text" form="advanceDetailsForm" name="advance[<?= $aid ?>][description]" value="<?= htmlspecialchars($a['description']) ?>" class="form-control adv-desc" maxlength="255" <?= $can_edit ? '' : 'readonly' ?>></td>
                                                    <td><input type="text" form="advanceDetailsForm" name="advance[<?= $aid ?>][basic_amount]" value="<?= wop_input_value($a['basic_amount']) ?>" class="form-control num adv-basic" inputmode="decimal" <?= $can_edit ? '' : 'readonly' ?>></td>
                                                    <td class="tr adv-gst"><?= wop_money($a['gst_amount']) ?></td>
                                                    <td class="tr adv-total"><?= wop_money($a['total_amount']) ?></td>
                                                    <td class="tc"><?php if ($can_edit): ?><button type="button" class="btn-del js-del-advance" title="Delete this advance"><i class="fa-solid fa-xmark"></i></button><?php endif; ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                            <tr class="total-row">
                                                <td>TOTAL ADVANCE</td>
                                                <td class="tr" id="adv-total-basic"></td>
                                                <td class="tr" id="adv-total-gst"></td>
                                                <td class="tr" id="adv-total-total"></td>
                                                <td></td>
                                            </tr>
                                        </tbody>
                                    </table>
                                    <div class="d-flex justify-content-between align-items-center mt-2">
                                        <div>
                                            <?php if ($can_add): ?>
                                                <button type="button" class="btn btn-sm btn-primary" id="addAdvanceRow"><i class="fa-solid fa-plus"></i> Add Advance</button>
                                            <?php endif; ?>
                                        </div>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="text-danger small" id="advanceError"></span>
                                            <button type="submit" form="advanceDetailsForm" class="btn btn-sm btn-success d-none" id="saveAdvanceButton"><i class="fa-solid fa-floppy-disk"></i> Save Advance</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Billing terms of this work order -->
                        <div class="col-lg-3 col-md-6">
                            <div class="card h-100">
                                <div class="card-body">
                                    <p class="section-title">GST Extra &middot; Billing Terms</p>
                                    <table class="ws-table">
                                        <thead>
                                            <tr><th>TERMS</th><th style="width:40%">BILLING</th></tr>
                                        </thead>
                                        <tbody>
                                            <?php $terms_total = 0; foreach ($sheet['terms'] as $t): $terms_total += (float)$t['wo_value_percentage']; ?>
                                                <tr>
                                                    <td><?= htmlspecialchars($t['short_form']) ?></td>
                                                    <td class="tc"><?= rtrim(rtrim(number_format((float)$t['wo_value_percentage'], 2), '0'), '.') ?>%</td>
                                                </tr>
                                            <?php endforeach; ?>
                                            <?php if (!$sheet['terms']): ?>
                                                <tr><td colspan="2" class="tc text-muted">No billing terms</td></tr>
                                            <?php endif; ?>
                                            <tr class="total-row">
                                                <td>TOTAL</td>
                                                <td class="tc"><?= rtrim(rtrim(number_format($terms_total, 2), '0'), '.') ?>%</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- Advance recovery % (was fixed text "50%" in the Excel sheet) -->
                        <div class="col-lg-2 col-md-6">
                            <div class="card h-100">
                                <div class="card-body">
                                    <p class="section-title">Advance Adjustment</p>
                                    <div class="recovery-text">
                                        Advance to be Adjusted @
                                        <input type="text" form="advanceDetailsForm" name="advance_recovery_percentage" id="recoveryPct"
                                               class="form-control" inputmode="decimal"
                                               value="<?= wop_input_value($sheet['recovery_pct']) ?>" data-init="<?= wop_input_value($sheet['recovery_pct']) ?>" <?= $can_edit ? '' : 'readonly' ?>>%
                                        of each running bill's basic value till the adjustment of advance.
                                    </div>
                                    <div class="small text-muted mt-2">Used to suggest column F for bills not saved yet.</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Bill grid - the Excel sheet -->
                    <div class="card mb-3">
                        <div class="card-body">
                            <form id="billDetailsForm" action="save_bill_details.php" method="POST">
                                <input type="hidden" name="work_order_id" value="<?= $work_order_id ?>">
                                <div class="table-scroll">
                                    <table class="ws-table" id="billDetailsTable">
                                        <thead>
                                            <tr class="grp">
                                                <th colspan="6" class="g-bill">BILL DETAILS</th>
                                                <th colspan="4" class="g-adv">ADVANCE DETAILS</th>
                                                <th colspan="4" class="g-pay">NORMAL PAYMENT DAYS</th>
                                            </tr>
                                            <tr class="letters">
                                                <th></th>
                                                <th>A</th>
                                                <th>B</th>
                                                <th>C</th>
                                                <th>D <br><small>(GST OF C)</small></th>
                                                <th>E <br><small>(C+D)</small></th>
                                                <th>F</th>
                                                <th>G <br><small>(GST OF F)</small></th>
                                                <th>H <br><small>(F+G)</small></th>
                                                <th>I <br><small>(2% OF C - F)</small></th>
                                                <th>J <br><small>(5% OF C)</small></th>
                                                <th>K <br><small>(H+I+J)</small></th>
                                                <th>L <br><small>(Manual)</small></th>
                                                <th>M <br><small>(E-K-L)</small></th>
                                            </tr>
                                            <tr class="names">
                                                <th style="width:36px">SL.</th>
                                                <th>Bill No.</th>
                                                <th>Bill Date</th>
                                                <th>Taxable Works Contract Basic Value</th>
                                                <th>GST Amount</th>
                                                <th>Total Bill Amount</th>
                                                <th>Basic Advance Adjusted</th>
                                                <th>GST on Advance Adjusted</th>
                                                <th>Total Advance Adjusted</th>
                                                <th>2% ITDS On Basic Value Less Advance Value</th>
                                                <th>Retention @ 5% of Basic Value</th>
                                                <th>Total Deductions</th>
                                                <th>Payment Received</th>
                                                <th>Payment Due</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (!$sheet['bills']): ?>
                                                <tr><td colspan="14" class="tc text-muted py-3">No bills have been made for this work order yet.</td></tr>
                                            <?php endif; ?>
                                            <?php foreach ($sheet['bills'] as $i => $b): $bid = $b['bill_entry_id']; ?>
                                                <tr class="bill-row<?= $b['saved'] ? '' : ' unsaved' ?>" data-bill-entry-id="<?= $bid ?>"
                                                    data-c="<?= $b['C'] ?>" data-d="<?= $b['D'] ?>" data-saved="<?= $b['saved'] ? 1 : 0 ?>"
                                                    data-init-f="<?= wop_input_value($b['F']) ?>" data-init-l="<?= wop_input_value($b['L']) ?>">
                                                    <td class="tc"><?= $i + 1 ?></td>
                                                    <td style="white-space:nowrap"><?= htmlspecialchars($b['bill_no']) ?></td>
                                                    <td style="white-space:nowrap"><?= $b['bill_date'] ? date('d-m-Y', strtotime($b['bill_date'])) : '' ?></td>
                                                    <td class="tr"><?= wop_money($b['C']) ?></td>
                                                    <td class="tr"><?= wop_money($b['D']) ?></td>
                                                    <td class="tr"><?= wop_money($b['E']) ?></td>
                                                    <td class="c-adv inp"><input type="text" name="bill[<?= $bid ?>][basic_advance_adjusted]" class="form-control num in-f" inputmode="decimal" value="<?= wop_input_value($b['F']) ?>" <?= $can_edit ? '' : 'readonly' ?>></td>
                                                    <td class="c-adv tr c-g"><?= wop_money($b['G']) ?></td>
                                                    <td class="c-adv tr c-h"><?= wop_money($b['H']) ?></td>
                                                    <td class="c-adv tr c-i"><?= wop_money($b['I']) ?></td>
                                                    <td class="c-pay tr c-j"><?= wop_money($b['J']) ?></td>
                                                    <td class="c-pay tr c-k"><?= wop_money($b['K']) ?></td>
                                                    <td class="c-pay inp"><input type="text" name="bill[<?= $bid ?>][payment_received]" class="form-control num in-l" inputmode="decimal" value="<?= wop_input_value($b['L']) ?>" <?= $can_edit ? '' : 'readonly' ?>></td>
                                                    <td class="c-pay tr c-m"><?= wop_money($b['M']) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                            <tr class="total-row">
                                                <td colspan="3" class="tr">TOTAL</td>
                                                <?php foreach (['C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M'] as $k): ?>
                                                    <td class="tr" id="tot-<?= $k ?>"><?= wop_money($sheet['totals'][$k]) ?></td>
                                                <?php endforeach; ?>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                                <div class="d-flex justify-content-between align-items-center mt-2 flex-wrap gap-2">
                                    <div class="legend">
                                        <?php if (array_filter($sheet['bills'], fn($b) => !$b['saved'])): ?>
                                            <span class="sw"></span>Not saved yet - F is suggested at the advance recovery %; check it and save.
                                        <?php endif; ?>
                                        Only F and L are entered; every other column is calculated.
                                    </div>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="text-danger small" id="billError"></span>
                                        <button type="submit" class="btn btn-sm btn-success d-none" id="saveButton"><i class="fa-solid fa-floppy-disk"></i> Save Bill Details</button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    <div class="kpi-row mb-3">
                        <div class="kpi k-adv"><div class="kpi-label">Advance Received (Basic)</div><div class="kpi-value" id="kpi-adv"></div></div>
                        <div class="kpi k-adv"><div class="kpi-label">Advance Adjusted (F)</div><div class="kpi-value" id="kpi-adjusted"></div></div>
                        <div class="kpi k-adv"><div class="kpi-label">Advance Balance</div><div class="kpi-value" id="kpi-balance"></div></div>
                        <div class="kpi k-pay"><div class="kpi-label">Retention Held (J)</div><div class="kpi-value" id="kpi-retention"></div></div>
                        <div class="kpi k-due"><div class="kpi-label">Payment Due (M)</div><div class="kpi-value" id="kpi-due"></div></div>
                    </div>
<?php endif; ?>
                </div>
            </div>
        </main>
        <?php include "./includes/footer.php"; ?>
    </div>
    <?php include "./plugins/footer_links.php"; ?>
    <script>
        $(function() {
            // ---------------------------------------------------------------- filter cascade
            $('#client_id').on('change', function() {
                const $site = $('#site_id'), $wo = $('#work_order_id');
                $wo.html('<option value="">Select Work Order</option>');
                if (!this.value) { $site.html('<option value="">Select Site</option>'); return; }
                $site.html('<option value="">Loading...</option>').prop('disabled', true);
                $.post('get_sites.php', { client_id: this.value }, null, 'json')
                    .done(function(data) {
                        $site.html('<option value="">Select Site</option>');
                        // get_sites.php already HTML-escapes site_name
                        $.each(data, (i, s) => $site.append($('<option>').val(s.site_id).html(s.site_name)));
                    })
                    .fail(() => Swal.fire('Error', 'Failed to load sites. Please try again.', 'error'))
                    .always(() => $site.prop('disabled', false));
            });
            $('#site_id').on('change', function() {
                const $wo = $('#work_order_id');
                if (!this.value) { $wo.html('<option value="">Select Work Order</option>'); return; }
                $wo.html('<option value="">Loading...</option>').prop('disabled', true);
                $.post('get_work_orders.php', { site_id: this.value, client_id: $('#client_id').val() }, null, 'json')
                    .done(function(data) {
                        $wo.html('<option value="">Select Work Order</option>');
                        $.each(data, (i, w) => $wo.append($('<option>').val(w.work_order_id).text(w.work_order_no)));
                    })
                    .fail(() => Swal.fire('Error', 'Failed to load work orders. Please try again.', 'error'))
                    .always(() => $wo.prop('disabled', false));
            });

            if (!$('#billDetailsTable').length) {
                return;   // no work order open
            }

            // ---------------------------------------------------------------- helpers
            // Same formulas and rates as config/wo_payment_functions.php.
            const ORDER_GST = 0.18, ITDS = 0.02, RETENTION = 0.05;
            const ADVANCE_SAVED = <?= json_encode($sheet ? $sheet['advance_basic'] : 0) ?>;   // advance basic the bills are adjusted against
            const r2 = n => Math.round((Number(n) + Number.EPSILON) * 100) / 100;
            const fmt = n => r2(n).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            // Parsed input: a number >= 0, or null when it isn't one.
            const num = v => {
                v = String(v ?? '').replace(/,/g, '').trim();
                if (v === '') return 0;
                return /^\d*\.?\d+$|^\d+\.$/.test(v) ? parseFloat(v) : null;
            };

            function calcRow(C, D, F, L) {
                const E = r2(C + D);
                const G = r2(F * (C > 0 ? D / C : ORDER_GST));
                const H = r2(F + G);
                const I = r2(Math.max(0, C - F) * ITDS);
                const J = r2(C * RETENTION);
                const K = r2(H + I + J);
                const M = r2(E - K - L);
                return { C, D, E, F, G, H, I, J, K, L, M };
            }

            // ---------------------------------------------------------------- bill grid
            function recalcBills() {
                const pct = num($('#recoveryPct').data('init')) || 0;   // saved %, as the server uses
                let remaining = ADVANCE_SAVED, error = '', dirty = false;
                const tot = { C: 0, D: 0, E: 0, F: 0, G: 0, H: 0, I: 0, J: 0, K: 0, L: 0, M: 0 };

                $('#billDetailsTable tr.bill-row').each(function() {
                    const $r = $(this), $f = $r.find('.in-f'), $l = $r.find('.in-l');
                    const C = Number($r.data('c')), D = Number($r.data('d'));
                    const billNo = $r.children().eq(1).text();
                    // Unsaved rows follow the suggestion until the user types their own F.
                    if (!$r.data('saved') && !$f.data('touched')) {
                        $f.val(r2(Math.max(0, Math.min(C * pct / 100, remaining))).toFixed(2));
                    }
                    let F = num($f.val()), L = num($l.val());
                    let fErr = '', lErr = '';
                    if (F === null) fErr = 'Enter a valid amount (0 or more).';
                    else if (F > C + 0.005) fErr = "Can't be more than the bill's basic value (C).";
                    else if (F > Math.max(0, remaining) + 0.005) fErr = "More than the advance still unrecovered (" + fmt(Math.max(0, remaining)) + ").";
                    if (L === null) lErr = 'Enter a valid amount (0 or more).';
                    $f.toggleClass('is-invalid', !!fErr).attr('title', fErr);
                    $l.toggleClass('is-invalid', !!lErr).attr('title', lErr);
                    if (!error && (fErr || lErr)) error = 'Bill ' + billNo + ': ' + (fErr || lErr);

                    const row = calcRow(C, D, F || 0, L || 0);
                    $r.find('.c-g').text(fmt(row.G));
                    $r.find('.c-h').text(fmt(row.H));
                    $r.find('.c-i').text(fmt(row.I));
                    $r.find('.c-j').text(fmt(row.J));
                    $r.find('.c-k').text(fmt(row.K));
                    $r.find('.c-m').text(fmt(row.M));
                    for (const k in tot) tot[k] = r2(tot[k] + row[k]);
                    remaining = r2(remaining - row.F);

                    if (!$r.data('saved') || r2(F) !== r2($r.data('init-f')) || r2(L) !== r2($r.data('init-l'))) dirty = true;
                });

                for (const k in tot) $('#tot-' + k).text(fmt(tot[k]));
                $('#kpi-adv').text(fmt(ADVANCE_SAVED));
                $('#kpi-adjusted').text(fmt(tot.F));
                $('#kpi-balance').text(fmt(ADVANCE_SAVED - tot.F));
                $('#kpi-retention').text(fmt(tot.J));
                $('#kpi-due').text(fmt(tot.M));

                $('#billError').text(error);
                <?php if ($can_edit): ?>
                $('#saveButton').toggleClass('d-none', !dirty).prop('disabled', !!error);
                <?php endif; ?>
            }

            $('#billDetailsTable').on('input', '.in-f', function() { $(this).data('touched', true); });
            $('#billDetailsTable').on('input', 'input', recalcBills);

            // ---------------------------------------------------------------- advances
            const ORDER_BASIC = Number($('#order-value-basic').data('value')) || 0;
            let newCounter = 0, deleted = 0;

            function recalcAdvances() {
                let tb = 0, tg = 0, tt = 0, error = '', dirty = deleted > 0;
                $('#advanceDetailsTable tr.adv-row').each(function() {
                    const $r = $(this), $b = $r.find('.adv-basic'), $d = $r.find('.adv-desc');
                    const basic = num($b.val());
                    $b.toggleClass('is-invalid', basic === null);
                    $d.toggleClass('is-invalid', $.trim($d.val()) === '');
                    if (basic === null && !error) error = 'Enter a valid basic amount (0 or more).';
                    if ($.trim($d.val()) === '' && !error) error = 'Every advance needs a description.';
                    const b = basic || 0, g = r2(b * ORDER_GST), t = r2(b + g);
                    $r.find('.adv-gst').text(fmt(g));
                    $r.find('.adv-total').text(fmt(t));
                    tb = r2(tb + b); tg = r2(tg + g); tt = r2(tt + t);
                    if ($r.hasClass('adv-new') || $d.val() !== String($r.data('init-description')) || r2(b) !== r2($r.data('init-basic'))) dirty = true;
                });
                if (!error && tb > ORDER_BASIC + 0.005) error = "Total advance can't be more than the order value (" + fmt(ORDER_BASIC) + ').';
                const pct = num($('#recoveryPct').val());
                $('#recoveryPct').toggleClass('is-invalid', pct === null || pct > 100);
                if (!error && (pct === null || pct > 100)) error = 'Advance recovery % must be between 0 and 100.';
                if (pct !== null && r2(pct) !== r2($('#recoveryPct').data('init'))) dirty = true;

                $('#adv-total-basic').text(fmt(tb));
                $('#adv-total-gst').text(fmt(tg));
                $('#adv-total-total').text(fmt(tt));
                $('#advanceError').text(error);
                $('#saveAdvanceButton').toggleClass('d-none', !dirty).prop('disabled', !!error);
            }

            $('#addAdvanceRow').on('click', function() {
                newCounter++;
                const key = 'new-' + newCounter;
                const $row = $(`
                    <tr class="adv-row adv-new">
                        <td><input type="text" form="advanceDetailsForm" name="advance[${key}][description]" value="Advance Payment" class="form-control adv-desc" maxlength="255"></td>
                        <td><input type="text" form="advanceDetailsForm" name="advance[${key}][basic_amount]" value="0.00" class="form-control num adv-basic" inputmode="decimal"></td>
                        <td class="tr adv-gst">0.00</td>
                        <td class="tr adv-total">0.00</td>
                        <td class="tc"><button type="button" class="btn-del js-del-advance" title="Remove this row"><i class="fa-solid fa-xmark"></i></button></td>
                    </tr>`);
                $('#advanceDetailsTable tr.total-row').before($row);
                $row.find('.adv-basic').trigger('focus').trigger('select');
                recalcAdvances();
            });

            $('#advanceDetailsTable').on('click', '.js-del-advance', function() {
                const $r = $(this).closest('tr');
                if ($r.hasClass('adv-new')) {
                    $r.remove();
                    recalcAdvances();
                    return;
                }
                Swal.fire({
                    title: 'Delete this advance?',
                    text: 'It is removed when you click Save Advance.',
                    icon: 'warning', showCancelButton: true, confirmButtonText: 'Delete', confirmButtonColor: '#dc3545'
                }).then(res => {
                    if (!res.isConfirmed) return;
                    $('#advanceDetailsForm').append($('<input type="hidden" name="delete[]">').val($r.data('advance-id')));
                    $r.remove();
                    deleted++;
                    recalcAdvances();
                });
            });

            $('#advanceDetailsTable').on('input', 'input', recalcAdvances);
            $('#recoveryPct').on('input', recalcAdvances);

            // ---------------------------------------------------------------- saving
            function submitAjax($form, $button) {
                const label = $button.html();
                $button.prop('disabled', true).html('<i class="fa-solid fa-spinner fa-spin"></i> Saving...');
                $.ajax({ url: $form.attr('action'), type: 'POST', data: $form.serialize(), dataType: 'json' })
                    .done(function(res) {
                        if (res.status === 'success') {
                            Swal.fire({ icon: 'success', title: 'Saved', text: res.message, timer: 1200, showConfirmButton: false })
                                .then(() => location.reload());
                        } else {
                            Swal.fire('Not saved', res.message || 'Could not save.', 'error');
                            $button.prop('disabled', false).html(label);
                        }
                    })
                    .fail(function(xhr) {
                        const msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'Could not reach the server. Please try again.';
                        Swal.fire('Not saved', msg, 'error');
                        $button.prop('disabled', false).html(label);
                    });
            }
            $('#billDetailsForm').on('submit', function(e) {
                e.preventDefault();
                submitAjax($(this), $('#saveButton'));
            });
            $('#advanceDetailsForm').on('submit', function(e) {
                e.preventDefault();
                submitAjax($(this), $('#saveAdvanceButton'));
            });

            recalcAdvances();
            recalcBills();
        });
    </script>
</body>

</html>
