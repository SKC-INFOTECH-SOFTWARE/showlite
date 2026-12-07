<?php
/**
 * Returns the set of challan_for_id values that have a billing term attached
 * to this work order (via work_order_billing_terms -> billing_terms_master).
 * A challan stage with no matching billing term has no contracted obligation
 * on this work order: it should not be selectable on challan entry pages and
 * should not be seeded with pending qty on work_order_details.
 *
 * Glass equivalence: challan_for_id 4 (Materials page's GLASS option) and 6
 * (Glass page's GL-BP option) both dispatch against the same glass_pending
 * pool (see get_track_column()), but billing_terms_master only ever attaches
 * "DELIVERY OF GLASS" to one of them (6). So if either is billed, both are
 * returned as active -- otherwise the Materials page's GLASS option would be
 * wrongly disabled even though glass is contracted on this work order.
 *
 * Frame/Shutter equivalence: challan_for_id 3 (FRAMES & SHUTTERS combined) is
 * always offered as a selectable Materials option whenever EITHER of the split
 * terms -- Outer-Frame (1) or Shutter (2) -- is contracted on this work order,
 * even if no billing term is mapped directly to challan_for_id=3. Dispatching
 * via FR/SH debits both the frame_pending and shutter_pending pools together
 * (see get_track_column() / get_pending_for_challan()), so it's a valid choice
 * any time at least one of the two underlying materials is contracted.
 */
function get_active_challan_stages($conn, $work_order_id) {
    $stmt = $conn->prepare("
        SELECT DISTINCT btm.challan_for_id
        FROM work_order_billing_terms wobt
        JOIN billing_terms_master btm ON btm.billing_terms_id = wobt.billing_terms_id
        WHERE wobt.work_order_id = ? AND btm.challan_for_id IS NOT NULL
    ");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $ids = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'challan_for_id');
    $stmt->close();
    $ids = array_map('intval', $ids);

    $glass_ids = [4, 6];
    if (array_intersect($glass_ids, $ids)) {
        $ids = array_unique(array_merge($ids, $glass_ids));
    }

    $frame_shutter_ids = [1, 2];
    if (array_intersect($frame_shutter_ids, $ids)) {
        $ids[] = 3;
        $ids = array_unique($ids);
    }

    return array_values($ids);
}

/**
 * Maps challan_for_id to which track column(s) it affects in work_order_details.
 * Keyed by challan_for_id (not short_form) to avoid collision issues.
 */
function get_track_column($challan_for_id) {
    $map = [
        1  => ['frame'],           // MATERIALS - FRAME
        2  => ['shutter'],         // MATERIALS - SHUTTER
        3  => ['frame', 'shutter'],// MATERIALS - FRAME & SHUTTER
        4  => ['glass'],           // MATERIALS - GLASS
        6  => ['glass'],           // GLASS page - GL-BP
        31 => ['erection'],        // SITE WORK - ERECTION OF FRAMES
        32 => ['glassfixing'],     // SITE WORK - GLASS FIXING
        33 => ['completion'],      // SITE WORK - COMPLETION
    ];
    return $map[$challan_for_id] ?? [];
}

/**
 * Reverse of get_track_column(): every challan_for_id whose tracks overlap with the tracks of
 * $challan_for_id. Derived from get_track_column() itself (not a separately maintained map) so
 * it can never drift out of sync with it.
 *
 * E.g. get_track_equivalent_challan_for_ids(1) -> [1, 3] (FRAME and the combined FRAME & SHUTTER
 * both touch the 'frame' pool). get_track_equivalent_challan_for_ids(3) -> [1, 2, 3] (the
 * combined type touches both 'frame' and 'shutter', so every id touching either qualifies).
 *
 * Used to scope "already billed" lookups to the correct pending pool(s) — a bill against FRAME
 * must only be checked/reduced by prior FRAME or combined-FRAME&SHUTTER bills, never by SHUTTER
 * bills, and vice versa (see bill_draft_previous_qty_for_track() in config/bill_draft.php).
 */
function get_track_equivalent_challan_for_ids($challan_for_id) {
    $tracks = get_track_column($challan_for_id);
    if (empty($tracks)) {
        return [$challan_for_id];
    }

    $known_ids = [1, 2, 3, 4, 6, 31, 32, 33];
    $ids = [];
    foreach ($known_ids as $id) {
        if (array_intersect($tracks, get_track_column($id))) {
            $ids[] = $id;
        }
    }
    return $ids;
}

/**
 * The row that carries a window's dispatched / pending figures: the current version of the lineage the given
 * row belongs to (active first, then highest version). Returns the given id itself when it has no lineage.
 * Use it before reading or changing {track}_dispatched / {track}_pending for a row id taken from a challan line.
 */
function wo_current_detail_id($conn, $work_order_detail_id) {
    $id = (int)$work_order_detail_id;
    $stmt = $conn->prepare("
        SELECT w2.work_order_detail_id
        FROM work_order_details w1
        JOIN work_order_details w2
          ON w2.work_order_id = w1.work_order_id
         AND COALESCE(w2.parent_detail_id, w2.work_order_detail_id) = COALESCE(w1.parent_detail_id, w1.work_order_detail_id)
        WHERE w1.work_order_detail_id = ?
        ORDER BY w2.is_active DESC, w2.version DESC, w2.work_order_detail_id DESC
        LIMIT 1
    ");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? (int)$row['work_order_detail_id'] : $id;
}

/**
 * Updates the dispatch tracking columns on work_order_details when a challan
 * is created or edited.
 *
 * For NEW challan:   pass old_qty = 0, new_qty = this_challan
 * For EDIT challan:  pass old_qty = old this_challan, new_qty = new this_challan
 * For REVERSE only:  pass old_qty = this_challan, new_qty = 0
 *
 * diff = new_qty - old_qty
 * A positive diff means more was dispatched (debit pending).
 * A negative diff means less was dispatched (credit pending back).
 */
function update_dispatch_tracking($conn, $work_order_detail_id, $challan_for_id, $new_qty, $old_qty = 0) {
    $diff = $new_qty - $old_qty;
    if ($diff == 0) return;

    $tracks = get_track_column($challan_for_id);
    if (empty($tracks)) return;

    // A challan line may point at an OLD version of the window (the window was edited after the challan was
    // raised). Dispatched / pending are kept on the window's current version, so the change goes there.
    $work_order_detail_id = wo_current_detail_id($conn, $work_order_detail_id);

    foreach ($tracks as $track) {
        $dispatched_col = $track . '_dispatched';
        $pending_col    = $track . '_pending';
        $stmt = $conn->prepare("
            UPDATE work_order_details
            SET {$dispatched_col} = {$dispatched_col} + ?,
                {$pending_col}    = {$pending_col}    - ?
            WHERE work_order_detail_id = ?
        ");
        $stmt->bind_param("ddi", $diff, $diff, $work_order_detail_id);
        $stmt->execute();
        $stmt->close();
    }
}

/**
 * Returns the correct pending qty for display and validation,
 * based on which challan_for_id is selected.
 *
 * For FR/SH (id=3): returns min of frame_pending and shutter_pending
 * since a set can't exceed whichever pool is tighter.
 *
 * Site Work tracks (31/32/33) are additionally capped by how much of their
 * upstream dependency has actually been dispatched, so a window can never be
 * erected/glass-fixed/completed ahead of the materials/work it depends on:
 *   - Erection of Frames (31)  <= frame materials dispatched so far
 *   - Glass Fixing (32)        <= min(shutter dispatched, glass dispatched) so far
 *                                 (glass is glazed into shutters, so both must be
 *                                 at site; the tighter of the two is the ceiling)
 *   - Completion (33)          <= whichever contracted stage is furthest behind,
 *                                 across frame / shutter / glass / erection / glazing
 * Without this cap, a Site Work challan could be raised before the frames/glass
 * it depends on ever left the shop.
 *
 * Upstream caps for Completion only apply when the upstream stage actually has a
 * billing term on this work order (see get_active_challan_stages()) -- a WO that
 * never contracted for glass delivery shouldn't have Completion silently gated on
 * glass_dispatched, which would stay 0 forever. Pass the work order's active stages
 * in $active_stages; omit it (null) to skip this gating entirely (e.g. callers that
 * already filtered which challan_for_id is reachable).
 *
 * Glass Fixing (32) has no such gating: by business rule, if Fixing of Glass is on
 * the WO then Delivery of Shutter Materials is always also on the WO, so the shutter
 * cap is unconditional.
 *
 * $row must contain all 6 pending + all 6 dispatched columns from work_order_details.
 */
function get_pending_for_challan($row, $challan_for_id, $active_stages = null) {
    switch ($challan_for_id) {
        case 1:  return (float)$row['frame_pending'];
        case 2:  return (float)$row['shutter_pending'];
        case 3:  return min((float)$row['frame_pending'], (float)$row['shutter_pending']);
        case 4:
        case 6:  return (float)$row['glass_pending'];
        case 31:
            if ($active_stages !== null && !in_array(1, $active_stages, true) && !in_array(3, $active_stages, true)) {
                return (float)$row['erection_pending'];
            }
            $frame_available = (float)$row['frame_dispatched'] - (float)$row['erection_dispatched'];
            return max(0.0, min((float)$row['erection_pending'], $frame_available));
        case 32:
            // Glass is glazed into shutters, so both must be at site. The tighter of
            // shutter_dispatched and glass_dispatched is the ceiling for glass fixing.
            // No active-stage gating: if Fixing of Glass is on the WO, Delivery of
            // Shutter Materials is always present by business rule.
            $available = min((float)$row['shutter_dispatched'], (float)$row['glass_dispatched'])
                         - (float)$row['glassfixing_dispatched'];
            return max(0.0, min((float)$row['glassfixing_pending'], $available));
        case 33:
            // Completion is capped by every contracted upstream stage. Each cap is only
            // included when that stage has a billing term on this work order.
            $caps = [(float)$row['completion_pending']];

            $frame_is_active       = $active_stages === null
                                     || in_array(1,  $active_stages, true)
                                     || in_array(3,  $active_stages, true);
            $shutter_is_active     = $active_stages === null
                                     || in_array(2,  $active_stages, true)
                                     || in_array(3,  $active_stages, true);
            $glass_is_active       = $active_stages === null
                                     || in_array(4,  $active_stages, true)
                                     || in_array(6,  $active_stages, true);
            $erection_is_active    = $active_stages === null || in_array(31, $active_stages, true);
            $glassfixing_is_active = $active_stages === null || in_array(32, $active_stages, true);

            if ($frame_is_active) {
                $caps[] = (float)$row['frame_dispatched']       - (float)$row['completion_dispatched'];
            }
            if ($shutter_is_active) {
                $caps[] = (float)$row['shutter_dispatched']     - (float)$row['completion_dispatched'];
            }
            if ($glass_is_active) {
                $caps[] = (float)$row['glass_dispatched']       - (float)$row['completion_dispatched'];
            }
            if ($erection_is_active) {
                $caps[] = (float)$row['erection_dispatched']    - (float)$row['completion_dispatched'];
            }
            if ($glassfixing_is_active) {
                $caps[] = (float)$row['glassfixing_dispatched'] - (float)$row['completion_dispatched'];
            }
            return max(0.0, min(...$caps));
        default: return 0.0;
    }
}

/**
 * Returns the billing-terms percentage that applies to a given challan_for_id
 * on a given work order.
 *
 * Normally this is a flat sum of wo_value_percentage for every billing term
 * mapped to this exact challan_for_id (plus the glass 4/6 equivalence, since
 * both dispatch against the same glass_pending pool -- see get_track_column()).
 *
 * Special case: FRAME & SHUTTER combined (challan_for_id = 3). If this work
 * order was set up with the *combined* "Delivery of Aluminium Materials" term
 * (billing_terms_master.challan_for_id = 3), use that term's percentage as
 * normal. But if the WO instead used the *split* Outer-Frame (1) / Shutter (2)
 * terms -- the combined FR/SH challan type is still a valid Materials-page
 * selection -- the applicable percentage is the SUM of the two split terms'
 * percentages, since together they cover the same physical materials. Matched
 * by challan_for_id, never by billing_term text, so renaming a term's label
 * can't silently break this.
 */
function get_billing_percentage_for_challan($conn, $work_order_id, $challan_for_id) {
    if (!$work_order_id || !$challan_for_id) return 0.0;

    $glass_ids = [4, 6];
    $challan_for_ids = in_array($challan_for_id, $glass_ids, true) ? $glass_ids : [$challan_for_id];

    if ($challan_for_id === 3 && !wo_has_direct_billing_term($conn, $work_order_id, 3)) {
        $challan_for_ids = [1, 2];
    }

    $placeholders = implode(',', array_fill(0, count($challan_for_ids), '?'));
    $types = 'i' . str_repeat('i', count($challan_for_ids));
    $params = array_merge([$work_order_id], $challan_for_ids);

    $stmt = $conn->prepare("
        SELECT COALESCE(SUM(wobt.wo_value_percentage), 0) AS total_percentage
        FROM work_order_billing_terms wobt
        JOIN billing_terms_master btm ON wobt.billing_terms_id = btm.billing_terms_id
        WHERE wobt.work_order_id = ? AND btm.challan_for_id IN ($placeholders)
    ");
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $percentage = $row ? (float)$row['total_percentage'] : 0.0;
    $stmt->close();
    return $percentage;
}

/**
 * True if this work order has a billing term mapped directly to $challan_for_id
 * (not via any derived equivalence such as the FR/SH split-term fallback or the
 * glass 4/6 pairing in get_active_challan_stages()). Used to decide whether the
 * FR/SH-combined term (3) itself was contracted, as opposed to only being
 * reachable because the split Frame (1) / Shutter (2) terms are contracted.
 */
function wo_has_direct_billing_term($conn, $work_order_id, $challan_for_id) {
    $stmt = $conn->prepare("
        SELECT 1
        FROM work_order_billing_terms wobt
        JOIN billing_terms_master btm ON btm.billing_terms_id = wobt.billing_terms_id
        WHERE wobt.work_order_id = ? AND btm.challan_for_id = ?
        LIMIT 1
    ");
    $stmt->bind_param("ii", $work_order_id, $challan_for_id);
    $stmt->execute();
    $exists = $stmt->get_result()->fetch_assoc() !== null;
    $stmt->close();
    return $exists;
}

/**
 * Returns the individual percentage parts that make up the total from
 * get_billing_percentage_for_challan(), for display purposes (e.g. showing
 * "30% + 40%" on a FR/SH challan instead of a single combined "70%").
 *
 * For every challan_for_id except the FR/SH split case this is just a single
 * part equal to the total. For challan_for_id = 3 on a work order using the
 * split Outer-Frame (1) / Shutter (2) terms, returns one part per term so the
 * caller can render them separately while get_billing_percentage_for_challan()
 * still returns their sum for the actual eway bill value calculation.
 *
 * Each part is ['label' => string, 'percentage' => float].
 */
function get_billing_percentage_breakdown_for_challan($conn, $work_order_id, $challan_for_id) {
    if (!$work_order_id || !$challan_for_id) return [];

    if ($challan_for_id === 3) {
        if (!wo_has_direct_billing_term($conn, $work_order_id, 3)) {
            $parts = [];
            foreach ([1 => 'FRAME', 2 => 'SHUTTER'] as $id => $label) {
                $stmt = $conn->prepare("
                    SELECT COALESCE(SUM(wobt.wo_value_percentage), 0) AS total_percentage
                    FROM work_order_billing_terms wobt
                    JOIN billing_terms_master btm ON wobt.billing_terms_id = btm.billing_terms_id
                    WHERE wobt.work_order_id = ? AND btm.challan_for_id = ?
                ");
                $stmt->bind_param("ii", $work_order_id, $id);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                $parts[] = ['label' => $label, 'percentage' => $row ? (float)$row['total_percentage'] : 0.0];
            }
            return $parts;
        }
    }

    return [['label' => null, 'percentage' => get_billing_percentage_for_challan($conn, $work_order_id, $challan_for_id)]];
}
/**
 * Edit / delete rule: only the LATEST challan of each Challan For (exact challan_for_id) on a work order
 * can be edited or deleted. "Latest" = last created (highest challan_id), not the challan date.
 * Returns the newest challan of $work_order_id + $challan_for_id created after $challan_id
 * (['challan_id', 'challan_no', 'challan_for']), or null when there is none - i.e. $challan_id is the latest
 * of that pair. Also used for the pair a challan is being CHANGED to on edit (same question: was any
 * challan of that work order + type created after this one?). A challan with no work order is always latest.
 */
function challan_newer_same_type($conn, $challan_id, $work_order_id, $challan_for_id) {
    $challan_id = (int)$challan_id;
    $work_order_id = (int)$work_order_id;
    $challan_for_id = (int)$challan_for_id;
    if ($work_order_id <= 0 || $challan_for_id <= 0) {
        return null;
    }
    $stmt = $conn->prepare("
        SELECT c.challan_id, c.challan_no, cfm.challan_for
        FROM challans c
        LEFT JOIN challan_for_master cfm ON cfm.challan_for_id = c.challan_for_id
        WHERE c.work_order_id = ? AND c.challan_for_id = ? AND c.challan_id > ?
        ORDER BY c.challan_id DESC
        LIMIT 1
    ");
    $stmt->bind_param("iii", $work_order_id, $challan_for_id, $challan_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

/**
 * The user-facing sentence for a challan blocked by challan_newer_same_type().
 * $action: 'edited' or 'deleted'.
 */
function challan_newer_same_type_message(array $newer, $action = 'edited') {
    $type = trim((string)($newer['challan_for'] ?? ''));
    return "A newer " . ($type !== '' ? $type . " " : "") . "challan (" . $newer['challan_no'] . ") has been created for this work order. "
         . "Only the latest challan of each Challan For can be " . $action . ".";
}

/**
 * How far each later stage of a window is ahead of what it depends on, using the same rules (and the same
 * "only if that stage is contracted on the work order" gating) as get_pending_for_challan():
 *   - Erection of Frames   <= frames delivered        (when frames are contracted)
 *   - Glass Fixing         <= shutters delivered and <= glass delivered
 *   - Completion           <= every contracted stage before it (frames, shutters, glass, erection, glass fixing)
 * $work_order_detail_ids may be any version of a window; figures are read from its current version.
 * Returns [current_detail_id => ['window_no' => ..., 'checks' => [key => ['excess', 'stage', 'stage_qty',
 * 'upstream', 'upstream_qty']]]]. An excess of 0 means the rule holds.
 */
function challan_stage_excess($conn, array $work_order_detail_ids) {
    $labels = [
        'frame' => 'frames delivered', 'shutter' => 'shutters delivered', 'glass' => 'glass delivered',
        'erection' => 'frames erected', 'glassfixing' => 'glass fixed', 'completion' => 'windows completed',
    ];
    $ids = [];
    foreach ($work_order_detail_ids as $id) {
        $id = (int)$id;
        if ($id > 0) $ids[wo_current_detail_id($conn, $id)] = true;
    }
    $out = [];
    $stages_cache = [];
    $stmt = $conn->prepare("
        SELECT work_order_id, window_no, frame_dispatched, shutter_dispatched, glass_dispatched,
               erection_dispatched, glassfixing_dispatched, completion_dispatched
        FROM work_order_details WHERE work_order_detail_id = ?
    ");
    foreach (array_keys($ids) as $id) {
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        if (!$row) continue;
        $wo = (int)$row['work_order_id'];
        if (!isset($stages_cache[$wo])) $stages_cache[$wo] = get_active_challan_stages($conn, $wo);
        $st = $stages_cache[$wo];
        $frame_on       = in_array(1, $st, true) || in_array(3, $st, true);
        $shutter_on     = in_array(2, $st, true) || in_array(3, $st, true);
        $glass_on       = in_array(4, $st, true) || in_array(6, $st, true);
        $erection_on    = in_array(31, $st, true);
        $glassfixing_on = in_array(32, $st, true);

        $pairs = [];                                      // [stage, upstream]
        if ($frame_on) $pairs[] = ['erection', 'frame'];
        $pairs[] = ['glassfixing', 'shutter'];
        $pairs[] = ['glassfixing', 'glass'];
        if ($frame_on)       $pairs[] = ['completion', 'frame'];
        if ($shutter_on)     $pairs[] = ['completion', 'shutter'];
        if ($glass_on)       $pairs[] = ['completion', 'glass'];
        if ($erection_on)    $pairs[] = ['completion', 'erection'];
        if ($glassfixing_on) $pairs[] = ['completion', 'glassfixing'];

        $checks = [];
        foreach ($pairs as [$stage, $up]) {
            $s = (float)$row[$stage . '_dispatched'];
            $u = (float)$row[$up . '_dispatched'];
            $checks[$stage . '|' . $up] = [
                'excess' => max(0.0, round($s - $u, 4)),
                'stage' => $labels[$stage], 'stage_qty' => $s,
                'upstream' => $labels[$up], 'upstream_qty' => $u,
            ];
        }
        $out[$id] = ['window_no' => $row['window_no'], 'checks' => $checks];
    }
    $stmt->close();
    return $out;
}

/**
 * Call after a challan's quantities were written (inside the caller's transaction), with $before taken from
 * challan_stage_excess() BEFORE the change. Throws an Exception (the caller rolls back) when the change made
 * any later stage run further ahead of what it depends on than it already was - so data that was already
 * out of line never blocks an unrelated edit. $work_order_detail_ids: every window the change touched.
 */
function challan_assert_no_new_stage_excess($conn, array $before, array $work_order_detail_ids) {
    $after = challan_stage_excess($conn, array_merge($work_order_detail_ids, array_keys($before)));
    $fmt = function ($n) { return rtrim(rtrim(number_format((float)$n, 3, '.', ''), '0'), '.'); };
    $problems = [];
    foreach ($after as $id => $info) {
        foreach ($info['checks'] as $key => $c) {
            $was = (float)($before[$id]['checks'][$key]['excess'] ?? 0.0);
            if ($c['excess'] > $was + 0.0001) {
                $problems[] = "Window \"{$info['window_no']}\": {$fmt($c['stage_qty'])} {$c['stage']} already, but only {$fmt($c['upstream_qty'])} {$c['upstream']} would be left";
            }
        }
    }
    if ($problems) {
        throw new Exception("This change is not allowed because a later stage would be ahead of the stage it depends on. " . implode('; ', array_unique($problems)) . ". Reduce or delete the later challan first.");
    }
}
