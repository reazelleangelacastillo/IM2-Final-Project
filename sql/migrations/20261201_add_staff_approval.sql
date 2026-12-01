ALTER TABLE `library_staff`
  ADD COLUMN IF NOT EXISTS `approval_status` enum('Pending','Approved') NOT NULL DEFAULT 'Approved';
