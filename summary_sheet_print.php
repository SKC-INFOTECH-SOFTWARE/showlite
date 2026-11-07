<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";
include "number_to_words_inr.php";

// Get bill_entry_id and (optionally) bill_summary_id from query parameters. With bill_summary_id,
// prints that single summary sheet. Without it, prints every summary
// sheet on the bill, one per page -- used for bulk-printing all of a bill's summaries in
// one print job instead of opening a tab per challan.
$bill_entry_id = isset($_GET['bill_entry_id']) ? (int)$_GET['bill_entry_id'] : 0;
$bill_summary_id = isset($_GET['bill_summary_id']) ? (int)$_GET['bill_summary_id'] : 0;

$bill_data = [];
$pages = []; // each entry: ['summary_data' => ..., 'summary_details' => ..., 'challans' => ...]
$error_message = '';

if ($bill_entry_id) {
    $stmt = $conn->prepare("
        SELECT
            be.bill_no,
            be.bill_date,
            be.work_order_id,
            be.client_id,
            be.site_id,
            w.work_order_no,
            w.work_order_date,
            c.name AS client_name,
            c.pan_no AS client_pan,
            s.site_name
        FROM bill_entries be
        LEFT JOIN work_orders w ON be.work_order_id = w.work_order_id
        LEFT JOIN client_master c ON be.client_id = c.client_id
        LEFT JOIN site_master s ON be.site_id = s.site_id
        WHERE be.bill_entry_id = ?
    ");
    $stmt->bind_param("i", $bill_entry_id);
    $stmt->execute();
    $bill_data = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    // One sheet per saved order summary (one Bill For, challans merged). With bill_summary_id only
    // that sheet prints; without it every summary of the bill prints, one per page.
    $summary_ids = [];
    if ($bill_summary_id) {
        $summary_ids = [$bill_summary_id];
    } elseif ($bill_data) {
        $stmt = $conn->prepare("SELECT bill_summary_id FROM bill_summary WHERE bill_entry_id = ? ORDER BY bill_summary_id");
        $stmt->bind_param("i", $bill_entry_id);
        $stmt->execute();
        $summary_ids = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'bill_summary_id');
        $stmt->close();
    }

    foreach ($summary_ids as $sid) {
        $sid = (int)$sid;
        $stmt = $conn->prepare("
            SELECT
                bs.bill_summary_id,
                bs.narration,
                bs.total_ordered,
                bs.total_previous,
                bs.total_this_bill,
                (bs.total_previous + bs.total_this_bill) AS total_qty_all,
                bs.total_amount_all,
                bs.wo_value_percentage,
                bs.bill_for_percentage_value AS bill_for_parcentage_value,
                btm.billing_term AS billing_term_name,
                btm.description AS billing_term_description
            FROM bill_summary bs
            LEFT JOIN billing_terms_master btm ON bs.billing_terms_id = btm.billing_terms_id
            WHERE bs.bill_summary_id = ? AND bs.bill_entry_id = ?
        ");
        $stmt->bind_param("ii", $sid, $bill_entry_id);
        $stmt->execute();
        $summary_data = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $summary_details = [];
        $challans = [];
        if (!empty($summary_data)) {
            $stmt = $conn->prepare("
                SELECT
                    bsd.window_no,
                    bsd.width,
                    bsd.height,
                    bsd.location,
                    bsd.description,
                    wod.short_description,
                    bsd.order_qty,
                    bsd.previous_qty,
                    bsd.this_bill_qty,
                    (bsd.previous_qty + bsd.this_bill_qty) AS total_qty,
                    bsd.rate,
                    bsd.total_amount
                FROM bill_summary_details bsd
                LEFT JOIN work_order_details wod ON bsd.work_order_detail_id = wod.work_order_detail_id
                WHERE bsd.bill_summary_id = ?
                ORDER BY wod.display_order, bsd.work_order_detail_id
            ");
            $stmt->bind_param("i", $sid);
            $stmt->execute();
            $summary_details = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            // Challans merged into this sheet, with how many sets each contributed.
            $stmt = $conn->prepare("
                SELECT bsc.challan_no, bsc.challan_date,
                       COALESCE((SELECT SUM(bsdc.qty)
                                   FROM bill_summary_detail_challan bsdc
                                   JOIN bill_summary_details bsd ON bsd.bill_summary_details_id = bsdc.bill_summary_details_id
                                  WHERE bsd.bill_summary_id = bsc.bill_summary_id AND bsdc.challan_id = bsc.challan_id), 0) AS total_qty
                FROM bill_summary_challan bsc
                WHERE bsc.bill_summary_id = ?
                ORDER BY bsc.bill_summary_challan_id
            ");
            $stmt->bind_param("i", $sid);
            $stmt->execute();
            $challans = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }

        if (!empty($summary_data) && !empty($challans)) {
            $pages[] = [
                'summary_data' => $summary_data,
                'summary_details' => $summary_details,
                'challans' => $challans,
            ];
        }
    }

    if (empty($bill_data) || empty($pages)) {
        $error_message = $bill_summary_id
            ? "No data found for the specified bill and summary."
            : "No Order Summary sheets found for this bill.";
    }
} else {
    $error_message = "Invalid bill ID.";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Summary Details</title>
    <style>
        /* Normalizes the box model, same as challan_print_materials.php -- without
           this an element with width:X% plus a border renders wider than X%. */
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 0;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10px;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
            background-color: #000000;
        }
        p {
            margin: 0;
            padding: 0;
            font-size: 10px;
        }

        @page {
            size: A4;
            margin: 0;
            background-color: white;
        }

        .print_page {
            width: 21cm;
            height: 29.7cm;
            margin: 0 auto;
            box-sizing: border-box;
            padding: 1.2cm 0.5cm 1.2cm 1.27cm;
            background-color: white;
            display: flex;
        }
        /* Second and later summary sheets start on a fresh page, both in the print
           dialog and in the on-screen preview (so scrolling shows one sheet at a time). */
        .print_page + .print_page {
            page-break-before: always;
            break-before: page;
            margin-top: 20px;
        }
        #page_margin {
            position: relative;
            flex: 1 1 auto;
            width: 100%;
            display: flex;
            flex-direction: column;
        }

        /* ---- Floating print button (screen only), same as challan_print_materials.php ---- */
        .print-btn {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1000;
            padding: 10px 22px;
            background-color: #1f6feb;
            color: #ffffff;
            border: none;
            border-radius: 6px;
            font-size: 13.5px;
            font-weight: 700;
            font-family: Arial, Helvetica, sans-serif;
            cursor: pointer;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.4);
        }
        .print-btn:hover {
            background-color: #1a5fc9;
        }

        @media print {
            body {
                margin: 0;
                padding: 0;
                font-family: Arial, Helvetica, sans-serif;
                font-size: 10px;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .print_page {
                width: 21cm;
                height: 29.7cm;
                border: none;
                margin: 0 auto;
                padding: 0;
                display: flex;
            }
            .print_page + .print_page {
                margin-top: 0;
            }
            #page_margin {
                padding: 1.2cm 0.5cm 1.2cm 1.27cm;
                border: none;
                box-sizing: border-box;
                flex: 1 1 auto;
                width: 100%;
                display: flex;
                flex-direction: column;
            }
            .no-print {
                display: none !important;
            }
        }
    </style>
</head>
<body>
    <button type="button" class="print-btn no-print" onclick="window.print()">🖨 Print</button>

    <?php if ($error_message): ?>
        <section class="print_page">
            <div id="page_margin">
                <p style="color: red; text-align: center;"><?php echo htmlspecialchars($error_message); ?></p>
            </div>
        </section>
    <?php endif; ?>
    <?php foreach ($pages as $page): ?>
        <?php
        $summary_data = $page['summary_data'];
        $summary_details = $page['summary_details'];
        $challans = $page['challans'];
        $challans_total_sets = array_sum(array_map(fn($c) => (float)$c['total_qty'], $challans));
        ?>
    <section class="print_page">
        <div id="page_margin">
                <div style="display: flex; margin-top: 2px;">
                    <div style="width: 50%; display: flex;">
                        <div style="width: 100%;">
                            <span style="font-size: 11px;">FROM: SHOWLITE</span>
                        </div>
                    </div>
                    <div style="width: 50%; text-align: right;">
                        <span style="font-size: 11px;">WORK ORDER NO: <?php echo htmlspecialchars($bill_data['work_order_no'] ?: 'Direct'); ?></span>
                    </div>
                </div>

                <div style="display: flex; margin-top: 2px;">
                    <div style="width: 70%;"></div>
                    <div style="width: 30%;">
                        <div style="text-align:right;">DT: <?php echo date('d/m/Y', strtotime($bill_data['work_order_date'] ?: date('Y-m-d'))); ?></div>
                    </div>
                </div>

                <div style="display: flex; margin-top: 2px;">
                    <div style="width: 70%;">
                        <div style="display: flex;">
                            <div style="width: 100%; display: flex;">
                                <div style="width: 39.7%;">
                                    <span style="font-size: 11px;">Enclosure to our Bill No. <?php echo htmlspecialchars($bill_data['bill_no']); ?></span>
                                </div>
                                <div style="padding-right: 5px;">
                                    <span style="font-size: 11px;">Dt. <?php echo date('d/m/Y', strtotime($bill_data['bill_date'])); ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div style="width: 30%;">
                        <div style="text-align:right;">Revised No.</div>
                    </div>
                </div>

                <div style="margin-top: 15px; border-top:1px solid #333;border-left:1px solid #333;border-right:1px solid #333;">
                    <div style="display: flex;">
                        <div style="width: 60%; display: flex; padding: 5px 0 5px 5px;">
                            <div style="font-size: 10.5px;">
                                <b><?php echo htmlspecialchars($bill_data['client_name']) . ' - PAN - ' . htmlspecialchars($bill_data['client_pan']); ?></b>
                            </div>
                        </div>
                        <div style="width: 40%; border-left: 1px solid #333; border-bottom: 1px solid #333; padding: 5px;">
                            <div style="text-align:center;">
                                <b>FOR <?php echo htmlspecialchars($summary_data['billing_term_name']); ?></b>
                            </div>
                        </div>
                    </div>

                    <div style="display: flex; margin-top: 10px; padding: 0 5px 5px 5px;">
                        <div style="width: 100%; display: flex;">
                            <div style="width: 100%;">
                                <span style="font-size: 11px;"><b>SITE: <?php echo htmlspecialchars($bill_data['site_name']); ?></b></span>
                            </div>
                        </div>
                    </div>
                </div>

                <div style="width: 100%; flex: 1 0 auto; display: flex; flex-direction: column; border-left: 1px solid #333; border-right: 1px solid #333; border-bottom: 1px solid #333;">
                    <div style="display: flex; align-items: flex-end; padding-bottom: 5px; border-bottom: 1px solid #333;">
                        <div style="width: 5%; text-align: center;">
                            <p style="font-size: 9px;"><b>SL. No.</b></p>
                        </div>
                        <div style="width: 95%;">
                            <div style="width: 100%; font-size: 9px; line-height: 1.4;">
                                <div style="display: flex; align-items: flex-end;">
                                    <div style="width: 8%; text-align:center;"><b>WINDOW<br>NO</b></div>
                                    <div style="width: 17.5%; text-align:center;"><b>SIZE IN MM<br>WIDTH X HEIGHT</b></div>
                                    <div style="width: 23%; text-align:left;"><b>DESCRIPTION</b></div>
                                    <div style="width: 10%; text-align:center;"><b>QTY.<br>ORDERED</b></div>
                                    <div style="width: 10%; text-align:center;"><b>PREVIOUS<br>Nos.</b></div>
                                    <div style="width: 10%; text-align:center;"><b>THIS BILL<br>Nos.</b></div>
                                    <div style="width: 10%; text-align:center;"><b>TOTAL<br>Nos.</b></div>
                                    <div style="width: 10%; text-align:center;"><b>FULL<br>UNIT RATE<br>PER<br>WINDOW<br>(Rs.)</b></div>
                                    <div style="width: 10%; text-align:right; padding-right:5px;"><b>VALUE<br>This Bill Qty.<br>x Full Unit<br>Rate<br>(Rs.)</b></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <?php foreach ($summary_details as $index => $detail): ?>
                        <div style="display: flex; margin-top: 5px;">
                            <div style="width: 5%; text-align: center;">
                                <div><p><?php echo $index + 1; ?></p></div>
                            </div>
                            <div style="width: 95%;">
                                <div style="width: 100%; font-size: 10.5px;">
                                    <div style="display: flex;">
                                        <div style="width: 8%; text-align:center; padding-top: 5px;"><?php echo htmlspecialchars($detail['window_no']); ?></div>
                                        <div style="width: 8%; text-align:center; padding-top: 5px;"><?php echo (int)$detail['width']; ?></div>
                                        <div style="width: 1.5%; text-align:center; padding-top: 5px;">X</div>
                                        <div style="width: 8%; text-align:center; padding-top: 5px;"><?php echo (int)$detail['height']; ?></div>
                                        <div style="width: 23%; text-align:left; padding-top: 5px;"><?php echo htmlspecialchars($detail['short_description'] ?: $detail['description']); ?></div>
                                        <div style="width: 10%; text-align:center;"><?php echo round($detail['order_qty']); ?></div>
                                        <div style="width: 10%; text-align:center;"><?php echo round($detail['previous_qty']); ?></div>
                                        <div style="width: 10%; text-align:center;"><?php echo round($detail['this_bill_qty']); ?></div>
                                        <div style="width: 10%; text-align:center;"><?php echo round($detail['total_qty']); ?></div>
                                        <div style="width: 10%; text-align:right; padding-right:5px;"><?php echo number_format(round($detail['rate'])); ?></div>
                                        <div style="width: 10%; text-align:right; padding-right:5px;"><?php echo number_format(round($detail['total_amount'])); ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <div style="display: flex; margin-top: 5px;">
                        <div style="width: 5%; text-align: center;">
                            <div><p></p></div>
                        </div>
                        <div style="width: 95%;">
                            <div style="width: 100%; font-size: 10.5px;">
                                <div style="display: flex;">
                                    <div style="width: 8%; text-align:center; padding-top: 5px;"></div>
                                    <div style="width: 8%; text-align:center; padding-top: 5px;"></div>
                                    <div style="width: 1.5%; text-align:center; padding-top: 5px;"></div>
                                    <div style="width: 8%; text-align:center; padding-top: 5px;"></div>
                                    <div style="width: 23%; text-align:left; padding-top: 5px;"></div>
                                    <div style="width: 10%; padding-top: 5px; padding-bottom: 5px; text-align:center; border-top: 1px solid #333; border-bottom: 1px solid #333;">
                                        <b><?php echo round($summary_data['total_ordered']); ?></b>
                                    </div>
                                    <div style="width: 10%; padding-top: 5px; padding-bottom: 5px; text-align:center; border-top: 1px solid #333; border-bottom: 1px solid #333;">
                                        <b><?php echo round($summary_data['total_previous']); ?></b>
                                    </div>
                                    <div style="width: 10%; padding-top: 5px; padding-bottom: 5px; text-align:center; border-top: 1px solid #333; border-bottom: 1px solid #333;">
                                        <b><?php echo round($summary_data['total_this_bill']); ?></b>
                                    </div>
                                    <div style="width: 10%; padding-top: 5px; padding-bottom: 5px; text-align:center; border-top: 1px solid #333; border-bottom: 1px solid #333;">
                                        <b><?php echo round($summary_data['total_qty_all']); ?></b>
                                    </div>
                                    <div style="width: 10%; padding-top: 5px; padding-bottom: 5px; text-align:right; border-top: 1px solid #333; border-bottom: 1px solid #333; padding-right:5px;">
                                        <b><?php echo number_format(round($summary_data['total_qty_all'] ? $summary_data['total_amount_all'] / $summary_data['total_qty_all'] : 0)); ?></b>
                                    </div>
                                    <div style="width: 10%; padding-top: 5px; padding-bottom: 5px; text-align:right; border-top: 1px solid #333; border-bottom: 1px solid #333; padding-right:5px;">
                                        <b><?php echo number_format(round($summary_data['total_amount_all'])); ?></b>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div style="display: flex; margin-top: 20px;">
                        <div style="width: 5%; text-align: center;">
                            <div><p></p></div>
                        </div>
                        <div style="width: 95%;">
                            <div style="width: 100%; font-size: 10.5px;">
                                <div style="display: flex; align-items: center;">
                                    <div style="width: 84%; padding-top: 5px; padding-bottom: 5px; text-align:right; padding-right:5px; font-size: 10.5px;">
                                        <b><?php echo htmlspecialchars($summary_data['billing_term_description']); ?> (<?php echo number_format($summary_data['wo_value_percentage'], 2); ?>% OF THE ABOVE)</b>
                                    </div>
                                    <div style="width: 16%; padding-top: 5px; padding-bottom: 5px; text-align:right; border-top: 1px solid #333; border-bottom: 1px solid #333; border-left: 1px solid #333; padding-right:5px; font-size: 10.5px;">
                                        <b><?php echo number_format(round($summary_data['bill_for_parcentage_value'])); ?></b>
                                    </div>
                                </div>
                                <div style="display: flex; margin-top: 8px;">
                                    <div style="width: 84%;"></div>
                                    <div style="width: 16%; text-align:right; padding-right:5px; font-size: 9px;">
                                        Extra GST applicable<br>(See Bill)
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Grows to absorb whatever vertical space is left, pushing the
                         challan/set table below down to the bottom of this box -- no
                         fixed row count or assumed row height (previously computed from
                         a hardcoded 570px box height, which broke as soon as content
                         length varied and risked mid-page cuts in the PDF). -->
                    <div style="flex: 1 0 auto;"></div>

                    <div style="display: flex;">
                        <div style="width: 10%; text-align: center; border-top: 1px solid #333; border-bottom: 1px solid #333;">
                            <div style="margin-top: 3px; margin-bottom: 3px;"><b>NO.</b></div>
                        </div>
                        <div style="width: 15%; text-align: center; border-top: 1px solid #333; border-bottom: 1px solid #333;">
                            <div style="margin-top: 3px; margin-bottom: 3px;"><b>CHL.NO./DETAIL</b></div>
                        </div>
                        <div style="width: 10%; text-align: center; border-top: 1px solid #333; border-bottom: 1px solid #333;">
                            <div style="margin-top: 3px; margin-bottom: 3px;"><b>DATE</b></div>
                        </div>
                        <div style="width: 10%; text-align: center; border-top: 1px solid #333; border-bottom: 1px solid #333; border-right: 1px solid #333;">
                            <div style="margin-top: 3px; margin-bottom: 3px;"><b>SET</b></div>
                        </div>
                    </div>

                    <?php foreach ($challans as $ci => $ch): ?>
                    <div style="display: flex;">
                        <div style="width: 10%; text-align: center;">
                            <div style="margin-top: 3px; margin-bottom: 3px;"><?php echo $ci + 1; ?></div>
                        </div>
                        <div style="width: 15%; text-align: center;">
                            <div style="margin-top: 3px; margin-bottom: 3px;"><?php echo htmlspecialchars($ch['challan_no']); ?></div>
                        </div>
                        <div style="width: 10%; text-align: center;">
                            <div style="margin-top: 3px; margin-bottom: 3px;"><?php echo $ch['challan_date'] ? date('d/m/Y', strtotime($ch['challan_date'])) : ''; ?></div>
                        </div>
                        <div style="width: 10%; text-align: center; border-right: 1px solid #333;">
                            <div style="margin-top: 3px; margin-bottom: 3px;"><?php echo round($ch['total_qty']); ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>

                    <div style="display: flex;">
                        <div style="width: 10%; text-align: center;">
                            <div style="margin-top: 3px; margin-bottom: 3px;"></div>
                        </div>
                        <div style="width: 15%; text-align: center;">
                            <div style="margin-top: 3px; margin-bottom: 3px;"></div>
                        </div>
                        <div style="width: 10%; text-align: center; border-top: 1px solid #333; border-left: 1px solid #333;">
                            <div style="margin-top: 3px; margin-bottom: 3px;"><b>TOTAL</b></div>
                        </div>
                        <div style="width: 10%; text-align: center; border-top: 1px solid #333; border-right: 1px solid #333;">
                            <div style="margin-top: 3px; margin-bottom: 3px;"><?php echo round($challans_total_sets); ?></div>
                        </div>
                    </div>
                </div>
        </div>
    </section>
    <?php endforeach; ?>
</body>
</html>