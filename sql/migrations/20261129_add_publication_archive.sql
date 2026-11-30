
ALTER TABLE `publication`
  ADD COLUMN IF NOT EXISTS `archived_at` datetime DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `archived_by` varchar(20) DEFAULT NULL,
  ADD KEY IF NOT EXISTS `idx_publication_archived_at` (`archived_at`);

CREATE TABLE IF NOT EXISTS `archive_log` (
  `log_id` int(11) NOT NULL AUTO_INCREMENT,
  `pub_id` varchar(20) NOT NULL,
  `action` enum('Archived','Restored') NOT NULL,
  `libstaff_id` varchar(20) DEFAULT NULL,
  `logged_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`log_id`),
  KEY `idx_archive_log_pub` (`pub_id`),
  KEY `idx_archive_log_libstaff` (`libstaff_id`),
  CONSTRAINT `fk_archive_log_publication` FOREIGN KEY (`pub_id`) REFERENCES `publication` (`pub_id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_archive_log_libstaff` FOREIGN KEY (`libstaff_id`) REFERENCES `library_staff` (`libstaff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

DELIMITER $$

DROP TRIGGER IF EXISTS `trg_publication_archive_log`$$

CREATE TRIGGER `trg_publication_archive_log` AFTER UPDATE ON `publication`
FOR EACH ROW
BEGIN
  IF OLD.`archived_at` IS NULL AND NEW.`archived_at` IS NOT NULL THEN
    INSERT INTO `archive_log` (`pub_id`, `action`, `libstaff_id`)
      VALUES (NEW.`pub_id`, 'Archived', NEW.`archived_by`);
  ELSEIF OLD.`archived_at` IS NOT NULL AND NEW.`archived_at` IS NULL THEN
    INSERT INTO `archive_log` (`pub_id`, `action`, `libstaff_id`)
      VALUES (NEW.`pub_id`, 'Restored', @archive_staff_id);
  END IF;
END$$

DELIMITER ;
