<?php
// Sidebar HTML is captured and trimmed to what this user may open (config/rbac/ui.php).
ob_start();
$current_page = basename($_SERVER['PHP_SELF']);

$master_pages = [
  'client_master.php',
  'site_master.php',
  'vehicle_type_master.php',
  'vehicle_master.php',
  'glass_type_master.php',
  'challan_for_master.php',
  'challan_table_header_master.php',
  'billing_terms_master.php',
  'bill_header_master.php',
  'bill_footer_master.php',
  'bill_tax_master.php',
  'bill_advance_master.php',
  'company_details_master.php',
  'bank_master.php',
  'challan_notes_master.php'
];

$work_order_pages = [
    'work_order_entry.php',
    'work_order_report.php',
    'work_order_details.php'
];

$quotation_master_pages = [
    'quotation_client_master.php',
    'quotation_company_master.php',
    'quotation_msg_master.php',
    'quotation_site_master.php',
    'quotation_table_fields_master.php',
    'quotation_table_location_field_master.php',
    'quotation_table_section_field_master.php',
    'quotation_remarks_master.php',
    'quotation_tail_list_master.php',
    'quotation_table_type_field_master.php',
    'quotation_table_in_fill_material_master.php',
    'quotation_long_heading_master.php',
    'quotation_notes_master.php',
    'quotation_table_below_fields_master.php',
    'quotation_long_sections.php',
    'quotation_long_footer.php',
    'quotation_long_important_note_master.php'
];

$master_active = in_array($current_page, $master_pages);

$quotation_entry_report_pages = [
    'choose_quotation.php',
    'choose_quotation_description.php',
    'create_long_quotation.php',
    'create_quotation.php',
    'quotation_report.php',
    'quotation_long_details.php',
    'quotation_short_details.php',
    'quotation_update_short.php',
    'quotation_update_long.php'
];

$quotation_all_pages = array_merge($quotation_entry_report_pages, $quotation_master_pages);

$challan_entry_pages = [
    'challan_entry_for_materials.php',
    'challan_entry_for_glass.php',
    'challan_entry_for_others.php',
    'challan_entry_for_site_work.php',
    'challan_entry_for_scrap.php',
    'challan_details_materials.php',
    'challan_details_glass.php',
    'challan_details_site_work.php',
    'challan_details_others.php',
    'challan_report.php',
    'challan_details_scrap.php',
    'summary_of_work_pending.php',
    'summary_of_work_done.php',
    'weight_consumption_report.php'
];

$bill_entry_pages = [
    'bill_entry.php',
    'direct_bill_entry.php',
    'direct_bill_details.php',
    'scrap_bill_entry.php',
    'scrap_bill_details.php',
    'wo_bill_entry.php',
    'wo_bill_details.php',
    'add_order_summary_bill.php',
    'summary_of_bill_done_qty.php',
    'summary_of_bill_done_value.php',
    'summary_of_bill_pending_value.php'
];

$bill_report_pages = [
    'challan_billing_register_report.php',
    'bill_register_report.php'
];

$analytics_pages = [
    'work_order_analysis.php',
    'work_order_analysis_print.php',
    'work_order_analysis_excel.php'
];

$receipt_invoice_pages = [
    'create_money_receipt.php',
    'create_proforma_invoice.php',
    'create_gst_receipt_voucher.php',
    'report_money_receipt.php',
    'report_proforma_invoice.php',
    'report_gst_receipt_voucher.php',
    'update_proforma_invoice.php',
    'view_proforma_invoice.php',
    'update_gst_receipt_voucher.php',
    'view_gst_receipt_voucher.php'
];

$receipt_invoice_report_pages = [
    'report_money_receipt.php',
    'report_proforma_invoice.php',
    'report_gst_receipt_voucher.php'
];
?>

<style>
  /* Make nav-header labels darker and closer in size to the main menu items */
  .app-sidebar .nav-header {
    font-size: 1rem;
    font-weight: 700;
    color: #1f2327 !important;
    padding: .7rem 1rem .35rem;
    letter-spacing: .02em;
  }
  .nav-item .active{
    font-weight: 600;
  }
  /* The open group's header stays pinned at the top while you scroll through its items.
     It must be fully opaque in every state: AdminLTE paints an open/active header with a see-through or
     transparent background, which let the items scrolling underneath show through the header text.
     So the sidebar's own solid colour sits underneath, with AdminLTE's usual tint laid over it. */
  .app-sidebar .sidebar-wrapper .sidebar-menu > .nav-item.menu-open > .nav-link {
    position: sticky;
    top: 0;
    z-index: 2;
    background-color: var(--bs-secondary-bg-subtle) !important;
    background-image: linear-gradient(var(--lte-sidebar-hover-bg), var(--lte-sidebar-hover-bg));
  }
  /* the open group of the page you are on has no tint in AdminLTE (its active item is highlighted instead) */
  .app-sidebar .sidebar-wrapper .sidebar-menu > .nav-item.menu-open > .nav-link.active:not(:hover) {
    background-image: none;
  }
  /* A solid strip stuck to the top edge of the scrolling menu, level with the wrapper's own 0.5rem top padding.
     The pinned header sits just under it, so nothing scrolled behind shows in the gap above the header.
     It takes no room in the layout (the negative margins cancel its height). */
  .app-sidebar .sidebar-wrapper::before {
    content: '';
    display: block;
    position: sticky;
    top: -0.5rem;
    height: 0.5rem;
    margin: -0.5rem -0.5rem 0;
    background-color: var(--bs-secondary-bg-subtle);
    z-index: 3;
    pointer-events: none;
  }
  /* A guide line down the left so the items visibly belong to the group above them */
  .app-sidebar .sidebar-menu > .nav-item > .nav-treeview {
    position: relative;
  }
  .app-sidebar .sidebar-menu > .nav-item > .nav-treeview::before {
    content: '';
    position: absolute;
    left: .5rem;
    top: 0;
    bottom: 0;
    width: 2px;
    background: rgba(0, 0, 0, .12);
    pointer-events: none;      /* drawn over the links' left edge; takes no width, so labels keep their room */
  }
</style>

<aside class="app-sidebar bg-secondary-subtle" data-bs-theme="light">
  <div class="sidebar-brand">
    <a href="home.php" class="brand-link">
      <img src="dist/assets/img/showlite.png" alt="AdminLTE Logo" class="brand-image opacity-100 shadow" style="font-size: 1.2em;" />
      <span class="brand-text fw-light text-dark" style="font-weight:700 !important; font-size: 1.2em;">SHOWLITE</span>
    </a>
  </div>

  <div class="sidebar-wrapper">
    <nav class="mt-2">
      <ul class="nav sidebar-menu flex-column" data-lte-toggle="treeview" role="menu" data-accordion="false">
        <!-- DASHBOARD=======================================================================  -->
        <li class="nav-item">
          <a href="home.php" class="nav-link <?= $current_page == 'home.php' ? 'active' : '' ?>">
            <i class="nav-icon bi bi-house-door text-danger"></i>
            <p>DASHBOARD</p>
          </a>
        </li>

        <!-- QUOTATION======================================================================= -->
        <li class="nav-item <?= in_array($current_page, $quotation_all_pages) ? 'menu-open active' : '' ?>">
            <a href="#" class="nav-link <?= in_array($current_page, $quotation_all_pages) ? 'active' : '' ?>">
                <i class="nav-icon bi bi-calculator-fill text-danger"></i>
                <p>
                    QUOTATION
                    <i class="nav-arrow bi bi-chevron-right"></i>
                </p>
            </a>
            <ul class="nav nav-treeview">
                <li class="nav-item">
                    <a href="choose_quotation.php" class="nav-link <?php if ($current_page == 'create_quotation.php' || $current_page == 'create_long_quotation.php' || $current_page == 'choose_quotation.php' || $current_page == 'choose_quotation_description.php') {echo 'active';} ?>">
                        <i class="nav-icon bi bi-file-earmark-plus"></i>
                        <p>Create Quotation</p>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="quotation_report.php" class="nav-link <?php if ($current_page == 'quotation_report.php' ||  $current_page ==  'quotation_long_details.php'  ||  $current_page ==   'quotation_short_details.php' || $current_page ==  'quotation_update_short.php' || $current_page == 'quotation_update_long.php') {echo 'active';} ?>">
                        <i class="nav-icon bi bi-journal-text"></i>
                        <p>Quotation Report</p>
                    </a>
                </li>
            <?php
              $quotation_master_common_pages = [
                  'quotation_company_master.php',
                  'quotation_client_master.php',
                  'quotation_site_master.php',
                  'quotation_table_type_field_master.php',
                  'quotation_table_location_field_master.php',
                  'quotation_table_section_field_master.php',
                  'quotation_table_in_fill_material_master.php',
                  'quotation_table_below_fields_master.php'
              ];
              $short_quotation_master_pages = [
                  'quotation_msg_master.php',
                  'quotation_notes_master.php',
                  'quotation_tail_list_master.php',
                  'quotation_remarks_master.php'
              ];
              $long_quotation_master_pages = [
                  'quotation_table_fields_master.php',
                  'quotation_long_heading_master.php',
                  'quotation_long_sections.php',
                  'quotation_long_footer.php',
                  'quotation_long_important_note_master.php'
              ];
            ?>
            <li class="nav-item <?= in_array($current_page, $quotation_master_common_pages) ? 'menu-open active' : '' ?>">
              <a href="#" class="nav-link <?= in_array($current_page, $quotation_master_common_pages) ? 'active' : '' ?>">
                <i class="nav-icon bi bi-collection"></i>
                <p>
                  QUOTATION MASTER
                  <i class="nav-arrow bi bi-chevron-right"></i>
                </p>
              </a>
              <ul class="nav nav-treeview">
                <li class="nav-item">
                  <a href="quotation_company_master.php" class="nav-link <?= $current_page == 'quotation_company_master.php' ? 'active' : '' ?>">
                    <i class="nav-icon bi bi-building"></i>
                    <p>Company Master</p>
                  </a>
                </li>
                <li class="nav-item">
                  <a href="quotation_client_master.php" class="nav-link <?= $current_page == 'quotation_client_master.php' ? 'active' : '' ?>">
                    <i class="nav-icon bi bi-person-vcard"></i>
                    <p>Client Master</p>
                  </a>
                </li>
                <li class="nav-item">
                  <a href="quotation_site_master.php" class="nav-link <?= $current_page == 'quotation_site_master.php' ? 'active' : '' ?>">
                    <i class="nav-icon bi bi-geo-alt"></i>
                    <p>Site Master</p>
                  </a>
                </li>
                <li class="nav-item">
                  <a href="quotation_table_type_field_master.php" class="nav-link <?= $current_page == 'quotation_table_type_field_master.php' ? 'active' : '' ?>">
                    <i class="nav-icon bi bi-tag"></i>
                    <p>Type Field Master</p>
                  </a>
                </li>
                <li class="nav-item">
                  <a href="quotation_table_location_field_master.php" class="nav-link <?= $current_page == 'quotation_table_location_field_master.php' ? 'active' : '' ?>">
                    <i class="nav-icon bi bi-door-open"></i>
                    <p>Location Master</p>
                  </a>
                </li>
                <li class="nav-item">
                  <a href="quotation_table_section_field_master.php" class="nav-link <?= $current_page == 'quotation_table_section_field_master.php' ? 'active' : '' ?>">
                    <i class="nav-icon bi bi-columns-gap"></i>
                    <p>Section Field Master</p>
                  </a>
                </li>
                <li class="nav-item">
                  <a href="quotation_table_in_fill_material_master.php" class="nav-link <?= $current_page == 'quotation_table_in_fill_material_master.php' ? 'active' : '' ?>">
                    <i class="nav-icon bi bi-box-seam"></i>
                    <p>In Fill Material Master</p>
                  </a>
                </li>
                <li class="nav-item">
                  <a href="quotation_table_below_fields_master.php" class="nav-link <?= $current_page == 'quotation_table_below_fields_master.php' ? 'active' : '' ?>">
                    <i class="nav-icon bi bi-table"></i>
                    <p>Below Table Field Master</p>
                  </a>
                </li>
              </ul>
            </li>
            <li class="nav-item <?= in_array($current_page, $short_quotation_master_pages) ? 'menu-open active' : '' ?>">
              <a href="#" class="nav-link <?= in_array($current_page, $short_quotation_master_pages) ? 'active' : '' ?>">
                <i class="nav-icon bi bi-file-earmark-text"></i>
                <p>
                  SHORT QUOTATION MASTER
                  <i class="nav-arrow bi bi-chevron-right"></i>
                </p>
              </a>
              <ul class="nav nav-treeview">
                <li class="nav-item">
                  <a href="quotation_msg_master.php" class="nav-link <?= $current_page == 'quotation_msg_master.php' ? 'active' : '' ?>">
                    <i class="nav-icon bi bi-chat-left-text"></i>
                    <p>Message Master</p>
                  </a>
                </li>
                <li class="nav-item">
                  <a href="quotation_notes_master.php" class="nav-link <?= $current_page == 'quotation_notes_master.php' ? 'active' : '' ?>">
                    <i class="nav-icon bi bi-sticky"></i>
                    <p>Notes Master</p>
                  </a>
                </li>
                <li class="nav-item">
                  <a href="quotation_tail_list_master.php" class="nav-link <?= $current_page == 'quotation_tail_list_master.php' ? 'active' : '' ?>">
                    <i class="nav-icon bi bi-list-check"></i>
                    <p>Terms and Conditions Master</p>
                  </a>
                </li>
                <li class="nav-item">
                  <a href="quotation_remarks_master.php" class="nav-link <?= $current_page == 'quotation_remarks_master.php' ? 'active' : '' ?>">
                    <i class="nav-icon bi bi-chat-square-dots"></i>
                    <p>Remarks Master</p>
                  </a>
                </li>
              </ul>
            </li>
            <li class="nav-item <?= in_array($current_page, $long_quotation_master_pages) ? 'menu-open active' : '' ?>">
              <a href="#" class="nav-link <?= in_array($current_page, $long_quotation_master_pages) ? 'active' : '' ?>">
                <i class="nav-icon bi bi-files"></i>
                <p>
                  LONG QUOTATION MASTER
                  <i class="nav-arrow bi bi-chevron-right"></i>
                </p>
              </a>
              <ul class="nav nav-treeview">
                <li class="nav-item">
                  <a href="quotation_table_fields_master.php" class="nav-link <?= $current_page == 'quotation_table_fields_master.php' ? 'active' : '' ?>">
                    <i class="nav-icon bi bi-input-cursor-text"></i>
                    <p>Fields Master</p>
                  </a>
                </li>
                <li class="nav-item">
                  <a href="quotation_long_heading_master.php" class="nav-link <?= $current_page == 'quotation_long_heading_master.php' ? 'active' : '' ?>">
                    <i class="nav-icon bi bi-type-h1"></i>
                    <p>Long Heading Master</p>
                  </a>
                </li>
                <li class="nav-item">
                  <a href="quotation_long_sections.php" class="nav-link <?= $current_page == 'quotation_long_sections.php' ? 'active' : '' ?>">
                    <i class="nav-icon bi bi-layout-text-sidebar"></i>
                    <p>Long Sections</p>
                  </a>
                </li>
                <li class="nav-item">
                  <a href="quotation_long_footer.php" class="nav-link <?= $current_page == 'quotation_long_footer.php' ? 'active' : '' ?>">
                    <i class="nav-icon bi bi-align-bottom"></i>
                    <p>Long Footer</p>
                  </a>
                </li>
                <li class="nav-item">
                  <a href="quotation_long_important_note_master.php" class="nav-link <?= $current_page == 'quotation_long_important_note_master.php' ? 'active' : '' ?>">
                    <i class="nav-icon bi bi-exclamation-triangle"></i>
                    <p>Important Note Master</p>
                  </a>
                </li>
              </ul>
            </li>
            </ul>
        </li>
        
        <!-- WORK ORDER======================================================================= -->
        <li class="nav-item <?= in_array($current_page, $work_order_pages) ? 'menu-open active' : '' ?>">
          <a href="#" class="nav-link <?= in_array($current_page, $work_order_pages) ? 'active' : '' ?>">
            <i class="nav-icon bi bi-clipboard-check-fill text-danger"></i>
            <p>
              WORK ORDER (W.O.)
              <i class="nav-arrow bi bi-chevron-right"></i>
            </p>
          </a>
          <ul class="nav nav-treeview">
            <li class="nav-item">
              <a href="work_order_entry.php" class="nav-link <?= $current_page == 'work_order_entry.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-plus-square"></i>
                <p>W.O. Entry</p>
              </a>
            </li>
            <li class="nav-header">REPORTS</li>
            <li class="nav-item">
                <a href="work_order_report.php" class="nav-link <?= in_array($current_page, ['work_order_report.php', 'work_order_details.php']) ? 'active' : '' ?>">
                  <i class="nav-icon bi bi-journal-text"></i>
                  <p>W. O. Report</p>
                </a>
            </li>
          </ul>
        </li>

        <!-- CHALLAN======================================================================= -->
        <li class="nav-item <?= in_array($current_page, $challan_entry_pages) ? 'menu-open active' : '' ?>">
          <a href="#" class="nav-link <?= in_array($current_page, $challan_entry_pages) ? 'active' : '' ?>">
            <i class="nav-icon bi bi-truck text-danger"></i>
            <p>
              CHALLAN
              <i class="nav-arrow bi bi-chevron-right"></i>
            </p>
          </a>
          <ul class="nav nav-treeview">
            <!-- ======================================================================= -->
            <li class="nav-header">CHALLAN ENTRY</li>
            <li class="nav-item">
              <a href="challan_entry_for_materials.php" class="nav-link <?= $current_page == 'challan_entry_for_materials.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-boxes"></i>
                <p>Materials</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="challan_entry_for_glass.php" class="nav-link <?= $current_page == 'challan_entry_for_glass.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-window"></i>
                <p>Glass</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="challan_entry_for_site_work.php" class="nav-link <?= $current_page == 'challan_entry_for_site_work.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-cone-striped"></i>
                <p>Site Work</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="challan_entry_for_others.php" class="nav-link <?= $current_page == 'challan_entry_for_others.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-box2"></i>
                <p>Other (Direct)</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="challan_entry_for_scrap.php" class="nav-link <?= $current_page == 'challan_entry_for_scrap.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-recycle"></i>
                <p>Scrap</p>
              </a>
            </li>
            <!-- ======================================================================= -->
            <li class="nav-header">CHALLAN REPORT</li>
            <li class="nav-item">
              <a href="challan_report.php" class="nav-link <?= in_array($current_page, ['challan_details_materials.php', 'challan_details_glass.php', 'challan_details_site_work.php', 'challan_details_others.php', 'challan_details_scrap.php', 'challan_report.php']) ? 'active' : '' ?>">
                <i class="nav-icon bi bi-journal-text"></i>
                <p>Challan Report</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="summary_of_work_done.php" class="nav-link <?= $current_page == 'summary_of_work_done.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-check2-square"></i>
                <p>Summary of Work Done</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="summary_of_work_pending.php" class="nav-link <?= $current_page == 'summary_of_work_pending.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-hourglass-split"></i>
                <p>Summary of Work Pending</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="weight_consumption_report.php" class="nav-link <?= $current_page == 'weight_consumption_report.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-bar-chart-steps"></i>
                <p>Aluminium Consumption Details (Weight)</p>
              </a>
            </li>
          </ul>
        </li>
        <!-- BILLING======================================================================= -->
        <li class="nav-item <?= in_array($current_page, array_merge($bill_entry_pages, $bill_report_pages)) ? 'menu-open active' : '' ?>">
          <a href="#" class="nav-link <?= in_array($current_page, array_merge($bill_entry_pages, $bill_report_pages)) ? 'active' : '' ?>">
            <i class="nav-icon bi bi-receipt text-danger"></i>
            <p>
              BILLING
              <i class="nav-arrow bi bi-chevron-right"></i>
            </p>
          </a>
          <ul class="nav nav-treeview">
            <li class="nav-header">BILLING ENTRY</li>
            <li class="nav-item">
              <a href="wo_bill_entry.php" class="nav-link <?= in_array($current_page, ['wo_bill_entry.php', 'wo_bill_details.php', 'add_order_summary_bill.php']) ? 'active' : '' ?>">
                <i class="nav-icon bi bi-clipboard-plus"></i>
                <p>W.O. Billing Entry</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="direct_bill_entry.php" class="nav-link <?= in_array($current_page, ['direct_bill_entry.php', 'direct_bill_details.php']) ? 'active' : '' ?>">
                <i class="nav-icon bi bi-file-earmark-plus"></i>
                <p>Direct Billing Entry</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="scrap_bill_entry.php" class="nav-link <?= in_array($current_page, ['scrap_bill_entry.php', 'scrap_bill_details.php']) ? 'active' : '' ?>">
                <i class="nav-icon bi bi-recycle"></i>
                <p>Scrap Billing Entry</p>
              </a>
            </li>
            <!-- Billing Report -->
            <li class="nav-header">BILLING REPORT</li>
            <li class="nav-item">
              <a href="bill_register_report.php" class="nav-link <?= $current_page == 'bill_register_report.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-journal-text"></i>
                <p>Bill Register</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="challan_billing_register_report.php" class="nav-link <?= $current_page == 'challan_billing_register_report.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-journals"></i>
                <p>Challan Register</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="summary_of_bill_done_qty.php" class="nav-link <?= $current_page == 'summary_of_bill_done_qty.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-123"></i>
                <p>Summary of Billing Done (Qty)</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="summary_of_bill_done_value.php" class="nav-link <?= $current_page == 'summary_of_bill_done_value.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-currency-rupee"></i>
                <p>Summary of Billing Done (Value)</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="summary_of_bill_pending_value.php" class="nav-link <?= $current_page == 'summary_of_bill_pending_value.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-hourglass-split"></i>
                <p>Summary of Billing Pending (Value)</p>
              </a>
            </li>
          </ul>
        </li>
        <!-- RECEIPT & INVOICE======================================================================= -->
        <li class="nav-item <?= in_array($current_page, $receipt_invoice_pages) ? 'menu-open' : '' ?>">
            <a href="#" class="nav-link">
                <i class="nav-icon bi bi-wallet2 text-danger"></i>
                <p>
                    RECEIPT & INVOICE
                    <i class="nav-arrow bi bi-chevron-right"></i>
                </p>
            </a>
            <ul class="nav nav-treeview">
                <li class="nav-item">
                    <a href="create_money_receipt.php" class="nav-link <?php if ($current_page == 'create_money_receipt.php') {
                                                                            echo 'active';
                                                                        } ?>">
                        <i class="nav-icon bi bi-cash"></i>
                        <p>Create Money Receipt</p>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="create_proforma_invoice.php" class="nav-link <?= in_array($current_page, ['create_proforma_invoice.php', 'update_proforma_invoice.php', 'view_proforma_invoice.php']) ? 'active' : '' ?> ">
                        <i class="nav-icon bi bi-file-earmark-text"></i>
                        <p>Proforma Invoice</p>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="create_gst_receipt_voucher.php" class="nav-link <?= in_array($current_page, ['create_gst_receipt_voucher.php', 'update_gst_receipt_voucher.php', 'view_gst_receipt_voucher.php']) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-receipt-cutoff"></i>
                        <p>GST Receipt Voucher</p>
                    </a>
                </li>
                <li class="nav-item <?= in_array($current_page, $receipt_invoice_report_pages) ? 'menu-open' : '' ?>">
                    <a href="#" class="nav-link <?= in_array($current_page, $receipt_invoice_report_pages) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-folder2-open"></i>
                        <p>
                            Report
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>
                    <ul class="nav nav-treeview">
                        <li class="nav-item">
                            <a href="report_money_receipt.php" class="nav-link <?= in_array($current_page, ['report_money_receipt.php']) ? 'active' : '' ?>">
                                <i class="nav-icon bi bi-cash"></i>
                                <p>Money Receipt Report</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="report_proforma_invoice.php" class="nav-link <?= $current_page == 'report_proforma_invoice.php' ? 'active' : '' ?>">
                                <i class="nav-icon bi bi-file-earmark-text"></i>
                                <p>Proforma Invoice Report</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="report_gst_receipt_voucher.php" class="nav-link <?= $current_page == 'report_gst_receipt_voucher.php' ? 'active' : '' ?>">
                                <i class="nav-icon bi bi-receipt-cutoff"></i>
                                <p>GST Voucher Report</p>
                            </a>
                        </li>

                    </ul>
                </li>
            </ul>
        </li>
        <!-- W.O. PAYMENT DETAILS======================================================================= -->
        <li class="nav-item">
            <a href="work_order_payment_details.php" class="nav-link <?= $current_page == 'work_order_payment_details.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-credit-card-2-front-fill text-danger"></i>
                <p>W.O. PAYMENT DETAILS</p>
            </a>
        </li>
        <!-- ANALYTICS======================================================================= -->
        <li class="nav-item <?= in_array($current_page, $analytics_pages) ? 'menu-open active' : '' ?>">
          <a href="#" class="nav-link <?= in_array($current_page, $analytics_pages) ? 'active' : '' ?>">
            <i class="nav-icon bi bi-graph-up-arrow text-danger"></i>
            <p>
              ANALYTICS
              <i class="nav-arrow bi bi-chevron-right"></i>
            </p>
          </a>
          <ul class="nav nav-treeview">
            <li class="nav-item">
                <a href="work_order_analysis.php" class="nav-link <?= $current_page == 'work_order_analysis.php' ? 'active' : '' ?>">
                  <i class="nav-icon bi bi-bar-chart-line"></i>
                  <p>W. O. Analysis</p>
                </a>
            </li>          
          </ul>
        </li>


        <!-- Security & Access=================================================== -->
        <?php
        // Each Security link shows only with its view permission; the group hides when none do.
        $security_links = array_filter([
            ['security_users.php', 'security_users', 'bi-people', 'Users'],
            ['security_roles.php', 'security_roles', 'bi-person-gear', 'Roles & Permissions'],
            ['security_audit.php', 'security_audit', 'bi-clock-history', 'Audit Log'],
        ], fn($l) => can($l[1], 'view'));
        $security_active = in_array($current_page, array_column($security_links, 0), true);
        ?>
        <?php if ($security_links): ?>
        <li class="nav-item <?= $security_active ? 'menu-open active' : '' ?>">
          <a href="#" class="nav-link <?= $security_active ? 'active' : '' ?>">
            <i class="nav-icon bi bi-shield-lock-fill text-danger"></i>
            <p>
              SECURITY & ACCESS
              <i class="nav-arrow bi bi-chevron-right"></i>
            </p>
          </a>
          <ul class="nav nav-treeview">
            <?php foreach ($security_links as [$file, $module, $icon, $label]): ?>
            <li class="nav-item">
              <a href="<?= $file ?>" class="nav-link <?= $current_page == $file ? 'active' : '' ?>">
                <i class="nav-icon bi <?= $icon ?>"></i>
                <p><?= htmlspecialchars($label) ?></p>
              </a>
            </li>
            <?php endforeach; ?>
          </ul>
        </li>
        <?php endif; ?>
        <!-- MASTER======================================================================= -->
        <li class="nav-item <?= $master_active ? 'menu-open active' : '' ?>">
          <a href="#" class="nav-link <?= $master_active ? 'active' : '' ?>">
            <i class="nav-icon bi bi-gear-fill text-danger"></i>
            <p>
              MASTER
              <i class="nav-arrow bi bi-chevron-right"></i>
            </p>
          </a>
          <ul class="nav nav-treeview">
            <li class="nav-item">
              <a href="company_details_master.php" class="nav-link <?= $current_page == 'company_details_master.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-building"></i>
                <p>Company Details</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="bank_master.php" class="nav-link <?= $current_page == 'bank_master.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-bank"></i>
                <p>Bank Master</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="client_master.php" class="nav-link <?= $current_page == 'client_master.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-person-badge"></i>
                <p>Client</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="site_master.php" class="nav-link <?= $current_page == 'site_master.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-geo-alt"></i>
                <p>Site</p>
              </a>
            </li>
            <li class="nav-header">CHALLAN MASTER </li>
            <li class="nav-item">
              <a href="vehicle_type_master.php" class="nav-link <?= $current_page == 'vehicle_type_master.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-truck-front"></i>
                <p>Vehicle Type</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="vehicle_master.php" class="nav-link <?= $current_page == 'vehicle_master.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-car-front"></i>
                <p>Vehicle Model Reg.</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="glass_type_master.php" class="nav-link <?= $current_page == 'glass_type_master.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-window"></i>
                <p>Glass Type</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="challan_for_master.php" class="nav-link <?= $current_page == 'challan_for_master.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-tag"></i>
                <p>Challan For</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="challan_notes_master.php" class="nav-link <?= $current_page == 'challan_notes_master.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-sticky"></i>
                <p>Challan Footer Notes</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="challan_table_header_master.php" class="nav-link <?= $current_page == 'challan_table_header_master.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-table"></i>
                <p>Challan Table Header</p>
              </a>
            </li>
            <li class="nav-header">BILLING MASTER</li>
            <li class="nav-item">
              <a href="billing_terms_master.php" class="nav-link <?= $current_page == 'billing_terms_master.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-list-check"></i>
                <p>Billing Terms W.O.</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="bill_header_master.php" class="nav-link <?= $current_page == 'bill_header_master.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-card-heading"></i>
                <p>Billing Header</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="bill_footer_master.php" class="nav-link <?= $current_page == 'bill_footer_master.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-card-text"></i>
                <p>Billing Top/Footer</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="bill_advance_master.php" class="nav-link <?= $current_page == 'bill_advance_master.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-cash-coin"></i>
                <p>Billing Advance Master</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="bill_tax_master.php" class="nav-link <?= $current_page == 'bill_tax_master.php' ? 'active' : '' ?>">
                <i class="nav-icon bi bi-percent"></i>
                <p>Billing Tax</p>
              </a>
            </li>
          </ul>
        </li>
        <!-- LOGOUT======================================================================= -->
        <li class="nav-item">
          <a href="logout.php" class="nav-link <?= $current_page == 'logout.php' ? 'active' : '' ?>">
            <i class="nav-icon bi bi-box-arrow-right text-danger"></i>
            <p>LOGOUT</p>
          </a>
        </li>
      </ul>
    </nav>
  </div>
</aside>
<?php echo function_exists('rbac_filter_menu') ? rbac_filter_menu(ob_get_clean()) : ob_get_clean(); ?>
