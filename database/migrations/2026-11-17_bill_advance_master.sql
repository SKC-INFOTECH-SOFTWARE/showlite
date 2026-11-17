-- Billing Advance Master: the wordings offered for the Advance description on a W.O. bill.
-- The bill keeps a COPY of the wording (bill_entries.advance_description), never an id, so editing or
-- deleting a row here never changes an existing bill. Descriptions are unique (case-insensitive collation).
CREATE TABLE IF NOT EXISTS `bill_advance_master` (
  `bill_advance_id` int(11) NOT NULL AUTO_INCREMENT,
  `advance_description` varchar(255) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`bill_advance_id`),
  UNIQUE KEY `uq_bill_advance_description` (`advance_description`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
