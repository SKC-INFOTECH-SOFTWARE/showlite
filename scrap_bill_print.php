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

$bill_date = date('d-m-Y', strtotime($bill['bill_date']));

// Rate shown beside each tax line (from the tax master, e.g. "9%"): the rate column of the sheet.
// "For Showlite Aluminium Industries Pvt. Ltd.": the company name in capitals-and-small letters, with "(P) LTD." written out as on the sheet.
$for_company_raw = mb_convert_case(mb_strtolower(html_entity_decode((string)($company['company_name'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
$for_company = htmlspecialchars(preg_replace('/\(p\)\s*ltd\.?/i', 'Pvt. Ltd.', $for_company_raw), ENT_QUOTES | ENT_HTML5, 'UTF-8');

$gst_rates = direct_bill_gst_rates($conn, $is_igst);
$rate_pct = [];
foreach (['cgst', 'sgst', 'igst'] as $k) {
    $rate_pct[$k] = rtrim(rtrim(number_format((float)$gst_rates[$k], 2, '.', ''), '0'), '.') . '%';
}
// First three (blank) cells of every summary row: they carry on the Sl. No. / HSN / Description column lines.
$sum_blank = '<td></td><td></td><td></td>';

// "Our Challan No.": just the challan number and its date, as on the sheet. Layout by count so the bill keeps to ONE page:
//   1-3 challans: one per line; 4-8: two columns; 9 or more: a running line of smaller type.
// More than 6 also shortens the blank area of the item table (compact).
$challan_parts = [];
$compact = count($challans) > 6;
foreach ($challans as $c) {
    $challan_parts[] = ['no' => $c['challan_no'], 'date' => $c['challan_date'] ? date('d/m/Y', strtotime($c['challan_date'])) : ''];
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
        /* lighter bold for the company / invoice block (Segoe UI bold, lighter than Tahoma bold; falls back to Tahoma bold) */
        b.semi { font-family: 'Segoe UI', Tahoma, Verdana, sans-serif; font-weight: 700; }
        /* semi-bold (600), the same weight as the table header: HSN value, TOTAL / TOTAL AMOUNT */
        b.w6 { font-family: 'Segoe UI', Tahoma, Verdana, sans-serif; font-weight: 600; }
        /* Segoe UI bold (700) for a whole line, labels and values: challan, way bill and vehicle lines */
        .seg, .seg b { font-family: 'Segoe UI', Tahoma, Verdana, sans-serif; font-weight: 700; }
        /* the labels of the company block (Regd. Office, CIN, PAN, GSTIN, STATE) a little smaller than the values */
        table.co td.lbl b.semi { font-size: 11.5px; }
        @page { size: A4; margin: 0.6cm 1.2cm; background-color: white; }
        p { margin: 0; padding: 0; font-size: 12px; }
        .print_page {
            width: 21cm; min-height: 29.7cm;
            position: absolute; left: 50%; transform: translate(-50%, 0);
            /* Preview = the printed A4 sheet: 21 x 29.7 cm; the content box is 28.4 cm high, the same as in print, so the top and bottom margins match. Content starts 0.6 cm below the page margin (top margin 1.2 cm in all); the rest of the spare height is left at the bottom. */
            padding: 1.2cm 1.2cm 0.7cm; background-color: white;
            display: flex; flex-direction: column; justify-content: flex-start;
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
        .copies { font-size: 10.8px; text-align: right; white-space: nowrap; }
        /* Customer / Ship To block, as on the paper sheet: Times type; the customer side has a small
           Name: / Address: / State: label column, the ship-to side does not. */
        .party { display: grid; grid-template-columns: 60% 40%; align-items: baseline; }
        .party > :nth-child(odd) { padding-right: 14px; }
        .party, .party p, .party div { font-family: 'Times New Roman', Times, serif; }
        .party p { font-size: 12px; line-height: 1.45; }
        .party .head { font-size: 13.5px; font-weight: 700; }
        .party .rw { display: flex; align-items: baseline; margin-top: 8px; }
        .party .lb { flex: 0 0 68px; font-size: 11.5px; color: #000; }
        .party .lb.st { flex: 0 0 82px; font-size: 11.5px; font-weight: 700; color: #000; }
        .party .nm { font-size: 15.5px; font-weight: 700; }
        .party .ad { font-size: 11.5px; line-height: 1.4; }
        .party .sv { font-size: 11.5px; font-weight: 700; }
        .party .big { font-size: 14px; font-weight: 700; margin-top: 9px; }
        /* Item table, as on the paper sheet: outer box, header with no inner lines, only the Sl. No. | HSN | Description
           column lines run down the body, a rule above the amounts, double underline under TOTAL AMOUNT. */
        /* From the item table to the end the sheet is inset from the left (about 0.9 cm) and a little from the right (0.35 cm),
           so the table's right border is not on the page margin line, where a printer can cut it off. */
        .indent { margin-left: 0.9cm; margin-right: 0.35cm; }
        /* The outer box is a normal border on the wrapper (fully inside the page), not the collapsed table border:
           a collapsed border sits half outside the table edge, and at the right margin a printer / PDF viewer can cut it off. */
        .items-wrap { flex: 0 0 auto; border: 1px solid #000; }
        table.items { width: 100%; border-collapse: collapse; border: none; table-layout: fixed; }
        table.items th { border-bottom: 1px solid #000; padding: 14px 6px 12px; font-size: 12.5px; font-weight: 600; text-align: center; font-family: 'Segoe UI', Tahoma, Verdana, sans-serif; line-height: 1.5; }
        /* the Sl. No. | HSN | Description lines run through the header too */
        table.items th:nth-child(1), table.items th:nth-child(2) { border-right: 1px solid #000; }
        table.items td { padding: 3px 8px; font-size: 12.5px; vertical-align: top; }
        /* The Sl. No. | HSN | Description column lines are real cell borders (solid black, one pixel, so they stay sharp
           and line up with the header lines); the amount in words is laid over them (see tr.words). */
        table.items td.l1, table.items td.l2 { border-right: 1px solid #000; }
        table.items td.ctr { text-align: center; }
        table.items td.amt { text-align: right; }
        table.items tr.item td { padding-top: 20px; height: 105px; }
        table.items.compact tr.item td { height: 40px; }
        table.items tr.sum td { padding-top: 3px; padding-bottom: 3px; }
        table.items tr.sum td.k { text-align: right; padding-right: 10px; }
        /* TOTAL / SGST @ / CGST @ / IGST @ stand centred under Qty, their % under Rate */
        table.items tr.sum td.k.q { text-align: center; padding-left: 8px; padding-right: 8px; white-space: nowrap; }
        table.items tr.sum.bold td.k { font-weight: 600; font-family: 'Segoe UI', Tahoma, Verdana, sans-serif; }
        table.items tr.sum td.rt { text-align: center; }
        table.items tr.first td.amt { border-top: 1px solid #000; }
        table.items tr.grand td.amt { border-top: 1px solid #000; border-bottom: 3px double #000; font-weight: 700; }
        /* TOTAL AMOUNT label and amount: full bold (700), stronger than the TOTAL row above */
        table.items tr.sum.grand td.k { font-weight: 700; }
        /* Our Challan No. / Our Way Bill No. / Vehicle No.: same label width, so their values start in one column */
        .ref-lbl { flex: 0 0 auto; min-width: 112px; padding-right: 8px; white-space: nowrap; }
        /* The amount in words starts at the left edge of the box and runs across the column lines, as on the sheet:
           it is positioned inside the first cell, as wide as the text but at most 1300% of that cell (about 78% of the table),
           so it stops short of the E & O.E. column and a very long amount wraps onto a second line. It has a white
           background, so the column lines are hidden behind the words instead of running through the letters. */
        table.items tr.words td { height: 56px; padding-top: 0; padding-bottom: 0; }
        table.items tr.words td.l1 { position: relative; }
        table.items .words-text { position: absolute; left: 4px; top: 10px; width: max-content; max-width: 1300%; background: #fff; padding: 2px 6px; font-family: 'Segoe UI', Tahoma, Verdana, sans-serif; font-weight: 600; font-size: 12.5px; line-height: 1.45; }
        table.items tr.tail td { height: 20px; }
        .foot p { font-size: 12.5px; margin-top: 8px; }
        @media print {
            body { background-color: #fff; }
            /* A4 height less the @page top/bottom margins: the page is filled, with the signature / bank block at the foot. */
            .print_page { position: static; width: auto; min-height: 28.4cm; transform: none; left: auto; padding: 0.6cm 0 0; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
<button type="button" class="print-btn no-print" onclick="window.print()">🖨 Print</button>

<section class="print_page">
    <!-- logo | TAX INVOICE (centre of the page) | copy line: all three on one line, centred on the logo -->
    <div style="display:grid; grid-template-columns:1fr auto 1fr; align-items:center;">
        <div><img src="./dist/assets/img/logo.jpg" width="82px" alt="logo"></div>
        <div style="text-align:center;"><p class="serif" style="font-size:15.5px; font-weight:700; margin:0;">TAX INVOICE</p></div>
        <div class="copies">Customer's Copy / File Copy / Extra Copy</div>
    </div>

    <!-- company block | invoice no / date / contact -->
    <div class="row" style="margin-top:14px;">
        <div style="width:66%;">
            <p class="serif" style="font-size:17px; font-weight:700;"><?php echo challan_print_text($company['company_name'] ?? ''); ?></p>
            <table class="co" style="border-collapse:collapse; margin-top:3px;">
                <tr><td class="lbl"><b class="semi">Regd. Office</b></td><td style="padding:0 6px;">:</td><td style="font-size:11px;"><?php echo challan_print_text($company['regd_office'] ?? ''); ?></td></tr>
                <tr><td class="lbl"><b class="semi">CIN</b></td><td style="padding:0 6px;">:</td><td style="font-size:11px;"><?php echo challan_print_text($company['cin'] ?? ''); ?></td></tr>
                <tr><td class="lbl"><b class="semi">PAN</b></td><td style="padding:0 6px;">:</td><td style="font-size:11px;"><?php echo challan_print_text($company['pan_no'] ?? ''); ?></td></tr>
                <tr><td class="lbl"><b class="semi">GSTIN</b></td><td style="padding:0 6px;">:</td><td style="font-size:12px;"><b class="semi"><?php echo challan_print_text($company['gstin'] ?? ''); ?></b></td></tr>
                <tr><td class="lbl"><b class="semi">STATE</b></td><td style="padding:0 6px;">:</td><td style="font-size:11px;"><?php echo strtoupper(challan_print_text($company['state'] ?? '')); ?> &nbsp; : <b class="semi">State Code</b>: <?php echo challan_print_text($company['state_code'] ?? ''); ?></td></tr>
            </table>
        </div>
        <div style="width:34%; text-align:right; line-height:1.6;">
            <p style="font-size:12px;"><span style="font-size:12px;"><b class="semi" style="font-size:12px;">Invoice</b> No.:</span> <b class="semi" style="font-size:12px;"><?php echo sbp($bill['bill_no']); ?></b></p>
            <p style="font-size:12px;"><span style="font-size:11.5px;">Date:</span> <b class="semi" style="font-size:11.5px;"><?php echo sbp($bill_date); ?></b></p>
            <p style="margin-top:12px;">Email: <?php echo challan_print_text($company['email'] ?? ''); ?></p>
            <p>Phone: <?php if (!empty($company['phone_no2'])): ?>(M) <?php echo challan_print_text($company['phone_no2']); ?><br><?php endif; ?>(O) <?php echo challan_print_text($company['phone_no'] ?? ''); ?></p>
        </div>
    </div>
    <hr style="border:0; border-top:1px solid #333; margin:14px 0 18px;">

    <!-- customer (60%) | ship to (40%), as on the paper sheet. One grid row per line (name, address, state, GSTIN, PAN),
         so both sides stay level even when a name or address takes more lines on one side. -->
    <div class="party">
        <p class="head">Customer's Name:</p>
        <p class="head">Ship To :</p>
        <div class="rw" style="margin-top:12px;"><span class="lb">Name:</span><span class="nm"><?php echo challan_print_text($bill['client_name']); ?></span></div>
        <p class="nm" style="margin-top:12px;"><?php echo challan_print_text($ship_name); ?></p>
        <div class="rw"><span class="lb">Address:</span><span class="ad"><?php echo sbp_lines($bill['client_address']); ?></span></div>
        <p class="ad" style="margin-top:8px;"><?php echo sbp_lines($ship_address); ?></p>
        <div class="rw"><span class="lb">State:</span><span class="sv"><?php echo strtoupper(challan_print_text($bill['client_state'])); ?> &nbsp;State Code: <?php echo challan_print_text($bill['client_state_code']); ?></span></div>
        <div class="rw"><span class="lb st">State:</span><span class="sv"><?php echo strtoupper(challan_print_text($ship_state)); ?> &nbsp;State Code: <?php echo challan_print_text($ship_state_code); ?></span></div>
        <p class="big">GSTIN: <?php echo challan_print_text($bill['client_gstin']); ?></p>
        <p class="big">GSTIN: <?php echo challan_print_text($bill['client_gstin']); ?></p>
        <p class="big">INCOME TAX PAN: &nbsp;<?php echo challan_print_text($bill['client_pan']); ?></p>
        <p class="big">INCOME TAX PAN: &nbsp;<?php echo challan_print_text($bill['client_pan']); ?></p>
    </div>

    <!-- item table -->
    <div class="items-wrap indent" style="margin-top:20px;">
    <table class="items<?php echo $compact ? ' compact' : ''; ?>">
        <colgroup>
            <col style="width:6%"><col style="width:10%"><col style="width:40%"><col style="width:13%"><col style="width:13%"><col style="width:18%">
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
            <td class="l2 ctr"><b class="w6"><?php echo sbp($bill['hsn_code']); ?></b></td>
            <td><?php echo sbp($bill['description']); ?></td>
            <td class="ctr"><?php echo sbp($qty_text); ?></td>
            <td class="ctr"><?php echo sbp($rate_text); ?></td>
            <td class="amt"><?php echo inr_format($taxable, 0); ?></td>
        </tr>
        <tr class="sum bold first">
            <td class="l1"></td><td class="l2"></td>
            <td></td><td class="k q">TOTAL</td><td></td>
            <td class="amt"><?php echo inr_format($taxable, 0); ?></td>
        </tr>
        <?php if ($is_igst): ?>
        <tr class="sum">
            <td class="l1"></td><td class="l2"></td>
            <td></td><td class="k q">IGST @</td><td class="rt"><?php echo sbp($rate_pct['igst']); ?></td>
            <td class="amt"><?php echo inr_format($igst, 0); ?></td>
        </tr>
        <?php else: ?>
        <tr class="sum">
            <td class="l1"></td><td class="l2"></td>
            <td></td><td class="k q">SGST @</td><td class="rt"><?php echo sbp($rate_pct['sgst']); ?></td>
            <td class="amt"><?php echo inr_format($sgst, 0); ?></td>
        </tr>
        <tr class="sum">
            <td class="l1"></td><td class="l2"></td>
            <td></td><td class="k q">CGST @</td><td class="rt"><?php echo sbp($rate_pct['cgst']); ?></td>
            <td class="amt"><?php echo inr_format($cgst, 0); ?></td>
        </tr>
        <?php endif; ?>
        <tr class="sum bold grand">
            <td class="l1"></td><td class="l2"></td>
            <td class="k" colspan="3">TOTAL AMOUNT</td>
            <td class="amt"><?php echo inr_format($total, 0); ?></td>
        </tr>
        <tr class="words">
            <td class="l1"><div class="words-text">( Rupees <?php echo sbp(scrap_bill_amount_words($total)); ?> Only )</div></td><td class="l2"></td>
            <td colspan="3"></td>
            <td class="amt" style="font-size:9.5px; padding-top:12px;">E &amp; O.E.</td>
        </tr>
        <tr class="tail"><td class="l1"></td><td class="l2"></td><td colspan="4"></td></tr>
        </tbody>
    </table>
    </div>

    <!-- notes under the table -->
    <div class="foot indent" style="margin-top:14px;">
        <div class="row">
            <div style="width:56%; padding-right:10px;">
                <p style="margin-top:0;">Whether The Amount Is Chargeable To RCM: <b><?php echo !empty($bill['rcm_applicable']) ? 'Yes.' : 'No.'; ?></b></p>
            </div>
            <!-- fixed wording as on the sheet, starting where the Qty column starts (56%) and running to the right edge over Qty / Rate / Amount; the space below it is left free for a hand-written note -->
            <div style="width:44%;">
                <p style="font-size:15.5px; font-weight:700; white-space:nowrap; font-family:'Segoe UI', Tahoma, Verdana, sans-serif; margin-top:0; text-align:right;">INCOME TAX FORM NO. 27C - DUE</p>
            </div>
        </div>
        <div style="margin-top:10px; display:flex; align-items:flex-start;">
            <span class="seg ref-lbl">Our Challan No.:</span>
            <?php if (count($challan_parts) > 8): ?>
            <div class="seg" style="flex:1 1 auto; font-size:11px; line-height:1.55;">
                <?php foreach ($challan_parts as $i => $cp): ?>
                    <span style="white-space:nowrap;"><?php echo sbp($cp['no']); ?><?php if ($cp['date'] !== ''): ?> &nbsp;Dated: <?php echo sbp($cp['date']); ?><?php endif; ?></span><?php echo $i < count($challan_parts) - 1 ? ' &nbsp;&nbsp;&nbsp;&nbsp;&nbsp; ' : ''; ?>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div style="<?php echo count($challan_parts) > 3 ? 'display:grid; grid-template-columns:auto auto; column-gap:40px;' : ''; ?>">
                <?php foreach ($challan_parts as $cp): ?>
                    <div class="seg" style="line-height:<?php echo $compact ? '1.45' : '1.6'; ?>; white-space:nowrap;"><?php echo sbp($cp['no']); ?><?php if ($cp['date'] !== ''): ?> &nbsp;&nbsp; Dated: <?php echo sbp($cp['date']); ?><?php endif; ?></div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <div class="seg" style="margin-top:10px; display:flex; align-items:baseline;"><span class="ref-lbl">Our Way Bill No.:</span><span><?php echo trim((string)$bill['way_bill_no']) !== '' ? '<b>' . sbp($bill['way_bill_no']) . '</b>' : '<span style="display:inline-block; width:260px; border-bottom:1px solid #333;">&nbsp;</span>'; ?></span></div>
        <div class="seg" style="margin-top:10px; display:flex; align-items:baseline;"><span class="ref-lbl">Vehicle No.:</span><b><?php echo sbp($bill['vehicle_text'] ?? ''); ?></b></div>
    </div>

    <!-- bank | signature: pinned to the foot of the page -->
    <div class="row foot indent" style="margin-top:26px; align-items:baseline;">
        <div style="width:52%; padding-right:16px; line-height:1.55;">
            <?php if (!empty($bill['bank_name'])): ?>
                <p style="font-size:12.5px; margin-top:0;"><b class="semi" style="text-decoration: underline; text-decoration-color: #999999; text-decoration-thickness: 1px; text-underline-offset: 2px;">Our Bank A/c Details :</b></p>
                <p style="font-size:12.5px; margin-top:3px;"><b class="semi"><?php echo challan_print_text($bill['bank_name']); ?>,</b></p>
                <p style="font-size:12.5px; margin-top:0;"><b class="semi">C/A No. : <?php echo challan_print_text($bill['account_no']); ?></b></p>
                <p style="font-size:12.5px; margin-top:0;"><b class="semi">IFSC : <?php echo challan_print_text($bill['ifsc_code']); ?></b></p>
                <p style="font-size:12.5px; margin-top:8px;"><?php $br = trim(challan_print_text($bill['branch_name'])); echo $br . (preg_match('/branch$/i', $br) ? '' : ' Branch') . ','; ?></p>
                <p style="font-size:12.5px; margin-top:0;"><?php echo sbp_lines($bill['bank_address']); ?></p>
            <?php endif; ?>
        </div>
        <div style="width:48%; text-align:right;">
            <p style="font-size:12.5px; margin-top:0; white-space:nowrap; text-align:right;">For <?php echo $for_company; ?></p>
            <div style="height:84px;"></div>
        </div>
    </div>
</section>
</body>
</html>
