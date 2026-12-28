<?php
/**
 * Helpers that keep a work order's bills consistent when ANY bill (not only the latest) is edited.
 *
 *   Order of bills      : bills of one work order are ordered by bill date, then bill number.
 *   "Previous" figure   : for a window, the sum of This Bill quantities of the EARLIER bills of that work
 *                         order for that window AND THAT BILL FOR (bill_previous_term_ids: same as the Summary of
 *                         Billing Done (Qty) columns) -- every version of the window counts (see
 *                         config/wo_window_identity.php). The bill's own sheets never count. When one sheet holds
 *                         two versions of a window, the figure is shown on the first of them only.
 *
 * What depends on that order and is stored: bill_summary_details.previous_qty and
 * bill_summary.total_previous. bill_recalc_previous_for_work_order() rewrites both for every bill of a
 * work order. Everything else on a bill (this-bill quantities, values, taxable value, GST) depends only on
 * that bill, so it is not touched by edits to other bills.
 *
 * All functions run inside the caller's transaction.
 */

require_once __DIR__ . '/wo_window_identity.php';

/**
 * The Bill Fors whose earlier bills count towards Previous on a sheet of $billing_terms_id: the Bill For itself,
 * and -- for FRAMES / SHUTTERS on a work order that also has ALUMINIUM -- ALUMINIUM too, because Aluminium is
 * folded into those two (the same fold as the Summary of Billing reports, config/summary_billing_report.php).
 */
function bill_previous_term_ids($conn, $work_order_id, $billing_terms_id) {
    static $cache = [];
    $work_order_id = (int)$work_order_id;
    $billing_terms_id = (int)$billing_terms_id;
    if (!isset($cache[$work_order_id])) {
        $stmt = $conn->prepare("SELECT bt.billing_terms_id, UPPER(TRIM(bm.short_form)) AS sf
                                FROM work_order_billing_terms bt
                                JOIN billing_terms_master bm ON bm.billing_terms_id = bt.billing_terms_id
                                WHERE bt.work_order_id = ?");
        $stmt->bind_param("i", $work_order_id);
        $stmt->execute();
        $cache[$work_order_id] = [];
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $t) {
            $cache[$work_order_id][(int)$t['billing_terms_id']] = $t['sf'];
        }
        $stmt->close();
    }
    $terms = $cache[$work_order_id];
    $ids = [$billing_terms_id];
    $sf = $terms[$billing_terms_id] ?? '';
    if ($sf === 'FRAMES' || $sf === 'SHUTTERS') {
        $alu = array_search('ALUMINIUM', $terms, true);
        if ($alu !== false) $ids[] = (int)$alu;
    }
    return $ids;
}

/** Locks the work order row so two edits of the same work order's bills run one after the other. */
function bill_lock_work_order($conn, $work_order_id) {
    $work_order_id = (int)$work_order_id;
    if (!$work_order_id) return;
    $stmt = $conn->prepare("SELECT work_order_id FROM work_orders WHERE work_order_id = ? FOR UPDATE");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $stmt->get_result();
    $stmt->close();
}

/**
 * Rewrites Previous on every sheet of every bill of the work order, in bill order. Returns the number of
 * sheet rows whose stored Previous was wrong (0 when everything was already right).
 */
function bill_recalc_previous_for_work_order($conn, $work_order_id) {
    $work_order_id = (int)$work_order_id;
    $stmt = $conn->prepare("
        SELECT be.bill_entry_id, bs.bill_summary_id, bs.billing_terms_id AS term, bsd.bill_summary_details_id, bsd.work_order_detail_id AS wod,
               bsd.this_bill_qty, bsd.previous_qty
        FROM bill_entries be
        JOIN bill_summary bs ON bs.bill_entry_id = be.bill_entry_id
        JOIN bill_summary_details bsd ON bsd.bill_summary_id = bs.bill_summary_id
        WHERE be.work_order_id = ? AND be.bill_through = 'WORK ORDER'
        ORDER BY be.bill_date, be.bill_no, bs.bill_summary_id, bsd.bill_summary_details_id
    ");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // A window is one lineage: bill lines of any version of it count towards the same running total.
    $roots = wo_window_roots_for_work_order($conn, $work_order_id);

    $running = [];          // "window|Bill For" => qty billed on earlier bills (window = lineage root)
    $pending = [];          // "window|Bill For" => qty of the bill being walked (added once the bill is finished)
    $current_bill = null;
    $current_sheet = null;
    $seen_in_sheet = [];    // windows already given their Previous on the sheet being walked
    $changed = 0;
    $sheet_total = [];      // bill_summary_id => sum of correct previous_qty
    $stmt_u = $conn->prepare("UPDATE bill_summary_details SET previous_qty = ? WHERE bill_summary_details_id = ?");

    foreach ($rows as $r) {
        if ($current_bill !== null && (int)$r['bill_entry_id'] !== $current_bill) {
            foreach ($pending as $w => $q) $running[$w] = ($running[$w] ?? 0.0) + $q;
            $pending = [];
        }
        $current_bill = (int)$r['bill_entry_id'];
        if ($current_sheet !== (int)$r['bill_summary_id']) {
            $current_sheet = (int)$r['bill_summary_id'];
            $seen_in_sheet = [];
        }
        $wod = (int)$r['wod'];
        $win = $roots[$wod] ?? $wod;
        $prev = 0.0;
        if (!isset($seen_in_sheet[$win])) {
            // earlier bills of this window for this sheet's Bill For (ALUMINIUM folded into FRAMES / SHUTTERS)
            foreach (bill_previous_term_ids($conn, $work_order_id, (int)$r['term']) as $t) {
                $prev += (float)($running[$win . '|' . $t] ?? 0.0);
            }
        }
        $prev = round($prev, 4);
        $seen_in_sheet[$win] = true;
        if (abs($prev - (float)$r['previous_qty']) > 0.0001) {
            $id = (int)$r['bill_summary_details_id'];
            $stmt_u->bind_param("di", $prev, $id);
            $stmt_u->execute();
            $changed++;
        }
        $key = $win . '|' . (int)$r['term'];
        $pending[$key] = ($pending[$key] ?? 0.0) + (float)$r['this_bill_qty'];
        $sid = (int)$r['bill_summary_id'];
        $sheet_total[$sid] = ($sheet_total[$sid] ?? 0.0) + $prev;
    }
    $stmt_u->close();

    if ($sheet_total) {
        $stmt_s = $conn->prepare("UPDATE bill_summary SET total_previous = ? WHERE bill_summary_id = ? AND ABS(total_previous - ?) > 0.0001");
        foreach ($sheet_total as $sid => $t) {
            $t = round($t, 4);
            $stmt_s->bind_param("did", $t, $sid, $t);
            $stmt_s->execute();
        }
        $stmt_s->close();
    }
    return $changed;
}

/**
 * Makes a bill's value lines and totals follow its sheets, so nothing depends on what the browser posted:
 *   - one ITEM line per sheet (description, total this-bill sets, Bill For value), then the bill's
 *     Additional Charge / Discount lines (kept as they are);
 *   - taxable value = sum of all lines; CGST / SGST / IGST from the client's rates.
 * Returns ['taxable','cgst','sgst','igst'].
 */
function bill_resync_totals($conn, $bill_entry_id) {
    $bill_entry_id = (int)$bill_entry_id;

    $stmt = $conn->prepare("SELECT client_id FROM bill_entries WHERE bill_entry_id = ?");
    $stmt->bind_param("i", $bill_entry_id);
    $stmt->execute();
    $be = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$be) throw new Exception('Bill not found.');

    $stmt = $conn->prepare("
        SELECT bs.narration, bs.total_this_bill, bs.bill_for_percentage_value, bt.description, bt.billing_term
        FROM bill_summary bs
        LEFT JOIN billing_terms_master bt ON bt.billing_terms_id = bs.billing_terms_id
        WHERE bs.bill_entry_id = ?
        ORDER BY bs.bill_summary_id
    ");
    $stmt->bind_param("i", $bill_entry_id);
    $stmt->execute();
    $sheets = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $stmt = $conn->prepare("SELECT description, quantity, value, row_type FROM bill_entry_details WHERE bill_entry_id = ? AND row_type IN ('ADDITIONAL_CHARGE','DISCOUNT') ORDER BY bill_entry_details_id");
    $stmt->bind_param("i", $bill_entry_id);
    $stmt->execute();
    $charges = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $stmt = $conn->prepare("DELETE FROM bill_entry_details WHERE bill_entry_id = ?");
    $stmt->bind_param("i", $bill_entry_id);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO bill_entry_details (bill_entry_id, description, quantity, value, row_type) VALUES (?, ?, ?, ?, ?)");
    $taxable = 0.0;
    foreach ($sheets as $s) {
        $desc = ($s['description'] ?: $s['billing_term']) ?: $s['narration'];
        $qty = (float)$s['total_this_bill'];
        $val = (float)$s['bill_for_percentage_value'];
        $type = 'ITEM';
        $stmt->bind_param("isdds", $bill_entry_id, $desc, $qty, $val, $type);
        $stmt->execute();
        $taxable += $val;
    }
    foreach ($charges as $c) {
        $qty = (float)$c['quantity'];
        $val = (float)$c['value'];
        $stmt->bind_param("isdds", $bill_entry_id, $c['description'], $qty, $val, $c['row_type']);
        $stmt->execute();
        $taxable += $val;
    }
    $stmt->close();

    $taxable = round($taxable, 2);
    $gst = bill_gst_rates_for_client($conn, (int)$be['client_id']);
    $cgst = round($taxable * $gst['cgst'] / 100, 2);
    $sgst = round($taxable * $gst['sgst'] / 100, 2);
    $igst = round($taxable * $gst['igst'] / 100, 2);
    $utgst = 0.0; // no UTGST line on W.O. bills

    $stmt = $conn->prepare("UPDATE bill_entries SET taxable_value_for_gst = ?, cgst_value = ?, sgst_value = ?, igst_value = ?, utgst_value = ? WHERE bill_entry_id = ?");
    $stmt->bind_param("dddddi", $taxable, $cgst, $sgst, $igst, $utgst, $bill_entry_id);
    $stmt->execute();
    $stmt->close();

    return ['taxable' => $taxable, 'cgst' => $cgst, 'sgst' => $sgst, 'igst' => $igst];
}

/**
 * The bills of the same work order just before and just after this one (bill date, then bill number).
 * Returns ['prev' => row|null, 'next' => row|null, 'bill' => this bill's row].
 */
function bill_neighbour_bills($conn, $bill_entry_id) {
    $stmt = $conn->prepare("SELECT bill_entry_id, bill_no, bill_date, work_order_id FROM bill_entries WHERE bill_entry_id = ?");
    $stmt->bind_param("i", $bill_entry_id);
    $stmt->execute();
    $b = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$b || !$b['work_order_id']) return ['prev' => null, 'next' => null, 'bill' => $b];

    $stmt = $conn->prepare("
        SELECT bill_no, bill_date FROM bill_entries
        WHERE bill_through = 'WORK ORDER' AND work_order_id = ? AND bill_entry_id != ?
          AND (bill_date < ? OR (bill_date = ? AND bill_no < ?))
        ORDER BY bill_date DESC, bill_no DESC LIMIT 1
    ");
    $stmt->bind_param("iisss", $b['work_order_id'], $bill_entry_id, $b['bill_date'], $b['bill_date'], $b['bill_no']);
    $stmt->execute();
    $prev = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();

    $stmt = $conn->prepare("
        SELECT bill_no, bill_date FROM bill_entries
        WHERE bill_through = 'WORK ORDER' AND work_order_id = ? AND bill_entry_id != ?
          AND (bill_date > ? OR (bill_date = ? AND bill_no > ?))
        ORDER BY bill_date ASC, bill_no ASC LIMIT 1
    ");
    $stmt->bind_param("iisss", $b['work_order_id'], $bill_entry_id, $b['bill_date'], $b['bill_date'], $b['bill_no']);
    $stmt->execute();
    $next = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();

    return ['prev' => $prev, 'next' => $next, 'bill' => $b];
}

/**
 * A bill date must be a real date and not before the work order's own date. A future date is allowed
 * (owner's rule, 2026-12-07).
 * Throws an Exception with the reason otherwise.
 */
function bill_validate_date_limits($conn, $work_order_id, $date) {
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string)$date, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
        throw new Exception('The bill date is not a valid date.');
    }
    $stmt = $conn->prepare("SELECT work_order_no, work_order_date FROM work_orders WHERE work_order_id = ?");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $wo = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $dmy = fn($d) => date('d/m/Y', strtotime($d));
    if ($wo && !empty($wo['work_order_date']) && $date < $wo['work_order_date']) {
        throw new Exception('The bill date cannot be earlier than the work order date (' . $dmy($wo['work_order_date']) . ') of ' . $wo['work_order_no'] . '.');
    }
}

/**
 * Throws when moving the bill to $new_date would change its place among the work order's bills (the order
 * every Previous figure depends on): the date must stay between the previous and the next bill.
 */
function bill_validate_date_window($conn, $bill_entry_id, $new_date) {
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string)$new_date, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
        throw new Exception('The bill date is not a valid date.');
    }
    $n = bill_neighbour_bills($conn, $bill_entry_id);
    bill_validate_date_limits($conn, (int)($n['bill']['work_order_id'] ?? 0), $new_date);
    $dmy = fn($d) => date('d/m/Y', strtotime($d));
    $cur_no = $n['bill']['bill_no'] ?? '';
    if ($n['prev']) {
        $p = $n['prev'];
        if ($new_date < $p['bill_date'] || ($new_date === $p['bill_date'] && !($p['bill_no'] < $cur_no))) {
            throw new Exception('The bill date cannot be earlier than the previous bill ' . $p['bill_no'] . ' (' . $dmy($p['bill_date']) . ') of this work order.');
        }
    }
    if ($n['next']) {
        $x = $n['next'];
        if ($new_date > $x['bill_date'] || ($new_date === $x['bill_date'] && !($cur_no < $x['bill_no']))) {
            throw new Exception('The bill date cannot be later than the next bill ' . $x['bill_no'] . ' (' . $dmy($x['bill_date']) . ') of this work order.');
        }
    }
}

/** Writes one line to the bill change log. Never blocks billing: a missing log table is ignored. */
function bill_log_edit($conn, $bill_entry_id, $action, $detail = '') {
    try {
        $stmt = $conn->prepare("SELECT work_order_id FROM bill_entries WHERE bill_entry_id = ?");
        $stmt->bind_param("i", $bill_entry_id);
        $stmt->execute();
        $wo = (int)($stmt->get_result()->fetch_assoc()['work_order_id'] ?? 0);
        $stmt->close();
        $uid = (int)($_SESSION['user_id'] ?? 0);
        $stmt = $conn->prepare("INSERT INTO bill_edit_log (bill_entry_id, work_order_id, user_id, action, detail) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("iiiss", $bill_entry_id, $wo, $uid, $action, $detail);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        // logging must never stop a bill from being saved
    }
}

/**
 * The Advance line of a W.O. bill: a free description and an amount. Nothing is calculated from either of them.
 * Returns [description or null, amount]; throws when the amount is not a number.
 */
function bill_clean_advance($description, $amount) {
    // Extra spaces are collapsed (the advance box on the bill pages does the same when you leave it).
    $description = trim(preg_replace('/\s+/u', ' ', (string)$description));
    if (mb_strlen($description) > 255) {
        throw new Exception('Advance description cannot be longer than 255 characters.');
    }
    $amount = trim((string)$amount);
    if ($amount === '') {
        $amount = '0';
    }
    if (!preg_match('/^(\d{1,12}(\.\d*)?|\.\d+)$/', $amount)) {
        throw new Exception('Advance amount must be a number.');
    }
    return [$description === '' ? null : $description, round((float)$amount, 2)];
}
