-- Add optional image path to inventory items.
SET @has_gambar = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'barang'
      AND COLUMN_NAME = 'gambar'
);

SET @sql_add_gambar = IF(
    @has_gambar = 0,
    'ALTER TABLE barang ADD COLUMN gambar VARCHAR(255) NULL AFTER kode_barang',
    'SELECT 1'
);

PREPARE stmt FROM @sql_add_gambar;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
