UPDATE library_staff ls
JOIN user u ON u.user_id = ls.user_id
SET ls.username = LOWER(REGEXP_REPLACE(CONCAT(COALESCE(u.user_fname, ''), COALESCE(u.user_lname, '')), '[^A-Za-z0-9]', ''))
WHERE ls.username IS NULL OR ls.username = '';

ALTER TABLE library_staff
  MODIFY COLUMN username varchar(50) NOT NULL,
  ADD UNIQUE KEY uq_libstaff_username (username);

UPDATE publication
SET archived_by = NULL
WHERE archived_by IS NOT NULL
  AND archived_by NOT IN (SELECT libstaff_id FROM library_staff);

ALTER TABLE publication
  ADD CONSTRAINT fk_publication_archived_by FOREIGN KEY (archived_by)
  REFERENCES library_staff (libstaff_id) ON UPDATE CASCADE ON DELETE SET NULL;

ALTER TABLE periodicals
  CHANGE COLUMN peridodic_type periodic_type varchar(100) NOT NULL;
