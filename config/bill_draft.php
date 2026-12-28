<?php
require_once __DIR__ . '/challan_functions.php';
require_once __DIR__ . '/wo_window_identity.php';
require_once __DIR__ . '/bill_chain.php';   // bill_previous_term_ids()

/**
 * Session-backed working draft for a NEW work-order bill being built on wo_bill_entry.php.
 *
 * Nothing here touches bill_entries / bill_summary / bill_summary_challan / bill_summary_details /
 * bill_summary_detail_challan.
 * Those tables are only written once, at final Submit, in one transaction (see wo_bill_entry.php).
 * This file only manages the in-session shape of the draft while the user is building it.
 *
 * Editing an EXISTING already-submitted bill (?bill_entry_id=X already in the DB) does not use
 * this draft at all — that path still reads/writes the database directly, unchanged.
 *
 * Draft shape:
 * $_SESSION['bill_draft'] = [
 *     'work_order_id' => int|null,   // drives previous-qty / already-used-challan checks below
 *     'header' => [ 'bill_no' => ..., 'bill_date' => ..., 'client_id' => ..., 'site_id' => ...,
 *                   'work_order_id' => ..., 'bill_header_id' => ...,
 *                   'note_line_1' => ..., 'note_line_2' => ..., 'note_line_3' => ... ],
 *     'summaries' => [
 *         '<temp_id>' => [
 *             'temp_id' => '<temp_id>',
 *             // ONE summary = one Bill For with one or more challans merged together.
 *             'challans' => [['challan_id' => int, 'challan_no' => string, 'challan_date' => string, 'challan_for_id' => int], ...],
 *             'challan_ids' => [int, ...],
 *             'billing_terms_id' => int, 'term_challan_for_id' => int (track scope), 'billing_term_description' => string,
 *             'wo_value_percentage' => float, 'pct_basis' => 'term'|'combined',
 *             'narration' => string,
 *             'total_ordered' => float, 'total_previous' => float, 'total_this_bill' => float,
 *             'total_qty_all' => float, 'total_amount_all' => float,
 *             'bill_for_parcentage_value' => float,
 *             'details' => [
 *                 ['work_order_detail_id' => int, 'window_no' => ..., 'width' => ..., 'height' => ...,
 *                  'location' => ..., 'description' => ..., 'order_qty' => ..., 'previous_qty' => ...,
 *                  'this_bill_qty' => ... (merged across the challans), 'total_qty' => ..., 'rate' => ..., 'total_amount' => ...,
 *                  'by_challan' => [challan_id => qty, ...]],   // how the merged qty splits per challan
 *                 ...
 *             ],
 *         ],
 *         ...
 *     ],
 *     'charges' => [
 *         '<temp_id>' => [
 *             'temp_id' => '<temp_id>',
 *             'work_order_detail_id' => int,   // the source row in work_order_details
 *             'description' => string,
 *             'amount' => float,               // signed: negative for DISCOUNT, positive for ADDITIONAL_CHARGE
 *             'row_type' => 'ADDITIONAL_CHARGE'|'DISCOUNT',
 *         ],
 *         ...
 *     ],
 * ];
 *
 * 'charges' holds work-order-level Additional Charge / Discount rows pulled in from
 * work_order_details (added there via work_order_entry.php's own [+ Additional Charges] /
 * [- Discount] buttons). Unlike 'summaries', these never touch bill_summary /
 * bill_summary_details (no challan, no billing term, no percentage) -- they write straight to
 * bill_entry_details at commit and mark their source work_order_details row as billed
 * (billed_bill_entry_id) so the same row can never be pulled into a second bill for the same work
 * order. See add_charge_to_draft.php / get_wo_charges_for_bill.php.
 */

function bill_draft_get() {
    return $_SESSION['bill_draft'] ?? null;
}

/**
 * $target_bill_entry_id: 0 for the draft of a NEW bill (wo_bill_entry.php), or the id of the SAVED
 * bill the staged sheets / charges are meant for (wo_bill_details.php, edit mode). A draft is only ever
 * committed into the bill it was staged for, so a half-built new bill is never flushed into a saved
 * bill just because that bill's page was opened.
 */
function bill_draft_start($work_order_id, $target_bill_entry_id = 0) {
    $_SESSION['bill_draft'] = [
        'work_order_id' => (int)$work_order_id,
        'target_bill_entry_id' => (int)$target_bill_entry_id,
        'header' => [],
        'summaries' => [],
        'charges' => [],
    ];
    return $_SESSION['bill_draft'];
}

/** The saved bill a draft was staged for (0 = a new bill). */
function bill_draft_target($draft) {
    return (int)($draft['target_bill_entry_id'] ?? 0);
}

/**
 * Ensures a draft exists for this work order AND this target bill (0 = new bill); resets it when
 * either changed, since sheets staged for another work order or another bill do not apply.
 */
function bill_draft_get_or_start($work_order_id, $target_bill_entry_id = 0) {
    $draft = bill_draft_get();
    if (!$draft
        || (int)$draft['work_order_id'] !== (int)$work_order_id
        || bill_draft_target($draft) !== (int)$target_bill_entry_id) {
        return bill_draft_start($work_order_id, $target_bill_entry_id);
    }
    return $draft;
}

function bill_draft_clear() {
    unset($_SESSION['bill_draft']);
}

function bill_draft_set_header_field($field, $value) {
    if (!isset($_SESSION['bill_draft'])) {
        return false;
    }
    $_SESSION['bill_draft']['header'][$field] = $value;
    return true;
}

/** Adds a new summary row (or overwrites one being re-edited) by temp_id. */
function bill_draft_put_summary($temp_id, array $summary) {
    if (!isset($_SESSION['bill_draft'])) {
        return false;
    }
    $summary['temp_id'] = $temp_id;
    $_SESSION['bill_draft']['summaries'][$temp_id] = $summary;
    return true;
}

function bill_draft_remove_summary($temp_id) {
    if (!isset($_SESSION['bill_draft']['summaries'][$temp_id])) {
        return false;
    }
    unset($_SESSION['bill_draft']['summaries'][$temp_id]);
    return true;
}

/** Adds a new staged WO-level charge/discount row (or overwrites one being re-staged) by temp_id. */
function bill_draft_put_charge($temp_id, array $charge) {
    if (!isset($_SESSION['bill_draft'])) {
        return false;
    }
    $charge['temp_id'] = $temp_id;
    if (!isset($_SESSION['bill_draft']['charges'])) {
        $_SESSION['bill_draft']['charges'] = [];
    }
    $_SESSION['bill_draft']['charges'][$temp_id] = $charge;
    return true;
}

function bill_draft_remove_charge($temp_id) {
    if (!isset($_SESSION['bill_draft']['charges'][$temp_id])) {
        return false;
    }
    unset($_SESSION['bill_draft']['charges'][$temp_id]);
    return true;
}

/** work_order_detail_ids already staged as charges in the current draft (used to dedupe the picker). */
function bill_draft_staged_charge_wod_ids($exclude_temp_id = null) {
    $draft = bill_draft_get();
    if (!$draft || empty($draft['charges'])) return [];
    $ids = [];
    foreach ($draft['charges'] as $temp_id => $charge) {
        if ($exclude_temp_id !== null && $temp_id === $exclude_temp_id) continue;
        $ids[] = (int)$charge['work_order_detail_id'];
    }
    return $ids;
}

/**
 * Only the LATEST work-order bill of a client + site + work order may be edited or deleted: every
 * later bill's "Previous" column, its challan usage and its totals were worked out on top of the
 * earlier ones, so changing an earlier bill would silently make the later ones wrong.
 *
 * "Later" uses the same order as the Previous column: a later bill date, or the same date with a
 * higher bill number. Returns null when this bill is the latest (or is not a work-order bill), else
 * the bill number of the latest later bill, which is what blocks it.
 */
function bill_latest_blocker($conn, $bill_entry_id) {
    $stmt = $conn->prepare("SELECT bill_through, client_id, site_id, work_order_id, bill_date, bill_no FROM bill_entries WHERE bill_entry_id = ?");
    $stmt->bind_param("i", $bill_entry_id);
    $stmt->execute();
    $b = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$b || $b['bill_through'] !== 'WORK ORDER' || !$b['work_order_id']) {
        return null;
    }
    $stmt = $conn->prepare("
        SELECT bill_no FROM bill_entries
        WHERE bill_through = 'WORK ORDER' AND client_id = ? AND site_id = ? AND work_order_id = ?
          AND bill_entry_id != ?
          AND (bill_date > ? OR (bill_date = ? AND bill_no > ?))
        ORDER BY bill_date DESC, bill_no DESC
        LIMIT 1
    ");
    $stmt->bind_param("iiiisss", $b['client_id'], $b['site_id'], $b['work_order_id'], $bill_entry_id, $b['bill_date'], $b['bill_date'], $b['bill_no']);
    $stmt->execute();
    $later = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $later ? $later['bill_no'] : null;
}

/**
 * Bill number + date of the latest OTHER work-order bill of the same client + site + work order
 * (null when there is none). An edited bill's date must not move before it, or the "earlier bills"
 * order its Previous figures rely on would change.
 */
function bill_previous_bill_info($conn, $bill_entry_id) {
    $stmt = $conn->prepare("SELECT client_id, site_id, work_order_id FROM bill_entries WHERE bill_entry_id = ?");
    $stmt->bind_param("i", $bill_entry_id);
    $stmt->execute();
    $b = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$b || !$b['work_order_id']) return null;
    $stmt = $conn->prepare("
        SELECT bill_no, bill_date FROM bill_entries
        WHERE bill_through = 'WORK ORDER' AND client_id = ? AND site_id = ? AND work_order_id = ? AND bill_entry_id != ?
        ORDER BY bill_date DESC, bill_no DESC LIMIT 1
    ");
    $stmt->bind_param("iiii", $b['client_id'], $b['site_id'], $b['work_order_id'], $bill_entry_id);
    $stmt->execute();
    $r = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $r ?: null;
}

/**
 * billing_terms_id values this bill already uses: staged summaries in the session draft (except the
 * one being re-edited, $exclude_temp_id) plus, for an already-saved bill, the summaries saved on it.
 * A Bill For can be used only once per bill.
 */
function bill_draft_used_term_ids($conn, $bill_entry_id = null, $exclude_temp_id = null, $exclude_bill_summary_id = null) {
    $ids = [];
    $draft = bill_draft_get();
    if ($draft) {
        foreach ($draft['summaries'] as $temp_id => $s) {
            if ($exclude_temp_id !== null && $temp_id === $exclude_temp_id) continue;
            $ids[] = (int)$s['billing_terms_id'];
        }
    }
    if ($bill_entry_id) {
        // $exclude_bill_summary_id: a saved sheet being edited does not count against its own Bill For.
        $skip = (int)$exclude_bill_summary_id;
        $stmt = $conn->prepare("SELECT billing_terms_id FROM bill_summary WHERE bill_entry_id = ? AND bill_summary_id != ?");
        $stmt->bind_param("ii", $bill_entry_id, $skip);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
            $ids[] = (int)$r['billing_terms_id'];
        }
        $stmt->close();
    }
    return array_values(array_unique($ids));
}

/**
 * challan_ids already staged in the current draft UNDER THE SAME billing_terms_id (used to
 * exclude them from the challan picker once a Bill For is chosen). One summary now covers several
 * challans, so each staged summary carries a 'challan_ids' list. The same challan can still be
 * billed again under a DIFFERENT term (e.g. a combined FRAME & SHUTTER challan billed once against
 * FRAME and separately against SHUTTER), so exclusion is scoped to this term only.
 *
 * Pass $exclude_temp_id (the summary currently being re-edited, if any) so its own challans don't
 * exclude themselves from their own list.
 */
function bill_draft_used_challan_ids_for_term($billing_terms_id, $exclude_temp_id = null) {
    $draft = bill_draft_get();
    if (!$draft) return [];
    $ids = [];
    foreach ($draft['summaries'] as $temp_id => $s) {
        if ($exclude_temp_id !== null && $temp_id === $exclude_temp_id) continue;
        if ((int)$s['billing_terms_id'] !== (int)$billing_terms_id) continue;
        foreach (($s['challan_ids'] ?? []) as $cid) {
            $ids[] = (int)$cid;
        }
    }
    return $ids;
}

/**
 * Sum of this_bill_qty already staged against one work_order_detail_id in the current draft,
 * across every summary except $exclude_temp_id.
 */
function bill_draft_staged_qty_for_detail($work_order_detail_id, $exclude_temp_id = null) {
    $draft = bill_draft_get();
    if (!$draft) return 0.0;

    $sum = 0.0;
    foreach ($draft['summaries'] as $temp_id => $summary) {
        if ($exclude_temp_id !== null && $temp_id === $exclude_temp_id) {
            continue;
        }
        foreach ($summary['details'] as $detail) {
            if ((int)$detail['work_order_detail_id'] === (int)$work_order_detail_id) {
                $sum += (float)$detail['this_bill_qty'];
            }
        }
    }
    return $sum;
}

/**
 * Context for the "Previous" column: which bill the sheet belongs to, so only EARLIER bills count.
 * For an already-saved bill it is read from the database; for a new bill from the session draft's
 * header (bill_date / bill_no are synced there by sync_bill_draft_header.php). Missing values just
 * loosen the filter (a new bill is always the latest number, so every bill dated on/before it counts).
 * Returns ['bill_entry_id' => int|null, 'bill_date' => string|null, 'bill_no' => string|null].
 */
function bill_previous_context($conn, $bill_entry_id = null) {
    if ($bill_entry_id) {
        $stmt = $conn->prepare("SELECT bill_date, bill_no FROM bill_entries WHERE bill_entry_id = ?");
        $stmt->bind_param("i", $bill_entry_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
        return ['bill_entry_id' => (int)$bill_entry_id, 'bill_date' => $row['bill_date'] ?? null, 'bill_no' => $row['bill_no'] ?? null];
    }
    $draft = bill_draft_get();
    $h = $draft['header'] ?? [];
    $date = trim((string)($h['bill_date'] ?? ''));
    $no = trim((string)($h['bill_no'] ?? ''));
    return [
        'bill_entry_id' => null,
        'bill_date' => $date !== '' ? $date : date('Y-m-d'),
        'bill_no' => $no !== '' ? $no : null,
    ];
}

/**
 * Previous qty for a window = everything already billed on that window, across EVERY Bill For
 * (Frames + Shutters + Glass ...), in EARLIER bills only. A window can exist as several versions of its
 * work-order row (see config/wo_window_identity.php) and each bill line points at the version the challan
 * used, so the sum runs over every version of the window, not only the row given. A window belongs to
 * exactly one work order (so one client / site / work order), which is what scopes the total.
 *
 * "Earlier" = bill date before this bill's date, or the same date with a smaller bill number. The
 * bill's own other sheets never count (they are not an earlier bill), so the figure doesn't depend
 * on the order sheets were added in. $ctx comes from bill_previous_context(). Display column only --
 * never a cap (the cap is per challan and track, see bill_draft_previous_qty_for_track()).
 */
function bill_draft_previous_qty($conn, $work_order_detail_id, array $ctx = []) {
    $lineage = wo_window_lineage_ids($conn, $work_order_detail_id);
    $in = implode(',', array_fill(0, count($lineage), '?'));
    $sql = "
        SELECT COALESCE(SUM(bsd.this_bill_qty), 0) AS q
        FROM bill_summary_details bsd
        JOIN bill_summary bs ON bsd.bill_summary_id = bs.bill_summary_id
        JOIN bill_entries be ON bs.bill_entry_id = be.bill_entry_id
        WHERE bsd.work_order_detail_id IN ($in)";
    $types = str_repeat("i", count($lineage));
    $params = $lineage;
    // Only the sheet's own Bill For counts (ALUMINIUM folded into FRAMES / SHUTTERS): bill_previous_term_ids().
    if (!empty($ctx['term_ids'])) {
        $term_ids = array_map('intval', $ctx['term_ids']);
        $sql .= " AND bs.billing_terms_id IN (" . implode(',', array_fill(0, count($term_ids), '?')) . ")";
        $types .= str_repeat("i", count($term_ids));
        array_push($params, ...$term_ids);
    }
    if (!empty($ctx['bill_entry_id'])) {
        $sql .= " AND be.bill_entry_id != ?";
        $types .= "i";
        $params[] = (int)$ctx['bill_entry_id'];
    }
    if (!empty($ctx['bill_date'])) {
        if (!empty($ctx['bill_no'])) {
            $sql .= " AND (be.bill_date < ? OR (be.bill_date = ? AND be.bill_no < ?))";
            $types .= "sss";
            array_push($params, $ctx['bill_date'], $ctx['bill_date'], $ctx['bill_no']);
        } else {
            $sql .= " AND be.bill_date <= ?";
            $types .= "s";
            $params[] = $ctx['bill_date'];
        }
    }
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return (float)($row['q'] ?? 0);
}
/**
 * Qty already billed for a work_order_detail_id ON ONE SPECIFIC CHALLAN, scoped to the track(s) of
 * $challan_for_id (frame / shutter / glass / erection / glassfixing / completion). Read from the
 * per-challan split table (bill_summary_detail_challan), so a challan merged into a multi-challan
 * summary is still counted individually.
 *
 * Deliberately scoped by $challan_id, not just by track: a window is often delivered across
 * several challans on the same track, and each challan's remaining billable quantity must be
 * checked against what THAT challan has had billed -- otherwise one fully-billed challan makes a
 * fresh one on the same track look over-billed.
 *
 * $challan_for_id is the effective track scope (the billing term's own challan_for_id, or 3 for
 * the FR/SH-combined-with-no-direct-term case) expanded via get_track_equivalent_challan_for_ids().
 * $exclude_temp_id / $exclude_bill_summary_id leave out the summary being (re-)edited, staged or
 * committed respectively, so a re-save never counts its own prior quantity against itself.
 */
function bill_draft_previous_qty_for_track($conn, $challan_for_id, $work_order_detail_id, $challan_id, $exclude_temp_id = null, $exclude_bill_summary_id = null) {
    $challan_for_ids = get_track_equivalent_challan_for_ids($challan_for_id);

    $placeholders = implode(',', array_fill(0, count($challan_for_ids), '?'));
    $types = 'ii' . str_repeat('i', count($challan_for_ids));
    $params = array_merge([$work_order_detail_id, $challan_id], $challan_for_ids);

    $exclude_sql = '';
    if ($exclude_bill_summary_id !== null) {
        $exclude_sql = ' AND bs.bill_summary_id != ?';
        $types .= 'i';
        $params[] = $exclude_bill_summary_id;
    }

    $stmt = $conn->prepare("
        SELECT COALESCE(SUM(bsdc.qty), 0) AS q
        FROM bill_summary_detail_challan bsdc
        JOIN bill_summary_details bsd ON bsdc.bill_summary_details_id = bsd.bill_summary_details_id
        JOIN bill_summary bs ON bsd.bill_summary_id = bs.bill_summary_id
        JOIN billing_terms_master btm ON bs.billing_terms_id = btm.billing_terms_id
        JOIN bill_entries be ON bs.bill_entry_id = be.bill_entry_id
        WHERE bsd.work_order_detail_id = ? AND bsdc.challan_id = ? AND btm.challan_for_id IN ($placeholders){$exclude_sql}
    ");
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $committed = (float)($row['q'] ?? 0);

    $staged = 0.0;
    $draft = bill_draft_get();
    if ($draft) {
        foreach ($draft['summaries'] as $temp_id => $summary) {
            if ($exclude_temp_id !== null && $temp_id === $exclude_temp_id) continue;
            if (!in_array((int)($summary['term_challan_for_id'] ?? 0), $challan_for_ids, true)) continue;
            foreach ($summary['details'] as $detail) {
                if ((int)$detail['work_order_detail_id'] !== (int)$work_order_detail_id) continue;
                $staged += (float)($detail['by_challan'][$challan_id] ?? 0);
            }
        }
    }

    return $committed + $staged;
}

/**
 * challan_ids for this work order that have already been fully billed ON A GIVEN TRACK -- every
 * one of the challan's delivered line-item quantities (challan_details.this_challan) has been
 * matched by what's billed against that same work_order_detail_id UNDER THAT CHALLAN and under a
 * term on the same track, across committed bills (bill_summary_detail_challan) plus this session
 * draft's staged rows. A challan with any remaining un-billed quantity stays selectable.
 *
 * $challan_for_id is the challan_for_id of the term being checked, expanded via
 * get_track_equivalent_challan_for_ids(). A combined FRAME & SHUTTER challan is billable once under
 * FRAME and, independently, once under SHUTTER, so only billing under a term on the same track
 * counts toward exhausting it here.
 */
function bill_draft_fully_billed_challan_ids($conn, $work_order_id, $challan_for_id, $exclude_temp_id = null, $exclude_bill_summary_id = null) {
    $track_challan_for_ids = get_track_equivalent_challan_for_ids($challan_for_id);

    $cf_placeholders = implode(',', array_fill(0, count($track_challan_for_ids), '?'));
    $stmt = $conn->prepare("
        SELECT cd.challan_id, cd.work_order_detail_id, cd.this_challan
        FROM challan_details cd
        JOIN challans c ON cd.challan_id = c.challan_id
        WHERE c.work_order_id = ? AND c.challan_for_id IN ($cf_placeholders)
    ");
    $types = 'i' . str_repeat('i', count($track_challan_for_ids));
    $params = array_merge([$work_order_id], $track_challan_for_ids);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $delivered = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    if (empty($delivered)) {
        return [];
    }

    // Billed per (challan_id, work_order_detail_id) from committed bills, counting only billing
    // terms on this same track: billing a combined challan under the Frames term uses up only its
    // frame track, billing it under the Shutters term only its shutter track.
    $effective_cf_sql = "btm.challan_for_id";
    // A saved sheet being edited must not count its own quantities as "already billed".
    $exclude_sheet_sql = '';
    $billed_types = $types;
    $billed_params = $params;
    if ($exclude_bill_summary_id) {
        $exclude_sheet_sql = ' AND bs.bill_summary_id != ?';
        $billed_types .= 'i';
        $billed_params[] = (int)$exclude_bill_summary_id;
    }
    $stmt = $conn->prepare("
        SELECT bsdc.challan_id, bsd.work_order_detail_id, COALESCE(SUM(bsdc.qty), 0) AS billed
        FROM bill_summary_detail_challan bsdc
        JOIN bill_summary_details bsd ON bsdc.bill_summary_details_id = bsd.bill_summary_details_id
        JOIN bill_summary bs ON bsd.bill_summary_id = bs.bill_summary_id
        JOIN challans c ON bsdc.challan_id = c.challan_id
        JOIN bill_entries be ON bs.bill_entry_id = be.bill_entry_id
        JOIN billing_terms_master btm ON bs.billing_terms_id = btm.billing_terms_id
        WHERE c.work_order_id = ? AND {$effective_cf_sql} IN ($cf_placeholders){$exclude_sheet_sql}
        GROUP BY bsdc.challan_id, bsd.work_order_detail_id
    ");
    $stmt->bind_param($billed_types, ...$billed_params);
    $stmt->execute();
    $billed_rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $billed = [];
    foreach ($billed_rows as $row) {
        $billed[(int)$row['challan_id']][(int)$row['work_order_detail_id']] = (float)$row['billed'];
    }

    // This session draft's own staged amounts, again only for summaries on this same track.
    $draft = bill_draft_get();
    if ($draft) {
        foreach ($draft['summaries'] as $temp_id => $summary) {
            if ($exclude_temp_id !== null && $temp_id === $exclude_temp_id) continue;
            if (!in_array((int)($summary['term_challan_for_id'] ?? 0), $track_challan_for_ids, true)) continue;
            foreach ($summary['details'] as $detail) {
                $wid = (int)$detail['work_order_detail_id'];
                foreach (($detail['by_challan'] ?? []) as $cid => $qty) {
                    $cid = (int)$cid;
                    $billed[$cid][$wid] = ($billed[$cid][$wid] ?? 0.0) + (float)$qty;
                }
            }
        }
    }

    $remaining_by_challan = [];
    foreach ($delivered as $row) {
        $cid = (int)$row['challan_id'];
        $wid = (int)$row['work_order_detail_id'];
        $billed_qty = $billed[$cid][$wid] ?? 0.0;
        if (!isset($remaining_by_challan[$cid])) {
            $remaining_by_challan[$cid] = false;
        }
        if ((float)$row['this_challan'] - $billed_qty > 0.0001) {
            $remaining_by_challan[$cid] = true;
        }
    }

    $fully_billed = [];
    foreach ($remaining_by_challan as $cid => $has_remaining) {
        if (!$has_remaining) {
            $fully_billed[] = $cid;
        }
    }
    return $fully_billed;
}

/**
 * challan_ids on this work order eligible to be staged against $billing_terms_id right now:
 * raised under a track-equivalent challan_for_id, not already staged under this SAME term
 * elsewhere in the draft, and not fully billed on every line item. Shared by
 * get_available_challans_for_draft.php and get_available_billing_terms_for_draft.php so both
 * dropdowns agree on what "eligible" means.
 */
function bill_draft_available_challan_ids_for_term($conn, $work_order_id, $billing_terms_id, $exclude_temp_id = null, $exclude_bill_summary_id = null) {
    $stmt = $conn->prepare("SELECT challan_for_id FROM billing_terms_master WHERE billing_terms_id = ?");
    $stmt->bind_param("i", $billing_terms_id);
    $stmt->execute();
    $term_row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$term_row) {
        return [];
    }

    $term_challan_for_id = (int)$term_row['challan_for_id'];
    $challan_for_ids = get_track_equivalent_challan_for_ids($term_challan_for_id);

    $used_challan_ids = array_unique(array_merge(
        bill_draft_used_challan_ids_for_term($billing_terms_id, $exclude_temp_id),
        bill_draft_fully_billed_challan_ids($conn, $work_order_id, $term_challan_for_id, $exclude_temp_id, $exclude_bill_summary_id)
    ));

    $cf_placeholders = implode(',', array_fill(0, count($challan_for_ids), '?'));
    $sql = "SELECT challan_id FROM challans WHERE work_order_id = ? AND challan_for_id IN ($cf_placeholders)";
    $params = array_merge([$work_order_id], $challan_for_ids);
    $types = 'i' . str_repeat('i', count($challan_for_ids));

    if (!empty($used_challan_ids)) {
        $placeholders = implode(',', array_fill(0, count($used_challan_ids), '?'));
        $sql .= " AND challan_id NOT IN ($placeholders)";
        $types .= str_repeat('i', count($used_challan_ids));
        $params = array_merge($params, $used_challan_ids);
    }

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $ids = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'challan_id');
    $stmt->close();

    return array_map('intval', $ids);
}

/**
 * How a challan is billed under a billing term: the % of W.O. value to apply (always the term's own
 * %), and the track scope used for the "already billed" check (the term's own challan_for_id).
 *
 * A combined FRAME & SHUTTER challan on a work order with separate Frame and Shutter terms is billed
 * as two sheets on the same bill: the FRAMES sheet at the Frame %, using up only the frame track, and
 * the SHUTTERS sheet at the Shutter %, using up only the shutter track (see
 * bill_validate_combined_challans() for the same-bill rule). A work order with its own direct combined
 * term bills the challan on that term's sheet at that term's %.
 *
 * Returns ['challan_no','challan_date','challan_for_id','term_challan_for_id','scope_cf','pct',
 * 'basis' => 'term'|'combined','billing_term_description'] or a string error message.
 */
function bill_challan_billing_basis($conn, $work_order_id, $billing_terms_id, $challan_id) {
    $stmt = $conn->prepare("SELECT challan_no, challan_date, challan_for_id FROM challans WHERE challan_id = ? AND work_order_id = ?");
    $stmt->bind_param("ii", $challan_id, $work_order_id);
    $stmt->execute();
    $challan = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$challan) {
        return 'Invalid challan for this work order.';
    }

    $stmt = $conn->prepare("
        SELECT bt.billing_term, bt.description, bt.challan_for_id, wobt.wo_value_percentage
        FROM billing_terms_master bt
        JOIN work_order_billing_terms wobt ON wobt.billing_terms_id = bt.billing_terms_id
        WHERE bt.billing_terms_id = ? AND wobt.work_order_id = ?
    ");
    $stmt->bind_param("ii", $billing_terms_id, $work_order_id);
    $stmt->execute();
    $term = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$term) {
        return 'Invalid billing term for this work order.';
    }

    $term_cf = (int)$term['challan_for_id'];
    $challan_cf = (int)$challan['challan_for_id'];
    if (!in_array($challan_cf, get_track_equivalent_challan_for_ids($term_cf), true)) {
        return "Challan {$challan['challan_no']} does not match the selected Bill For (billing term).";
    }

    $pct = (float)$term['wo_value_percentage'];
    $scope = $term_cf;
    $basis = 'term';

    return [
        'challan_no' => $challan['challan_no'],
        'challan_date' => $challan['challan_date'],
        'challan_for_id' => $challan_cf,
        'term_challan_for_id' => $term_cf,
        'scope_cf' => $scope,
        'pct' => $pct,
        'basis' => $basis,
        'billing_term_description' => $term['description'] ?: $term['billing_term'],
    ];
}

/**
 * Per-challan, per-window billable quantity for the given challans under one track scope:
 * delivered on that challan minus what's already billed on it (committed + staged) on the same
 * track. Returns [challan_id => [work_order_detail_id => remaining]].
 */
function bill_challan_remaining_by_wod($conn, $scope_cf, array $challan_ids, $exclude_temp_id = null, $exclude_bill_summary_id = null) {
    $out = [];
    foreach ($challan_ids as $cid) {
        $cid = (int)$cid;
        $stmt = $conn->prepare("SELECT work_order_detail_id, this_challan FROM challan_details WHERE challan_id = ?");
        $stmt->bind_param("i", $cid);
        $stmt->execute();
        $res = $stmt->get_result();
        $out[$cid] = [];
        while ($row = $res->fetch_assoc()) {
            $wid = (int)$row['work_order_detail_id'];
            if (!isset($out[$cid][$wid])) {
                $out[$cid][$wid] = -bill_draft_previous_qty_for_track($conn, $scope_cf, $wid, $cid, $exclude_temp_id, $exclude_bill_summary_id);
            }
            $out[$cid][$wid] += (float)$row['this_challan'];
        }
        $stmt->close();
    }
    return $out;
}

/**
 * Builds ONE merged summary (one Bill For, any number of challans) from the requested quantity per
 * window. Everything is re-derived from the database; only the challan ids and the per-window
 * quantities come from the client. Each window's requested quantity is allocated to the selected
 * challans in the order given, up to each challan's remaining billable quantity, and the split is
 * kept in the detail's 'by_challan' map.
 *
 * Returns ['ok' => true, 'summary' => [...]] or ['ok' => false, 'message' => string].
 * $exclude_temp_id / $exclude_bill_summary_id: the summary being re-edited (staged / committed).
 */
function bill_build_merged_summary($conn, $work_order_id, $billing_terms_id, array $challan_ids, array $requested_by_wod, $narration, $exclude_temp_id = null, $exclude_bill_summary_id = null, array $prev_ctx = [], array $split_by_wod = []) {
    $challan_ids = array_values(array_unique(array_map('intval', $challan_ids)));
    if (!$work_order_id || !$billing_terms_id || empty($challan_ids)) {
        return ['ok' => false, 'message' => 'Challan(s) and Bill For are required.'];
    }
    // Previous counts only earlier bills of this Bill For, as the Summary of Billing Done (Qty) report does.
    $prev_ctx['term_ids'] = bill_previous_term_ids($conn, $work_order_id, $billing_terms_id);

    // Every challan must be billed on the same basis (same % and same track scope) to share one
    // summary; a combined FR/SH challan at FRAME%+SHUTTER% cannot be merged with a frame-only one.
    $fmt = fn($n) => rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    $challans = [];
    $basis_ref = null;
    foreach ($challan_ids as $cid) {
        $b = bill_challan_billing_basis($conn, $work_order_id, $billing_terms_id, $cid);
        if (is_string($b)) {
            return ['ok' => false, 'message' => $b];
        }
        if ($basis_ref === null) {
            $basis_ref = $b;
        } elseif (abs($b['pct'] - $basis_ref['pct']) > 0.0001 || $b['scope_cf'] !== $basis_ref['scope_cf']) {
            return ['ok' => false, 'message' => "Challan {$b['challan_no']} is billed at {$fmt($b['pct'])}% but challan {$challans[0]['challan_no']} at {$fmt($basis_ref['pct'])}%. Add them as separate summaries."];
        }
        $challans[] = ['challan_id' => $cid, 'challan_no' => $b['challan_no'], 'challan_date' => $b['challan_date'], 'challan_for_id' => $b['challan_for_id']];
    }
    $pct = $basis_ref['pct'];
    $scope_cf = $basis_ref['scope_cf'];

    // Every version row of the work order is listed, but a line is emitted only for the rows the selected
    // challans actually used (requested > 0 below), each with its own window no, size, rate and ordered qty.
    $stmt = $conn->prepare("SELECT work_order_detail_id, window_no, width, height, location, description, quantity, unit_rate, version, " . wo_window_root_sql('work_order_details') . " AS root_id FROM work_order_details WHERE work_order_id = ? AND row_type = 'ITEM' ORDER BY display_order, work_order_detail_id");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $wod_rows = [];
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $wod_rows[(int)$row['work_order_detail_id']] = $row;
    }
    $stmt->close();

    $remaining = bill_challan_remaining_by_wod($conn, $scope_cf, $challan_ids, $exclude_temp_id, $exclude_bill_summary_id);

    $details = [];
    $total_ordered = $total_previous = $total_this_bill = $total_qty_all = $total_amount_all = 0.0;
    $seen_window = [];   // lineage root => true once a line of that window has been emitted on this sheet

    foreach ($wod_rows as $wod_id => $wod) {
        // $split_by_wod (optional): an exact per-challan split for a window, [wod_id => [challan_id => qty]],
        // used instead of the in-order allocation below (e.g. to keep the two sheets of a Frame &
        // Shutter challan equal). The window's quantity is then the sum of that split.
        $forced_split = array_key_exists($wod_id, $split_by_wod) ? $split_by_wod[$wod_id] : null;
        $requested = $forced_split !== null ? (float)array_sum($forced_split) : (float)($requested_by_wod[$wod_id] ?? 0);
        if ($requested < 0) {
            return ['ok' => false, 'message' => "Window {$wod['window_no']}: quantity cannot be negative."];
        }
        if ($requested <= 0) continue;

        $by_challan = [];
        if ($forced_split !== null) {
            foreach ($challan_ids as $cid) {
                $want = (float)($forced_split[$cid] ?? 0);
                if ($want <= 0) continue;
                $avail = max(0.0, (float)($remaining[$cid][$wod_id] ?? 0));
                if ($want > $avail + 0.0001) {
                    return ['ok' => false, 'message' => "Window {$wod['window_no']}: {$want} sets are needed on challan {$challans[array_search($cid, $challan_ids)]['challan_no']} but only {$avail} remain billable."];
                }
                $by_challan[$cid] = $want;
            }
        } else {
            $left = $requested;
            $available_total = 0.0;
            foreach ($challan_ids as $cid) {
                $avail = max(0.0, (float)($remaining[$cid][$wod_id] ?? 0));
                $available_total += $avail;
                if ($left <= 0.0001) continue;
                $take = min($avail, $left);
                if ($take > 0) {
                    $by_challan[$cid] = $take;
                    $left -= $take;
                }
            }
            if ($left > 0.0001) {
                return ['ok' => false, 'message' => "Window {$wod['window_no']}: This Bill ({$requested}) exceeds what remains billable on the selected challan(s) ({$available_total} remaining)."];
            }
        }

        // Previous belongs to the WINDOW: when a sheet holds two versions of one window (two lines), it is
        // shown once, on the first of them, so the sheet's totals are plain sums of their columns.
        $root = (int)$wod['root_id'];
        $previous_qty = isset($seen_window[$root]) ? 0.0 : bill_draft_previous_qty($conn, $wod_id, $prev_ctx);
        $seen_window[$root] = true;
        $order_qty = (float)$wod['quantity'];
        $rate = (float)$wod['unit_rate'];
        $total_qty = $previous_qty + $requested;
        $total_amount = round($requested * $rate, 2);

        $details[] = [
            'work_order_detail_id' => $wod_id,
            'root_id' => $root,
            'version' => (int)$wod['version'],
            'window_no' => $wod['window_no'],
            'width' => $wod['width'],
            'height' => $wod['height'],
            'location' => $wod['location'],
            'description' => $wod['description'],
            'order_qty' => $order_qty,
            'previous_qty' => $previous_qty,
            'this_bill_qty' => $requested,
            'total_qty' => $total_qty,
            'rate' => $rate,
            'total_amount' => $total_amount,
            'by_challan' => $by_challan,
        ];

        $total_previous += $previous_qty;
        $total_this_bill += $requested;
        $total_qty_all += $total_qty;
        $total_amount_all += $total_amount;
    }

    if (empty($details)) {
        return ['ok' => false, 'message' => 'Enter at least one "This Bill" quantity greater than zero.'];
    }

    // Ordered counts each window once: when two versions of a window are on the sheet, the latest version's
    // line is the one that counts (flagged 'count_ordered'; the other keeps its own ordered qty on its line).
    $counted = [];       // root => index into $details of the line that counts
    foreach ($details as $i => $d) {
        $r = $d['root_id'];
        if (!isset($counted[$r]) || [$d['version'], $d['work_order_detail_id']] > [$details[$counted[$r]]['version'], $details[$counted[$r]]['work_order_detail_id']]) {
            $counted[$r] = $i;
        }
    }
    foreach ($details as $i => &$d) {
        $d['count_ordered'] = ($counted[$d['root_id']] === $i) ? 1 : 0;
        if ($d['count_ordered']) $total_ordered += $d['order_qty'];
    }
    unset($d);

    return ['ok' => true, 'summary' => [
        'challans' => $challans,
        'challan_ids' => $challan_ids,
        'billing_terms_id' => (int)$billing_terms_id,
        'billing_term_description' => $basis_ref['billing_term_description'],
        'term_challan_for_id' => $scope_cf,
        'pct_basis' => $basis_ref['basis'],
        'wo_value_percentage' => $pct,
        'narration' => $narration,
        'total_ordered' => $total_ordered,
        'total_previous' => $total_previous,
        'total_this_bill' => $total_this_bill,
        'total_qty_all' => $total_qty_all,
        'total_amount_all' => $total_amount_all,
        'bill_for_parcentage_value' => round($total_amount_all * $pct / 100, 2),
        'details' => $details,
    ]];
}

/**
 * The sheet a NEW (not yet staged) selection would produce -- exactly what add_summary_to_draft.php stages and what
 * the Add Order Summary popup shows. THIS BILL is everything still billable on the chosen challan(s) under the
 * chosen Bill For; the lines are the work-order rows those challans used. $bill_entry_id is the saved bill the
 * sheet is added to (0 = a new bill, whose date and number come from the session draft); $exclude_temp_id the
 * staged sheet being re-checked, so it does not count against itself.
 * Returns ['ok' => true, 'summary' => ...] or ['ok' => false, 'message' => string].
 */
function bill_preview_new_sheet($conn, $work_order_id, $bill_entry_id, $billing_terms_id, array $challan_ids, $narration = '', $exclude_temp_id = null) {
    $challan_ids = array_values(array_unique(array_filter(array_map('intval', $challan_ids))));
    if (!$work_order_id || !$billing_terms_id || empty($challan_ids)) {
        return ['ok' => false, 'message' => 'Challan(s) and Bill For are required.'];
    }
    $basis = bill_challan_billing_basis($conn, $work_order_id, $billing_terms_id, $challan_ids[0]);
    if (is_string($basis)) {
        return ['ok' => false, 'message' => $basis];
    }
    $requested_by_wod = [];
    foreach (bill_challan_remaining_by_wod($conn, $basis['scope_cf'], $challan_ids, $exclude_temp_id) as $by_wod) {
        foreach ($by_wod as $wod_id => $qty) {
            $requested_by_wod[(int)$wod_id] = ($requested_by_wod[(int)$wod_id] ?? 0.0) + max(0.0, (float)$qty);
        }
    }
    if (array_sum($requested_by_wod) <= 0.0001) {
        return ['ok' => false, 'message' => 'Nothing is left to bill on the selected challan(s) under this Bill For (they are already billed).'];
    }
    return bill_build_merged_summary($conn, $work_order_id, $billing_terms_id, $challan_ids, $requested_by_wod, $narration, $exclude_temp_id, null, bill_previous_context($conn, $bill_entry_id ?: null));
}

/**
 * Re-checks, right before staged summaries become permanent, that each one's billing term is still
 * on the work order and its % is unchanged (the work order's terms can be edited while a draft
 * sits open). Throws Exception on the first problem.
 */
function bill_validate_staged_percentages($conn, $work_order_id, array $summaries) {
    if (empty($summaries)) return;
    $term_ids = array_values(array_unique(array_map(fn($s) => (int)$s['billing_terms_id'], $summaries)));
    $placeholders = implode(',', array_fill(0, count($term_ids), '?'));
    $stmt = $conn->prepare("SELECT billing_terms_id, wo_value_percentage FROM work_order_billing_terms WHERE work_order_id = ? AND billing_terms_id IN ($placeholders)");
    $stmt->bind_param("i" . str_repeat('i', count($term_ids)), $work_order_id, ...$term_ids);
    $stmt->execute();
    $current = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $current[(int)$row['billing_terms_id']] = (float)$row['wo_value_percentage'];
    }
    $stmt->close();

    foreach ($summaries as $summary) {
        $term_id = (int)$summary['billing_terms_id'];
        if (!array_key_exists($term_id, $current)) {
            throw new Exception("Billing term \"{$summary['billing_term_description']}\" is no longer on this work order (it may have been removed while this bill was being prepared). Remove that order summary and re-add it under a current billing term.");
        }
        $expected = $current[$term_id];
        if (abs($expected - (float)$summary['wo_value_percentage']) > 0.01) {
            throw new Exception("The % of W.O. Value for \"{$summary['billing_term_description']}\" has changed since this order summary was added. Remove it and re-add it to pick up the current percentage.");
        }
    }
}

/**
 * Locks the given challan rows (FOR UPDATE, always in id order) for the rest of the caller's
 * transaction. Everything that bills a challan takes this lock first, so two bills being saved at the
 * same moment queue up one behind the other and the second one sees what the first has billed.
 */
function bill_lock_challans($conn, array $challan_ids) {
    $ids = array_values(array_unique(array_map('intval', $challan_ids)));
    if (empty($ids)) return;
    sort($ids);
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $conn->prepare("SELECT challan_id FROM challans WHERE challan_id IN ($ph) ORDER BY challan_id FOR UPDATE");
    $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
    $stmt->execute();
    $stmt->get_result();
    $stmt->close();
}

/**
 * Last line of defence before staged summaries become permanent. A sheet is staged minutes (or a
 * session) before it is saved, so what it was built from may have changed: another bill may have used
 * the same challan, a challan or the work order's rate may have been edited. This takes the challan
 * locks, rebuilds every staged summary from the database exactly as when it was staged -- remaining
 * quantity per challan, track and window, the Previous column, rates, totals -- and refuses to save one
 * whose quantities are no longer available or whose value has changed. Returns the rebuilt summaries
 * (fresh Previous figures) in the same order. Runs inside the caller's transaction.
 */
function bill_revalidate_summaries($conn, $bill_entry_id, array $summaries) {
    if (empty($summaries)) return [];

    $stmt = $conn->prepare("SELECT work_order_id FROM bill_entries WHERE bill_entry_id = ?");
    $stmt->bind_param("i", $bill_entry_id);
    $stmt->execute();
    $work_order_id = (int)($stmt->get_result()->fetch_assoc()['work_order_id'] ?? 0);
    $stmt->close();
    if (!$work_order_id) {
        throw new Exception('Bill not found while saving its order summaries.');
    }

    $all_challans = [];
    foreach ($summaries as $s) {
        foreach (($s['challan_ids'] ?? []) as $cid) $all_challans[] = (int)$cid;
    }
    bill_lock_challans($conn, $all_challans);

    $ctx = bill_previous_context($conn, $bill_entry_id);
    $out = [];
    foreach ($summaries as $key => $s) {
        $requested = [];
        foreach ($s['details'] as $d) {
            $w = (int)$d['work_order_detail_id'];
            $requested[$w] = ($requested[$w] ?? 0.0) + (float)$d['this_bill_qty'];
        }
        $label = $s['billing_term_description'] ?: ($s['narration'] ?: 'order summary');
        $built = bill_build_merged_summary($conn, $work_order_id, (int)$s['billing_terms_id'], $s['challan_ids'], $requested, $s['narration'], $s['temp_id'] ?? $key, null, $ctx);
        if (!$built['ok']) {
            throw new Exception("The order summary \"{$label}\" can no longer be billed as entered: {$built['message']} Remove it from this bill and add it again.");
        }
        $b = $built['summary'];
        if (abs($b['bill_for_parcentage_value'] - (float)$s['bill_for_parcentage_value']) > 0.005
            || abs($b['total_this_bill'] - (float)$s['total_this_bill']) > 0.0001) {
            throw new Exception("The value of the order summary \"{$label}\" has changed since it was added (a rate or percentage on the work order was edited). Remove it from this bill and add it again.");
        }
        $out[$key] = $b;
    }
    return $out;
}

/**
 * Replaces the window rows (and their per-challan split) of a SAVED summary with those of a freshly
 * built one, and updates the summary's totals and narration. Runs inside the caller's transaction.
 */
function bill_replace_summary_rows($conn, $bill_summary_id, $narration, array $s) {
    $stmt = $conn->prepare("DELETE FROM bill_summary_details WHERE bill_summary_id = ?");
    $stmt->bind_param("i", $bill_summary_id);
    $stmt->execute();
    $stmt->close();

    $stmt_d = $conn->prepare("
        INSERT INTO bill_summary_details (bill_summary_id, work_order_detail_id, window_no, width, height, location, description,
            order_qty, previous_qty, this_bill_qty, rate, total_amount)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt_dc = $conn->prepare("INSERT INTO bill_summary_detail_challan (bill_summary_details_id, challan_id, qty) VALUES (?, ?, ?)");
    foreach ($s['details'] as $d) {
        $stmt_d->bind_param("iisddssddddd",
            $bill_summary_id, $d['work_order_detail_id'], $d['window_no'], $d['width'], $d['height'], $d['location'], $d['description'],
            $d['order_qty'], $d['previous_qty'], $d['this_bill_qty'], $d['rate'], $d['total_amount']
        );
        $stmt_d->execute();
        $new_detail_id = $conn->insert_id;
        foreach ($d['by_challan'] as $cid => $qty) {
            $cid = (int)$cid;
            $stmt_dc->bind_param("iid", $new_detail_id, $cid, $qty);
            $stmt_dc->execute();
        }
    }
    $stmt_d->close();
    $stmt_dc->close();

    $stmt = $conn->prepare("
        UPDATE bill_summary
        SET narration = ?, total_ordered = ?, total_previous = ?, total_this_bill = ?, total_amount_all = ?, bill_for_percentage_value = ?
        WHERE bill_summary_id = ?
    ");
    $stmt->bind_param("sdddddi", $narration, $s['total_ordered'], $s['total_previous'], $s['total_this_bill'], $s['total_amount_all'], $s['bill_for_parcentage_value'], $bill_summary_id);
    $stmt->execute();
    $stmt->close();
}

/**
 * True when the work order has separate Frame and Shutter billing terms (and no direct combined
 * term): the case where a combined FRAME & SHUTTER challan is billed as a Frames sheet plus a Shutters
 * sheet on the same bill, with equal sets per window on both (bill_validate_combined_challans()).
 */
function bill_split_terms_rule_applies($conn, $work_order_id) {
    return wo_has_direct_billing_term($conn, $work_order_id, 1)
        && wo_has_direct_billing_term($conn, $work_order_id, 2)
        && !wo_has_direct_billing_term($conn, $work_order_id, 3);
}

/**
 * After a SAVED sheet has been edited: keeps its partner sheet in step. If the edited sheet (Frames or
 * Shutters) holds a combined FRAME & SHUTTER challan, the same bill's other-track sheet for that
 * challan is rewritten to the same sets per window -- otherwise neither sheet could ever be changed,
 * because each would be refused for no longer matching the other. Only the combined challan's own
 * quantities move; the partner's other challans are left as they are. $built is the edited sheet as
 * just rebuilt. Returns the sheets that were rewritten
 * [[bill_summary_id, billing_term_description, total_this_bill, bill_for_parcentage_value], ...].
 * Throws when a partner sheet cannot take the new quantities. Runs inside the caller's transaction.
 */
function bill_sync_partner_sheets($conn, $work_order_id, $bill_entry_id, array $built, array $prev_ctx = []) {
    $track = (int)($built['term_challan_for_id'] ?? 0);
    if (($track !== 1 && $track !== 2) || !bill_split_terms_rule_applies($conn, $work_order_id)) {
        return [];
    }
    $partner_cf = $track === 1 ? 2 : 1;

    $ids = array_map('intval', $built['challan_ids']);
    if (empty($ids)) return [];
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $conn->prepare("SELECT challan_id FROM challans WHERE challan_id IN ($ph) AND challan_for_id = 3");
    $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
    $stmt->execute();
    $combined = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'challan_id'));
    $stmt->close();
    if (empty($combined)) return [];

    // The edited sheet's sets per window, per combined challan.
    $new_qty = []; // [challan_id][work_order_detail_id] => qty
    foreach ($built['details'] as $d) {
        foreach ($combined as $cid) {
            $new_qty[$cid][(int)$d['work_order_detail_id']] = (float)($d['by_challan'][$cid] ?? 0);
        }
    }

    // Partner sheets on this bill (other track) that hold one of those challans.
    $cph = implode(',', array_fill(0, count($combined), '?'));
    $stmt = $conn->prepare("
        SELECT DISTINCT bs.bill_summary_id, bs.billing_terms_id, bs.narration, bt.description AS term_description
        FROM bill_summary bs
        JOIN billing_terms_master bt ON bt.billing_terms_id = bs.billing_terms_id
        JOIN bill_summary_challan bsc ON bsc.bill_summary_id = bs.bill_summary_id
        WHERE bs.bill_entry_id = ? AND bt.challan_for_id = ? AND bsc.challan_id IN ($cph)
    ");
    $stmt->bind_param('ii' . str_repeat('i', count($combined)), $bill_entry_id, $partner_cf, ...$combined);
    $stmt->execute();
    $partners = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $synced = [];
    foreach ($partners as $p) {
        $pid = (int)$p['bill_summary_id'];

        $stmt = $conn->prepare("SELECT challan_id FROM bill_summary_challan WHERE bill_summary_id = ? ORDER BY bill_summary_challan_id");
        $stmt->bind_param("i", $pid);
        $stmt->execute();
        $p_challans = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'challan_id'));
        $stmt->close();

        // The partner's current split per window and challan ...
        $stmt = $conn->prepare("
            SELECT bsd.work_order_detail_id AS wod, bsdc.challan_id AS cid, bsdc.qty
            FROM bill_summary_detail_challan bsdc
            JOIN bill_summary_details bsd ON bsd.bill_summary_details_id = bsdc.bill_summary_details_id
            WHERE bsd.bill_summary_id = ?
        ");
        $stmt->bind_param("i", $pid);
        $stmt->execute();
        $split = [];
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
            $split[(int)$r['wod']][(int)$r['cid']] = (float)$r['qty'];
        }
        $stmt->close();

        // ... with the combined challans' sets set to those of the edited sheet.
        foreach ($p_challans as $cid) {
            if (!isset($new_qty[$cid])) continue;
            foreach ($new_qty[$cid] as $wod => $q) {
                $split[$wod][$cid] = $q;
            }
            foreach ($split as $wod => $by_c) {
                if (!isset($new_qty[$cid][$wod]) && isset($by_c[$cid])) $split[$wod][$cid] = 0.0;
            }
        }

        $rebuilt = bill_build_merged_summary($conn, $work_order_id, (int)$p['billing_terms_id'], $p_challans, [], $p['narration'], null, $pid, $prev_ctx, $split);
        if (!$rebuilt['ok']) {
            throw new Exception("The \"{$p['term_description']}\" sheet of this bill could not be updated to match: {$rebuilt['message']}");
        }
        bill_replace_summary_rows($conn, $pid, $p['narration'], $rebuilt['summary']);
        $synced[] = [
            'bill_summary_id' => $pid,
            'billing_term_description' => $p['term_description'],
            'total_this_bill' => $rebuilt['summary']['total_this_bill'],
            'bill_for_parcentage_value' => $rebuilt['summary']['bill_for_parcentage_value'],
        ];
    }
    return $synced;
}

/**
 * Writes staged summaries for a bill: bill_summary, its challans, merged window rows, the
 * per-challan split, and the one printed bill_entry_details line per summary. Runs inside the
 * caller's transaction. Throws on a database error (e.g. the unique bill + term + % key).
 *
 * Before anything is written the summaries are re-checked against the database under challan row
 * locks (bill_revalidate_summaries()), and the Frame & Shutter pairing is checked on the re-built
 * figures, so a sheet staged earlier can never push a challan past what was delivered.
 */
function bill_commit_summaries($conn, $bill_entry_id, array $summaries) {
    $summaries = bill_revalidate_summaries($conn, $bill_entry_id, $summaries);
    if (empty($summaries)) return;
    $stmt = $conn->prepare("SELECT work_order_id FROM bill_entries WHERE bill_entry_id = ?");
    $stmt->bind_param("i", $bill_entry_id);
    $stmt->execute();
    $wo = (int)$stmt->get_result()->fetch_assoc()['work_order_id'];
    $stmt->close();
    bill_validate_combined_challans($conn, $wo, $summaries, $bill_entry_id);

    $stmt_s = $conn->prepare("
        INSERT INTO bill_summary (bill_entry_id, billing_terms_id, narration, wo_value_percentage,
            total_ordered, total_previous, total_this_bill, total_amount_all, bill_for_percentage_value)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt_c = $conn->prepare("INSERT INTO bill_summary_challan (bill_summary_id, challan_id, challan_no, challan_date) VALUES (?, ?, ?, ?)");
    $stmt_d = $conn->prepare("
        INSERT INTO bill_summary_details (bill_summary_id, work_order_detail_id, window_no, width, height, location, description,
            order_qty, previous_qty, this_bill_qty, rate, total_amount)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt_dc = $conn->prepare("INSERT INTO bill_summary_detail_challan (bill_summary_details_id, challan_id, qty) VALUES (?, ?, ?)");
    $stmt_line = $conn->prepare("INSERT INTO bill_entry_details (bill_entry_id, description, quantity, value, row_type) VALUES (?, ?, ?, ?, 'ITEM')");

    foreach ($summaries as $s) {
        $stmt_s->bind_param("iisdddddd",
            $bill_entry_id, $s['billing_terms_id'], $s['narration'], $s['wo_value_percentage'],
            $s['total_ordered'], $s['total_previous'], $s['total_this_bill'], $s['total_amount_all'], $s['bill_for_parcentage_value']
        );
        try {
            $stmt_s->execute();
        } catch (mysqli_sql_exception $e) {
            if ((int)$e->getCode() === 1062) {
                throw new Exception("This bill already has a summary for \"{$s['billing_term_description']}\". Remove the new one and edit the existing summary instead.");
            }
            throw $e;
        }
        $bill_summary_id = $conn->insert_id;

        foreach ($s['challans'] as $c) {
            $date = $c['challan_date'] ?: null;
            $stmt_c->bind_param("iiss", $bill_summary_id, $c['challan_id'], $c['challan_no'], $date);
            $stmt_c->execute();
        }

        foreach ($s['details'] as $d) {
            $stmt_d->bind_param("iisddssddddd",
                $bill_summary_id, $d['work_order_detail_id'], $d['window_no'], $d['width'], $d['height'], $d['location'], $d['description'],
                $d['order_qty'], $d['previous_qty'], $d['this_bill_qty'], $d['rate'], $d['total_amount']
            );
            $stmt_d->execute();
            $detail_id = $conn->insert_id;
            foreach ($d['by_challan'] as $cid => $qty) {
                $cid = (int)$cid;
                $stmt_dc->bind_param("iid", $detail_id, $cid, $qty);
                $stmt_dc->execute();
            }
        }

        $description = $s['billing_term_description'] ?: $s['narration'];
        $stmt_line->bind_param("isdd", $bill_entry_id, $description, $s['total_this_bill'], $s['bill_for_parcentage_value']);
        $stmt_line->execute();
    }

    $stmt_s->close(); $stmt_c->close(); $stmt_d->close(); $stmt_dc->close(); $stmt_line->close();
}


/**
 * GST split for a bill, decided by the client's state code: state code 19 (intra-state) bills
 * CGST + SGST at the active bill_header_tax_master rates; any other state bills IGST only.
 * IGST uses the master's IGST rate when it is set, otherwise CGST% + SGST% (the usual 18%).
 * UTGST is passed through from the master unchanged for intra-state bills and is 0 otherwise.
 * An unknown client / empty state code is treated as intra-state (the old behaviour).
 *
 * Returns ['intra' => bool, 'cgst' => rate, 'sgst' => rate, 'igst' => rate, 'utgst' => rate,
 *          'igst_desc' => label] (rates in percent, descriptions from the master row).
 */
function bill_gst_rates_for_client($conn, $client_id) {
    $state_code = '';
    if ((int)$client_id > 0) {
        $stmt = $conn->prepare("SELECT state_code FROM client_master WHERE client_id = ?");
        $cid = (int)$client_id;
        $stmt->bind_param("i", $cid);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $state_code = trim((string)($row['state_code'] ?? ''));
    }
    $intra = ($state_code === '' || $state_code === '19');

    $res = mysqli_query($conn, "SELECT cgst, sgst, igst, igst_desc, utgst FROM bill_header_tax_master WHERE is_active=1 LIMIT 1");
    $m = $res ? mysqli_fetch_assoc($res) : null;
    $m_cgst = (float)($m['cgst'] ?? 0);
    $m_sgst = (float)($m['sgst'] ?? 0);
    $m_igst = (float)($m['igst'] ?? 0);
    $igst_rate = $m_igst > 0 ? $m_igst : ($m_cgst + $m_sgst);

    return [
        'intra' => $intra,
        'cgst' => $intra ? $m_cgst : 0.0,
        'sgst' => $intra ? $m_sgst : 0.0,
        'igst' => $intra ? 0.0 : $igst_rate,
        'utgst' => $intra ? (float)($m['utgst'] ?? 0) : 0.0,
        'igst_rate' => $igst_rate,
        'igst_desc' => trim((string)($m['igst_desc'] ?? '')) !== '' ? $m['igst_desc'] : ('IGST @ ' . rtrim(rtrim(number_format($igst_rate, 2, '.', ''), '0'), '.') . '%'),
    ];
}

/**
 * Same-bill rule for combined FRAME & SHUTTER challans. On a work order with separate Frame and
 * Shutter billing terms (and no direct combined term), a combined challan is billed as two sheets
 * on the SAME bill -- the Frames sheet at the Frame % and the Shutters sheet at the Shutter % --
 * with the same sets per window on both. Called right before staged summaries become permanent;
 * $bill_entry_id (when adding to an already-saved bill) also counts that bill's committed sheets.
 * Throws Exception naming the challan / window when the rule is broken.
 */
function bill_validate_combined_challans($conn, $work_order_id, array $staged_summaries, $bill_entry_id = null) {
    if (!wo_has_direct_billing_term($conn, $work_order_id, 1)
        || !wo_has_direct_billing_term($conn, $work_order_id, 2)
        || wo_has_direct_billing_term($conn, $work_order_id, 3)) {
        return; // rule only applies to split Frame + Shutter terms
    }

    $track_of = [1 => 'frame', 2 => 'shutter'];
    $qty = []; // [challan_id][track][work_order_detail_id] => qty billed on that track's sheet

    foreach ($staged_summaries as $s) {
        $track = $track_of[(int)($s['term_challan_for_id'] ?? 0)] ?? null;
        if ($track === null) continue;
        foreach ($s['details'] as $d) {
            foreach (($d['by_challan'] ?? []) as $cid => $q) {
                $w = (int)$d['work_order_detail_id'];
                $qty[(int)$cid][$track][$w] = ($qty[(int)$cid][$track][$w] ?? 0.0) + (float)$q;
            }
        }
    }

    if ($bill_entry_id) {
        $stmt = $conn->prepare("
            SELECT bsdc.challan_id, btm.challan_for_id AS cf, bsd.work_order_detail_id AS wod, SUM(bsdc.qty) AS q
            FROM bill_summary_detail_challan bsdc
            JOIN bill_summary_details bsd ON bsd.bill_summary_details_id = bsdc.bill_summary_details_id
            JOIN bill_summary bs ON bs.bill_summary_id = bsd.bill_summary_id
            JOIN billing_terms_master btm ON btm.billing_terms_id = bs.billing_terms_id
            WHERE bs.bill_entry_id = ?
            GROUP BY bsdc.challan_id, btm.challan_for_id, bsd.work_order_detail_id
        ");
        $stmt->bind_param("i", $bill_entry_id);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
            $track = $track_of[(int)$r['cf']] ?? null;
            if ($track === null) continue;
            $qty[(int)$r['challan_id']][$track][(int)$r['wod']] = ($qty[(int)$r['challan_id']][$track][(int)$r['wod']] ?? 0.0) + (float)$r['q'];
        }
        $stmt->close();
    }

    if (empty($qty)) return;

    $ids = array_keys($qty);
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $conn->prepare("SELECT challan_id, challan_no FROM challans WHERE challan_id IN ($ph) AND challan_for_id = 3");
    $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
    $stmt->execute();
    $combined = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $combined[(int)$r['challan_id']] = $r['challan_no'];
    }
    $stmt->close();

    foreach ($combined as $cid => $cno) {
        $frame = $qty[$cid]['frame'] ?? [];
        $shutter = $qty[$cid]['shutter'] ?? [];
        if (empty($frame)) {
            throw new Exception("Challan {$cno} is a Frame & Shutter challan: it is on this bill's Shutters sheet but not its Frames sheet. Add it to a Frames sheet on the same bill too.");
        }
        if (empty($shutter)) {
            throw new Exception("Challan {$cno} is a Frame & Shutter challan: it is on this bill's Frames sheet but not its Shutters sheet. Add it to a Shutters sheet on the same bill too.");
        }
        foreach (array_unique(array_merge(array_keys($frame), array_keys($shutter))) as $w) {
            $f = (float)($frame[$w] ?? 0);
            $sh = (float)($shutter[$w] ?? 0);
            if (abs($f - $sh) > 0.0001) {
                $stmt = $conn->prepare("SELECT window_no FROM work_order_details WHERE work_order_detail_id = ?");
                $stmt->bind_param("i", $w);
                $stmt->execute();
                $wn = $stmt->get_result()->fetch_assoc()['window_no'] ?? $w;
                $stmt->close();
                throw new Exception("Challan {$cno}, window {$wn}: the Frames sheet bills {$f} sets but the Shutters sheet bills {$sh}. A Frame & Shutter challan must bill the same sets on both sheets.");
            }
        }
    }
}
