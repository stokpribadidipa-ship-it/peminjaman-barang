-- Idempotent migration for barcode inventory
SET @has_barcode = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'barang' AND COLUMN_NAME = 'barcode'
);
SET @sql_add_barcode = IF(@has_barcode = 0,
  'ALTER TABLE barang ADD COLUMN barcode VARCHAR(30) NULL AFTER kode_barang',
  'SELECT 1');
PREPARE stmt FROM @sql_add_barcode;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

UPDATE barang SET barcode = kode_barang WHERE barcode IS NULL OR barcode = '';

SET @has_unique = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'barang'
    AND INDEX_NAME = 'uq_barang_barcode'
);
SET @sql_unique = IF(@has_unique = 0,
  'ALTER TABLE barang ADD UNIQUE uq_barang_barcode (barcode)',
  'SELECT 1');
PREPARE stmt FROM @sql_unique;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

DROP TRIGGER IF EXISTS trg_barang_bi_barcode;
DELIMITER $$
CREATE TRIGGER trg_barang_bi_barcode BEFORE INSERT ON barang
FOR EACH ROW
BEGIN
  IF NEW.barcode IS NULL OR NEW.barcode = '' THEN
    SET NEW.barcode = NEW.kode_barang;
  END IF;
END$$
DELIMITER ;
