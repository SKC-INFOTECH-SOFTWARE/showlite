-- Scrap Bill: one bill merges the Kg of one or more SCRAP challans into a single line
-- (HSN, quantity, rate, value). Standalone like a direct bill -- not linked to payment/invoice.
-- Bill number SCP/G/yy-yy/nnn is its own series, counted from this table.
-- Customer = client_master, Ship-To = site_master, Bank = bank_master (all read live, nothing copied).
CREATE TABLE IF NOT EXISTS `scrap_bills` (
  `scrap_bill_id` int(11) NOT NULL AUTO_INCREMENT,
  `bill_no` varchar(50) NOT NULL,
  `bill_date` date NOT NULL,
  `client_id` int(11) NOT NULL,
  `site_id` int(11) DEFAULT NULL,
  `hsn_code` varchar(10) NOT NULL,
  `quantity` decimal(12,3) NOT NULL,
  `unit_rate` decimal(12,2) NOT NULL,
  `taxable_value` decimal(14,2) NOT NULL,
  `cgst_value` decimal(14,2) NOT NULL DEFAULT 0.00,
  `sgst_value` decimal(14,2) NOT NULL DEFAULT 0.00,
  `igst_value` decimal(14,2) NOT NULL DEFAULT 0.00,
  `way_bill_no` varchar(50) DEFAULT NULL,
  `vehicle_text` varchar(100) DEFAULT NULL,
  `bank_master_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`scrap_bill_id`),
  UNIQUE KEY `uq_scrap_bill_no` (`bill_no`),
  KEY `idx_scrap_bill_client` (`client_id`),
  KEY `idx_scrap_bill_date` (`bill_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- The challans merged into a bill. A challan can be on only ONE bill (unique challan_id).
CREATE TABLE IF NOT EXISTS `scrap_bill_challans` (
  `scrap_bill_challan_id` int(11) NOT NULL AUTO_INCREMENT,
  `scrap_bill_id` int(11) NOT NULL,
  `challan_id` int(11) NOT NULL,
  `challan_no` varchar(50) NOT NULL,
  `challan_date` date DEFAULT NULL,
  `challan_kg` decimal(12,3) NOT NULL DEFAULT 0.000,
  PRIMARY KEY (`scrap_bill_challan_id`),
  UNIQUE KEY `uq_scrap_bill_challan` (`challan_id`),
  KEY `idx_scrap_bill_challans_bill` (`scrap_bill_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
