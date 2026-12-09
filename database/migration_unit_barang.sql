USE `db_peminjaman_barang`;

-- Unit fisik disimpan terpisah dari katalog barang agar tiap kode label stabil.
CREATE TABLE IF NOT EXISTS `barang_unit` (
    `id_unit` INT NOT NULL AUTO_INCREMENT,
    `id_barang` INT NOT NULL,
    `nomor_unit` INT UNSIGNED NOT NULL,
    `kode_unit` VARCHAR(30) NOT NULL,
    `status` ENUM('tersedia', 'menunggu', 'dipinjam', 'nonaktif') NOT NULL DEFAULT 'tersedia',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id_unit`),
    UNIQUE KEY `uq_barang_unit_nomor` (`id_barang`, `nomor_unit`),
    UNIQUE KEY `uq_barang_unit_kode` (`kode_unit`),
    KEY `idx_barang_unit_status` (`id_barang`, `status`),
    CONSTRAINT `fk_barang_unit_barang`
        FOREIGN KEY (`id_barang`) REFERENCES `barang` (`id_barang`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Satu transaksi lama dapat tetap berisi beberapa unit; transaksi baru mengaitkan satu unit.
CREATE TABLE IF NOT EXISTS `peminjaman_unit` (
    `id_peminjaman` INT NOT NULL,
    `id_unit` INT NOT NULL,
    PRIMARY KEY (`id_peminjaman`, `id_unit`),
    KEY `idx_peminjaman_unit_unit` (`id_unit`),
    CONSTRAINT `fk_peminjaman_unit_peminjaman`
        FOREIGN KEY (`id_peminjaman`) REFERENCES `peminjaman` (`id_peminjaman`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_peminjaman_unit_unit`
        FOREIGN KEY (`id_unit`) REFERENCES `barang_unit` (`id_unit`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

DROP PROCEDURE IF EXISTS `migration_seed_barang_unit_v1`;
DELIMITER $$
CREATE PROCEDURE `migration_seed_barang_unit_v1`()
BEGIN
    DECLARE v_done BOOLEAN DEFAULT FALSE;
    DECLARE v_id_barang INT;
    DECLARE v_kode_barang VARCHAR(20);
    DECLARE v_stok INT;
    DECLARE v_dipinjam INT;
    DECLARE v_target INT;
    DECLARE v_existing INT;
    DECLARE v_next INT;
    DECLARE v_is_initial BOOLEAN;
    DECLARE v_id_unit INT;
    DECLARE v_id_peminjaman INT;
    DECLARE v_jumlah INT;
    DECLARE v_linked INT;
    DECLARE v_index INT;

    DECLARE barang_cursor CURSOR FOR
        SELECT b.`id_barang`, b.`kode_barang`, GREATEST(b.`stok`, 0),
               COALESCE(SUM(CASE WHEN p.`status` = 'disetujui' THEN p.`jumlah` ELSE 0 END), 0)
        FROM `barang` AS b
        LEFT JOIN `peminjaman` AS p ON p.`id_barang` = b.`id_barang`
        GROUP BY b.`id_barang`, b.`kode_barang`, b.`stok`
        ORDER BY b.`id_barang`;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = TRUE;

    OPEN barang_cursor;
    barang_loop: LOOP
        FETCH barang_cursor INTO v_id_barang, v_kode_barang, v_stok, v_dipinjam;
        IF v_done THEN
            LEAVE barang_loop;
        END IF;

        SET v_target = v_stok + v_dipinjam;
        SELECT COUNT(*), COALESCE(MAX(`nomor_unit`), 0)
          INTO v_existing, v_next
          FROM `barang_unit`
         WHERE `id_barang` = v_id_barang;
        SET v_is_initial = v_existing = 0;

        WHILE v_existing < v_target DO
            SET v_next = v_next + 1;
            INSERT INTO `barang_unit` (`id_barang`, `nomor_unit`, `kode_unit`, `status`)
            VALUES (
                v_id_barang,
                v_next,
                CONCAT(v_kode_barang, LPAD(v_next, 2, '0')),
                IF(v_is_initial AND v_next > v_stok, 'dipinjam', 'tersedia')
            );
            SET v_existing = v_existing + 1;
        END WHILE;
    END LOOP;
    CLOSE barang_cursor;

    BEGIN
        DECLARE loans_done BOOLEAN DEFAULT FALSE;
        DECLARE loan_cursor CURSOR FOR
            SELECT `id_peminjaman`, `id_barang`, `jumlah`
              FROM `peminjaman`
             WHERE `status` = 'disetujui'
             ORDER BY `id_barang`, `id_peminjaman`;
        DECLARE CONTINUE HANDLER FOR NOT FOUND SET loans_done = TRUE;

        OPEN loan_cursor;
        loans_loop: LOOP
            FETCH loan_cursor INTO v_id_peminjaman, v_id_barang, v_jumlah;
            IF loans_done THEN
                LEAVE loans_loop;
            END IF;

            SELECT COUNT(*) INTO v_linked
              FROM `peminjaman_unit`
             WHERE `id_peminjaman` = v_id_peminjaman;

            SET v_index = v_linked;
            WHILE v_index < v_jumlah DO
                SET v_id_unit = (
                    SELECT u.`id_unit`
                      FROM `barang_unit` AS u
                     WHERE u.`id_barang` = v_id_barang
                       AND u.`status` = 'dipinjam'
                       AND NOT EXISTS (
                           SELECT 1 FROM `peminjaman_unit` AS pu
                           WHERE pu.`id_unit` = u.`id_unit`
                       )
                     ORDER BY u.`nomor_unit`
                     LIMIT 1
                );
                IF v_id_unit IS NULL THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Unit aktif lama tidak dapat dipetakan; migration dihentikan tanpa menghapus riwayat.';
                END IF;
                INSERT INTO `peminjaman_unit` (`id_peminjaman`, `id_unit`)
                VALUES (v_id_peminjaman, v_id_unit);
                SET v_index = v_index + 1;
            END WHILE;
        END LOOP;
        CLOSE loan_cursor;
    END;
END$$
DELIMITER ;

CALL `migration_seed_barang_unit_v1`();
DROP PROCEDURE `migration_seed_barang_unit_v1`;

-- Pastikan unit yang dipilih masih tersedia saat transaksi unit dibuat.
DROP TRIGGER IF EXISTS `trg_peminjaman_unit_bi`;
DROP TRIGGER IF EXISTS `trg_peminjaman_unit_ai`;
DELIMITER $$
CREATE TRIGGER `trg_peminjaman_unit_bi`
BEFORE INSERT ON `peminjaman_unit`
FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(20);
    DECLARE v_barang_peminjaman INT;
    DECLARE v_barang_unit INT;
    DECLARE v_jumlah INT;
    DECLARE v_terhubung INT;

    SELECT `status`, `id_barang`, `jumlah`
      INTO v_status, v_barang_peminjaman, v_jumlah
      FROM `peminjaman`
     WHERE `id_peminjaman` = NEW.`id_peminjaman`;
    SELECT `id_barang` INTO v_barang_unit
      FROM `barang_unit`
     WHERE `id_unit` = NEW.`id_unit`;
    SELECT COUNT(*) INTO v_terhubung
      FROM `peminjaman_unit`
     WHERE `id_peminjaman` = NEW.`id_peminjaman`;

    IF v_status <> 'menunggu' OR v_barang_peminjaman <> v_barang_unit OR v_terhubung >= v_jumlah THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Unit tidak sesuai dengan pengajuan yang menunggu.';
    END IF;
END$$

CREATE TRIGGER `trg_peminjaman_unit_ai`
AFTER INSERT ON `peminjaman_unit`
FOR EACH ROW
BEGIN
    UPDATE `barang_unit`
       SET `status` = 'menunggu'
     WHERE `id_unit` = NEW.`id_unit`
       AND `status` = 'tersedia';

    IF ROW_COUNT() <> 1 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Kode unit sudah dipesan atau dipinjam.';
    END IF;
END$$

-- Persetujuan wajib memiliki alokasi tepat satu unit per jumlah transaksi.
DROP TRIGGER IF EXISTS `trg_peminjaman_unit_bu`;
CREATE TRIGGER `trg_peminjaman_unit_bu`
BEFORE UPDATE ON `peminjaman`
FOR EACH ROW
BEGIN
    DECLARE v_unit_count INT;
    DECLARE v_valid_count INT;

    IF OLD.`status` = 'menunggu' AND NEW.`status` = 'disetujui' THEN
        SELECT COUNT(*),
               COALESCE(SUM(u.`id_barang` = NEW.`id_barang` AND u.`status` = 'menunggu'), 0)
          INTO v_unit_count, v_valid_count
          FROM `peminjaman_unit` AS pu
          JOIN `barang_unit` AS u ON u.`id_unit` = pu.`id_unit`
         WHERE pu.`id_peminjaman` = NEW.`id_peminjaman`;

        IF v_unit_count <> NEW.`jumlah` OR v_valid_count <> NEW.`jumlah` THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Pengajuan lama belum memiliki alokasi unit yang valid; tolak dan ajukan ulang.';
        END IF;
    END IF;
END$$

DROP TRIGGER IF EXISTS `trg_peminjaman_unit_au`;
CREATE TRIGGER `trg_peminjaman_unit_au`
AFTER UPDATE ON `peminjaman`
FOR EACH ROW
BEGIN
    IF OLD.`status` <> NEW.`status` THEN
        IF NEW.`status` = 'disetujui' THEN
            UPDATE `barang_unit` AS u
            JOIN `peminjaman_unit` AS pu ON pu.`id_unit` = u.`id_unit`
               SET u.`status` = 'dipinjam'
             WHERE pu.`id_peminjaman` = NEW.`id_peminjaman`
               AND u.`status` = 'menunggu';
        ELSEIF NEW.`status` IN ('ditolak', 'dikembalikan') THEN
            UPDATE `barang_unit` AS u
            JOIN `peminjaman_unit` AS pu ON pu.`id_unit` = u.`id_unit`
               SET u.`status` = 'tersedia'
             WHERE pu.`id_peminjaman` = NEW.`id_peminjaman`
               AND u.`status` IN ('menunggu', 'dipinjam');
        END IF;
    END IF;
END$$
DELIMITER ;
