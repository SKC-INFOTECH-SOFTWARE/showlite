-- Scrap bill: the item description is editable on the bill (pre-filled from the SCRAP challan type,
-- e.g. "ALUMINIUM SCRAP"), so each bill keeps its own wording.
ALTER TABLE `scrap_bills`
  ADD COLUMN `description` varchar(200) NOT NULL DEFAULT 'SCRAP' AFTER `client_id`;
