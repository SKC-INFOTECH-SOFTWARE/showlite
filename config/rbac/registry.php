<?php
/**
 * RBAC registry - the single source of truth for modules, their actions, and which
 * module + page type every PHP file belongs to. The database only stores who has what;
 * `php tools/rbac_audit.php --sync` copies modules/permissions (and the starting role
 * permission sets below) from here into the rbac_* tables.
 *
 * One module = one sidebar item, in sidebar order, labelled with the sidebar text; `group`
 * is the sidebar menu and `section` its sub-heading. An entry item owns its records (the
 * details / edit / print pages reached from anywhere); a report item owns only its report.
 *
 * Page spec: a page-type string, or an array with:
 *   type      entry | details | edit | report | master | print | endpoint | list
 *             (drives action inference in config/rbac/guard.php)
 *   id_field  POST field holding the record id: action=submit with it set = edit, empty = add
 *   map       exact POST `action` value => 'action' or 'module.action' (overrides inference)
 *   post      action for any POST not matched otherwise (e.g. save endpoints)
 *   any       list of 'module.action' - allowed if the user holds ANY of them
 *             (shared endpoints, draft endpoints used by both add and edit)
 *
 * Every module lists only the actions the code really implements (work orders and
 * challans have no delete), so the permission matrix never shows a dead checkbox.
 */

$ALL = ['view', 'add', 'edit', 'delete', 'print'];
$NO_DELETE = ['view', 'add', 'edit', 'print'];
$CRUD = ['view', 'add', 'edit', 'delete'];
$REPORT = ['view', 'print'];
$VIEW_EDIT = ['view', 'edit'];

// Quotation create/update pages can quick-add entries to these quotation masters.
$quotation_master_quick_add = [
    'add_type_field'       => 'q_type_field.add',
    'add_location_field'   => 'q_location_field.add',
    'add_section_field'    => 'q_section_field.add',
    'add_in_fill_material' => 'q_in_fill_material.add',
];
$challan_view = ['work_order.view', 'challan_materials.view', 'challan_glass.view', 'challan_site_work.view',
                 'challan_others.view', 'challan_scrap.view'];
$bill_draft = ['wo_bill.add', 'wo_bill.edit'];

$modules = [
    // ---------------------------------------------------------------- Dashboard
    'dashboard' => ['label' => 'Dashboard', 'group' => 'dashboard', 'actions' => ['view'], 'pages' => [
        'home.php' => 'list',
    ]],

    // ---------------------------------------------------------------- Quotation (own clients/sites; not linked to W.O.)
    'quotation' => ['label' => 'Create Quotation', 'group' => 'quotation', 'actions' => $NO_DELETE, 'pages' => [
        'choose_quotation.php'             => 'entry',
        'choose_quotation_description.php' => 'entry',
        'create_quotation.php'             => ['type' => 'entry', 'map' => $quotation_master_quick_add],
        'create_long_quotation.php'        => ['type' => 'entry', 'map' => $quotation_master_quick_add],
        'create_long_quotation_v2.php'     => ['type' => 'entry', 'map' => $quotation_master_quick_add],
        'quotation_short_details.php'      => 'details',
        'quotation_long_details.php'       => 'details',
        'quotation_update_short.php'       => ['type' => 'edit', 'map' => $quotation_master_quick_add],
        'quotation_update_long.php'        => ['type' => 'edit', 'map' => $quotation_master_quick_add],
        'single_page_quotation.php'        => 'print',
        'multiple_page_quotation.php'      => 'print',
        'quotation_excel.php'              => 'print',
        'quotation_pdf.php'                => 'print',
        'fetch_para_headings.php'          => 'endpoint',
    ]],
    'quotation_report' => ['label' => 'Quotation Report', 'group' => 'quotation', 'actions' => $REPORT, 'pages' => [
        'quotation_report.php'       => 'report',
        'quotation_report_excel.php' => 'print',
        'quotation_report_pdf.php'   => 'print',
    ]],
    'q_company' => ['label' => 'Company Master', 'group' => 'quotation', 'section' => 'Quotation Master', 'actions' => $CRUD, 'pages' => [
        'quotation_company_master.php' => 'master',
    ]],
    'q_client' => ['label' => 'Client Master', 'group' => 'quotation', 'section' => 'Quotation Master', 'actions' => $CRUD, 'pages' => [
        'quotation_client_master.php' => 'master',
    ]],
    'q_site' => ['label' => 'Site Master', 'group' => 'quotation', 'section' => 'Quotation Master', 'actions' => $CRUD, 'pages' => [
        'quotation_site_master.php' => 'master',
    ]],
    'q_type_field' => ['label' => 'Type Field Master', 'group' => 'quotation', 'section' => 'Quotation Master', 'actions' => $CRUD, 'pages' => [
        'quotation_table_type_field_master.php' => 'master',
    ]],
    'q_location_field' => ['label' => 'Location Master', 'group' => 'quotation', 'section' => 'Quotation Master', 'actions' => $CRUD, 'pages' => [
        'quotation_table_location_field_master.php' => 'master',
    ]],
    'q_section_field' => ['label' => 'Section Field Master', 'group' => 'quotation', 'section' => 'Quotation Master', 'actions' => $CRUD, 'pages' => [
        'quotation_table_section_field_master.php' => 'master',
    ]],
    'q_in_fill_material' => ['label' => 'In Fill Material Master', 'group' => 'quotation', 'section' => 'Quotation Master', 'actions' => $CRUD, 'pages' => [
        'quotation_table_in_fill_material_master.php' => 'master',
    ]],
    'q_below_fields' => ['label' => 'Below Table Field Master', 'group' => 'quotation', 'section' => 'Quotation Master', 'actions' => $CRUD, 'pages' => [
        'quotation_table_below_fields_master.php' => 'master',
    ]],
    'q_msg' => ['label' => 'Message Master', 'group' => 'quotation', 'section' => 'Short Quotation Master', 'actions' => $CRUD, 'pages' => [
        'quotation_msg_master.php' => 'master',
    ]],
    'q_notes' => ['label' => 'Notes Master', 'group' => 'quotation', 'section' => 'Short Quotation Master', 'actions' => $VIEW_EDIT, 'pages' => [
        'quotation_notes_master.php' => 'master',
    ]],
    'q_terms' => ['label' => 'Terms and Conditions Master', 'group' => 'quotation', 'section' => 'Short Quotation Master', 'actions' => $CRUD, 'pages' => [
        'quotation_tail_list_master.php' => 'master',
    ]],
    'q_remarks' => ['label' => 'Remarks Master', 'group' => 'quotation', 'section' => 'Short Quotation Master', 'actions' => $CRUD, 'pages' => [
        'quotation_remarks_master.php' => 'master',
    ]],
    'q_fields' => ['label' => 'Fields Master', 'group' => 'quotation', 'section' => 'Long Quotation Master', 'actions' => $CRUD, 'pages' => [
        'quotation_table_fields_master.php' => 'master',
    ]],
    'q_long_heading' => ['label' => 'Long Heading Master', 'group' => 'quotation', 'section' => 'Long Quotation Master', 'actions' => $CRUD, 'pages' => [
        'quotation_long_heading_master.php' => 'master',
    ]],
    'q_long_sections' => ['label' => 'Long Sections', 'group' => 'quotation', 'section' => 'Long Quotation Master', 'actions' => $CRUD, 'pages' => [
        'quotation_long_sections.php' => 'master',
    ]],
    'q_long_footer' => ['label' => 'Long Footer', 'group' => 'quotation', 'section' => 'Long Quotation Master', 'actions' => $CRUD, 'pages' => [
        'quotation_long_footer.php' => 'master',
    ]],
    'q_important_note' => ['label' => 'Important Note Master', 'group' => 'quotation', 'section' => 'Long Quotation Master', 'actions' => $CRUD, 'pages' => [
        'quotation_long_important_note_master.php' => 'master',
    ]],

    // ---------------------------------------------------------------- Work order
    'work_order' => ['label' => 'W.O. Entry', 'group' => 'work_order', 'actions' => $ALL, 'pages' => [
        'work_order_entry.php'     => ['type' => 'entry', 'map' => ['check_wo_no' => 'view']],
        'work_order_details.php'   => 'details',
        'work_order_print.php'     => 'print',
        'get_bill_description.php' => 'endpoint',
        'delete_work_order.php'    => ['type' => 'endpoint', 'post' => 'delete'],
    ]],
    'wo_report' => ['label' => 'W.O. Report', 'group' => 'work_order', 'actions' => $REPORT, 'pages' => [
        'work_order_report.php'       => 'report',
        'work_order_report_print.php' => 'print',
        'work_order_report_excel.php' => 'print',
        'get_work_order_report_filters.php' => 'endpoint',
    ]],

    // ---------------------------------------------------------------- Challan (entry items own their challan type)
    'challan_materials' => ['label' => 'Materials', 'group' => 'challan', 'section' => 'Challan Entry', 'actions' => $ALL, 'pages' => [
        'challan_entry_for_materials.php' => 'entry',
        'challan_details_materials.php'   => 'details',
        'challan_print_materials.php'     => 'print',
        'delete_challan.php'              => ['type' => 'endpoint', 'post' => 'delete'],
    ]],
    'challan_glass' => ['label' => 'Glass', 'group' => 'challan', 'section' => 'Challan Entry', 'actions' => $ALL, 'pages' => [
        'challan_entry_for_glass.php' => 'entry',
        'challan_details_glass.php'   => 'details',
        'challan_print_glass.php'     => 'print',
        'delete_challan.php'          => ['type' => 'endpoint', 'post' => 'delete'],
    ]],
    'challan_site_work' => ['label' => 'Site Work', 'group' => 'challan', 'section' => 'Challan Entry', 'actions' => $ALL, 'pages' => [
        'challan_entry_for_site_work.php' => 'entry',
        'challan_details_site_work.php'   => 'details',
        'delete_challan.php'              => ['type' => 'endpoint', 'post' => 'delete'],
    ]],
    'challan_others' => ['label' => 'Other (Direct)', 'group' => 'challan', 'section' => 'Challan Entry', 'actions' => $ALL, 'pages' => [
        'challan_entry_for_others.php' => 'entry',
        'challan_details_others.php'   => 'details',
        'challan_print_others.php'     => 'print',
        'delete_challan.php'           => ['type' => 'endpoint', 'post' => 'delete'],
    ]],
    'challan_scrap' => ['label' => 'Scrap', 'group' => 'challan', 'section' => 'Challan Entry', 'actions' => $ALL, 'pages' => [
        'challan_entry_for_scrap.php' => 'entry',
        'challan_details_scrap.php'   => 'details',
        'challan_print_scrap.php'     => 'print',
        'delete_challan.php'          => ['type' => 'endpoint', 'post' => 'delete'],
    ]],
    'challan_report' => ['label' => 'Challan Report', 'group' => 'challan', 'section' => 'Challan Report', 'actions' => $REPORT, 'pages' => [
        'challan_report.php'       => 'report',
        'challan_details.php'      => 'report',   // router to the typed details page (which checks its own type)
        'challan_report_print.php' => 'print',
        'challan_report_excel.php' => 'print',
    ]],
    'work_done' => ['label' => 'Summary of Work Done', 'group' => 'challan', 'section' => 'Challan Report', 'actions' => $REPORT, 'pages' => [
        'summary_of_work_done.php'       => 'report',
        'summary_of_work_done_print.php' => 'print',
        'summary_of_work_done_excel.php' => 'print',
    ]],
    'work_pending' => ['label' => 'Summary of Work Pending', 'group' => 'challan', 'section' => 'Challan Report', 'actions' => $REPORT, 'pages' => [
        'summary_of_work_pending.php'       => 'report',
        'summary_of_work_pending_print.php' => 'print',
        'summary_of_work_pending_excel.php' => 'print',
    ]],
    'weight_consumption' => ['label' => 'Consumption Details (Weight)', 'group' => 'challan', 'section' => 'Challan Report', 'actions' => $REPORT, 'pages' => [
        'weight_consumption_report.php'       => 'report',
        'weight_consumption_report_print.php' => 'print',
        'weight_consumption_report_excel.php' => 'print',
    ]],

    // ---------------------------------------------------------------- Billing
    'wo_bill' => ['label' => 'W.O. Billing Entry', 'group' => 'billing', 'section' => 'Billing Entry', 'actions' => $ALL, 'pages' => [
        'wo_bill_entry.php'          => 'entry',
        'wo_bill_details.php'        => 'details',
        'add_order_summary_bill.php' => 'entry',
        'tax_invoice_print.php'      => 'print',
        'summary_sheet_print.php'    => 'print',
        // Session-draft endpoints serve both the entry page (add) and the details page (edit).
        'add_summary_to_draft.php'      => ['type' => 'endpoint', 'any' => $bill_draft],
        'remove_summary_from_draft.php' => ['type' => 'endpoint', 'any' => $bill_draft],
        'add_charge_to_draft.php'       => ['type' => 'endpoint', 'any' => $bill_draft],
        'remove_charge_from_draft.php'  => ['type' => 'endpoint', 'any' => $bill_draft],
        'reset_bill_draft.php'          => ['type' => 'endpoint', 'any' => $bill_draft],
        'sync_bill_draft_header.php'    => ['type' => 'endpoint', 'any' => $bill_draft],
        'update_summary_details.php'    => ['type' => 'endpoint', 'any' => $bill_draft],
        'remove_summary_sheet.php'      => ['type' => 'endpoint', 'any' => $bill_draft],
        'get_available_billing_terms_for_draft.php' => 'endpoint',
        'get_available_challans_for_draft.php'      => 'endpoint',
        'get_draft_summary.php'                     => 'endpoint',
        'get_wo_charges_for_bill.php'               => 'endpoint',
        'get_billing_term.php'                      => 'endpoint',
        'get_challan_details.php'                   => 'endpoint',
        'get_summary_details.php'                   => 'endpoint',
        'get_bill_sheet_preview.php'                => 'endpoint',
        'get_challan_window_qty_for_draft.php'      => 'endpoint',
        'get_previous_bill_notes.php'               => 'endpoint',
        'get_previous_bill_advances.php'            => 'endpoint',
        'check_bill_submit.php'                     => ['type' => 'endpoint', 'any' => $bill_draft],
        // Deletes both bill types; the endpoint re-checks against the bill's own type.
        'delete_wo_bill.php' => ['type' => 'endpoint', 'any' => ['wo_bill.delete', 'direct_bill.delete']],
    ]],
    'direct_bill' => ['label' => 'Direct Billing Entry', 'group' => 'billing', 'section' => 'Billing Entry', 'actions' => $ALL, 'pages' => [
        'direct_bill_entry.php'   => 'entry',
        'direct_bill_details.php' => 'details',
        'direct_bill_print.php'   => 'print',
        'save_challan_temp.php'   => ['type' => 'endpoint', 'any' => ['direct_bill.add', 'direct_bill.edit']],
        'clear_challan_temp.php'  => ['type' => 'endpoint', 'any' => ['direct_bill.add', 'direct_bill.edit']],
        'get_direct_challans.php' => 'endpoint',
    ]],
    'scrap_bill' => ['label' => 'Scrap Billing Entry', 'group' => 'billing', 'section' => 'Billing Entry', 'actions' => $ALL, 'pages' => [
        'scrap_bill_entry.php'   => 'entry',
        'scrap_bill_details.php' => 'details',
        'scrap_bill_print.php'   => 'print',
        'get_scrap_challans.php' => 'endpoint',
        'delete_scrap_bill.php'  => ['type' => 'endpoint', 'post' => 'delete'],
    ]],
    'bill_register' => ['label' => 'Bill Register', 'group' => 'billing', 'section' => 'Billing Report', 'actions' => $REPORT, 'pages' => [
        'bill_register_report.php'       => 'report',
        'bill_register_report_print.php' => 'print',
        'bill_register_report_excel.php' => 'print',
        'get_bill_register_filters.php'  => 'endpoint',
        'bill_data_json.php'             => 'endpoint',
    ]],
    'challan_register' => ['label' => 'Challan Register', 'group' => 'billing', 'section' => 'Billing Report', 'actions' => $REPORT, 'pages' => [
        'challan_billing_register_report.php'       => 'report',
        'challan_billing_register_report_print.php' => 'print',
        'challan_billing_register_report_excel.php' => 'print',
        'get_challan_register_filters.php'          => 'endpoint',
    ]],
    'bill_done_qty' => ['label' => 'Summary of Billing Done (Qty)', 'group' => 'billing', 'section' => 'Billing Report', 'actions' => $REPORT, 'pages' => [
        'summary_of_bill_done_qty.php'       => 'report',
        'summary_of_bill_done_qty_print.php' => 'print',
        'summary_of_bill_done_qty_excel.php' => 'print',
    ]],
    'bill_done_value' => ['label' => 'Summary of Billing Done (Value)', 'group' => 'billing', 'section' => 'Billing Report', 'actions' => $REPORT, 'pages' => [
        'summary_of_bill_done_value.php'       => 'report',
        'summary_of_bill_done_value_print.php' => 'print',
        'summary_of_bill_done_value_excel.php' => 'print',
        'summary_bill_by_value.php'            => 'report',
    ]],
    'bill_pending_value' => ['label' => 'Summary of Billing Pending (Value)', 'group' => 'billing', 'section' => 'Billing Report', 'actions' => $REPORT, 'pages' => [
        'summary_of_bill_pending_value.php'       => 'report',
        'summary_of_bill_pending_value_print.php' => 'print',
        'summary_of_bill_pending_value_excel.php' => 'print',
    ]],

    // ---------------------------------------------------------------- Receipt & invoice
    'money_receipt' => ['label' => 'Create Money Receipt', 'group' => 'receipt', 'actions' => $ALL, 'pages' => [
        'create_money_receipt.php'       => 'master',
        'create_money_receipt_print.php' => 'print',
    ]],
    'proforma_invoice' => ['label' => 'Proforma Invoice', 'group' => 'receipt', 'actions' => $ALL, 'pages' => [
        'create_proforma_invoice.php'  => 'entry',
        'update_proforma_invoice.php'  => 'edit',
        'view_proforma_invoice.php'    => 'details',
        'proforma_invoice_details.php' => 'report',
        'print_proforma_invoice.php'   => 'print',
    ]],
    'gst_receipt_voucher' => ['label' => 'GST Receipt Voucher', 'group' => 'receipt', 'actions' => $ALL, 'pages' => [
        'create_gst_receipt_voucher.php' => 'entry',
        'update_gst_receipt_voucher.php' => 'edit',
        'view_gst_receipt_voucher.php'   => 'details',
        'print_gst_receipt_voucher.php'  => 'print',
    ]],
    'money_receipt_report' => ['label' => 'Money Receipt Report', 'group' => 'receipt', 'section' => 'Report', 'actions' => ['view'], 'pages' => [
        // Edits and deletes made from the report act on the receipt itself.
        'report_money_receipt.php' => ['type' => 'master', 'map' => ['update' => 'money_receipt.edit', 'delete' => 'money_receipt.delete']],
        // Print / Excel of the report: this module only has "view", so whoever can see the report can print it.
        'report_money_receipt_print.php' => 'report',
        'report_money_receipt_excel.php' => 'report',
    ]],
    'proforma_report' => ['label' => 'Proforma Invoice Report', 'group' => 'receipt', 'section' => 'Report', 'actions' => ['view'], 'pages' => [
        'report_proforma_invoice.php' => 'report',
        // Print / Excel of the report: this module only has "view", so whoever can see the report can print it.
        'report_proforma_invoice_print.php' => 'report',
        'report_proforma_invoice_excel.php' => 'report',
    ]],
    'gst_voucher_report' => ['label' => 'GST Voucher Report', 'group' => 'receipt', 'section' => 'Report', 'actions' => ['view'], 'pages' => [
        'report_gst_receipt_voucher.php' => 'report',
        // Print / Excel of the report: this module only has "view", so whoever can see the report can print it.
        'report_gst_receipt_voucher_print.php' => 'report',
        'report_gst_receipt_voucher_excel.php' => 'report',
    ]],

    // ---------------------------------------------------------------- W.O. payment details
    'wo_payment' => ['label' => 'W.O. Payment Details', 'group' => 'wo_payment', 'actions' => ['view', 'add', 'edit'], 'pages' => [
        'work_order_payment_details.php' => 'report',
        // Advance rows: adding needs add, changing/deleting needs edit - the endpoint checks
        // which one each request really does, so the guard lets either in.
        'save_advance_details.php'       => ['type' => 'endpoint', 'any' => ['wo_payment.add', 'wo_payment.edit']],
        'save_bill_details.php'          => ['type' => 'endpoint', 'post' => 'edit'],
    ]],

    // ---------------------------------------------------------------- Analytics
    'analytics' => ['label' => 'W.O. Analysis', 'group' => 'analytics', 'actions' => $REPORT, 'pages' => [
        'work_order_analysis.php'       => 'report',
        'work_order_analysis_print.php' => 'print',
        'work_order_analysis_excel.php' => 'print',
    ]],

    // ---------------------------------------------------------------- Security
    'security_users' => ['label' => 'Users', 'group' => 'security', 'actions' => $CRUD, 'pages' => [
        'security_users.php' => ['type' => 'master', 'id_field' => 'id',
                                 'map' => ['save_overrides' => 'edit', 'toggle_active' => 'edit', 'explain' => 'view']],
        'create_admin.php'   => 'list',   // redirects to security_users.php
    ]],
    'security_roles' => ['label' => 'Roles & Permissions', 'group' => 'security', 'actions' => $CRUD, 'pages' => [
        'security_roles.php' => ['type' => 'master', 'id_field' => 'role_id', 'map' => ['clone' => 'add']],
    ]],
    'security_audit' => ['label' => 'Audit Log', 'group' => 'security', 'actions' => ['view', 'edit'], 'pages' => [
        // set_mode is additionally restricted to super admins inside the page.
        // Edit = managing the Error Log tab (resolve / ignore / reopen / note).
        'security_audit.php' => ['type' => 'report', 'map' => [
            'set_mode' => 'view', 'error_details' => 'view',
            'resolve' => 'edit', 'ignore' => 'edit', 'reopen' => 'edit', 'save_note' => 'edit',
        ]],
    ]],

    // ---------------------------------------------------------------- Masters
    'master_company' => ['label' => 'Company Details', 'group' => 'masters', 'actions' => $VIEW_EDIT, 'pages' => [
        'company_details_master.php' => ['type' => 'master', 'map' => ['submit' => 'edit']],
    ]],
    'master_bank' => ['label' => 'Bank Master', 'group' => 'masters', 'actions' => $CRUD, 'pages' => [
        'bank_master.php' => ['type' => 'master', 'id_field' => 'bank_master_id'],
    ]],
    'master_client' => ['label' => 'Client', 'group' => 'masters', 'actions' => $CRUD, 'pages' => [
        'client_master.php' => ['type' => 'master', 'id_field' => 'client_id'],
    ]],
    'master_site' => ['label' => 'Site', 'group' => 'masters', 'actions' => $CRUD, 'pages' => [
        'site_master.php' => ['type' => 'master', 'id_field' => 'site_id'],
    ]],
    'master_vehicle_type' => ['label' => 'Vehicle Type', 'group' => 'masters', 'section' => 'Challan Master', 'actions' => $CRUD, 'pages' => [
        'vehicle_type_master.php' => ['type' => 'master', 'id_field' => 'vehicle_type_id'],
    ]],
    'master_vehicle' => ['label' => 'Vehicle Model Reg.', 'group' => 'masters', 'section' => 'Challan Master', 'actions' => $CRUD, 'pages' => [
        'vehicle_master.php' => ['type' => 'master', 'id_field' => 'vehicle_id'],
    ]],
    'master_glass_type' => ['label' => 'Glass Type', 'group' => 'masters', 'section' => 'Challan Master', 'actions' => $CRUD, 'pages' => [
        'glass_type_master.php' => ['type' => 'master', 'id_field' => 'glass_type_id'],
    ]],
    'master_challan_for' => ['label' => 'Challan For', 'group' => 'masters', 'section' => 'Challan Master', 'actions' => $CRUD, 'pages' => [
        'challan_for_master.php'       => ['type' => 'master', 'id_field' => 'challan_for_id'],
        'check_challan_for_exists.php' => 'endpoint',
    ]],
    'master_challan_notes' => ['label' => 'Challan Footer Notes', 'group' => 'masters', 'section' => 'Challan Master', 'actions' => $VIEW_EDIT, 'pages' => [
        'challan_notes_master.php' => ['type' => 'master', 'map' => ['submit' => 'edit']],
    ]],
    'master_challan_header' => ['label' => 'Challan Table Header', 'group' => 'masters', 'section' => 'Challan Master', 'actions' => $VIEW_EDIT, 'pages' => [
        'challan_table_header_master.php' => ['type' => 'master', 'map' => ['submit' => 'edit']],
    ]],
    'master_billing_terms' => ['label' => 'Billing Terms W.O.', 'group' => 'masters', 'section' => 'Billing Master', 'actions' => ['view', 'edit', 'delete'], 'pages' => [
        // The page only edits (it refuses new terms), so every save is an edit.
        'billing_terms_master.php' => ['type' => 'master', 'map' => ['submit' => 'edit']],
    ]],
    'master_bill_header' => ['label' => 'Billing Header', 'group' => 'masters', 'section' => 'Billing Master', 'actions' => $CRUD, 'pages' => [
        'bill_header_master.php'  => ['type' => 'master', 'id_field' => 'bill_header_id'],
    ]],
    'master_bill_footer' => ['label' => 'Billing Top/Footer', 'group' => 'masters', 'section' => 'Billing Master', 'actions' => ['view', 'add', 'edit'], 'pages' => [
        'bill_footer_master.php' => ['type' => 'master', 'id_field' => 'bill_footer_id'],
    ]],
    'master_bill_advance' => ['label' => 'Billing Advance Master', 'group' => 'masters', 'section' => 'Billing Master', 'actions' => $CRUD, 'pages' => [
        'bill_advance_master.php' => ['type' => 'master', 'id_field' => 'bill_advance_id'],
    ]],
    'master_bill_tax' => ['label' => 'Billing Tax', 'group' => 'masters', 'section' => 'Billing Master', 'actions' => $CRUD, 'pages' => [
        'bill_tax_master.php' => ['type' => 'master', 'id_field' => 'bill_header_tax_id'],
    ]],
];

$in_groups = fn(array $groups) => array_keys(array_filter($modules, fn($m) => in_array($m['group'], $groups, true)));
$views = fn(array $keys) => array_map(fn($k) => "$k.view", $keys);

// Work-order side lookups (sites, work orders) - open to anyone who can view any module of
// the work-order side. Quotation has its own sites (quotation_get_sites.php) and is excluded.
$ops_view = $views(array_merge(
    $in_groups(['dashboard', 'work_order', 'challan', 'billing', 'wo_payment', 'analytics']),
    ['master_client', 'master_site']
));
// Quotation clients/sites - used by quotation and by Proforma Invoice / GST Receipt Voucher.
$quotation_party_view = $views(['quotation', 'quotation_report', 'q_client', 'q_site',
    'proforma_invoice', 'proforma_report', 'gst_receipt_voucher', 'gst_voucher_report']);

// ---------------------------------------------------------------- Starting role permission sets
// Applied by `tools/rbac_audit.php --sync` only to roles that have no permissions yet, so
// later edits made in the Roles screen are never overwritten.
$all_of = fn(array $keys, ?array $only = null) => array_combine($keys, array_map(
    fn($k) => $only === null ? $modules[$k]['actions'] : array_values(array_intersect($only, $modules[$k]['actions'])), $keys));
$business = array_keys(array_filter($modules, fn($m) => !in_array($m['group'], ['masters', 'security'], true)));
$security = $in_groups(['security']);
$billing_reports = ['bill_register', 'challan_register', 'bill_done_qty', 'bill_done_value', 'bill_pending_value'];

$role_templates = [
    'admin' => $all_of(array_values(array_diff(array_keys($modules), $security))),
    'accounts' => array_merge(
        $all_of(array_merge(['wo_bill', 'direct_bill', 'scrap_bill', 'wo_payment'], $billing_reports, $in_groups(['receipt']))),
        $all_of(array_merge(['dashboard', 'analytics', 'work_order', 'wo_report'], $in_groups(['challan'])), ['view', 'print']),
        $all_of(['master_client', 'master_site', 'master_billing_terms', 'master_bill_header', 'master_bill_footer', 'master_bill_tax'], ['view'])
    ),
    'dispatch' => array_merge(
        $all_of($in_groups(['challan'])),
        $all_of(['dashboard', 'work_order', 'wo_report'], ['view', 'print']),
        $all_of(['master_vehicle_type', 'master_vehicle'], ['view', 'add', 'edit']),
        $all_of(['master_client', 'master_site', 'master_glass_type'], ['view'])
    ),
    'sales' => array_merge(
        $all_of($in_groups(['quotation'])),
        $all_of(['dashboard'], ['view'])
    ),
    'viewer' => $all_of($business, ['view', 'print']),
];

return [
    'actions' => ['view' => 'View', 'add' => 'Add', 'edit' => 'Edit', 'delete' => 'Delete', 'print' => 'Print / Export'],
    // Sidebar menus, in sidebar order.
    'groups' => [
        'dashboard'  => 'Dashboard',
        'quotation'  => 'Quotation',
        'work_order' => 'Work Order (W.O.)',
        'challan'    => 'Challan',
        'billing'    => 'Billing',
        'receipt'    => 'Receipt & Invoice',
        'wo_payment' => 'W.O. Payment Details',
        'analytics'  => 'Analytics',
        'security'   => 'Security & Access',
        'masters'    => 'Master',
    ],
    'modules' => $modules,

    // Read endpoints shared by several modules: allowed with view on ANY listed module.
    'shared' => [
        'get_sites.php'                           => ['type' => 'endpoint', 'any' => $ops_view],
        'get_work_orders.php'                     => ['type' => 'endpoint', 'any' => $ops_view],
        'get_work_order_details.php'              => ['type' => 'endpoint', 'any' => $challan_view],
        'get_active_challan_stages.php'           => ['type' => 'endpoint', 'any' => $challan_view],
        'get_billing_percentage.php'              => ['type' => 'endpoint', 'any' => $challan_view],
        'get_challan_details_for_bill_summary.php'=> ['type' => 'endpoint', 'any' => ['bill_done_qty.view', 'bill_done_value.view', 'analytics.view', 'wo_bill.view']],
        'quotation_get_sites.php'                 => ['type' => 'endpoint', 'any' => $quotation_party_view],
        'get_client_details.php'                  => ['type' => 'endpoint', 'any' => $quotation_party_view],
        'get_site_details.php'                    => ['type' => 'endpoint', 'any' => $quotation_party_view],
    ],

    // Old module key => the keys that replaced it. `--sync` moves existing role grants and
    // user overrides across (same action, where the new module offers it), then drops the old key.
    'renamed' => [
        'quotation'             => ['quotation', 'quotation_report'],
        'quotation_masters'     => ['q_company', 'q_client', 'q_site', 'q_type_field', 'q_location_field', 'q_section_field',
                                    'q_in_fill_material', 'q_below_fields', 'q_msg', 'q_notes', 'q_terms', 'q_remarks',
                                    'q_fields', 'q_long_heading', 'q_long_sections', 'q_long_footer', 'q_important_note'],
        'work_order'            => ['work_order', 'wo_report'],
        'challan_reports'       => ['challan_report', 'work_done', 'work_pending', 'weight_consumption'],
        'billing_reports'       => $billing_reports,
        'money_receipt'         => ['money_receipt', 'money_receipt_report'],
        'proforma_invoice'      => ['proforma_invoice', 'proforma_report'],
        'gst_receipt_voucher'   => ['gst_receipt_voucher', 'gst_voucher_report'],
        'master_vehicle'        => ['master_vehicle_type', 'master_vehicle'],
        'master_challan_config' => ['master_challan_for', 'master_challan_notes', 'master_challan_header'],
        'master_billing_config' => ['master_billing_terms', 'master_bill_header', 'master_bill_footer', 'master_bill_tax'],
    ],

    'public'     => ['index.php', 'login.php', 'logout.php'],   // never checked
    'always'     => ['coming_soon.php', 'my_profile.php'],        // any logged-in user
    'super_only' => [],                                           // test/diagnostic pages (none at the moment)
    'libraries'  => ['number_to_words_inr.php'],                  // included, never requested directly

    'role_templates' => $role_templates,
];
