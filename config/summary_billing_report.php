<?php
/**
 * Summary of Billing -- Done (Qty), Done (Value) and Pending (Value): ONE calculation behind the page, the print and
 * the Excel of all three reports, so they can never disagree.
 *
 * One line per WINDOW, shown as its LATEST version only. A window can exist as several versions of its work-order row
 * (config/wo_window_identity.php); challans and bills point at the version that was current when they were raised. So:
 *   - the window number, size, description, Ordered qty and Rate are those of the window's latest (current) version --
 *     what the work order shows today -- and older versions get no line of their own;
 *   - billed quantity / value is still added up over EVERY version of the window, so nothing billed earlier is lost.
 *
 * Columns are the work order's billing terms, in display order. ALUMINIUM (challan for "FRAMES & SHUTTERS") is folded
 * into the FRAMES and SHUTTERS columns when the work order has them; when it has neither, Aluminium keeps a column of
 * its own so what was billed under it is not lost.
 *
 * Date/Period only decides which bills count (by bill date); a window with no bill in the period still shows, with
 * zero billed.
 */
require_once __DIR__ . '/wo_window_identity.php';

/**
 * Whole-rupee value of each bill line (one window on one summary sheet), as the bill shows it.
 *
 * A summary sheet (bill_summary: one bill, one Bill For) prints on the bill as ONE line, rounded to the rupee
 * (round(bill_for_percentage_value)). Its window lines (qty x rate x the W.O.'s % for that Bill For) are shared
 * out to match that line exactly: each gets its whole rupees, and the rupees left over go one each to the
 * lines with the largest paise (ties: lower id first). So the windows of a sheet always add up to the bill's line.
 *
 * Returns [bill_summary_details_id => whole-rupee value] for every ITEM window line of the given sheets.
 */
function sbr_rounded_line_values($conn, $work_order_id, array $bill_summary_ids) {
    $work_order_id = (int)$work_order_id;
    $ids = array_values(array_unique(array_filter(array_map('intval', $bill_summary_ids))));
    if (!$ids) return [];

    $in = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $conn->prepare("
        SELECT bsd.bill_summary_details_id AS id, bs.bill_summary_id AS sid, bs.bill_for_percentage_value AS sheet_value,
               bsd.this_bill_qty AS qty, bsd.rate, COALESCE(wobt.wo_value_percentage, 0) AS pct
        FROM bill_summary_details bsd
        JOIN bill_summary bs ON bs.bill_summary_id = bsd.bill_summary_id
        JOIN bill_entries be ON be.bill_entry_id = bs.bill_entry_id AND be.work_order_id = ?
        JOIN work_order_details wod ON wod.work_order_detail_id = bsd.work_order_detail_id AND wod.work_order_id = ?
             AND (wod.row_type = 'ITEM' OR wod.row_type IS NULL)
        LEFT JOIN work_order_billing_terms wobt ON wobt.work_order_id = ? AND wobt.billing_terms_id = bs.billing_terms_id
        WHERE bs.bill_summary_id IN ($in)
        ORDER BY bs.bill_summary_id, bsd.bill_summary_details_id
    ");
    $stmt->bind_param('iii' . str_repeat('i', count($ids)), $work_order_id, $work_order_id, $work_order_id, ...$ids);
    $stmt->execute();
    $lines = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $sheets = [];
    foreach ($lines as $l) {
        $sheets[(int)$l['sid']]['value'] = (float)$l['sheet_value'];
        $sheets[(int)$l['sid']]['lines'][(int)$l['id']] = round((float)$l['qty'] * (float)$l['rate'] * (float)$l['pct'] / 100, 6);
    }

    $out = [];
    foreach ($sheets as $sheet) {
        $exact = $sheet['lines'];
        $whole = [];
        $frac = [];
        foreach ($exact as $id => $v) {
            $whole[$id] = floor($v + 1e-9);
            $frac[$id] = $v - $whole[$id];
        }
        $left = (int)round($sheet['value']) - (int)array_sum($whole);
        if ($left < 0 || $left > count($whole)) {
            // the sheet's stored value doesn't fit its lines (should not happen): use the lines' own total
            $left = (int)round(array_sum($exact)) - (int)array_sum($whole);
        }
        uksort($frac, function ($a, $b) use ($frac) {
            return ($frac[$b] <=> $frac[$a]) ?: ($a <=> $b);
        });
        foreach (array_slice(array_keys($frac), 0, max(0, $left)) as $id) {
            $whole[$id] += 1;
        }
        foreach ($whole as $id => $v) $out[$id] = (int)$v;
    }
    return $out;
}

/**
 * Values are whole rupees: 'done' adds up each bill's lines as the bill shows them (sbr_rounded_line_values), and
 * 'pending' is rounded per cell. Totals are sums of the cells, so every row and column adds up.
 *
 * Returns:
 *   'columns' => [ ['id' => billing_terms_id, 'short_form' => ..., 'pct' => % of W.O. value,
 *                   'drill_ids' => billing terms a click on the column opens (own id + Aluminium when folded),
 *                   'merged' => Aluminium is folded into this column], ... ]
 *   'rows'    => [ ['root' => lineage root (identity of the window), 'window_no', 'width', 'height', 'description',
 *                   'rate', 'ordered', 'order_value',
 *                   'qty' => [column id => billed qty], 'done' => [column id => billed value],
 *                   'pending' => [column id => pending value], 'done_total', 'pending_total'], ... ]
 *   'totals'  => ['ordered', 'order_value', 'qty' => [..], 'done' => [..], 'done_total', 'pending' => [..], 'pending_total']
 */
function sbr_load($conn, $work_order_id, $from_date = '', $to_date = '') {
    $work_order_id = (int)$work_order_id;

    // ---- columns -------------------------------------------------------------------------------------------------
    $stmt = $conn->prepare("SELECT bt.billing_terms_id, bt.wo_value_percentage, bm.short_form
                            FROM work_order_billing_terms bt
                            JOIN billing_terms_master bm ON bt.billing_terms_id = bm.billing_terms_id
                            WHERE bt.work_order_id = ?
                            ORDER BY bm.display_order, bt.billing_terms_id");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $terms = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $alu_id = null;
    $alu_pct = 0.0;
    $has_frames_or_shutters = false;
    foreach ($terms as $t) {
        $u = strtoupper(trim($t['short_form']));
        if ($u === 'ALUMINIUM') {
            $alu_id = (int)$t['billing_terms_id'];
            $alu_pct = (float)$t['wo_value_percentage'];
        } elseif ($u === 'FRAMES' || $u === 'SHUTTERS') {
            $has_frames_or_shutters = true;
        }
    }
    $fold_alu = $alu_id !== null && $has_frames_or_shutters;

    $columns = [];
    foreach ($terms as $t) {
        $u = strtoupper(trim($t['short_form']));
        $id = (int)$t['billing_terms_id'];
        if ($fold_alu && $id === $alu_id) continue;       // no column of its own: folded into FRAMES / SHUTTERS
        $merged = $fold_alu && ($u === 'FRAMES' || $u === 'SHUTTERS');
        $columns[] = [
            'id' => $id,
            'short_form' => $t['short_form'],
            'pct' => (float)$t['wo_value_percentage'],
            'drill_ids' => $merged ? [$id, $alu_id] : [$id],
            'merged' => $merged,
        ];
    }
    $col_by_id = [];
    foreach ($columns as $c) $col_by_id[$c['id']] = $c;

    // ---- windows (one per lineage), as the work order stands today -----------------------------------------------
    $current = wo_window_current_rows($conn, $work_order_id);

    // ---- bill lines of the period, summed per window -------------------------------------------------------------
    // placeholders, in SQL order: be.work_order_id, the date range (when given), wod.work_order_id
    $date_sql = '';
    $types = 'i';
    $params = [$work_order_id];
    if ($from_date) { $date_sql .= " AND be.bill_date >= ?"; $types .= 's'; $params[] = $from_date; }
    if ($to_date)   { $date_sql .= " AND be.bill_date <= ?"; $types .= 's'; $params[] = $to_date; }
    $types .= 'i';
    $params[] = $work_order_id;
    $stmt = $conn->prepare("
        SELECT " . wo_window_root_sql('wod') . " AS root_id, bs.billing_terms_id AS term_id, bsd.this_bill_qty AS qty, bsd.rate,
               bsd.bill_summary_details_id AS line_id, bs.bill_summary_id AS sheet_id
        FROM bill_summary_details bsd
        JOIN bill_summary bs ON bs.bill_summary_id = bsd.bill_summary_id
        JOIN bill_entries be ON be.bill_entry_id = bs.bill_entry_id AND be.work_order_id = ?{$date_sql}
        JOIN work_order_details wod ON wod.work_order_detail_id = bsd.work_order_detail_id AND wod.work_order_id = ?
             AND (wod.row_type = 'ITEM' OR wod.row_type IS NULL)
        ORDER BY be.bill_date, be.bill_entry_id, bsd.bill_summary_details_id
    ");
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $lines = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $line_values = sbr_rounded_line_values($conn, $work_order_id, array_column($lines, 'sheet_id'));

    $agg = [];   // window (lineage root) => ['qty' => [term => qty], 'val' => [term => value], 'alu_qty', 'alu_val']
    foreach ($lines as $l) {
        $root = (int)$l['root_id'];
        $term = (int)$l['term_id'];
        $qty = (float)$l['qty'];
        $value = (float)($line_values[(int)$l['line_id']] ?? 0);   // whole rupees, as on the bill
        if (!isset($agg[$root])) $agg[$root] = ['qty' => [], 'val' => [], 'alu_qty' => 0.0, 'alu_val' => 0.0];
        $a = &$agg[$root];
        if ($fold_alu && $term === $alu_id) {
            // folded into FRAMES / SHUTTERS: quantity as it is, value at ALUMINIUM's own percentage
            $a['alu_qty'] += $qty;
            $a['alu_val'] += $value;
        } elseif (isset($col_by_id[$term])) {
            $a['qty'][$term] = ($a['qty'][$term] ?? 0.0) + $qty;
            $a['val'][$term] = ($a['val'][$term] ?? 0.0) + $value;
        }
        unset($a);
    }

    // ---- one row per window --------------------------------------------------------------------------------------
    $rows = [];
    $totals = ['ordered' => 0.0, 'order_value' => 0.0, 'qty' => [], 'done' => [], 'done_total' => 0.0, 'pending' => [], 'pending_total' => 0.0];
    foreach ($columns as $c) {
        $totals['qty'][$c['id']] = 0.0;
        $totals['done'][$c['id']] = 0.0;
        $totals['pending'][$c['id']] = 0.0;
    }

    foreach ($current as $root => $cur) {
        $a = $agg[$root] ?? ['qty' => [], 'val' => [], 'alu_qty' => 0.0, 'alu_val' => 0.0];
        $rate = (float)$cur['unit_rate'];
        $ordered = (float)$cur['quantity'];

        $row = [
            'root' => (int)$root,
            'window_no' => $cur['window_no'],
            'width' => $cur['width'],
            'height' => $cur['height'],
            'description' => $cur['description'],
            'rate' => $rate,
            'ordered' => $ordered,
            'order_value' => $rate * $ordered,
            'qty' => [], 'done' => [], 'pending' => [],
            'done_total' => 0.0, 'pending_total' => 0.0,
        ];
        foreach ($columns as $c) {
            $id = $c['id'];
            $own_qty = $a['qty'][$id] ?? 0.0;
            $row['qty'][$id] = $own_qty + ($c['merged'] ? $a['alu_qty'] : 0.0);
            $row['done'][$id] = ($a['val'][$id] ?? 0.0) + ($c['merged'] ? $a['alu_val'] : 0.0);
            if ($c['merged']) {
                // FRAMES / SHUTTERS share one stock pool with ALUMINIUM: their combined billed qty is capped against
                // the SAME ordered qty, and what remains is valued at a % blended by how much of it each term billed
                // (50/50 when nothing is billed yet).
                $combined = $own_qty + $a['alu_qty'];
                $pending_qty = max(0, $ordered - $combined);
                $own_share = $combined > 0 ? $own_qty / $combined : 0.5;
                $blended = ($own_share * $c['pct']) + ((1 - $own_share) * $alu_pct);
                $row['pending'][$id] = round($pending_qty * $rate * $blended / 100);
            } else {
                $row['pending'][$id] = round(max(0, $ordered - $own_qty) * $rate * $c['pct'] / 100);
            }
            $row['done_total'] += $row['done'][$id];
            $row['pending_total'] += $row['pending'][$id];
            $totals['qty'][$id] += $row['qty'][$id];
            $totals['done'][$id] += $row['done'][$id];
            $totals['pending'][$id] += $row['pending'][$id];
        }
        $totals['ordered'] += $ordered;
        $totals['order_value'] += $row['order_value'];
        $totals['done_total'] += $row['done_total'];
        $totals['pending_total'] += $row['pending_total'];
        $rows[] = $row;
    }

    return ['columns' => $columns, 'rows' => $rows, 'totals' => $totals];
}
