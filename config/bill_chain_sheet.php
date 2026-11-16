<?php
/**
 * Editing a SAVED order summary sheet of any bill: change its Bill For, add / remove challans, narration.
 * Part of the "edit any W.O. bill" feature; see config/bill_chain.php for the helpers used here.
 * THIS BILL is never typed: it is worked out from what is still billable on the chosen challans.
 * Everything runs inside the caller's transaction.
 */
require_once __DIR__ . '/bill_chain.php';

/** Challan ids linked to a saved sheet, in link order. */
function bill_sheet_challan_ids($conn, $bill_summary_id) {
    $stmt = $conn->prepare("SELECT challan_id FROM bill_summary_challan WHERE bill_summary_id = ? ORDER BY bill_summary_challan_id");
    $stmt->bind_param("i", $bill_summary_id);
    $stmt->execute();
    $ids = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'challan_id'));
    $stmt->close();
    return $ids;
}

/** Replaces the challan links of a saved sheet. $challans: [['challan_id','challan_no','challan_date'], ...]. */
function bill_replace_sheet_challans($conn, $bill_summary_id, array $challans) {
    $stmt = $conn->prepare("DELETE FROM bill_summary_challan WHERE bill_summary_id = ?");
    $stmt->bind_param("i", $bill_summary_id);
    $stmt->execute();
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO bill_summary_challan (bill_summary_id, challan_id, challan_no, challan_date) VALUES (?, ?, ?, ?)");
    foreach ($challans as $c) {
        $cid = (int)$c['challan_id'];
        $no = $c['challan_no'];
        $date = $c['challan_date'] ?: null;
        $stmt->bind_param("iiss", $bill_summary_id, $cid, $no, $date);
        $stmt->execute();
    }
    $stmt->close();
}

/**
 * Each window is billed for everything still billable on the chosen challan(s): delivered minus what other
 * sheets have billed on the same track. $exclude_bill_summary_id is the saved sheet being rebuilt, so it does
 * not count against itself. Returns [wod_id => qty] or a string error message.
 */
function bill_auto_quantities($conn, $work_order_id, $billing_terms_id, array $challan_ids, $exclude_bill_summary_id = null) {
    $basis = bill_challan_billing_basis($conn, $work_order_id, $billing_terms_id, $challan_ids[0]);
    if (is_string($basis)) return $basis;
    $out = [];
    foreach (bill_challan_remaining_by_wod($conn, $basis['scope_cf'], $challan_ids, null, $exclude_bill_summary_id) as $by_wod) {
        foreach ($by_wod as $wid => $q) {
            $out[(int)$wid] = ($out[(int)$wid] ?? 0.0) + max(0.0, (float)$q);
        }
    }
    return $out;
}

/**
 * Builds (without saving) what a saved sheet would look like with another Bill For / challan list, using the
 * same builder that saved it. $bill_summary_id 0 = a sheet that does not exist yet.
 * Returns ['ok'=>true,'summary'=>...] or ['ok'=>false,'message'=>...].
 */
function bill_preview_saved_sheet($conn, $bill_entry_id, $bill_summary_id, $billing_terms_id, array $challan_ids, $narration = '') {
    $stmt = $conn->prepare("SELECT work_order_id FROM bill_entries WHERE bill_entry_id = ? AND bill_through = 'WORK ORDER'");
    $stmt->bind_param("i", $bill_entry_id);
    $stmt->execute();
    $wo = (int)($stmt->get_result()->fetch_assoc()['work_order_id'] ?? 0);
    $stmt->close();
    if (!$wo) return ['ok' => false, 'message' => 'Bill not found.'];

    $challan_ids = array_values(array_unique(array_filter(array_map('intval', $challan_ids))));
    if (!$billing_terms_id || empty($challan_ids)) {
        return ['ok' => false, 'message' => 'Select a Bill For and at least one challan.'];
    }
    $stmt = $conn->prepare("SELECT 1 FROM bill_summary WHERE bill_entry_id = ? AND billing_terms_id = ? AND bill_summary_id != ?");
    $stmt->bind_param("iii", $bill_entry_id, $billing_terms_id, $bill_summary_id);
    $stmt->execute();
    $clash = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    if ($clash) {
        return ['ok' => false, 'message' => 'Another sheet of this bill already uses this Bill For. A Bill For can be used only once per bill.'];
    }
    $qty = bill_auto_quantities($conn, $wo, $billing_terms_id, $challan_ids, $bill_summary_id ?: null);
    if (is_string($qty)) return ['ok' => false, 'message' => $qty];

    // every chosen challan must still have something to bill under this Bill For (the pickers only offer such
    // challans; this also stops a posted id that is fully billed on other sheets)
    foreach ($challan_ids as $cid) {
        $own = bill_auto_quantities($conn, $wo, $billing_terms_id, [$cid], $bill_summary_id ?: null);
        if (is_string($own)) return ['ok' => false, 'message' => $own];
        if (array_sum($own) <= 0.0001) {
            $stmt = $conn->prepare("SELECT challan_no FROM challans WHERE challan_id = ?");
            $stmt->bind_param("i", $cid);
            $stmt->execute();
            $no = $stmt->get_result()->fetch_assoc()['challan_no'] ?? $cid;
            $stmt->close();
            return ['ok' => false, 'message' => "Challan {$no} has nothing left to bill under this Bill For (it is already fully billed on other sheets)."];
        }
    }
    return bill_build_merged_summary($conn, $wo, $billing_terms_id, $challan_ids, $qty, $narration, null, $bill_summary_id ?: null, bill_previous_context($conn, $bill_entry_id));
}

/**
 * After a Frame & Shutter (combined) challan is added to / removed from a Frames or Shutters sheet, the other
 * track's sheet of the same bill must follow: the challan joins or leaves it, and its sets per window are made
 * equal to the edited sheet's. $built is the edited sheet as just rebuilt; $old_ids / $new_ids its challan lists
 * before and after. Returns the partner sheets that were rewritten.
 */
function bill_follow_partner_sheets($conn, $work_order_id, $bill_entry_id, $bill_summary_id, array $built, array $old_ids, array $new_ids, array $prev_ctx) {
    $track = (int)($built['term_challan_for_id'] ?? 0);
    if (($track !== 1 && $track !== 2) || !bill_split_terms_rule_applies($conn, $work_order_id)) return [];
    $partner_cf = $track === 1 ? 2 : 1;

    $all = array_values(array_unique(array_merge($old_ids, $new_ids)));
    if (empty($all)) return [];
    $ph = implode(',', array_fill(0, count($all), '?'));
    $stmt = $conn->prepare("SELECT challan_id FROM challans WHERE challan_id IN ($ph) AND challan_for_id = 3");
    $stmt->bind_param(str_repeat('i', count($all)), ...$all);
    $stmt->execute();
    $combined = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'challan_id'));
    $stmt->close();
    if (empty($combined)) return [];

    $now = array_values(array_intersect($new_ids, $combined));
    $removed = array_values(array_diff(array_intersect($old_ids, $combined), $now));
    $added = array_values(array_diff($now, $old_ids));

    // the edited sheet's sets per window for each combined challan it now holds
    $main_qty = [];
    foreach ($built['details'] as $d) {
        foreach ($now as $cid) {
            $main_qty[$cid][(int)$d['work_order_detail_id']] = (float)($d['by_challan'][$cid] ?? 0);
        }
    }

    $stmt = $conn->prepare("
        SELECT bs.bill_summary_id, bs.billing_terms_id, bs.narration, bt.description AS term_description
        FROM bill_summary bs
        JOIN billing_terms_master bt ON bt.billing_terms_id = bs.billing_terms_id
        WHERE bs.bill_entry_id = ? AND bt.challan_for_id = ? AND bs.bill_summary_id != ?
    ");
    $stmt->bind_param("iii", $bill_entry_id, $partner_cf, $bill_summary_id);
    $stmt->execute();
    $partners = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $synced = [];
    foreach ($partners as $p) {
        $pid = (int)$p['bill_summary_id'];
        $p_old = bill_sheet_challan_ids($conn, $pid);
        $p_new = array_values(array_unique(array_merge(array_diff($p_old, $removed), $added)));
        $holds_combined = !empty(array_intersect($p_old, $combined)) || !empty($added);
        if (!$holds_combined) continue;
        if (empty($p_new)) {
            throw new Exception("The \"{$p['term_description']}\" sheet of this bill would be left without a challan after this change (a sheet needs at least one challan, and a Frame & Shutter challan is billed on both the Frames and the Shutters sheet). Add another challan to that sheet first, then remove this one.");
        }

        // the partner's current split per window and challan, minus challans that left it ...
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
            if (in_array((int)$r['cid'], $p_new, true)) $split[(int)$r['wod']][(int)$r['cid']] = (float)$r['qty'];
        }
        $stmt->close();
        // ... with every combined challan's sets made equal to the edited sheet's
        foreach ($p_new as $cid) {
            if (!isset($main_qty[$cid])) continue;
            foreach ($main_qty[$cid] as $wod => $q) $split[$wod][$cid] = $q;
            foreach ($split as $wod => $by_c) {
                if (!isset($main_qty[$cid][$wod]) && isset($by_c[$cid])) $split[$wod][$cid] = 0.0;
            }
        }

        $rebuilt = bill_build_merged_summary($conn, $work_order_id, (int)$p['billing_terms_id'], $p_new, [], $p['narration'], null, $pid, $prev_ctx, $split);
        if (!$rebuilt['ok']) {
            throw new Exception("The \"{$p['term_description']}\" sheet of this bill could not be updated to match: {$rebuilt['message']}");
        }
        bill_replace_sheet_challans($conn, $pid, $rebuilt['summary']['challans']);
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
 * Saves a saved sheet with a new Bill For / challan list / narration. THIS BILL is worked out here. Then:
 * the Frame & Shutter partner sheet follows, Previous is recalculated on every bill of the work order, and
 * the bill's value lines and totals are brought up to date.
 * Returns ['summary' => built sheet, 'synced' => partner sheets rewritten, 'totals' => bill totals].
 */
function bill_save_sheet_change($conn, $bill_entry_id, $bill_summary_id, $billing_terms_id, array $challan_ids, $narration) {
    $stmt = $conn->prepare("
        SELECT bs.billing_terms_id, be.work_order_id
        FROM bill_summary bs JOIN bill_entries be ON be.bill_entry_id = bs.bill_entry_id
        WHERE bs.bill_summary_id = ? AND bs.bill_entry_id = ? AND be.bill_through = 'WORK ORDER'
        FOR UPDATE
    ");
    $stmt->bind_param("ii", $bill_summary_id, $bill_entry_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) throw new Exception('Bill summary not found.');
    $wo = (int)$row['work_order_id'];
    $old_term = (int)$row['billing_terms_id'];

    bill_lock_work_order($conn, $wo);
    $old_ids = bill_sheet_challan_ids($conn, $bill_summary_id);
    $challan_ids = array_values(array_unique(array_filter(array_map('intval', $challan_ids))));
    bill_lock_challans($conn, array_merge($old_ids, $challan_ids));

    $built = bill_preview_saved_sheet($conn, $bill_entry_id, $bill_summary_id, $billing_terms_id, $challan_ids, $narration);
    if (!$built['ok']) throw new Exception($built['message']);
    $s = $built['summary'];

    bill_replace_summary_rows($conn, $bill_summary_id, $narration, $s);
    $pct = (float)$s['wo_value_percentage'];
    $stmt = $conn->prepare("UPDATE bill_summary SET billing_terms_id = ?, wo_value_percentage = ? WHERE bill_summary_id = ?");
    $stmt->bind_param("idi", $billing_terms_id, $pct, $bill_summary_id);
    $stmt->execute();
    $stmt->close();
    bill_replace_sheet_challans($conn, $bill_summary_id, $s['challans']);

    $prev_ctx = bill_previous_context($conn, $bill_entry_id);
    $synced = bill_follow_partner_sheets($conn, $wo, $bill_entry_id, $bill_summary_id, $s, $old_ids, $challan_ids, $prev_ctx);
    bill_validate_combined_challans($conn, $wo, [], $bill_entry_id);

    bill_recalc_previous_for_work_order($conn, $wo);
    $totals = bill_resync_totals($conn, $bill_entry_id);

    bill_log_edit($conn, $bill_entry_id, 'sheet_updated', json_encode([
        'bill_summary_id' => $bill_summary_id,
        'bill_for' => [$old_term, (int)$billing_terms_id],
        'challans' => [$old_ids, $challan_ids],
        'total_this_bill' => $s['total_this_bill'],
        'bill_for_value' => $s['bill_for_parcentage_value'],
    ]));
    return ['summary' => $s, 'synced' => $synced, 'totals' => $totals];
}
