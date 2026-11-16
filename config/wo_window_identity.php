<?php
/**
 * Window identity of work-order rows: ONE WINDOW = ONE LINEAGE.
 *
 * A window can exist as several rows ("versions"). When a work-order row is edited after something was
 * dispatched on it, work_order_details.php keeps the old row (is_active = 0, still exactly what the earlier
 * challans saw) and inserts a new one (version + 1, is_active = 1, possibly a new window number such as
 * F2 -> F2A). Every version of one window shares the same lineage root: parent_detail_id (version 1 points
 * at itself).
 *
 * A challan, and so a bill line, points at the version row that was current when it was raised. Anything
 * that adds up PER WINDOW -- the Previous column of a bill sheet and the Summary of Billing reports -- must
 * therefore group by the lineage, never by the row id or by the window-number text.
 */

/** SQL expression for the lineage root of a work_order_details row, for the table alias $alias. */
function wo_window_root_sql($alias = 'wod') {
    return "COALESCE({$alias}.parent_detail_id, {$alias}.work_order_detail_id)";
}

/** [work_order_detail_id => lineage root id] for every row of the work order. */
function wo_window_roots_for_work_order($conn, $work_order_id) {
    $work_order_id = (int)$work_order_id;
    $stmt = $conn->prepare("SELECT work_order_detail_id, " . wo_window_root_sql('wod') . " AS root_id FROM work_order_details wod WHERE work_order_id = ?");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $out = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $out[(int)$r['work_order_detail_id']] = (int)$r['root_id'];
    }
    $stmt->close();
    return $out;
}

/** Every row id of the lineage the given row belongs to (always includes the row itself). */
function wo_window_lineage_ids($conn, $work_order_detail_id) {
    $id = (int)$work_order_detail_id;
    $stmt = $conn->prepare("
        SELECT w2.work_order_detail_id
        FROM work_order_details w1
        JOIN work_order_details w2
          ON w2.work_order_id = w1.work_order_id
         AND " . wo_window_root_sql('w2') . " = " . wo_window_root_sql('w1') . "
        WHERE w1.work_order_detail_id = ?
    ");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $ids = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'work_order_detail_id'));
    $stmt->close();
    return $ids ?: [$id];
}

/**
 * The row that stands for each window of the work order today: its active version (the highest version when
 * several are active, and when none is the highest version overall). ITEM rows only, as
 * [lineage root => row], in the order of the work order page (display_order, then id of that row).
 */
function wo_window_current_rows($conn, $work_order_id) {
    $work_order_id = (int)$work_order_id;
    $stmt = $conn->prepare("
        SELECT wod.*, " . wo_window_root_sql('wod') . " AS root_id
        FROM work_order_details wod
        WHERE wod.work_order_id = ? AND (wod.row_type = 'ITEM' OR wod.row_type IS NULL)
    ");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $pick = [];
    foreach ($rows as $r) {
        $root = (int)$r['root_id'];
        if (!isset($pick[$root])) { $pick[$root] = $r; continue; }
        $cur = $pick[$root];
        $cur_active = (int)$cur['is_active'] === 1;
        $new_active = (int)$r['is_active'] === 1;
        if ($new_active !== $cur_active) {
            if ($new_active) $pick[$root] = $r;
        } elseif ((int)$r['version'] > (int)$cur['version'] || ((int)$r['version'] === (int)$cur['version'] && (int)$r['work_order_detail_id'] > (int)$cur['work_order_detail_id'])) {
            $pick[$root] = $r;
        }
    }
    uasort($pick, function ($a, $b) {
        return [(int)$a['display_order'], (int)$a['work_order_detail_id']] <=> [(int)$b['display_order'], (int)$b['work_order_detail_id']];
    });
    return $pick;
}
