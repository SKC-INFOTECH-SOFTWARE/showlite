<?php
/**
 * RBAC UI layer - hides what the user can't use, from the same policy the guard enforces.
 * Purely cosmetic: every hidden action is also refused by the server (guard + in-page
 * checks). Active only in "enforce" mode, so audit mode changes nothing on screen.
 *
 *   rbac_can_open($file)  can the user open this page with a plain link (GET)?
 *   rbac_ui_head()        <style> hiding buttons/links + window.RBAC, for <head>
 *                         (echoed by plugins/header_links.php on every page)
 *   rbac_filter_menu()    removes sidebar links the user can't open, then empty groups
 */

require_once __DIR__ . '/Rbac.php';

/** True when UI trimming applies (enforce mode, signed-in, not a super admin). */
function rbac_ui_active()
{
    return Rbac::mode() === 'enforce' && Rbac::userId() && !Rbac::isSuper();
}

/** Can the user open $file via a plain link? Uses the same rules as the guard for a GET. */
function rbac_can_open($file)
{
    $page = Rbac::resolvePage(basename(strtok($file, '?#')));
    switch ($page['kind']) {
        case 'public':
        case 'always':
        case 'library':
            return true;
        case 'super_only':
        case 'unmapped':
            return Rbac::isSuper();
    }
    $spec = $page['spec'];
    if (!empty($spec['any'])) {
        return Rbac::canAny($spec['any']);
    }
    $action = ['entry' => 'add', 'edit' => 'edit', 'print' => 'print'][$spec['type']] ?? 'view';
    return Rbac::can($page['module'], $action);
}

/**
 * Where to send a signed-in user: the dashboard when they may view it, otherwise the first
 * page they can open, in sidebar order (e.g. a quotation-only user lands on Create Quotation).
 */
function rbac_landing_page()
{
    if (Rbac::mode() !== 'enforce' || Rbac::isSuper() || Rbac::can('dashboard', 'view')) {
        return 'home.php';
    }
    foreach (Rbac::registry()['modules'] as $m) {
        foreach ($m['pages'] as $file => $spec) {
            $type = Rbac::normalizeSpec($spec)['type'];
            if (in_array($type, ['entry', 'report', 'master', 'list'], true) && rbac_can_open($file)) {
                return $file;
            }
        }
    }
    return 'coming_soon.php';
}

/**
 * Selectors for controls on the current page, by the permission they need. Module-specific
 * extras cover buttons whose target isn't a plain link (JS window.open, AJAX saves).
 */
function rbac_ui_selectors()
{
    return [
        'add'    => ['#addBtn', '#newRoleBtn', '#newUserBtn'],
        'add_master_modal' => ['[data-bs-toggle="modal"][data-bs-target]:not(.editBtn)'],   // master pages only
        'edit'   => ['.editBtn', 'a[href*="edit=true"]'],
        'delete' => ['.deleteBtn', '#delete_bill_btn', '#deleteImageBtn', 'button[name="delete"]', 'input[type="submit"][name="delete"]'],
        'print'  => ['#printReportBtn', '#exportExcelBtn', '#exportPdfBtn', '#printPendingBtn', '#printChallanBtn', '#printWorkOrderBtn',
                     '.js-print', '.js-excel', '[data-bs-target="#printOptionsModal"]'],
        'module_extras' => [
            'wo_payment'           => ['edit' => ['#addAdvanceRow', '#saveAdvanceButton', '#saveButton']],
            'challan_register'     => ['wo_bill.print' => ['#printBillLink', '#printSummaryLink']],
            // The report's edit/delete act on the receipt itself (Create Money Receipt row).
            'money_receipt_report' => ['money_receipt.edit' => ['.editBtn'], 'money_receipt.delete' => ['.deleteBtn']],
        ],
    ];
}

/** <style> + window.RBAC for the page <head>. Empty when trimming doesn't apply. */
function rbac_ui_head()
{
    if (!Rbac::userId() || Rbac::mode() === 'off') {
        return '';
    }
    $page = $GLOBALS['rbac_page'] ?? Rbac::resolvePage(basename($_SERVER['PHP_SELF'] ?? ''));
    $js = '<script>window.RBAC=' . json_encode([
        'mode'   => Rbac::mode(),
        'super'  => Rbac::isSuper(),
        'module' => $page['module'] ?? null,
        'perms'  => Rbac::effective(),
    ]) . ';window.RBAC.can=function(m,a){return this.super||((this.perms[m]||[]).indexOf(a)>-1);};</script>';
    if (!rbac_ui_active()) {
        return $js;
    }

    $hide = [];
    $reg = Rbac::registry();

    // 1. Links to pages the user can't open (any module), and edit links per details page.
    $files = array_keys($reg['shared']);
    foreach ($reg['modules'] as $key => $m) {
        foreach ($m['pages'] as $file => $spec) {
            $files[] = $file;
            $spec = Rbac::normalizeSpec($spec);
            if ($spec['type'] === 'details' && !Rbac::can($key, 'edit')) {
                $hide[] = "a[href^=\"$file\"][href*=\"edit=true\"]";
            }
        }
    }
    foreach (array_unique($files) as $file) {
        if (!rbac_can_open($file)) {
            $hide[] = "a[href^=\"$file\"]";
            $hide[] = "a[href^=\"./$file\"]";
        }
    }

    // 2. Controls on this page, for its own module.
    $sel = rbac_ui_selectors();
    $module = $page['module'] ?? null;
    if ($module) {
        foreach (['add', 'edit', 'delete', 'print'] as $action) {
            if (in_array($action, Rbac::moduleActions($module), true) && !Rbac::can($module, $action)) {
                $hide = array_merge($hide, $sel[$action]);
                if ($action === 'add' && ($page['spec']['type'] ?? '') === 'master') {
                    $hide = array_merge($hide, $sel['add_master_modal']);
                }
            }
        }
        foreach ($sel['module_extras'][$module] ?? [] as $need => $selectors) {
            [$m, $a] = strpos($need, '.') !== false ? explode('.', $need, 2) : [$module, $need];
            if (!Rbac::can($m, $a)) {
                $hide = array_merge($hide, $selectors);
            }
        }
    }

    if (!$hide) {
        return $js;
    }
    return "<style id=\"rbac-ui\">\n" . implode(",\n", array_unique($hide)) . " { display: none !important; }\n</style>\n" . $js;
}

/**
 * Removes sidebar links the user can't open, then any group left without links and any
 * section header left without items. Returns the HTML unchanged when trimming doesn't apply.
 */
function rbac_filter_menu($html)
{
    if (!rbac_ui_active() || trim($html) === '') {
        return $html;
    }
    $prev = libxml_use_internal_errors(true);
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="utf-8" ?><div id="rbac-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $xp = new DOMXPath($doc);

    // 1. Leaf links the user can't open.
    foreach ($xp->query('//ul[contains(@class,"sidebar-menu")]//a[@href]') as $a) {
        $href = $a->getAttribute('href');
        if ($href === '#' || strpos($href, '.php') === false || rbac_can_open($href)) {
            continue;
        }
        $li = $a->parentNode;
        if ($li instanceof DOMElement && $li->nodeName === 'li') {
            $li->parentNode->removeChild($li);
        }
    }
    // 2. Groups (li holding a treeview) with no real link left - repeat for nesting.
    do {
        $removed = 0;
        foreach ($xp->query('//ul[contains(@class,"sidebar-menu")]//li[ul[contains(@class,"nav-treeview")]]') as $li) {
            $links = $xp->query('.//ul[contains(@class,"nav-treeview")]//a[@href and @href!="#"]', $li);
            if ($links->length === 0) {
                $li->parentNode->removeChild($li);
                $removed++;
            }
        }
    } while ($removed > 0);
    // 3. Section headers (li.nav-header) with no item before the next header.
    foreach ($xp->query('//li[contains(@class,"nav-header")]') as $header) {
        $next = $header->nextSibling;
        while ($next && !($next instanceof DOMElement)) {
            $next = $next->nextSibling;
        }
        if (!$next || strpos($next->getAttribute('class'), 'nav-header') !== false) {
            $header->parentNode->removeChild($header);
        }
    }

    $root = $doc->getElementById('rbac-root');
    $out = '';
    foreach ($root->childNodes as $node) {
        $out .= $doc->saveHTML($node);
    }
    return $out;
}
