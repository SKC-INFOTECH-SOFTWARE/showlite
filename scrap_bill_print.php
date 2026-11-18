<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";
include_once "./config/format_helpers.php";
include "./config/scrap_bill_helpers.php";

// Legacy master data was saved HTML-encoded; decode then escape once (same helper idea as the challan prints).
if (!function_exists('challan_print_text')) {
    function challan_print_text($value) {
        $value = (string) $value;
        do {
            $previous = $value;
            $value = htmlspecialchars_decode($value, ENT_QUOTES | ENT_HTML5);
        } while ($value !== $previous);
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
// Text typed on the bill itself is stored as typed: escape once.
function sbp($v) { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8'); }
// Master text with line breaks (addresses).
function sbp_lines($v) { return nl2br(challan_print_text(trim((string)$v))); }

$scrap_bill_id = isset($_GET['scrap_bill_id']) ? (int)$_GET['scrap_bill_id'] : 0;

$stmt = $conn->prepare("
    SELECT sb.*,
           cm.name AS client_name, cm.address AS client_address, cm.state AS client_state,
           cm.state_code AS client_state_code, cm.gstin AS client_gstin, cm.pan_no AS client_pan,
           sm.site_name, sm.site_address, sm.state AS site_state, sm.state_code AS site_state_code,
           bm.bank_name, bm.account_no, bm.ifsc_code, bm.branch_name, bm.address AS bank_address
    FROM scrap_bills sb
    LEFT JOIN client_master cm ON cm.client_id = sb.client_id
    LEFT JOIN site_master sm ON sm.site_id = sb.site_id
    LEFT JOIN bank_master bm ON bm.bank_master_id = sb.bank_master_id
    WHERE sb.scrap_bill_id = ?
");
$stmt->bind_param("i", $scrap_bill_id);
$stmt->execute();
$bill = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$bill) {
    http_response_code(404);
    echo "<!DOCTYPE html><html><head><meta charset=\"UTF-8\"><title>Tax Invoice</title></head><body style=\"font-family:Verdana,sans-serif;padding:30px;\">Scrap bill not found. It may have been deleted.</body></html>";
    exit;
}

$company = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM company_details_master LIMIT 1")) ?: [];

$stmt = $conn->prepare("SELECT challan_no, challan_date, challan_kg FROM scrap_bill_challans WHERE scrap_bill_id = ? ORDER BY challan_date, challan_id");
$stmt->bind_param("i", $scrap_bill_id);
$stmt->execute();
$challans = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();


// ---- figures (all as stored on the bill) ----
$taxable = (float)$bill['taxable_value'];
$cgst = (float)$bill['cgst_value'];
$sgst = (float)$bill['sgst_value'];
$igst = (float)$bill['igst_value'];
$total = $taxable + $cgst + $sgst + $igst;
$is_igst = $igst > 0;

// Quantity: at least 2 decimals, a 3rd only when it is not zero (94.90, 94.905). Rate: no decimals unless it has them.
$qty_text = number_format((float)$bill['quantity'], 3, '.', '');
if (substr($qty_text, -1) === '0') $qty_text = substr($qty_text, 0, -1);
$rate_text = (abs((float)$bill['unit_rate'] - round((float)$bill['unit_rate'])) < 0.005)
    ? (string)(int)round((float)$bill['unit_rate'])
    : number_format((float)$bill['unit_rate'], 2, '.', '');

// Ship To: the site when there is one, otherwise the customer itself. GSTIN / PAN always the customer's.
$has_site = !empty($bill['site_id']) && !empty($bill['site_name']);
$ship_name = $has_site ? $bill['site_name'] : $bill['client_name'];
$ship_address = $has_site ? $bill['site_address'] : $bill['client_address'];
$ship_state = $has_site ? ($bill['site_state'] ?: $bill['client_state']) : $bill['client_state'];
$ship_state_code = $has_site ? ($bill['site_state_code'] ?: $bill['client_state_code']) : $bill['client_state_code'];

$bill_date = date('d-m-y', strtotime($bill['bill_date']));

// Rate shown beside each tax line (from the tax master, e.g. "9%"): the rate column of the sheet.
$gst_rates = direct_bill_gst_rates($conn, $is_igst);
$rate_pct = [];
foreach (['cgst', 'sgst', 'igst'] as $k) {
    $rate_pct[$k] = rtrim(rtrim(number_format((float)$gst_rates[$k], 2, '.', ''), '0'), '.') . '%';
}
// First three (blank) cells of every summary row: they carry on the Sl. No. / HSN / Description column lines.
$sum_blank = '<td></td><td></td><td></td>';

// "Our Challan No.": every challan on the bill with its Kg and date.
$challan_parts = [];
foreach ($challans as $c) {
    $challan_parts[] = '<b>' . sbp($c['challan_no']) . '</b> (' . number_format((float)$c['challan_kg'], 3, '.', '') . ' Kg)'
        . ($c['challan_date'] ? ' Dated: ' . date('d/m/Y', strtotime($c['challan_date'])) : '');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tax Invoice <?php echo sbp($bill['bill_no']); ?></title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0; padding: 0;
            font-family: Verdana, Tahoma, sans-serif;
            font-size: 12.5px;
            -webkit-print-color-adjust: exact; print-color-adjust: exact;
            background-color: #000000;
        }
        b, strong { font-family: Tahoma, Verdana, sans-serif; }
        @page { size: A4; margin: 0.6cm 1.2cm; background-color: white; }
        p { margin: 0; padding: 0; font-size: 12px; }
        .print_page {
            width: 21cm; min-height: 29.7cm;
            position: absolute; left: 50%; transform: translate(-50%, 0);
            /* Preview = the printed A4 sheet: 21 x 29.7 cm; the content box is 28.1 cm high, the same as in print. */
            padding: 0.6cm 1.2cm 1cm; background-color: white;
            display: flex; flex-direction: column;
        }
        .print-btn {
            position: fixed; top: 20px; left: 20px; z-index: 1000;
            padding: 10px 22px; background-color: #1f6feb; color: #fff; border: none; border-radius: 6px;
            font-size: 13.5px; font-weight: 700; font-family: Tahoma, Verdana, sans-serif; cursor: pointer;
            box-shadow: 0 2px 8px rgba(0,0,0,.4);
        }
        .print-btn:hover { background-color: #1a5fc9; }
        .row { display: flex; }
        .lbl { flex: 0 0 auto; white-space: nowrap; }
        .serif { font-family: 'Times New Roman', Times, serif; }
        .copies { font-size: 9.5px; text-align: right; white-space: nowrap; }
        .copies span { margin-left: 10px; white-space: nowrap; }
        .box { display: inline-block; width: 9px; height: 9px; border: 1px solid #333; vertical-align: -1px; margin-right: 3px; }
        .party p { font-size: 12px; line-height: 1.55; }
        .party .nm { font-size: 15.5px; font-weight: 700; font-family: 'Times New Roman', Times, serif; margin: 3px 0 4px; }
        .party .big { font-size: 13.5px; font-weight: 700; font-family: 'Times New Roman', Times, serif; margin-top: 5px; }
        /* Item table, as on the paper sheet: outer box, header with no inner lines, only the Sl. No. | HSN | Description
           column lines run down the body, a rule above the amounts, double underline under TOTAL AMOUNT. */
        table.items { width: 100%; border-collapse: collapse; border: 1px solid #333; table-layout: fixed; }
        table.items th { border-bottom: 1px solid #333; padding: 14px 6px 12px; font-size: 12.5px; font-weight: 600; text-align: center; font-family: Tahoma, Verdana, sans-serif; line-height: 1.5; }
        table.items td { padding: 3px 8px; font-size: 12.5px; vertical-align: top; }
        table.items td.l1, table.items td.l2 { border-right: 1px solid #333; }
        table.items td.ctr { text-align: center; }
        table.items td.amt { text-align: right; }
        table.items tr.item td { padding-top: 22px; height: 110px; }
        table.items tr.sum td { padding-top: 3px; padding-bottom: 3px; }
        table.items tr.sum td.k { text-align: right; padding-right: 10px; }
        table.items tr.sum.bold td.k { font-weight: 700; font-family: Tahoma, Verdana, sans-serif; }
        table.items tr.sum td.rt { text-align: center; }
        table.items tr.first td.amt { border-top: 1px solid #333; }
        table.items tr.grand td.amt { border-top: 1px solid #333; border-bottom: 3px double #333; font-weight: 700; font-family: Tahoma, Verdana, sans-serif; }
        table.items tr.words td { padding-top: 12px; padding-bottom: 4px; }
        table.items tr.tail td { height: 34px; }
        .foot p { font-size: 12.5px; margin-top: 8px; }
        @media print {
            body { background-color: #fff; }
            /* A4 height less the @page top/bottom margins: the page is filled, with the signature / bank block at the foot. */
            .print_page { position: static; width: auto; min-height: 28.1cm; transform: none; left: auto; padding: 0; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
<button type="button" class="print-btn no-print" onclick="window.print()">🖨 Print</button>

<section class="print_page">
    <!-- copy line + title -->
    <div class="row" style="align-items:flex-start;">
        <div style="width:25%;"><img src="./dist/assets/img/logo.jpg" width="62px" alt="logo"></div>
        <div style="width:30%; text-align:center;"><p class="serif" style="font-size:15.5px; font-weight:700; margin-top:8px;">TAX INVOICE</p></div>
        <div style="width:45%;" class="copies">
            <span><i class="box"></i>Customer's Copy</span><span><i class="box"></i>File Copy</span><span><i class="box"></i>Extra Copy</span>
        </div>
    </div>

    <!-- company block | invoice no / date / contact -->
    <div class="row" style="margin-top:14px;">
        <div style="width:66%;">
            <p class="serif" style="font-size:17px; font-weight:700;"><?php echo challan_print_text($company['company_name'] ?? ''); ?></p>
            <table style="border-collapse:collapse; margin-top:3px;">
                <tr><td class="lbl"><b>Regd. Office</b></td><td style="padding:0 6px;">:</td><td style="font-size:11px;"><?php echo challan_print_text($company['regd_office'] ?? ''); ?></td></tr>
                <tr><td class="lbl"><b>CIN</b></td><td style="padding:0 6px;">:</td><td style="font-size:11px;"><?php echo challan_print_text($company['cin'] ?? ''); ?></td></tr>
                <tr><td class="lbl"><b>PAN</b></td><td style="padding:0 6px;">:</td><td style="font-size:11px;"><?php echo challan_print_text($company['pan_no'] ?? ''); ?></td></tr>
                <tr><td class="lbl"><b>GSTIN</b></td><td style="padding:0 6px;">:</td><td style="font-size:12px;"><b><?php echo challan_print_text($company['gstin'] ?? ''); ?></b></td></tr>
                <tr><td class="lbl"><b>STATE</b></td><td style="padding:0 6px;">:</td><td style="font-size:11px;"><?php echo strtoupper(challan_print_text($company['state'] ?? '')); ?> &nbsp; : <b>State Code</b>: <?php echo challan_print_text($company['state_code'] ?? ''); ?></td></tr>
            </table>
        </div>
        <div style="width:34%; text-align:right; line-height:1.6;">
            <p style="font-size:12px;"><b>Invoice</b> No.: <b><?php echo sbp($bill['bill_no']); ?></b></p>
            <p style="font-size:12px;">Date: <b><?php echo sbp($bill_date); ?></b></p>
            <p style="margin-top:12px;">Email: <?php echo challan_print_text($company['email'] ?? ''); ?></p>
            <p>Phone: <?php if (!empty($company['phone_no2'])): ?>(M) <?php echo challan_print_text($company['phone_no2']); ?><br><?php endif; ?>(O) <?php echo challan_print_text($company['phone_no'] ?? ''); ?></p>
        </div>
    </div>
    <hr style="border:0; border-top:1px solid #333; margin:14px 0 18px;">

    <!-- customer | ship to -->
    <div class="row party">
        <div style="width:50%; padding-right:14px;">
            <p><b>Customer's Name:</b></p>
            <p class="nm" style="margin-top:12px;"><?php echo challan_print_text($bill['client_name']); ?></p>
            <p><?php echo sbp_lines($bill['client_address']); ?></p>
            <p style="margin-top:6px;">State: &nbsp;<b><?php echo strtoupper(challan_print_text($bill['client_state'])); ?></b> &nbsp;<b>State Code:</b> <?php echo challan_print_text($bill['client_state_code']); ?></p>
            <p class="big">GSTIN: <?php echo challan_print_text($bill['client_gstin']); ?></p>
            <p class="big">INCOME TAX PAN: <?php echo challan_print_text($bill['client_pan']); ?></p>
        </div>
        <div style="width:50%;">
            <p><b>Ship To :</b></p>
            <p class="nm" style="margin-top:12px;"><?php echo challan_print_text($ship_name); ?></p>
            <p><?php echo sbp_lines($ship_address); ?></p>
            <p style="margin-top:6px;">State: &nbsp;<b><?php echo strtoupper(challan_print_text($ship_state)); ?></b> &nbsp;<b>State Code:</b> <?php echo challan_print_text($ship_state_code); ?></p>
            <p class="big">GSTIN: <?php echo challan_print_text($bill['client_gstin']); ?></p>
            <p class="big">INCOME TAX PAN: <?php echo challan_print_text($bill['client_pan']); ?></p>
        </div>
    </div>

    <!-- item table -->
    <table class="items" style="margin-top:26px;">
        <colgroup>
            <col style="width:8%"><col style="width:10%"><col style="width:38%"><col style="width:13%"><col style="width:13%"><col style="width:18%">
        </colgroup>
        <thead>
        <tr>
            <th>Sl.<br>No.</th>
            <th>HSN<br>Code</th>
            <th>Description of Services / Goods</th>
            <th>Qty (Kg.)</th>
            <th>Rate (Rs.)<br>Per Kg.</th>
            <th>Total Amount<br>(Rs.)</th>
        </tr>
        </thead>
        <tbody>
        <tr class="item">
            <td class="l1 ctr">1</td>
            <td class="l2 ctr"><b><?php echo sbp($bill['hsn_code']); ?></b></td>
            <td><?php echo sbp($bill['description']); ?></td>
            <td class="ctr"><?php echo sbp($qty_text); ?></td>
            <td class="ctr"><?php echo sbp($rate_text); ?></td>
            <td class="amt"><?php echo inr_format($taxable, 0); ?></td>
        </tr>
        <tr class="sum bold first">
            <td class="l1"></td><td class="l2"></td>
            <td class="k">TOTAL</td><td></td><td></td>
            <td class="amt"><?php echo inr_format($taxable, 0); ?></td>
        </tr>
        <?php if ($is_igst): ?>
        <tr class="sum">
            <td class="l1"></td><td class="l2"></td>
            <td class="k">IGST @</td><td class="rt"><?php echo sbp($rate_pct['igst']); ?></td><td></td>
            <td class="amt"><?php echo inr_format($igst, 0); ?></td>
        </tr>
        <?php else: ?>
        <tr class="sum">
            <td class="l1"></td><td class="l2"></td>
            <td class="k">SGST @</td><td class="rt"><?php echo sbp($rate_pct['sgst']); ?></td><td></td>
            <td class="amt"><?php echo inr_format($sgst, 0); ?></td>
        </tr>
        <tr class="sum">
            <td class="l1"></td><td class="l2"></td>
            <td class="k">CGST @</td><td class="rt"><?php echo sbp($rate_pct['cgst']); ?></td><td></td>
            <td class="amt"><?php echo inr_format($cgst, 0); ?></td>
        </tr>
        <?php endif; ?>
        <tr class="sum bold grand">
            <td class="l1"></td><td class="l2"></td>
            <td class="k" colspan="3">TOTAL AMOUNT</td>
            <td class="amt"><?php echo inr_format($total, 0); ?></td>
        </tr>
        <tr class="words">
            <td class="l1"></td><td class="l2"></td>
            <td colspan="3">( Rupees <?php echo sbp(scrap_bill_amount_words($total)); ?> Only )</td>
            <td class="amt" style="font-size:9.5px;">E &amp; O.E.</td>
        </tr>
        <tr class="tail"><td class="l1"></td><td class="l2"></td><td colspan="4"></td></tr>
        </tbody>
    </table>

    <!-- notes under the table -->
    <div class="foot" style="margin-top:22px;">
        <p style="margin-top:0;">Whether The Amount Is Chargeable To RCM: <b>No.</b></p>
        <p style="margin-top:16px;">Our Challan No.: <?php echo implode(', ', $challan_parts); ?><?php if (count($challan_parts) > 1) echo ' &nbsp;( Total ' . count($challan_parts) . ' Challan Nos )'; ?></p>
        <p style="margin-top:16px;">Our Way Bill No.: <?php echo trim((string)$bill['way_bill_no']) !== '' ? '<b>' . sbp($bill['way_bill_no']) . '</b>' : '<span style="display:inline-block; width:260px; border-bottom:1px solid #333;">&nbsp;</span>'; ?></p>
        <p style="margin-top:16px;">Vehicle No.: <b><?php echo sbp($bill['vehicle_text'] ?? ''); ?></b></p>
    </div>

    <!-- bank | signature: pinned to the foot of the page -->
    <div class="row foot" style="margin-top:auto; padding-top:30px; align-items:flex-end;">
        <div style="width:58%; padding-right:16px; line-height:1.55;">
            <?php if (!empty($bill['bank_name'])): ?>
                <p style="font-size:13.5px; margin-top:0;"><b>Our Bank A/c Details :</b></p>
                <p style="font-size:13.5px; margin-top:3px;"><b><?php echo challan_print_text($bill['bank_name']); ?>,</b></p>
                <p style="font-size:13.5px; margin-top:0;"><b>C/A No. : <?php echo challan_print_text($bill['account_no']); ?></b></p>
                <p style="font-size:13.5px; margin-top:0;"><b>IFSC : <?php echo challan_print_text($bill['ifsc_code']); ?></b></p>
                <p style="font-size:12.5px; margin-top:8px;"><?php echo challan_print_text($bill['branch_name']); ?> Branch,</p>
                <p style="font-size:12.5px; margin-top:0;"><?php echo sbp_lines($bill['bank_address']); ?></p>
            <?php endif; ?>
        </div>
        <div style="width:42%; text-align:left;">
            <p style="font-size:11.5px; margin-top:0; white-space:nowrap;">For <?php echo challan_print_text($company['company_name'] ?? ''); ?></p>
            <div style="height:84px;"></div>
            <p style="font-size:11px; margin-top:0;">Authorised Signatory</p>
        </div>
    </div>
</section>
</body>
</html>
