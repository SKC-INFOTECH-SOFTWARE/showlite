<?php
/**
 * Work Order Analysis data layer.
 *
 * Every query and calculation behind work_order_analysis.php and its _print / _excel
 * siblings lives here, so the screen, the printout and the Excel export can never
 * disagree (unlike summary_of_bill_pending_value.php, whose print/excel copies drifted).
 *
 * Sources, and the report each number traces back to:
 *   - Dispatch / site work sets : work_order_details.{track}_dispatched / _pending
 *                                 (summary_of_work_done.php / summary_of_work_pending.php)
 *   - Delivered kg              : challan_details of MATERIALS challans
 *                                 (weight_consumption_report.php)
 *   - Billed sets / value       : bill_summary_details + bill_summary
 *                                 (summary_of_bill_done_qty.php / summary_bill_by_value.php)
 *   - Pending value             : summary_of_bill_pending_value.php on-screen logic
 *
 * Only active ITEM rows (is_active = 1, row_type = 'ITEM') count as windows; additional
 * charge / discount rows are reported separately.
 */

require_once __DIR__ . '/challan_functions.php';
require_once __DIR__ . '/format_helpers.php';

/** The six progress tracks on work_order_details, in display order. */
function wo_tracks()
{
    return [
        'frame'       => ['label' => 'Frame',      'group' => 'dispatch'],
        'shutter'     => ['label' => 'Shutter',    'group' => 'dispatch'],
        'glass'       => ['label' => 'Glass',      'group' => 'dispatch'],
        'erection'    => ['label' => 'Erection',   'group' => 'site'],
        'glassfixing' => ['label' => 'Glazing',    'group' => 'site'],
        'completion'  => ['label' => 'Completion', 'group' => 'site'],
    ];
}

/** Percentage of $part in $whole, or null when there is nothing to measure against. */
function wo_pct($part, $whole)
{
    return $whole > 0 ? min(100, $part / $whole * 100) : null;
}

/** Status keys => labels, in the order a work order progresses through them. */
function wo_status_labels()
{
    return [
        'not_started'       => 'Not Started',
        'running'           => 'Running',
        'dispatch_complete' => 'Dispatch Complete',
        'site_complete'     => 'Site Complete',
        'fully_billed'      => 'Fully Billed',
    ];
}

/**
 * Tracks each work order is contracted for, derived from its billing terms
 * (billing_terms_master.challan_for_id -> get_track_column()). A track that isn't
 * contracted shows "—" rather than 0, so "finished" and "never ordered" differ.
 *
 * @return array [work_order_id => [track => true]]
 */
function wo_contracted_tracks($conn, array $work_order_ids)
{
    $out = [];
    if (empty($work_order_ids)) {
        return $out;
    }
    $placeholders = implode(',', array_fill(0, count($work_order_ids), '?'));
    $stmt = $conn->prepare("SELECT wobt.work_order_id, btm.challan_for_id
        FROM work_order_billing_terms wobt
        JOIN billing_terms_master btm ON btm.billing_terms_id = wobt.billing_terms_id
        WHERE wobt.work_order_id IN ($placeholders) AND btm.challan_for_id IS NOT NULL");
    $stmt->bind_param(str_repeat('i', count($work_order_ids)), ...$work_order_ids);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        foreach (get_track_column((int)$row['challan_for_id']) as $track) {
            $out[(int)$row['work_order_id']][$track] = true;
        }
    }
    $stmt->close();
    return $out;
}

/**
 * Rolls a set of per-track done/total figures up into dispatch % and site-work %,
 * counting only contracted tracks.
 */
function wo_rollup_tracks(array $track_done, array $track_total, array $contracted)
{
    $sum = ['dispatch' => [0, 0], 'site' => [0, 0], 'all_done' => 0];
    foreach (wo_tracks() as $track => $def) {
        $sum['all_done'] += $track_done[$track] ?? 0;
        if (empty($contracted[$track])) {
            continue;
        }
        $sum[$def['group']][0] += $track_done[$track] ?? 0;
        $sum[$def['group']][1] += $track_total[$track] ?? 0;
    }
    return $sum;
}

/**
 * Status of one work order from its value, billed value and track roll-up. $pending is the value still
 * to bill and $terms_pct the sum of its billing term percentages: when a rate changed after some sets were
 * billed at the old rate, billed never reaches the order value, so "nothing left to bill" also closes it
 * (only when the terms cover the whole order, otherwise part of the value has no term to be billed under).
 */
function wo_status($value, $billed, array $rollup, $pending, $terms_pct)
{
    if ($value > 0 && $billed >= $value - 0.5) {
        return 'fully_billed';
    }
    if ($value > 0 && $billed > 0 && $pending < 0.5 && $terms_pct >= 99.99) {
        return 'fully_billed';
    }
    if ($rollup['site'][1] > 0 && $rollup['site'][0] >= $rollup['site'][1]) {
        return 'site_complete';
    }
    if ($rollup['dispatch'][1] > 0 && $rollup['dispatch'][0] >= $rollup['dispatch'][1]) {
        return 'dispatch_complete';
    }
    if ($rollup['all_done'] <= 0 && $billed <= 0) {
        return 'not_started';
    }
    return 'running';
}

/** Extra lists the dashboard's "View all" links open on W.O. Analysis (?view=...): key => label. */
function wo_view_labels()
{
    return [
        'ready'   => 'Ready to Bill',
        'stalled' => 'Stalled (no challan for 30+ days)',
    ];
}

/**
 * The portfolio rows that belong to a view, never a fully billed work order:
 *   ready    - value done on challans but not yet billed
 *   stalled  - no challan for $stall_days+ days (or none since the W.O. date); adds idle_days / idle_basis
 */
function wo_view_rows($conn, array $rows, $view, $stall_days = 30)
{
    $rows = array_values(array_filter($rows, fn($r) => $r['status'] !== 'fully_billed'));
    if ($view === 'ready') {
        return array_values(array_filter($rows, fn($r) => $r['ready'] >= 1));
    }

    $last_challan = [];
    $result = $conn->query("SELECT work_order_id, MAX(challan_date) AS last_date FROM challans
        WHERE work_order_id IS NOT NULL GROUP BY work_order_id");
    while ($r = $result->fetch_assoc()) {
        $last_challan[(int)$r['work_order_id']] = $r['last_date'];
    }
    $today = strtotime(date('Y-m-d'));
    $stalled = [];
    foreach ($rows as $r) {
        $since = $last_challan[$r['work_order_id']] ?? $r['work_order_date'];
        $days = $since ? (int)floor(($today - strtotime($since)) / 86400) : null;
        if ($days !== null && $days >= $stall_days) {
            $r['idle_days'] = $days;
            $r['idle_basis'] = isset($last_challan[$r['work_order_id']]) ? 'last challan' : 'W.O. date, no challans';
            $stalled[] = $r;
        }
    }
    return $stalled;
}

// =====================================================================================
// LEVEL 1 - PORTFOLIO
// =====================================================================================

/**
 * One row per work order, filtered by client / site / work order date / status / view (wo_view_labels()).
 * Progress and bill figures come from grouped queries; pending value is taken from
 * wo_detail() (light mode) so it matches the drill-down exactly.
 */
function wo_portfolio($conn, array $filters)
{
    $where = [];
    $types = '';
    $params = [];
    if (!empty($filters['client_id'])) {
        $where[] = 'wo.client_id = ?';
        $types .= 'i';
        $params[] = (int)$filters['client_id'];
    }
    if (!empty($filters['site_id'])) {
        $where[] = 'wo.site_id = ?';
        $types .= 'i';
        $params[] = (int)$filters['site_id'];
    }
    if (!empty($filters['from_date'])) {
        $where[] = 'wo.work_order_date >= ?';
        $types .= 's';
        $params[] = $filters['from_date'];
    }
    if (!empty($filters['to_date'])) {
        $where[] = 'wo.work_order_date <= ?';
        $types .= 's';
        $params[] = $filters['to_date'];
    }

    $track_cols = '';
    foreach (array_keys(wo_tracks()) as $track) {
        $track_cols .= ", SUM({$track}_dispatched) AS {$track}_d, SUM({$track}_pending) AS {$track}_p";
    }

    $sql = "SELECT wo.work_order_id, wo.work_order_no, wo.work_order_date,
                cm.name AS client_name, sm.site_name,
                COALESCE(d.items, 0) AS items, COALESCE(d.sets, 0) AS sets, COALESCE(d.value, 0) AS value,
                d.frame_d, d.frame_p, d.shutter_d, d.shutter_p, d.glass_d, d.glass_p,
                d.erection_d, d.erection_p, d.glassfixing_d, d.glassfixing_p, d.completion_d, d.completion_p,
                COALESCE(bt.billed, 0) AS billed,
                COALESCE(bl.bills, 0) AS bills, COALESCE(bl.taxable, 0) AS taxable, bl.last_bill_date
            FROM work_orders wo
            LEFT JOIN client_master cm ON cm.client_id = wo.client_id
            LEFT JOIN site_master sm ON sm.site_id = wo.site_id
            LEFT JOIN (
                SELECT work_order_id, COUNT(*) AS items, SUM(quantity) AS sets, SUM(quantity * unit_rate) AS value
                    {$track_cols}
                FROM work_order_details
                WHERE is_active = 1 AND row_type = 'ITEM'
                GROUP BY work_order_id
            ) d ON d.work_order_id = wo.work_order_id
            LEFT JOIN (
                SELECT be.work_order_id, SUM(bs.bill_for_percentage_value) AS billed
                FROM bill_summary bs
                JOIN bill_entries be ON be.bill_entry_id = bs.bill_entry_id
                WHERE be.bill_through = 'WORK ORDER'
                GROUP BY be.work_order_id
            ) bt ON bt.work_order_id = wo.work_order_id
            LEFT JOIN (
                SELECT work_order_id, COUNT(*) AS bills, SUM(taxable_value_for_gst) AS taxable, MAX(bill_date) AS last_bill_date
                FROM bill_entries
                WHERE bill_through = 'WORK ORDER'
                GROUP BY work_order_id
            ) bl ON bl.work_order_id = wo.work_order_id"
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . " ORDER BY wo.work_order_date DESC, wo.work_order_id DESC";

    $stmt = $conn->prepare($sql);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $raw = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $contracted = wo_contracted_tracks($conn, array_map('intval', array_column($raw, 'work_order_id')));

    $rows = [];
    foreach ($raw as $r) {
        $wo_id = (int)$r['work_order_id'];
        $wo_contracted = $contracted[$wo_id] ?? [];
        $done = [];
        $total = [];
        $tracks = [];
        foreach (array_keys(wo_tracks()) as $track) {
            $done[$track] = (float)$r["{$track}_d"];
            $total[$track] = (float)$r["{$track}_d"] + (float)$r["{$track}_p"];
            $tracks[$track] = empty($wo_contracted[$track]) ? null : wo_pct($done[$track], $total[$track]);
        }
        $rollup = wo_rollup_tracks($done, $total, $wo_contracted);
        $value = (float)$r['value'];
        $billed = (float)$r['billed'];

        // Pending value uses the same per-window rule as the drill-down, so a portfolio
        // row always matches that work order's own KPIs.
        $detail = wo_detail($conn, $wo_id, true);
        $pending = $detail ? $detail['totals']['pending_val'] : max(0, $value - $billed);
        $ready = $detail ? $detail['totals']['ready_val'] : 0.0;
        $status = wo_status($value, $billed, $rollup, $pending, $detail ? $detail['totals']['pct'] : 0);

        if (!empty($filters['status']) && $filters['status'] !== $status) {
            continue;
        }

        $rows[] = [
            'work_order_id'  => $wo_id,
            'work_order_no'  => $r['work_order_no'],
            'work_order_date'=> $r['work_order_date'],
            'client_name'    => $r['client_name'],
            'site_name'      => $r['site_name'],
            'items'          => (int)$r['items'],
            'sets'           => (float)$r['sets'],
            'value'          => $value,
            'tracks'         => $tracks,
            'track_done'     => $done,
            'track_total'    => $total,
            'contracted'     => $wo_contracted,
            'dispatch_pct'   => wo_pct($rollup['dispatch'][0], $rollup['dispatch'][1]),
            'site_pct'       => wo_pct($rollup['site'][0], $rollup['site'][1]),
            'rollup'         => $rollup,
            'billed'         => $billed,
            'pending'        => $pending,
            'ready'          => $ready,
            'billed_pct'     => wo_pct($billed, $value),
            'bills'          => (int)$r['bills'],
            'taxable'        => (float)$r['taxable'],
            'last_bill_date' => $r['last_bill_date'],
            'status'         => $status,
        ];
    }
    return empty($filters['view']) ? $rows : wo_view_rows($conn, $rows, $filters['view']);
}

/** Totals row / KPI figures for a portfolio result. Percentages are weighted, not averaged. */
function wo_portfolio_totals(array $rows)
{
    $t = ['count' => count($rows), 'sets' => 0, 'value' => 0, 'billed' => 0, 'pending' => 0, 'taxable' => 0,
          'track_done' => [], 'track_total' => [], 'dispatch' => [0, 0], 'site' => [0, 0]];
    foreach (array_keys(wo_tracks()) as $track) {
        $t['track_done'][$track] = 0;
        $t['track_total'][$track] = 0;
    }
    foreach ($rows as $r) {
        $t['sets'] += $r['sets'];
        $t['value'] += $r['value'];
        $t['billed'] += $r['billed'];
        $t['pending'] += $r['pending'];
        $t['taxable'] += $r['taxable'];
        foreach (array_keys(wo_tracks()) as $track) {
            if (!empty($r['contracted'][$track])) {
                $t['track_done'][$track] += $r['track_done'][$track];
                $t['track_total'][$track] += $r['track_total'][$track];
            }
        }
        foreach (['dispatch', 'site'] as $g) {
            $t[$g][0] += $r['rollup'][$g][0];
            $t[$g][1] += $r['rollup'][$g][1];
        }
    }
    $t['tracks'] = [];
    foreach (array_keys(wo_tracks()) as $track) {
        $t['tracks'][$track] = wo_pct($t['track_done'][$track], $t['track_total'][$track]);
    }
    $t['dispatch_pct'] = wo_pct($t['dispatch'][0], $t['dispatch'][1]);
    $t['site_pct'] = wo_pct($t['site'][0], $t['site'][1]);
    $t['billed_pct'] = wo_pct($t['billed'], $t['value']);
    return $t;
}

// =====================================================================================
// LEVEL 2 - SINGLE WORK ORDER
// =====================================================================================

/**
 * Full analysis of one work order: header, KPIs, stage pipeline (one row per billing
 * term), per-window matrix (work progress, billed qty, billed/pending value, weight),
 * challans, bills and charge/discount rows. Returns null if the work order doesn't exist.
 * $light skips the challan / bill / charge lists (used by the portfolio).
 */
function wo_detail($conn, $work_order_id, $light = false)
{
    $work_order_id = (int)$work_order_id;

    // ---------- Header ----------
    $stmt = $conn->prepare("SELECT wo.*, cm.name AS client_name, sm.site_name, bhm.bill_header
        FROM work_orders wo
        LEFT JOIN client_master cm ON cm.client_id = wo.client_id
        LEFT JOIN site_master sm ON sm.site_id = wo.site_id
        LEFT JOIN bill_header_master bhm ON bhm.bill_header_id = wo.bill_header_id
        WHERE wo.work_order_id = ?");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $header = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$header) {
        return null;
    }

    // ---------- Billing terms ----------
    $stmt = $conn->prepare("SELECT btm.billing_terms_id, btm.billing_term, btm.short_form, btm.challan_for_id,
            wobt.wo_value_percentage, cfm.challan_for, cfm.challan_related_to
        FROM work_order_billing_terms wobt
        JOIN billing_terms_master btm ON btm.billing_terms_id = wobt.billing_terms_id
        LEFT JOIN challan_for_master cfm ON cfm.challan_for_id = btm.challan_for_id
        WHERE wobt.work_order_id = ?
        ORDER BY btm.display_order, btm.billing_terms_id");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $terms = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $t) {
        $t['billing_terms_id'] = (int)$t['billing_terms_id'];
        $t['wo_value_percentage'] = (float)$t['wo_value_percentage'];
        $t['tracks'] = $t['challan_for_id'] !== null ? get_track_column((int)$t['challan_for_id']) : [];
        $t['short_upper'] = strtoupper(trim($t['short_form']));
        $terms[$t['billing_terms_id']] = $t;
    }
    $stmt->close();

    // ALUMINIUM (combined frame+shutter term) can't be picked alongside FRAMES/SHUTTERS on
    // new work orders, but older ones may have both. Only then is it folded into the
    // FRAMES / SHUTTERS columns, using the pending report's shared-stock rule.
    $alu_id = null;
    $split_ids = [];
    foreach ($terms as $id => $t) {
        if ($t['short_upper'] === 'ALUMINIUM') {
            $alu_id = $id;
        } elseif ($t['short_upper'] === 'FRAMES' || $t['short_upper'] === 'SHUTTERS') {
            $split_ids[] = $id;
        }
    }
    $fold_alu = $alu_id !== null && !empty($split_ids);
    $matrix_terms = array_filter($terms, fn($t) => !($fold_alu && $t['billing_terms_id'] === $alu_id));

    $contracted = [];
    foreach ($terms as $t) {
        foreach ($t['tracks'] as $track) {
            $contracted[$track] = true;
        }
    }

    // ---------- Windows (active ITEM rows) + lineage map ----------
    $stmt = $conn->prepare("SELECT * FROM work_order_details
        WHERE work_order_id = ? AND is_active = 1 AND row_type = 'ITEM'
        ORDER BY display_order, work_order_detail_id");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $windows = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $w) {
        $w['kg_delivered'] = 0.0;
        $w['billed_qty'] = [];
        $w['billed_val'] = [];
        $w['pending_val'] = [];
        $windows[(int)$w['work_order_detail_id']] = $w;
    }
    $stmt->close();

    // Challans and bills may point at superseded versions of a window (edited after
    // dispatch creates a new version, see work_order_details.php) - map every version
    // to the active row through its lineage root.
    $stmt = $conn->prepare("SELECT work_order_detail_id, COALESCE(parent_detail_id, work_order_detail_id) AS root_id, is_active
        FROM work_order_details WHERE work_order_id = ? AND row_type = 'ITEM'");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $version_root = [];
    $root_active = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $v) {
        $version_root[(int)$v['work_order_detail_id']] = (int)$v['root_id'];
        if ((int)$v['is_active'] === 1) {
            $root_active[(int)$v['root_id']] = (int)$v['work_order_detail_id'];
        }
    }
    $stmt->close();
    $to_active = function ($detail_id) use ($version_root, $root_active) {
        $root = $version_root[(int)$detail_id] ?? null;
        return $root !== null ? ($root_active[$root] ?? null) : null;
    };

    // ---------- Delivered kg (MATERIALS challans), as in weight_consumption_report.php ----------
    $stmt = $conn->prepare("SELECT cd.work_order_detail_id, SUM(cd.total_frame_shutter_qty) AS kg
        FROM challan_details cd
        JOIN challans c ON c.challan_id = cd.challan_id
        JOIN challan_for_master cfm ON cfm.challan_for_id = c.challan_for_id
        WHERE c.work_order_id = ? AND cfm.challan_related_to = 'MATERIALS'
        GROUP BY cd.work_order_detail_id");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $active = $to_active($r['work_order_detail_id']);
        if ($active !== null && isset($windows[$active])) {
            $windows[$active]['kg_delivered'] += (float)$r['kg'];
        }
    }
    $stmt->close();

    // ---------- Billed qty / value per window per term ----------
    // Each line's value is its proportional share of the term value actually saved on
    // the bill (bill_for_parcentage_value), as summary_bill_by_value.php does - so it
    // matches the bills exactly, including FR/SH combined pricing.
    $term_billed_sets = array_fill_keys(array_keys($terms), 0.0);
    $stmt = $conn->prepare("SELECT bsd.work_order_detail_id, bs.billing_terms_id, bsd.this_bill_qty AS this_challan, bsd.total_amount,
            bs.bill_for_percentage_value AS bill_for_parcentage_value, st.sum_amt
        FROM bill_summary_details bsd
        JOIN bill_summary bs ON bs.bill_summary_id = bsd.bill_summary_id
        JOIN bill_entries be ON be.bill_entry_id = bs.bill_entry_id
        JOIN (SELECT bill_summary_id, SUM(total_amount) AS sum_amt FROM bill_summary_details GROUP BY bill_summary_id) st
            ON st.bill_summary_id = bs.bill_summary_id
        WHERE be.work_order_id = ? AND be.bill_through = 'WORK ORDER'");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $tid = (int)$r['billing_terms_id'];
        $qty = (float)$r['this_challan'];
        $share = (float)$r['sum_amt'] > 0 ? (float)$r['bill_for_parcentage_value'] * (float)$r['total_amount'] / (float)$r['sum_amt'] : 0.0;
        if (isset($term_billed_sets[$tid])) {
            $term_billed_sets[$tid] += $qty;
        }
        $active = $to_active($r['work_order_detail_id']);
        if ($active === null || !isset($windows[$active])) {
            continue;
        }
        $windows[$active]['billed_qty'][$tid] = ($windows[$active]['billed_qty'][$tid] ?? 0) + $qty;
        $windows[$active]['billed_val'][$tid] = ($windows[$active]['billed_val'][$tid] ?? 0) + $share;
    }
    $stmt->close();

    // Term billed value = what was saved on the bills (not re-priced).
    $term_billed_val = array_fill_keys(array_keys($terms), 0.0);
    $stmt = $conn->prepare("SELECT bs.billing_terms_id, SUM(bs.bill_for_percentage_value) AS val
        FROM bill_summary bs
        JOIN bill_entries be ON be.bill_entry_id = bs.bill_entry_id
        WHERE be.work_order_id = ? AND be.bill_through = 'WORK ORDER'
        GROUP BY bs.billing_terms_id");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        if (isset($term_billed_val[(int)$r['billing_terms_id']])) {
            $term_billed_val[(int)$r['billing_terms_id']] = (float)$r['val'];
        }
    }
    $stmt->close();

    // ---------- Per window: done / pending per term, pending value, ready to bill ----------
    $order_value = 0.0;
    $pipe = [];
    foreach ($terms as $id => $t) {
        $pipe[$id] = ['order_sets' => 0.0, 'done' => 0.0, 'pending' => 0.0, 'ready_sets' => 0.0, 'ready_val' => 0.0, 'pending_val' => 0.0];
    }
    $track_done = array_fill_keys(array_keys(wo_tracks()), 0.0);
    $track_total = array_fill_keys(array_keys(wo_tracks()), 0.0);

    foreach ($windows as &$w) {
        $qty = (float)$w['quantity'];
        $rate = (float)$w['unit_rate'];
        $order_value += $qty * $rate;
        foreach (array_keys(wo_tracks()) as $track) {
            $track_done[$track] += (float)$w[$track . '_dispatched'];
            $track_total[$track] += (float)$w[$track . '_dispatched'] + (float)$w[$track . '_pending'];
        }
        $alu_billed = $fold_alu ? ($w['billed_qty'][$alu_id] ?? 0) : 0;

        foreach ($terms as $id => $t) {
            $pct = $t['wo_value_percentage'];
            $billed = $w['billed_qty'][$id] ?? 0;
            $pipe[$id]['order_sets'] += $qty;

            // Done / pending sets for this term's track(s). A combined frame+shutter term
            // is only "done" for a set once both parts have gone.
            $done = null;
            $pending = null;
            if (count($t['tracks']) === 1) {
                $done = (float)$w[$t['tracks'][0] . '_dispatched'];
                $pending = (float)$w[$t['tracks'][0] . '_pending'];
            } elseif (count($t['tracks']) > 1) {
                $done = min(array_map(fn($tr) => (float)$w[$tr . '_dispatched'], $t['tracks']));
                $pending = max(array_map(fn($tr) => (float)$w[$tr . '_pending'], $t['tracks']));
            }
            $pipe[$id]['done'] += $done ?? 0;
            $pipe[$id]['pending'] += $pending ?? 0;

            if ($fold_alu && $id === $alu_id) {
                continue; // valued inside FRAMES / SHUTTERS below
            }

            // Pending value - summary_of_bill_pending_value.php on-screen rule.
            if ($fold_alu && in_array($id, $split_ids, true)) {
                $combined_billed = $billed + $alu_billed;
                $combined_pending = max(0, $qty - $combined_billed);
                $own_share = $combined_billed > 0 ? $billed / $combined_billed : 0.5;
                $blended = $own_share * $pct + (1 - $own_share) * $terms[$alu_id]['wo_value_percentage'];
                $pending_val = $combined_pending * $rate * $blended / 100;
                $billed_for_ready = $combined_billed;
            } else {
                $pending_val = max(0, $qty - $billed) * $rate * $pct / 100;
                $billed_for_ready = $billed;
            }
            $w['pending_val'][$id] = $pending_val;
            $pipe[$id]['pending_val'] += $pending_val;

            // Ready to bill = done on challans but not yet billed under this term.
            if ($done !== null) {
                $ready = max(0, $done - $billed_for_ready);
                $pipe[$id]['ready_sets'] += $ready;
                $pipe[$id]['ready_val'] += $ready * $rate * $pct / 100;
            }
        }

        // Folded ALUMINIUM: show its billed qty in both FRAMES and SHUTTERS (physical
        // sets) and split its billed value between them so the row total stays exact.
        if ($fold_alu) {
            $alu_val = $w['billed_val'][$alu_id] ?? 0;
            foreach ($split_ids as $sid) {
                $w['billed_qty'][$sid] = ($w['billed_qty'][$sid] ?? 0) + $alu_billed;
                $w['billed_val'][$sid] = ($w['billed_val'][$sid] ?? 0) + $alu_val / count($split_ids);
            }
        }

        $w['kg_ordered'] = (float)$w['total_frame_shutter_qty'];
        $w['kg_pending'] = max(0, $w['kg_ordered'] - $w['kg_delivered']);
    }
    unset($w);

    // ---------- Stage pipeline rows ----------
    $pipeline = [];
    foreach ($terms as $id => $t) {
        $folded = $fold_alu && $id === $alu_id;
        $entitlement = $order_value * $t['wo_value_percentage'] / 100;
        $trackable = !empty($t['tracks']);
        $pipeline[] = [
            'billing_terms_id' => $id,
            'term'             => $t['billing_term'],
            'short_form'       => $t['short_form'],
            'challan_for'      => $t['challan_for'],
            'related_to'       => $t['challan_related_to'],
            'pct'              => $t['wo_value_percentage'],
            'entitlement'      => $entitlement,
            'order_sets'       => $pipe[$id]['order_sets'],
            'done'             => $trackable ? $pipe[$id]['done'] : null,
            'pending'          => $trackable ? $pipe[$id]['pending'] : null,
            'billed_sets'      => $term_billed_sets[$id],
            'ready_sets'       => ($trackable && !$folded) ? $pipe[$id]['ready_sets'] : null,
            'ready_val'        => ($trackable && !$folded) ? $pipe[$id]['ready_val'] : null,
            'billed_val'       => $term_billed_val[$id],
            'pending_val'      => $folded ? null : $pipe[$id]['pending_val'],
            'progress'         => wo_pct($term_billed_val[$id], $entitlement),
            'folded'           => $folded,
        ];
    }

    $totals = [
        'pct'         => array_sum(array_column($pipeline, 'pct')),
        'entitlement' => array_sum(array_column($pipeline, 'entitlement')),
        'billed_val'  => array_sum(array_column($pipeline, 'billed_val')),
        'pending_val' => array_sum(array_map(fn($p) => $p['pending_val'] ?? 0, $pipeline)),
        'ready_val'   => array_sum(array_map(fn($p) => $p['ready_val'] ?? 0, $pipeline)),
    ];

    if ($light) {
        return ['header' => $header, 'pipeline' => $pipeline, 'totals' => $totals];
    }

    // ---------- Challans ----------
    $stmt = $conn->prepare("SELECT c.challan_id, c.challan_no, c.challan_date, c.total_this_challan,
            c.grand_total_frame_shutter_qty, c.grand_total_area_sqft,
            cfm.challan_for, cfm.short_form, cfm.challan_related_to,
            (SELECT GROUP_CONCAT(DISTINCT be.bill_no ORDER BY be.bill_date SEPARATOR ', ')
                FROM bill_summary_challan bsc
                JOIN bill_summary bs ON bs.bill_summary_id = bsc.bill_summary_id
                JOIN bill_entries be ON be.bill_entry_id = bs.bill_entry_id
                WHERE bsc.challan_id = c.challan_id) AS billed_in,
            (SELECT GROUP_CONCAT(DISTINCT CONCAT(be.bill_entry_id, '|', be.bill_no) ORDER BY be.bill_date SEPARATOR ',')
                FROM bill_summary_challan bsc
                JOIN bill_summary bs ON bs.bill_summary_id = bsc.bill_summary_id
                JOIN bill_entries be ON be.bill_entry_id = bs.bill_entry_id
                WHERE bsc.challan_id = c.challan_id) AS billed_in_refs
        FROM challans c
        LEFT JOIN challan_for_master cfm ON cfm.challan_for_id = c.challan_for_id
        WHERE c.work_order_id = ?
        ORDER BY FIELD(cfm.challan_related_to, 'MATERIALS', 'GLASS', 'SITE WORK', 'OTHERS'), c.challan_date, c.challan_id");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $challans = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    foreach ($challans as &$c) {
        $c['bills'] = [];
        foreach (array_filter(explode(',', (string)$c['billed_in_refs'])) as $ref) {
            [$bid, $bno] = explode('|', $ref, 2);
            $c['bills'][] = ['bill_entry_id' => (int)$bid, 'bill_no' => $bno];
        }
    }
    unset($c);

    // ---------- Bills ----------
    $stmt = $conn->prepare("SELECT be.bill_entry_id, be.bill_no, be.bill_date, be.taxable_value_for_gst,
            be.cgst_value, be.sgst_value, be.igst_value, be.utgst_value,
            (SELECT GROUP_CONCAT(DISTINCT btm.short_form ORDER BY btm.display_order SEPARATOR ', ')
                FROM bill_summary bs
                JOIN billing_terms_master btm ON btm.billing_terms_id = bs.billing_terms_id
                WHERE bs.bill_entry_id = be.bill_entry_id) AS terms_billed,
            (SELECT GROUP_CONCAT(DISTINCT CONCAT(c.challan_id, '|', c.challan_no, '|', COALESCE(cfm.challan_related_to, ''), '|', COALESCE(cfm.challan_for, '')) ORDER BY c.challan_date SEPARATOR '~~')
                FROM bill_summary bs
                JOIN bill_summary_challan bsc ON bsc.bill_summary_id = bs.bill_summary_id
                JOIN challans c ON c.challan_id = bsc.challan_id
                LEFT JOIN challan_for_master cfm ON cfm.challan_for_id = c.challan_for_id
                WHERE bs.bill_entry_id = be.bill_entry_id) AS challan_refs
        FROM bill_entries be
        WHERE be.work_order_id = ? AND be.bill_through = 'WORK ORDER'
        ORDER BY be.bill_date, be.bill_entry_id");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $bills = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    foreach ($bills as &$b) {
        $b['challans'] = [];
        foreach (array_filter(explode('~~', (string)$b['challan_refs'])) as $ref) {
            [$cid, $cno, $rel, $cfor] = array_pad(explode('|', $ref, 4), 4, '');
            $b['challans'][] = ['challan_id' => (int)$cid, 'challan_no' => $cno, 'challan_related_to' => $rel, 'challan_for' => $cfor];
        }
        $b['bill_value'] = (float)$b['taxable_value_for_gst'] + (float)$b['cgst_value'] + (float)$b['sgst_value']
            + (float)$b['igst_value'] + (float)$b['utgst_value'];
    }
    unset($b);

    // ---------- Additional charge / discount rows ----------
    $stmt = $conn->prepare("SELECT wod.row_type, wod.description, wod.total_amount, wod.billed_bill_entry_id, be.bill_no
        FROM work_order_details wod
        LEFT JOIN bill_entries be ON be.bill_entry_id = wod.billed_bill_entry_id
        WHERE wod.work_order_id = ? AND wod.is_active = 1 AND wod.row_type IN ('ADDITIONAL_CHARGE', 'DISCOUNT')
        ORDER BY wod.display_order, wod.work_order_detail_id");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $charges = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // ---------- Header totals and KPIs ----------
    $rollup = wo_rollup_tracks($track_done, $track_total, $contracted);
    $header['totals'] = [
        'items'       => count($windows),
        'sets'        => array_sum(array_map(fn($w) => (float)$w['quantity'], $windows)),
        'area'        => array_sum(array_map(fn($w) => (float)$w['area_sft'], $windows)),
        'kg_ordered'  => array_sum(array_column($windows, 'kg_ordered')),
        'kg_delivered'=> array_sum(array_column($windows, 'kg_delivered')),
        'value'       => $order_value,
        'charges'     => array_sum(array_map(fn($c) => (float)$c['total_amount'], $charges)),
    ];
    $kpi = [
        'order_value'  => $order_value,
        'billed'       => $totals['billed_val'],
        'pending'      => $totals['pending_val'],
        'billed_pct'   => wo_pct($totals['billed_val'], $order_value),
        'dispatch_pct' => wo_pct($rollup['dispatch'][0], $rollup['dispatch'][1]),
        'site_pct'     => wo_pct($rollup['site'][0], $rollup['site'][1]),
        'ready_val'    => $totals['ready_val'],
        'status'       => wo_status($order_value, $totals['billed_val'], $rollup, $totals['pending_val'], $totals['pct']),
    ];

    return [
        'header'       => $header,
        'kpi'          => $kpi,
        'terms'        => $terms,
        'matrix_terms' => $matrix_terms,
        'contracted'   => $contracted,
        'windows'      => $windows,
        'pipeline'     => $pipeline,
        'totals'       => $totals,
        'challans'     => $challans,
        'bills'        => $bills,
        'charges'      => $charges,
    ];
}

// =====================================================================================
// Chart data - plain arrays for Chart.js, built only from figures computed above so a
// chart can never disagree with the table beside it. No maths happens in the browser.
// =====================================================================================

/**
 * Splits pending billing into what is ready to bill now (done on challans, not yet
 * billed) and what is not yet done. Ready can't exceed pending.
 */
function wo_split_pending($pending, $ready)
{
    $ready = min(max(0, $ready), max(0, $pending));
    return [round($ready), round(max(0, $pending - $ready))];
}

/**
 * Level 1: Billed | Ready to Bill | Not Yet Done per work order, sorted by pending
 * (largest first). Beyond $top work orders the tail folds into one "Others" bar
 * instead of an ever-longer chart.
 */
function wo_chart_portfolio(array $rows, $top = 10)
{
    usort($rows, fn($a, $b) => $b['pending'] <=> $a['pending']);
    $chart = ['labels' => [], 'sub' => [], 'ids' => [], 'billed' => [], 'ready' => [], 'not_done' => []];
    $others = ['count' => 0, 'billed' => 0, 'ready' => 0, 'not_done' => 0];
    foreach ($rows as $i => $r) {
        [$ready, $not_done] = wo_split_pending($r['pending'], $r['ready']);
        if ($i >= $top) {
            $others['count']++;
            $others['billed'] += round($r['billed']);
            $others['ready'] += $ready;
            $others['not_done'] += $not_done;
            continue;
        }
        $chart['labels'][] = $r['work_order_no'];
        $chart['sub'][] = trim(($r['client_name'] ?? '') . ' · ' . ($r['site_name'] ?? ''), ' ·');
        $chart['ids'][] = $r['work_order_id'];
        $chart['billed'][] = round($r['billed']);
        $chart['ready'][] = $ready;
        $chart['not_done'][] = $not_done;
    }
    if ($others['count'] > 0) {
        $chart['labels'][] = "Others ({$others['count']})";
        $chart['sub'][] = '';
        $chart['ids'][] = null;
        $chart['billed'][] = $others['billed'];
        $chart['ready'][] = $others['ready'];
        $chart['not_done'][] = $others['not_done'];
    }
    return $chart;
}

/**
 * Level 2: Billed | Ready to Bill | Not Yet Done per billing term, from the stage
 * pipeline. A folded ALUMINIUM row (valued inside FRAMES/SHUTTERS) shows billed only.
 */
function wo_chart_stage_billing(array $detail)
{
    $chart = ['labels' => [], 'sub' => [], 'billed' => [], 'ready' => [], 'not_done' => [], 'entitlement' => []];
    foreach ($detail['pipeline'] as $p) {
        [$ready, $not_done] = $p['folded'] ? [0, 0] : wo_split_pending($p['pending_val'] ?? 0, $p['ready_val'] ?? 0);
        $chart['labels'][] = $p['short_form'];
        $chart['sub'][] = rtrim(rtrim(number_format($p['pct'], 2), '0'), '.') . '% of order';
        $chart['billed'][] = round($p['billed_val']);
        $chart['ready'][] = $ready;
        $chart['not_done'][] = $not_done;
        $chart['entitlement'][] = round($p['entitlement']);
    }
    return $chart;
}

// =====================================================================================
// Formatting helpers shared by the page, print and excel views
// =====================================================================================

/** Rupees, lakh-grouped, no decimals. */
function wo_money($n)
{
    return inr_format(round((float)$n), 0);
}

/** Sets: whole numbers stay whole, fractions show up to 2 decimals. */
function wo_qty($n)
{
    $n = (float)$n;
    return floor($n) == $n ? inr_format($n, 0) : rtrim(rtrim(number_format($n, 2, '.', ','), '0'), '.');
}

/** kg with 3 decimals. */
function wo_kg($n)
{
    return number_format((float)$n, 3);
}

/** Percentage with 1 decimal, or an em dash when not applicable. */
function wo_pct_text($p)
{
    return $p === null ? '—' : number_format($p, 1) . '%';
}

/** dd-mm-yyyy, or empty. */
function wo_date($d)
{
    return $d ? date('d-m-Y', strtotime($d)) : '';
}

/** Challan groups (challan_for_master.challan_related_to) in display order, with label and colour key. */
function wo_challan_groups()
{
    return [
        'MATERIALS' => ['label' => 'Materials', 'cls' => 'disp'],
        'GLASS'     => ['label' => 'Glass',     'cls' => 'glass'],
        'SITE WORK' => ['label' => 'Site Work', 'cls' => 'site'],
        'OTHERS'    => ['label' => 'Others',    'cls' => 'other'],
    ];
}

/** Detail page for a challan, by its challan_for_master type. */
function wo_challan_link($challan)
{
    $page = 'challan_details_others.php';
    switch ($challan['challan_related_to']) {
        case 'MATERIALS': $page = 'challan_details_materials.php'; break;
        case 'GLASS':     $page = 'challan_details_glass.php'; break;
        case 'SITE WORK': $page = 'challan_details_site_work.php'; break;
        default:
            if (strtoupper(trim((string)$challan['challan_for'])) === 'SCRAP') {
                $page = 'challan_details_scrap.php';
            }
    }
    return $page . '?id=' . (int)$challan['challan_id'];
}
