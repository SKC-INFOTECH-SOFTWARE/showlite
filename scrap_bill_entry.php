<?php
include "./config/db.php";
include "./config/session.php";
include_once "./config/format_helpers.php";
include "./config/globals.php";
include "./config/scrap_bill_helpers.php";

$alert_message = '';
$alert_type = '';
if (isset($_SESSION['alert_message'])) {
    $alert_message = htmlspecialchars($_SESSION['alert_message']);
    $alert_type = $_SESSION['alert_type'];
    unset($_SESSION['alert_message'], $_SESSION['alert_type']);
}

// What the bill line is called and measured in comes from the SCRAP challan type, not typed here.
$scrap_type = ['description' => 'SCRAP', 'unit' => 'KG.'];
$res = mysqli_query($conn, "SELECT challan_for, top_display_note, default_unit FROM challan_for_master WHERE challan_related_to = 'OTHERS' AND short_form = 'SC' LIMIT 1");
if ($res && ($r = mysqli_fetch_assoc($res))) {
    $scrap_type['description'] = trim((string)($r['top_display_note'] ?: $r['challan_for']));
    $scrap_type['unit'] = trim((string)($r['default_unit'] ?: 'KG'));
}

$client_state_codes = direct_bill_client_state_codes($conn);
$inter_by_client = [];
foreach ($client_state_codes as $cid => $code) $inter_by_client[$cid] = ($code !== '19');
$rates_intra = direct_bill_gst_rates($conn, false);
$rates_inter = direct_bill_gst_rates($conn, true);

// ---------------- Save ----------------
$posted = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit'])) {
    $posted = $_POST;
    try {
        $bill_date = trim((string)($_POST['bill_date'] ?? ''));
        $client_id = (int)($_POST['client_id'] ?? 0);
        $site_id = (int)($_POST['site_id'] ?? 0);
        $bank_id = (int)($_POST['bank_master_id'] ?? 0);
        $description = trim(preg_replace('/\s+/', ' ', (string)($_POST['description'] ?? '')));
        $hsn_code = preg_replace('/\s+/', '', (string)($_POST['hsn_code'] ?? ''));
        $quantity = round((float)($_POST['quantity'] ?? 0), 3);
        $unit_rate = round((float)($_POST['unit_rate'] ?? 0), 2);
        $way_bill_no = trim(preg_replace('/\s+/', ' ', (string)($_POST['way_bill_no'] ?? '')));
        $vehicle_text = trim(preg_replace('/\s+/', ' ', (string)($_POST['vehicle_text'] ?? '')));
        $challan_ids = array_map('intval', (array)($_POST['challan_ids'] ?? []));

        $d = DateTime::createFromFormat('Y-m-d', $bill_date);
        if (!$d || $d->format('Y-m-d') !== $bill_date) throw new Exception("Enter a valid bill date.");
        if ($client_id <= 0) throw new Exception("Select the customer.");
        if ($description === '') throw new Exception("Enter the item description.");
        if (mb_strlen($description) > 200) throw new Exception("Description is too long (200 characters at most).");
        if (strpbrk($description, '<>') !== false) throw new Exception("Description cannot contain the characters < or >.");
        if (!preg_match('/^[0-9]{4,8}$/', $hsn_code)) throw new Exception("HSN code must be 4 to 8 digits.");
        if ($quantity <= 0 || $quantity > 999999999.999) throw new Exception("Enter the quantity in " . $scrap_type['unit'] . " (more than 0).");
        if ($unit_rate <= 0 || $unit_rate > 9999999999.99) throw new Exception("Enter the unit rate (more than 0).");
        foreach ([$way_bill_no, $vehicle_text] as $t) {
            if (strpbrk($t, '<>') !== false) throw new Exception("Way bill and vehicle cannot contain the characters < or >.");
        }
        if (mb_strlen($way_bill_no) > 50) throw new Exception("Way bill number is too long (50 characters at most).");
        if (mb_strlen($vehicle_text) > 100) throw new Exception("Vehicle is too long (100 characters at most).");

        $stmt = $conn->prepare("SELECT client_id FROM client_master WHERE client_id = ?");
        $stmt->bind_param("i", $client_id);
        $stmt->execute();
        if (!$stmt->get_result()->fetch_assoc()) throw new Exception("The selected customer was not found.");
        $stmt->close();

        $site_db = null;
        if ($site_id > 0) {
            $stmt = $conn->prepare("SELECT site_id FROM site_master WHERE site_id = ? AND client_id = ?");
            $stmt->bind_param("ii", $site_id, $client_id);
            $stmt->execute();
            if (!$stmt->get_result()->fetch_assoc()) throw new Exception("The selected Ship-To does not belong to this customer.");
            $stmt->close();
            $site_db = $site_id;
        }
        $bank_db = null;
        if ($bank_id > 0) {
            $stmt = $conn->prepare("SELECT bank_master_id FROM bank_master WHERE bank_master_id = ?");
            $stmt->bind_param("i", $bank_id);
            $stmt->execute();
            if (!$stmt->get_result()->fetch_assoc()) throw new Exception("The selected bank was not found.");
            $stmt->close();
            $bank_db = $bank_id;
        }

        $conn->begin_transaction();
        try {
            // Challans are checked against the database (and locked) inside the transaction.
            $rows = scrap_bill_validate_challans($conn, $client_id, $challan_ids, 0);
            $amt = scrap_bill_amounts($conn, $quantity, $unit_rate, scrap_bill_is_inter_state($conn, $client_id));
            $bill_no = scrap_bill_next_no($conn, $bill_date);
            $way_db = $way_bill_no === '' ? null : $way_bill_no;
            $veh_db = $vehicle_text === '' ? null : $vehicle_text;

            $stmt = $conn->prepare("INSERT INTO scrap_bills (bill_no, bill_date, client_id, site_id, description, hsn_code, quantity, unit_rate, taxable_value, cgst_value, sgst_value, igst_value, way_bill_no, vehicle_text, bank_master_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssiissddddddssi", $bill_no, $bill_date, $client_id, $site_db, $description, $hsn_code, $quantity, $unit_rate, $amt['taxable'], $amt['cgst'], $amt['sgst'], $amt['igst'], $way_db, $veh_db, $bank_db);
            $stmt->execute();
            $scrap_bill_id = $stmt->insert_id;
            $stmt->close();

            $stmt = $conn->prepare("INSERT INTO scrap_bill_challans (scrap_bill_id, challan_id, challan_no, challan_date, challan_kg) VALUES (?, ?, ?, ?, ?)");
            foreach ($rows as $row) {
                $stmt->bind_param("iissd", $scrap_bill_id, $row['challan_id'], $row['challan_no'], $row['challan_date'], $row['kg']);
                $stmt->execute();
            }
            $stmt->close();
            $conn->commit();
        } catch (mysqli_sql_exception $e) {
            $conn->rollback();
            if ((int)$e->getCode() === 1062) {
                throw new Exception("Another bill or user took one of these challans or this bill number at the same moment. Please try again.");
            }
            throw $e;
        } catch (Exception $e) {
            $conn->rollback();
            throw $e;
        }

        $_SESSION['alert_message'] = "Scrap bill " . $bill_no . " saved.";
        $_SESSION['alert_type'] = "success";
        header("Location: scrap_bill_entry.php");
        exit;
    } catch (mysqli_sql_exception $e) {
        app_log_exception($e);
        $alert_message = "The bill could not be saved. Please try again.";
        $alert_type = "danger";
    } catch (Exception $e) {
        $alert_message = htmlspecialchars($e->getMessage());
        $alert_type = "danger";
    }
}

$next_bill_no = scrap_bill_next_no($conn, $posted['bill_date'] ?? date('Y-m-d'));

$clients = mysqli_fetch_all(mysqli_query($conn, "SELECT client_id, name FROM client_master ORDER BY name"), MYSQLI_ASSOC);
$banks = mysqli_fetch_all(mysqli_query($conn, "SELECT bank_master_id, bank_name, branch_name, account_no FROM bank_master ORDER BY bank_name"), MYSQLI_ASSOC);
$val = function ($k, $default = '') use ($posted) { return htmlspecialchars((string)($posted[$k] ?? $default)); };
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Scrap Billing Entry</title>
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
        .action-btn { font-size: 15px !important; padding: 8px 18px !important; border: none !important; border-radius: 5px !important; cursor: pointer !important; display: inline-flex !important; align-items: center !important; gap: 8px !important; }
        .btn-success { background-color: rgb(0, 185, 62) !important; color: #fff !important; box-shadow: 0 2px 4px rgba(0,0,0,.5) !important; }
        .btn-success:hover { background-color: rgb(2, 126, 53) !important; }
        .btn-success:disabled { background-color: #9ec9ab !important; box-shadow: none !important; cursor: not-allowed !important; }
        .btn-danger { background-color: rgb(243, 3, 27) !important; color: #fff !important; box-shadow: 0 2px 4px rgba(0,0,0,.5) !important; }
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
        .item-table th, .item-table td { padding: 4px 6px !important; }
        .item-table input { width: 100%; box-sizing: border-box; height: 30px; text-align: right; }
        .item-table input.txt { text-align: left; }
        .sum-table td { padding: 4px 8px !important; }
        .sum-table .lbl { text-align: right; font-weight: 600; background: #fff; }
        .sum-table .amt { width: 22%; }
        .sum-table .amt input { width: 100%; text-align: right; font-weight: 700; height: 30px; box-sizing: border-box; }
        .sum-table tr.grand td.lbl { background-color: #507596 !important; color: #fff !important; }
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
                        <div class="alert alert-<?php echo htmlspecialchars($alert_type); ?> alert-dismissible fade show" role="alert">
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
                                    <td style="width:15%;"><input type="text" class="form-control form-control-sm" id="bill_no_show" value="<?php echo htmlspecialchars($next_bill_no); ?>" readonly tabindex="-1" title="The final number is given when you Save"></td>
                                    <td class="label-cell" style="width:10%;">Customer <span class="text-danger">*</span></td>
                                    <td style="width:30%;">
                                        <select class="form-select form-select-sm" id="client_id" name="client_id" required>
                                            <option value="">Select Customer</option>
                                            <?php foreach ($clients as $c): ?>
                                                <option value="<?php echo (int)$c['client_id']; ?>" <?php echo ((int)($posted['client_id'] ?? 0) === (int)$c['client_id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars(html_entity_decode($c['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8')); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td class="label-cell" style="width:10%;">Way Bill No</td>
                                    <td><input type="text" class="form-control form-control-sm" name="way_bill_no" maxlength="50" value="<?php echo $val('way_bill_no'); ?>"></td>
                                </tr>
                                <tr>
                                    <td class="label-cell">Bill Date <span class="text-danger">*</span></td>
                                    <td><input type="date" class="form-control form-control-sm text-start" id="bill_date" name="bill_date" value="<?php echo $val('bill_date', date('Y-m-d')); ?>" required></td>
                                    <td class="label-cell">Ship-To</td>
                                    <td>
                                        <select class="form-select form-select-sm" id="site_id" name="site_id">
                                            <option value="">Select Ship-To</option>
                                        </select>
                                    </td>
                                    <td class="label-cell">Vehicle</td>
                                    <td><input type="text" class="form-control form-control-sm" name="vehicle_text" maxlength="100" value="<?php echo $val('vehicle_text'); ?>"></td>
                                </tr>
                                <tr>
                                    <td class="label-cell">Bank</td>
                                    <td colspan="3">
                                        <select class="form-select form-select-sm" id="bank_master_id" name="bank_master_id">
                                            <option value="">Select Bank</option>
                                            <?php foreach ($banks as $b): ?>
                                                <option value="<?php echo (int)$b['bank_master_id']; ?>" <?php echo ((int)($posted['bank_master_id'] ?? 0) === (int)$b['bank_master_id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($b['bank_name'] . ' - ' . $b['branch_name'] . ' - A/c ' . $b['account_no']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td class="label-cell"></td>
                                    <td></td>
                                </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="card mb-2">
                        <div class="card-body">
                            <div class="section-title">Scrap challans to bill <span class="text-danger">*</span></div>
                            <table id="challanTable">
                                <colgroup>
                                    <col style="width:4%"><col style="width:20%"><col style="width:11%"><col style="width:22%"><col style="width:28%"><col style="width:15%">
                                </colgroup>
                                <thead>
                                <tr>
                                    <th><input type="checkbox" id="check_all" title="Select all" disabled></th>
                                    <th style="text-align:left;">Challan No</th>
                                    <th>Date</th>
                                    <th style="text-align:left;">Site</th>
                                    <th style="text-align:left;">Reference</th>
                                    <th class="num">Qty (KG.)</th>
                                </tr>
                                </thead>
                                <tbody id="challanRows">
                                <tr class="empty-row"><td colspan="6">Select the customer to see its unbilled scrap challans.</td></tr>
                                </tbody>
                                <tfoot>
                                <tr><td colspan="5" class="num" style="text-align:right;">Total of ticked challans (<?php echo htmlspecialchars($scrap_type['unit']); ?>)</td><td class="num" id="challan_total">0.000</td></tr>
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
                                    <td><input type="text" class="txt" id="description" name="description" maxlength="200" value="<?php echo $val('description', $scrap_type['description']); ?>" required></td>
                                    <td><input type="text" class="txt" id="hsn_code" name="hsn_code" maxlength="8" value="<?php echo $val('hsn_code', '7602'); ?>" required></td>
                                    <td>
                                        <input type="text" id="quantity" name="quantity" maxlength="14" value="<?php echo $val('quantity'); ?>" oninput="check_decimal(this);" required>                                    </td>
                                    <td><input type="text" id="unit_rate" name="unit_rate" maxlength="12" value="<?php echo $val('unit_rate'); ?>" oninput="check_decimal(this);" required></td>
                                    <td><input type="text" id="value_show" value="" readonly tabindex="-1"></td>
                                </tr>
                                </tbody>
                            </table>
                            <table class="sum-table">
                                <tbody>
                                <tr class="grand"><td class="lbl">Taxable Value</td><td class="amt"><input type="text" id="taxable_show" readonly tabindex="-1"></td></tr>
                                <tr id="gst_type_row"><td class="lbl">GST Type : <b id="gst_type_text">CGST + SGST</b> <span class="text-muted" style="font-weight:400; font-size:12px;">(from the customer's state)</span></td><td></td></tr>
                                <tr id="cgst_row"><td class="lbl" id="cgst_label"></td><td class="amt"><input type="text" id="cgst_show" readonly tabindex="-1"></td></tr>
                                <tr id="sgst_row"><td class="lbl" id="sgst_label"></td><td class="amt"><input type="text" id="sgst_show" readonly tabindex="-1"></td></tr>
                                <tr id="igst_row"><td class="lbl" id="igst_label"></td><td class="amt"><input type="text" id="igst_show" readonly tabindex="-1"></td></tr>
                                <tr class="grand"><td class="lbl">This Bill Value</td><td class="amt"><input type="text" id="total_show" readonly tabindex="-1"></td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="text-end pt-2 pb-3">
                        <button type="button" id="reset_btn" class="btn btn-danger action-btn"><i class="fa-solid fa-rotate-left"></i> Reset</button>
                        <button type="submit" name="submit" value="1" id="submit_btn" class="btn btn-success action-btn"><i class="fa-solid fa-check"></i> Submit</button>
                    </div>
                </form>
            </div>
        </div>
    </main>
    <?php include "./includes/footer.php"; ?>
</div>
<?php include "./plugins/footer_links.php"; ?>
<script>
$(document).ready(function () {
    setTimeout(function () { $('.alert-success').alert('close'); }, 5000);

    var interByClient = <?php echo json_encode($inter_by_client); ?>;
    var rates = { intra: <?php echo json_encode($rates_intra); ?>, inter: <?php echo json_encode($rates_inter); ?> };
    var taxLabels = <?php
        $lab = ['cgst' => 'CGST', 'sgst' => 'SGST', 'igst' => 'IGST'];
        $res = mysqli_query($conn, "SELECT cgst_desc, sgst_desc, igst_desc FROM bill_header_tax_master WHERE is_active=1 LIMIT 1");
        if ($res && ($t = mysqli_fetch_assoc($res))) { $lab = ['cgst' => $t['cgst_desc'] ?: 'CGST', 'sgst' => $t['sgst_desc'] ?: 'SGST', 'igst' => $t['igst_desc'] ?: 'IGST']; }
        echo json_encode($lab);
    ?>;
    var postedIds = <?php echo json_encode(array_map('intval', (array)($posted['challan_ids'] ?? []))); ?>;
    var postedSite = <?php echo (int)($posted['site_id'] ?? 0); ?>;
    var postedQty = <?php echo json_encode(isset($posted['quantity']) ? (string)$posted['quantity'] : ''); ?>;
    var unit = <?php echo json_encode(strtoupper($scrap_type['unit'])); ?>;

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
        $.post('get_scrap_challans.php', { client_id: clientId }, function (data) {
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
            // On a failed save, keep the quantity the user typed instead of resetting it to the total.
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

    $('#bill_date').on('change', function () {
        // preview only; the real number is given at Save from the bill date's financial year
        var d = this.value; if (!d) return;
        var y = parseInt(d.substr(0, 4), 10), m = parseInt(d.substr(5, 2), 10);
        var s = m >= 4 ? y : y - 1;
        var fy = String(s).slice(-2) + '-' + String(s + 1).slice(-2);
        var cur = $('#bill_no_show').val().split('/');
        if (cur.length === 4 && cur[2] !== fy) { $('#bill_no_show').val('SCP/G/' + fy + '/…'); }
    });

    $('#reset_btn').on('click', function () { window.location.href = 'scrap_bill_entry.php'; });

    $('#bill_form').on('submit', function (e) {
        if (!ticked().length) {
            e.preventDefault();
            Swal.fire({ icon: 'warning', title: 'No challan ticked', text: 'Tick at least one scrap challan to bill.' });
            return;
        }
        $('#submit_btn').prop('disabled', true);
    });

    if ($('#client_id').val()) {
        loadSites($('#client_id').val(), postedSite);
        loadChallans($('#client_id').val(), postedIds.length ? postedIds : null);
    }
    recalc();
});
</script>
</body>
</html>
