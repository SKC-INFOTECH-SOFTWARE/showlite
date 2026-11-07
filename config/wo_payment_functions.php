<?php
/**
 * W.O. Payment Details - the client's Excel payment sheet, one row per running bill:
 *
 *   BILL DETAILS          A bill no, B date, C taxable basic, D GST (from the bill), E = C + D
 *   ADVANCE DETAILS       F basic advance adjusted (input; suggested = recovery% x C, capped at the
 *                         advance still unrecovered), G = F x bill GST rate, H = F + G,
 *                         I = 2% ITDS on (C - F)
 *   NORMAL PAYMENT DAYS   J = 5% retention on C, K = H + I + J, L payment received (input),
 *                         M = E - K - L
 *
 * Used by work_order_payment_details.php (display) and save_bill_details.php (the server
 * recomputes every calculated column, so only F and L are ever taken from the browser).
 * The page's JavaScript mirrors wop_calc_row() exactly.
 */

const WOP_ORDER_GST_RATE = 0.18;   // GST added on the work order's basic value / advances
const WOP_ITDS_RATE = 0.02;
const WOP_RETENTION_RATE = 0.05;

function wop_r2($n)
{
    return round((float)$n, 2);
}

/** The bill's own GST rate (D / C); 18% when the bill has no taxable value. */
function wop_bill_gst_rate($C, $D)
{
    return $C > 0 ? $D / $C : WOP_ORDER_GST_RATE;
}

/** All calculated columns of one bill row from C, D and the two inputs F and L. */
function wop_calc_row($C, $D, $F, $L)
{
    $C = wop_r2($C);
    $D = wop_r2($D);
    $F = wop_r2($F);
    $L = wop_r2($L);
    $E = wop_r2($C + $D);
    $G = wop_r2($F * wop_bill_gst_rate($C, $D));
    $H = wop_r2($F + $G);
    $I = wop_r2(max(0, $C - $F) * WOP_ITDS_RATE);
    $J = wop_r2($C * WOP_RETENTION_RATE);
    $K = wop_r2($H + $I + $J);
    $M = wop_r2($E - $K - $L);
    return compact('C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M');
}

/** Suggested F for an unsaved bill: recovery% of C, never more than the advance still unrecovered. */
function wop_suggest_advance($C, $recovery_pct, $remaining)
{
    return wop_r2(max(0, min($C * $recovery_pct / 100, $remaining)));
}

/**
 * Everything the sheet needs for one work order, or null if it doesn't exist.
 * Bills come in running order; saved rows keep their stored F and L, unsaved rows get
 * the suggested F and L = 0. `remaining_before` is the advance still unrecovered when
 * that bill was raised (for the F <= remaining check).
 */
function wop_load(mysqli $conn, $work_order_id)
{
    $stmt = $conn->prepare("SELECT wo.work_order_id, wo.work_order_no, wo.grand_total_amount, wo.advance_recovery_percentage,
               c.client_id, c.name AS client_name, s.site_id, s.site_name
        FROM work_orders wo
        LEFT JOIN client_master c ON c.client_id = wo.client_id
        LEFT JOIN site_master s ON s.site_id = wo.site_id
        WHERE wo.work_order_id = ?");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $wo = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$wo) {
        return null;
    }

    $order_basic = wop_r2($wo['grand_total_amount']);
    $order_gst = wop_r2($order_basic * WOP_ORDER_GST_RATE);

    $stmt = $conn->prepare("SELECT advance_id, description, basic_amount, gst_amount, total_amount
        FROM work_order_advance_details WHERE work_order_id = ? ORDER BY advance_id");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $advances = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $advance_basic = wop_r2(array_sum(array_column($advances, 'basic_amount')));

    $stmt = $conn->prepare("SELECT be.bill_entry_id, be.bill_no, be.bill_date, be.taxable_value_for_gst,
               be.cgst_value, be.sgst_value, be.igst_value, be.utgst_value,
               bpd.payment_detail_id, bpd.basic_advance_adjusted, bpd.payment_received
        FROM bill_entries be
        LEFT JOIN bill_payment_details bpd ON bpd.bill_entry_id = be.bill_entry_id AND bpd.work_order_id = be.work_order_id
        WHERE be.work_order_id = ? AND be.bill_through = 'WORK ORDER'
        ORDER BY be.bill_date, be.bill_entry_id");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $pct = (float)$wo['advance_recovery_percentage'];
    $remaining = $advance_basic;
    $bills = [];
    while ($b = $result->fetch_assoc()) {
        $C = (float)$b['taxable_value_for_gst'];
        $D = (float)$b['cgst_value'] + (float)$b['sgst_value'] + (float)$b['igst_value'] + (float)$b['utgst_value'];
        $saved = $b['payment_detail_id'] !== null;
        $F = $saved ? (float)$b['basic_advance_adjusted'] : wop_suggest_advance($C, $pct, $remaining);
        $L = $saved ? (float)$b['payment_received'] : 0.0;
        $row = wop_calc_row($C, $D, $F, $L);
        $bills[] = [
            'bill_entry_id'    => (int)$b['bill_entry_id'],
            'bill_no'          => $b['bill_no'],
            'bill_date'        => $b['bill_date'],
            'saved'            => $saved,
            'remaining_before' => wop_r2($remaining),
        ] + $row;
        $remaining = wop_r2($remaining - $row['F']);
    }
    $stmt->close();

    $totals = array_fill_keys(['C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M'], 0.0);
    foreach ($bills as $row) {
        foreach ($totals as $k => $_) {
            $totals[$k] = wop_r2($totals[$k] + $row[$k]);
        }
    }

    $stmt = $conn->prepare("SELECT btm.short_form, wobt.wo_value_percentage
        FROM work_order_billing_terms wobt JOIN billing_terms_master btm ON btm.billing_terms_id = wobt.billing_terms_id
        WHERE wobt.work_order_id = ? ORDER BY btm.display_order, wobt.billing_terms_id");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $terms = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return [
        'wo'            => $wo,
        'recovery_pct'  => $pct,
        'order'         => ['basic' => $order_basic, 'gst' => $order_gst, 'total' => wop_r2($order_basic + $order_gst)],
        'advances'      => $advances,
        'advance_basic' => $advance_basic,
        'bills'         => $bills,
        'totals'        => $totals,
        'terms'         => $terms,
    ];
}
