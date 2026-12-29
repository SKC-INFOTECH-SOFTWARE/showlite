<?php
/**
 * The scrap bill screen, shared by scrap_bill_entry.php (new bill) and scrap_bill_details.php (view / edit).
 * Not a page of its own: the including page sets
 *   $mode            'new' | 'edit' | 'view'
 *   $page_title      <title> text
 *   $form            raw values: bill_no, bill_date, client_id, site_id, bank_master_id, way_bill_no, vehicle_text,
 *                    description, hsn_code, quantity, unit_rate, challan_ids[]   (escaped here)
 *   $scrap_type, $clients, $banks, $inter_by_client, $rates_intra, $rates_inter, $alert_message, $alert_type
 * edit / view also set $scrap_bill_id and $bill_no; edit sets $fy_range (the bill date must stay in it);
 * view sets $view_data: client_name, site_name, bank_text, taxable, cgst, sgst, igst, challans[] (rows to list),
 * $can_print.
 */
$is_new = $mode === 'new';
$is_edit = $mode === 'edit';
$is_view = $mode === 'view';
$h = function ($v) { return htmlspecialchars((string)$v); };
$fv = function ($k, $default = '') use ($form, $h) { return $h($form[$k] ?? $default); };
$ro = $is_view ? 'readonly' : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $h($page_title); ?></title>
    <?php include "./plugins/header_links.php"; ?>
    <style>
        body { margin: 0; }
        table { width: 100%; border-collapse: collapse; border: 1px solid #9da0a3; }
        td { border: 1px solid #9da0a3 !important; font-size: 15px !important; vertical-align: middle; }
        th { border: 1px solid #9da0a3 !important; text-align: center; font-size: 15px !important; background-color: #507596 !important; color: white !important; }
        .form-control, .form-select { font-size: 15px !important; padding: 5px !important; }
        .card-body { padding: 5px !important; }
        .app-content { padding: 5px !important; }
        .mb-2 { margin-bottom: 5px !important; }
        .header-info-table td { padding: 4px 8px !important; }
        .header-info-table .label-cell { background-color: #f1f3f5 !important; font-weight: 700; font-size: 14px !important; white-space: nowrap; }
        .section-title { font-size: 14px; font-weight: 700; color: #507596; margin: 6px 4px; text-transform: uppercase; letter-spacing: .03em; }
        .action-btn { font-size: 15px !important; padding: 8px 18px !important; border: none !important; border-radius: 5px !important; cursor: pointer !important; display: inline-flex !important; align-items: center !important; gap: 8px !important; text-decoration: none !important; }
        .btn-success { background-color: rgb(0, 185, 62) !important; color: #fff !important; box-shadow: 0 2px 4px rgba(0,0,0,.5) !important; }
        .btn-success:hover { background-color: rgb(2, 126, 53) !important; }
        .btn-success:disabled { background-color: #9ec9ab !important; box-shadow: none !important; cursor: not-allowed !important; }
        .btn-danger { background-color: rgb(243, 3, 27) !important; color: #fff !important; box-shadow: 0 2px 4px rgba(0,0,0,.5) !important; }
        .btn-warning { background-color: #ffc107 !important; color: #000 !important; box-shadow: 0 2px 4px rgba(0,0,0,.5) !important; }
        /* Print button: the same blue as Print on the W.O. / Direct bill details pages. */
        .btn-print-final { background-color: #0d6efd !important; border-color: #0d6efd !important; color: #fff !important; box-shadow: 0 2px 4px rgba(0,0,0,.5) !important; }
        .btn-print-final:hover { background-color: #0b5ed7 !important; border-color: #0a58ca !important; color: #fff !important; }
        .btn-secondary { color: #fff !important; }
        input:focus, select:focus { border-color: #507596 !important; box-shadow: 0 0 0 2px rgba(80,117,150,.25) !important; }
        input[readonly] { background-color: #eef1f4 !important; color: #495057 !important; }
        #challanTable tbody tr:nth-child(even) { background-color: rgba(0,0,0,.05); }
        #challanTable tbody tr:hover { background-color: rgba(0,0,0,.1); }
        #challanTable td, #challanTable th { padding: 5px 8px !important; }
        #challanTable td.num, #challanTable th.num { text-align: right !important; }
        #challanTable tr.empty-row td { text-align: center; color: #6c757d; font-style: italic; padding: 16px 8px !important; }
        #challanTable tfoot td { background-color: #507596 !important; color: #fff !important; font-weight: 700; }
        .tag-noclient { display: inline-block; font-size: 11px; background: #fff3cd; color: #7a5b00; border: 1px solid #ffe08a; border-radius: 3px; padding: 0 5px; margin-left: 6px; }
        a.challan-link, a.challan-link:hover { text-decoration: none !important; color: #0d6efd; font-weight: 600; }
        .item-table { table-layout: fixed; }
        .item-table th, .item-table td { padding: 4px 6px !important; }
        .item-table tbody input { width: 100%; box-sizing: border-box; height: 30px; text-align: right; }
        .item-table tbody input.txt { text-align: left; }
        .item-table tbody input.mid { text-align: center; }
        /* Summary rows share the item table's column grid: every amount ends under the VALUE column. */
        .item-table tfoot td { padding: 4px 6px !important; background: #fff; }
        .item-table tfoot td.lbl { text-align: right; font-weight: 600; }
        .item-table tfoot td.amt input { width: 100%; box-sizing: border-box; height: 30px; text-align: right; font-weight: 700; }
        .item-table tfoot tr.grand td { background-color: #507596 !important; color: #fff !important; }
        .item-table tfoot tr.grand td.amt { padding: 3px 6px !important; background-color: #507596 !important; }
        .item-table tfoot tr.grand td.lbl { display: table-cell; }
        .gst-chip { display: inline-block; margin-right: 40px; font-size: 12px; font-weight: 500; background: rgba(255,255,255,.18); border-radius: 3px; padding: 2px 8px; }
        .alert { position: relative; z-index: 1000; }
    </style>
    <script src="./includes/common.js"></script>
</head>
<body class="layout-fixed sidebar-expand-lg sidebar-mini bg-body-tertiary">
<div class="app-wrapper">
    <?php include "./includes/sidebar.php"; ?>
    <?php include "./includes/navbar.php"; ?>
    <main class="app-main pt-3">
        <div class="app-content">
            <div class="container-fluid">
                <form id="bill_form" method="POST" action="" autocomplete="off">
                    <?php if ($alert_message): ?>
                        <div class="alert alert-<?php echo $h($alert_type); ?> alert-dismissible fade show" role="alert">
                            <?php echo $alert_message; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>

                    <div class="card mb-2">
                        <div class="card-body">
                            <table class="header-info-table mb-2">
                                <tbody>
                                <tr>
                                    <td class="label-cell" style="width:10%;">Bill No</td>
                                    <td style="width:15%;"><input type="text" class="form-control form-control-sm" id="bill_no_show" value="<?php echo $fv('bill_no'); ?>" readonly tabindex="-1" <?php echo $is_new ? 'title="The final number is given when you Save"' : ''; ?>></td>
                                    <td class="label-cell" style="width:10%;">Customer <?php if (!$is_view): ?><span class="text-danger">*</span><?php endif; ?></td>
                                    <td style="width:30%;">
                                        <?php if ($is_view): ?>
                                            <input type="text" class="form-control form-control-sm" value="<?php echo $h($view_data['client_name']); ?>" readonly>
                                        <?php else: ?>
                                        <select class="form-select form-select-sm" id="client_id" name="client_id" required>
                                            <option value="">Select Customer</option>
                                            <?php foreach ($clients as $c): ?>
                                                <option value="<?php echo (int)$c['client_id']; ?>" <?php echo ((int)($form['client_id'] ?? 0) === (int)$c['client_id']) ? 'selected' : ''; ?>><?php echo $h(html_entity_decode($c['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8')); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <?php endif; ?>
                                    </td>
                                    <td class="label-cell" style="width:10%;">Way Bill No</td>
                                    <td><input type="text" class="form-control form-control-sm" name="way_bill_no" maxlength="50" value="<?php echo $fv('way_bill_no'); ?>" <?php echo $ro; ?>></td>
                                </tr>
                                <tr>
                                    <td class="label-cell">Bill Date <?php if (!$is_view): ?><span class="text-danger">*</span><?php endif; ?></td>
                                    <td><input type="date" class="form-control form-control-sm text-start" id="bill_date" name="bill_date" value="<?php echo $fv('bill_date', date('Y-m-d')); ?>"
                                        <?php if ($is_edit && !empty($fy_range)): ?>min="<?php echo $h($fy_min); ?>" max="<?php echo $h($fy_max); ?>" title="Must stay in the financial year of the bill number (<?php echo $h($fy_range); ?>)"<?php else: ?>min="2000-01-01"<?php endif; ?>
                                        <?php echo $is_view ? 'readonly' : 'required'; ?>></td>
                                    <td class="label-cell">Ship-To</td>
                                    <td>
                                        <?php if ($is_view): ?>
                                            <input type="text" class="form-control form-control-sm" value="<?php echo $h($view_data['site_name']); ?>" readonly>
                                        <?php else: ?>
                                        <select class="form-select form-select-sm" id="site_id" name="site_id">
                                            <option value="">Select Ship-To</option>
                                        </select>
                                        <?php endif; ?>
                                    </td>
                                    <td class="label-cell">Vehicle</td>
                                    <td><input type="text" class="form-control form-control-sm" name="vehicle_text" maxlength="100" value="<?php echo $fv('vehicle_text'); ?>" <?php echo $ro; ?>></td>
                                </tr>
                                <tr>
                                    <td class="label-cell">Bank</td>
                                    <td colspan="3">
                                        <?php if ($is_view): ?>
                                            <input type="text" class="form-control form-control-sm" value="<?php echo $h($view_data['bank_text']); ?>" readonly>
                                        <?php else: ?>
                                        <select class="form-select form-select-sm" id="bank_master_id" name="bank_master_id">
                                            <option value="">Select Bank</option>
                                            <?php foreach ($banks as $b): ?>
                                                <option value="<?php echo (int)$b['bank_master_id']; ?>" <?php echo ((int)($form['bank_master_id'] ?? 0) === (int)$b['bank_master_id']) ? 'selected' : ''; ?>><?php echo $h($b['bank_name'] . ' - ' . $b['branch_name'] . ' - A/c ' . $b['account_no']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <?php endif; ?>
                                    </td>
                                    <td class="label-cell">Chargeable To RCM</td>
                                    <td>
                                        <?php $rcm_yes = (string)($form['rcm_applicable'] ?? '0') === '1'; ?>
                                        <?php if ($is_view): ?>
                                            <input type="text" class="form-control form-control-sm" value="<?php echo $rcm_yes ? 'Yes' : 'No'; ?>" readonly>
                                        <?php else: ?>
                                        <select class="form-select form-select-sm" id="rcm_applicable" name="rcm_applicable">
                                            <option value="0" <?php echo $rcm_yes ? '' : 'selected'; ?>>No</option>
                                            <option value="1" <?php echo $rcm_yes ? 'selected' : ''; ?>>Yes</option>
                                        </select>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="card mb-2">
                        <div class="card-body">
                            <div class="section-title"><?php echo $is_view ? 'Scrap challans on this bill' : 'Scrap challans to bill <span class="text-danger">*</span>'; ?></div>
                            <table id="challanTable">
                                <colgroup>
                                    <?php if (!$is_view): ?><col style="width:4%"><?php endif; ?><col style="width:20%"><col style="width:11%"><col style="width:22%"><col style="width:28%"><col style="width:15%">
                                </colgroup>
                                <thead>
                                <tr>
                                    <?php if (!$is_view): ?><th><input type="checkbox" id="check_all" title="Select all" disabled></th><?php endif; ?>
                                    <th style="text-align:left;">Challan No</th>
                                    <th>Date</th>
                                    <th style="text-align:left;">Site</th>
                                    <th style="text-align:left;">Reference</th>
                                    <th class="num">Qty (KG.)</th>
                                </tr>
                                </thead>
                                <tbody id="challanRows">
                                <?php if ($is_view): ?>
                                    <?php foreach ($view_data['challans'] as $c): ?>
                                        <tr>
                                            <td><a class="challan-link" target="_blank" rel="noopener" href="challan_details_scrap.php?id=<?php echo (int)$c['challan_id']; ?>"><?php echo $h($c['challan_no']); ?></a></td>
                                            <td style="text-align:center;"><?php echo $c['challan_date'] ? $h(date('d/m/Y', strtotime($c['challan_date']))) : ''; ?></td>
                                            <td><?php echo $h($c['site_name'] ?: '—'); ?></td>
                                            <td><?php echo $h($c['reference'] ?: '—'); ?></td>
                                            <td class="num"><?php echo number_format((float)$c['challan_kg'], 3); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr class="empty-row"><td colspan="6">Select the customer to see its unbilled scrap challans.</td></tr>
                                <?php endif; ?>
                                </tbody>
                                <tfoot>
                                <?php if ($is_view): ?>
                                    <tr><td colspan="4" class="num" style="text-align:right;">Total of challans (<?php echo $h($scrap_type['unit']); ?>)</td><td class="num"><?php echo number_format(array_sum(array_column($view_data['challans'], 'challan_kg')), 3); ?></td></tr>
                                <?php else: ?>
                                    <tr><td colspan="5" class="num" style="text-align:right;">Total of ticked challans (<?php echo $h($scrap_type['unit']); ?>)</td><td class="num" id="challan_total">0.000</td></tr>
                                <?php endif; ?>
                                </tfoot>
                            </table>
                        </div>
                    </div>

                    <div class="card mb-2">
                        <div class="card-body">
                            <table class="item-table">
                                <colgroup>
                                    <col style="width:34%"><col style="width:12%"><col style="width:18%"><col style="width:16%"><col style="width:20%">
                                </colgroup>
                                <thead>
                                <tr>
                                    <th>DESCRIPTION</th>
                                    <th>HSN CODE</th>
                                    <th>QTY (KG.)</th>
                                    <th>RATE (Rs.)</th>
                                    <th>VALUE (Rs.)</th>
                                </tr>
                                </thead>
                                <tbody>
                                <tr>
                                    <td><input type="text" class="txt" id="description" name="description" maxlength="200" value="<?php echo $fv('description', $scrap_type['description']); ?>" <?php echo $is_view ? 'readonly' : 'required'; ?>></td>
                                    <td><input type="text" class="mid" id="hsn_code" name="hsn_code" maxlength="8" value="<?php echo $fv('hsn_code', '7602'); ?>" <?php echo $is_view ? 'readonly' : 'required'; ?>></td>
                                    <td><input type="text" class="mid" id="quantity" name="quantity" placeholder="0.000" maxlength="14" value="<?php echo $fv('quantity'); ?>" oninput="check_decimal(this);" <?php echo $is_view ? 'readonly' : 'required'; ?>></td>
                                    <td><input type="text" class="mid" id="unit_rate" name="unit_rate" placeholder="0.00" maxlength="12" value="<?php echo $fv('unit_rate'); ?>" oninput="check_decimal(this);" <?php echo $is_view ? 'readonly' : 'required'; ?>></td>
                                    <td><input type="text" id="value_show" value="<?php echo $is_view ? $h(inr_format($view_data['taxable'], 0)) : ''; ?>" readonly tabindex="-1"></td>
                                </tr>
                                </tbody>
                                <tfoot>
                                <?php $v_inter = $is_view && (float)$view_data['igst'] > 0; ?>
                                <tr class="grand">
                                    <td colspan="4" class="lbl"><span class="gst-chip" title="Decided by the customer's state">GST : <b id="gst_type_text"><?php echo $v_inter ? 'IGST' : 'CGST + SGST'; ?></b></span><span>Taxable Value</span></td>
                                    <td class="amt"><input type="text" id="taxable_show" value="<?php echo $is_view ? $h(inr_format($view_data['taxable'], 0)) : ''; ?>" readonly tabindex="-1"></td>
                                </tr>
                                <tr id="cgst_row" <?php echo $v_inter ? 'style="display:none;"' : ''; ?>><td colspan="4" class="lbl" id="cgst_label"><?php echo $is_view ? $h($tax_labels['cgst']) : ''; ?></td><td class="amt"><input type="text" id="cgst_show" value="<?php echo $is_view ? $h(inr_format($view_data['cgst'], 0)) : ''; ?>" readonly tabindex="-1"></td></tr>
                                <tr id="sgst_row" <?php echo $v_inter ? 'style="display:none;"' : ''; ?>><td colspan="4" class="lbl" id="sgst_label"><?php echo $is_view ? $h($tax_labels['sgst']) : ''; ?></td><td class="amt"><input type="text" id="sgst_show" value="<?php echo $is_view ? $h(inr_format($view_data['sgst'], 0)) : ''; ?>" readonly tabindex="-1"></td></tr>
                                <tr id="igst_row" <?php echo ($is_view && !$v_inter) ? 'style="display:none;"' : ''; ?>><td colspan="4" class="lbl" id="igst_label"><?php echo $is_view ? $h($tax_labels['igst']) : ''; ?></td><td class="amt"><input type="text" id="igst_show" value="<?php echo $is_view ? $h(inr_format($view_data['igst'], 0)) : ''; ?>" readonly tabindex="-1"></td></tr>
                                <tr class="grand"><td colspan="4" class="lbl"><span></span><span>This Bill Value</span></td><td class="amt"><input type="text" id="total_show" value="<?php echo $is_view ? $h(inr_format($view_data['taxable'] + $view_data['cgst'] + $view_data['sgst'] + $view_data['igst'], 0)) : ''; ?>" readonly tabindex="-1"></td></tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>

                    <div class="text-end pt-2 pb-3">
                        <?php if ($is_new): ?>
                            <button type="button" id="reset_btn" class="btn btn-danger action-btn"><i class="fa-solid fa-rotate-left"></i> Reset</button>
                            <button type="button" id="submit_btn" class="btn btn-success action-btn"><i class="fa-solid fa-check"></i> Submit</button>
                        <?php elseif ($is_edit): ?>
                            <a href="scrap_bill_details.php?id=<?php echo (int)$scrap_bill_id; ?>" class="btn btn-secondary action-btn"><i class="fa-solid fa-xmark"></i> Cancel</a>
                            <button type="button" id="submit_btn" class="btn btn-success action-btn"><i class="fa-solid fa-check"></i> Update Bill</button>
                        <?php else: ?>
                            <?php if (!empty($can_print)): ?>
                                <a href="scrap_bill_print.php?scrap_bill_id=<?php echo (int)$scrap_bill_id; ?>" class="btn btn-print-final action-btn" target="_blank" rel="noopener"><i class="fa-solid fa-print"></i> Print</a>
                            <?php endif; ?>
                            <button type="button" id="delete_bill_btn" class="btn btn-danger action-btn" data-bill-no="<?php echo $h($bill_no); ?>"><i class="fa-regular fa-trash-can"></i> Delete</button>
                            <a href="scrap_bill_details.php?id=<?php echo (int)$scrap_bill_id; ?>&edit=true" class="btn btn-warning action-btn"><i class="fa-solid fa-pen"></i> Edit</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </main>
    <?php include "./includes/footer.php"; ?>
</div>
<?php include "./plugins/footer_links.php"; ?>
<script src="includes/form_invalid_fields.js"></script>
<script>
$(document).ready(function () {
    setTimeout(function () { $('.alert-success').alert('close'); }, 5000);
<?php if ($is_view): ?>
    // ---------- Delete (latest bill of its series only; the server re-checks) ----------
    $('#delete_bill_btn').on('click', function () {
        var billNo = String($(this).data('bill-no'));
        var safe = $('<div>').text(billNo).html();
        Swal.fire({
            title: 'Delete this bill?',
            html: 'This will permanently delete scrap bill <strong>' + safe + '</strong>. Its challans become free to bill again. This cannot be undone.<br><br>Type the Bill No. <strong>' + safe + '</strong> below to confirm:',
            icon: 'warning',
            input: 'text',
            inputPlaceholder: billNo,
            showCancelButton: true,
            reverseButtons: true,
            confirmButtonText: 'Yes, delete permanently',
            confirmButtonColor: '#dc3545',
            cancelButtonText: 'Cancel',
            preConfirm: function (value) {
                if (value !== billNo) {
                    Swal.showValidationMessage('Bill No. does not match. Type it exactly as shown to confirm.');
                    return false;
                }
                return value;
            }
        }).then(function (result) {
            if (!result.isConfirmed) return;
            $.ajax({
                url: 'delete_scrap_bill.php',
                type: 'POST',
                data: { scrap_bill_id: <?php echo (int)$scrap_bill_id; ?>, confirm_bill_no: result.value },
                dataType: 'json',
                success: function (response) {
                    if (response.success) {
                        Swal.fire({ icon: 'success', title: 'Deleted', text: response.message, timer: 1500, showConfirmButton: false })
                            .then(function () { window.location.href = 'scrap_bill_entry.php'; });
                    } else {
                        Swal.fire({ icon: 'error', title: 'Delete failed', text: response.message });
                    }
                },
                error: function () { Swal.fire({ icon: 'error', title: 'Delete failed', text: 'Please try again.' }); }
            });
        });
    });
<?php else: ?>
    var interByClient = <?php echo json_encode($inter_by_client); ?>;
    var rates = { intra: <?php echo json_encode($rates_intra); ?>, inter: <?php echo json_encode($rates_inter); ?> };
    var taxLabels = <?php echo json_encode($tax_labels); ?>;
    var postedIds = <?php echo json_encode(array_map('intval', (array)($form['challan_ids'] ?? []))); ?>;
    var postedSite = <?php echo (int)($form['site_id'] ?? 0); ?>;
    var postedQty = <?php echo json_encode((string)($form['quantity'] ?? '')); ?>;
    var excludeBillId = <?php echo $is_edit ? (int)$scrap_bill_id : 0; ?>;
    var isEdit = <?php echo $is_edit ? 'true' : 'false'; ?>;

    function money(n) { return (Math.round(n) || 0).toLocaleString('en-IN'); }
    function r0(n) { return Math.round(n + 1e-9); }

    function isInter() {
        var cid = $('#client_id').val();
        return cid ? (interByClient[cid] !== false) : false;
    }

    function recalc() {
        var qty = parseFloat($('#quantity').val()) || 0;
        var rate = parseFloat($('#unit_rate').val()) || 0;
        var taxable = r0(qty * rate);
        var inter = isInter();
        var rt = inter ? rates.inter : rates.intra;
        var cgst = r0(taxable * rt.cgst / 100), sgst = r0(taxable * rt.sgst / 100), igst = r0(taxable * rt.igst / 100);
        $('#value_show, #taxable_show').val(money(taxable));
        $('#cgst_show').val(money(cgst)); $('#sgst_show').val(money(sgst)); $('#igst_show').val(money(igst));
        $('#cgst_label').text(taxLabels.cgst); $('#sgst_label').text(taxLabels.sgst); $('#igst_label').text(taxLabels.igst);
        $('#cgst_row, #sgst_row').toggle(!inter && rt.cgst > 0);
        $('#igst_row').toggle(inter && rt.igst > 0);
        $('#gst_type_text').text(inter ? 'IGST' : 'CGST + SGST');
        $('#total_show').val(money(taxable + cgst + sgst + igst));
    }

    function ticked() { return $('#challanRows .chk:checked'); }

    function refreshTotal(resetQty) {
        var sum = 0;
        ticked().each(function () { sum += parseFloat($(this).data('kg')) || 0; });
        $('#challan_total').text(sum.toFixed(3));
        var all = $('#challanRows .chk');
        $('#check_all').prop('disabled', !all.length).prop('checked', all.length > 0 && all.length === ticked().length);
        if (resetQty) { $('#quantity').val(sum > 0 ? sum.toFixed(3) : ''); }
        recalc();
    }

    function loadSites(clientId, selected) {
        var $s = $('#site_id').html('<option value="">Select Ship-To</option>');
        if (!clientId) return;
        $.post('get_sites.php', { client_id: clientId }, function (data) {
            $.each(data, function (i, site) {
                $s.append($('<option>').val(site.site_id).text($('<div>').html(site.site_name).text()));
            });
            if (selected) $s.val(String(selected));
        }, 'json');
    }

    function loadChallans(clientId, preTick) {
        var $b = $('#challanRows');
        if (!clientId) {
            $b.html('<tr class="empty-row"><td colspan="6">Select the customer to see its unbilled scrap challans.</td></tr>');
            refreshTotal(true);
            return;
        }
        $.post('get_scrap_challans.php', { client_id: clientId, exclude_scrap_bill_id: excludeBillId }, function (data) {
            $b.empty();
            if (!data || data.error || !data.length) {
                $b.html('<tr class="empty-row"><td colspan="6">No unbilled scrap challans for this customer.</td></tr>');
                refreshTotal(true);
                return;
            }
            data.forEach(function (c) {
                var $tr = $('<tr>');
                var $cb = $('<input type="checkbox" class="chk" name="challan_ids[]">').val(c.challan_id).data('kg', c.kg);
                if (preTick && preTick.indexOf(c.challan_id) !== -1) $cb.prop('checked', true);
                var $no = $('<td>').append($('<a class="challan-link" target="_blank" rel="noopener">').attr('href', 'challan_details_scrap.php?id=' + encodeURIComponent(c.challan_id)).text(c.challan_no));
                if (c.no_client) $no.append($('<span class="tag-noclient">no customer on challan</span>'));
                $tr.append($('<td style="text-align:center;">').append($cb), $no,
                    $('<td style="text-align:center;">').text(c.challan_date_formatted),
                    $('<td>').text(c.site_name || '—'), $('<td>').text(c.reference || '—'),
                    $('<td class="num">').text(parseFloat(c.kg).toFixed(3)));
                $b.append($tr);
            });
            // Opening a saved bill, or a failed save: keep the quantity already there instead of resetting it to the total.
            if (postedQty !== '' && preTick) { refreshTotal(false); postedQty = ''; } else { refreshTotal(true); }
        }, 'json').fail(function () {
            Swal.fire({ icon: 'error', title: 'Failed to load challans', text: 'Please try again.' });
        });
    }

    $('#client_id').on('change', function () {
        loadSites($(this).val(), 0);
        loadChallans($(this).val(), null);
        recalc();
    });
    $(document).on('change', '#challanRows .chk', function () { refreshTotal(true); });
    $('#check_all').on('change', function () { $('#challanRows .chk').prop('checked', this.checked); refreshTotal(true); });
    $('#quantity').on('input', function () { refreshTotal(false); });
    $('#unit_rate').on('input', recalc);
    // On leaving the field: quantity shows 3 decimals and rate 2, the same as they are saved.
    function fixDecimals(el, places) {
        var n = parseFloat(el.value);
        el.value = isNaN(n) ? '' : n.toFixed(places);
        recalc();
    }
    $('#quantity').on('change', function () { fixDecimals(this, 3); });
    $('#unit_rate').on('change', function () { fixDecimals(this, 2); });

<?php if ($is_new): ?>
    $('#bill_date').on('change', function () {
        // preview only; the real number is given at Save from the bill date's financial year
        var d = this.value; if (!d) return;
        var y = parseInt(d.substr(0, 4), 10), m = parseInt(d.substr(5, 2), 10);
        var s = m >= 4 ? y : y - 1;
        var fy = String(s).slice(-2) + '-' + String(s + 1).slice(-2);
        var cur = $('#bill_no_show').val().split('/');
        if (cur.length === 4 && cur[2] !== fy) { $('#bill_no_show').val('SCP/G/' + fy + '/…'); }
    });

    $('#reset_btn').on('click', function () {
        Swal.fire({
            title: 'Reset this form?',
            text: 'Everything entered so far will be cleared. This cannot be undone.',
            icon: 'warning',
            showCancelButton: true,
            reverseButtons: true,
            confirmButtonText: 'Yes, reset',
            confirmButtonColor: '#dc3545',
            cancelButtonText: 'Cancel'
        }).then(function (result) {
            if (result.isConfirmed) window.location.href = 'scrap_bill_entry.php';
        });
    });
<?php endif; ?>

    // Submit always asks first: the button, and Enter pressed inside a field, both come here.
    $('#submit_btn').on('click', function () {
        var formEl = document.getElementById('bill_form');
        if (!formReportInvalid(formEl)) return;
        if (!ticked().length) {
            Swal.fire({ icon: 'warning', title: 'No challan ticked', text: 'Tick at least one scrap challan to bill.' });
            return;
        }
        Swal.fire({
            title: isEdit ? 'Update this bill?' : 'Submit this bill?',
            text: 'Please confirm the details are correct before ' + (isEdit ? 'updating.' : 'submitting.'),
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: isEdit ? 'Yes, update' : 'Yes, submit',
            reverseButtons: true,
            confirmButtonColor: '#357ddc',
            cancelButtonText: 'Cancel'
        }).then(function (result) {
            if (!result.isConfirmed) return;
            if (!$(formEl).find('input[name="submit"]').length) {
                $('<input>').attr({ type: 'hidden', name: 'submit', value: '1' }).appendTo(formEl);
            }
            $('#submit_btn').prop('disabled', true);
            HTMLFormElement.prototype.submit.call(formEl);
        });
    });
    $('#bill_form').on('submit', function (e) {
        e.preventDefault();
        $('#submit_btn').trigger('click');
    });

    if ($('#client_id').val()) {
        loadSites($('#client_id').val(), postedSite);
        loadChallans($('#client_id').val(), postedIds.length ? postedIds : null);
    }
    recalc();
<?php endif; ?>
});
</script>
</body>
</html>
