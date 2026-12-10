-- Venezia Portal database (for XAMPP / MariaDB)
-- Import this once in phpMyAdmin.
CREATE DATABASE IF NOT EXISTS venezia CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE venezia;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','guard','homeowner','tenant') NOT NULL,
  block_lot VARCHAR(60) NOT NULL DEFAULT '',
  status ENUM('pending','active','blocked','rejected','inactive') NOT NULL DEFAULT 'pending',
  owner_name VARCHAR(120) NULL,
  phone VARCHAR(30) NULL,
  note VARCHAR(120) NULL,
  photo MEDIUMTEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE registration_proofs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  file_name VARCHAR(255) NOT NULL,
  file_path VARCHAR(255) NOT NULL,
  file_type VARCHAR(100) NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE amenities (
  id VARCHAR(30) PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  blurb VARCHAR(255) NOT NULL DEFAULT '',
  photo MEDIUMTEXT NULL,
  fee_type ENUM('per_hour','per_guest','free') NOT NULL,
  member_rate DECIMAL(10,2) NOT NULL DEFAULT 0,
  guest_rate DECIMAL(10,2) NOT NULL DEFAULT 0,
  rental_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
  needs_approval TINYINT(1) NOT NULL DEFAULT 1,
  residents_only TINYINT(1) NOT NULL DEFAULT 0,
  capacity INT NOT NULL,
  max_hours INT NULL,
  status ENUM('open','maintenance','inactive') NOT NULL DEFAULT 'open'
) ENGINE=InnoDB;

CREATE TABLE bookings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  amenity_id VARCHAR(30) NOT NULL,
  booking_date DATE NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  mode ENUM('open','rental') NULL,
  residents INT NOT NULL DEFAULT 1,
  guests INT NOT NULL DEFAULT 0,
  notes TEXT NULL,
  fee DECIMAL(10,2) NOT NULL DEFAULT 0,
  status ENUM('pending','approved','declined') NOT NULL DEFAULT 'pending',
  archived TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (amenity_id) REFERENCES amenities(id)
) ENGINE=InnoDB;

CREATE TABLE reschedule_requests (
  id INT AUTO_INCREMENT PRIMARY KEY,
  booking_id INT NOT NULL,
  new_date DATE NOT NULL,
  new_start TIME NOT NULL,
  new_end TIME NOT NULL,
  reason TEXT NULL,
  status ENUM('pending','approved','declined','withdrawn') NOT NULL DEFAULT 'pending',
  admin_note TEXT NULL,
  requested_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE payments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  booking_id INT NULL,
  amount DECIMAL(10,2) NOT NULL,
  method VARCHAR(40) NOT NULL,
  reference_no VARCHAR(80) NOT NULL,
  status ENUM('pending','matched','acknowledged','voided') NOT NULL DEFAULT 'pending',
  paid_on DATE NOT NULL,
  proof_path VARCHAR(255) NULL,
  manual_ack TINYINT(1) NOT NULL DEFAULT 0,
  void_reason TEXT NULL,
  archived TINYINT(1) NOT NULL DEFAULT 0,
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (booking_id) REFERENCES bookings(id)
) ENGINE=InnoDB;

CREATE TABLE payment_months (
  payment_id INT NOT NULL,
  dues_year SMALLINT NOT NULL,
  dues_month TINYINT NOT NULL,            -- 1 = January
  PRIMARY KEY (payment_id, dues_year, dues_month),
  FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE dues_ledger (
  user_id INT NOT NULL,
  dues_year SMALLINT NOT NULL,
  dues_month TINYINT NOT NULL,            -- 1 = January
  status ENUM('paid','unpaid','pending','notdue') NOT NULL DEFAULT 'notdue',
  PRIMARY KEY (user_id, dues_year, dues_month),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE bank_records (               -- demo list used to match references
  reference_no VARCHAR(80) PRIMARY KEY,
  amount DECIMAL(10,2) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE concerns (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  category ENUM('noise','maintenance','security','billing') NOT NULL,
  subject VARCHAR(160) NOT NULL,
  description TEXT NOT NULL,
  status ENUM('open','resolved') NOT NULL DEFAULT 'open',
  reported_on DATE NOT NULL,
  archived TINYINT(1) NOT NULL DEFAULT 0,
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE visitors (
  id INT AUTO_INCREMENT PRIMARY KEY,
  guard_id INT NOT NULL,
  host_id INT NOT NULL,
  name VARCHAR(120) NOT NULL,
  purpose VARCHAR(60) NULL,
  plate VARCHAR(30) NULL,
  visit_date DATE NOT NULL,
  time_in TIME NOT NULL,
  time_out TIME NULL,
  archived TINYINT(1) NOT NULL DEFAULT 0,
  FOREIGN KEY (guard_id) REFERENCES users(id),
  FOREIGN KEY (host_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE announcements (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(160) NOT NULL,
  category VARCHAR(40) NOT NULL,
  audience ENUM('all','homeowners','tenants') NOT NULL DEFAULT 'all',
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  body TEXT NOT NULL,
  poster MEDIUMTEXT NULL,
  archived TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE notifications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  title VARCHAR(160) NOT NULL,
  body TEXT NOT NULL,
  page VARCHAR(40) NULL,
  page_filter VARCHAR(40) NULL,
  chat_with VARCHAR(40) NULL,
  chat_key VARCHAR(60) NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE chat_messages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  chat_key VARCHAR(60) NOT NULL,
  sender_id INT NOT NULL,
  body VARCHAR(500) NOT NULL,
  sent_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (chat_key),
  FOREIGN KEY (sender_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE chat_reads (
  user_id INT NOT NULL,
  chat_key VARCHAR(60) NOT NULL,
  read_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, chat_key),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- Starter data (sample accounts, password: venezia123) ----------
INSERT INTO users (id, name, email, password_hash, role, block_lot, status, owner_name, note) VALUES
 (1,'Roberto Villanueva','admin@venezia.com','$2y$10$Ig/DBqPdnCAISIYMiXyVA.JRukUCj5RrIZ1W2arGRxDRFH8TiSHoy','admin','','active',NULL,'HOA President'),
 (2,'Carmen Reyes','vp@venezia.com','$2y$10$Ig/DBqPdnCAISIYMiXyVA.JRukUCj5RrIZ1W2arGRxDRFH8TiSHoy','admin','','active',NULL,'HOA Vice President'),
 (3,'Mario Dela Cruz','guard@venezia.com','$2y$10$Ig/DBqPdnCAISIYMiXyVA.JRukUCj5RrIZ1W2arGRxDRFH8TiSHoy','guard','','active',NULL,'Contractual guard'),
 (4,'Maria Santos','maria@example.com','$2y$10$Ig/DBqPdnCAISIYMiXyVA.JRukUCj5RrIZ1W2arGRxDRFH8TiSHoy','homeowner','Block 12, Lot 4','active',NULL,NULL),
 (5,'Jose Rivera','jose@example.com','$2y$10$Ig/DBqPdnCAISIYMiXyVA.JRukUCj5RrIZ1W2arGRxDRFH8TiSHoy','homeowner','Block 8, Lot 2','active',NULL,NULL),
 (6,'Alex Francisco','alex@example.com','$2y$10$Ig/DBqPdnCAISIYMiXyVA.JRukUCj5RrIZ1W2arGRxDRFH8TiSHoy','homeowner','Block 5, Lot 20','active',NULL,NULL),
 (7,'Linda Cruz','linda@example.com','$2y$10$Ig/DBqPdnCAISIYMiXyVA.JRukUCj5RrIZ1W2arGRxDRFH8TiSHoy','homeowner','Block 3, Lot 12','active',NULL,NULL),
 (8,'Paolo Santos','paolo@example.com','$2y$10$Ig/DBqPdnCAISIYMiXyVA.JRukUCj5RrIZ1W2arGRxDRFH8TiSHoy','tenant','Block 12, Lot 4','active','Maria Santos',NULL),
 (9,'Ana Lopez','ana@example.com','$2y$10$Ig/DBqPdnCAISIYMiXyVA.JRukUCj5RrIZ1W2arGRxDRFH8TiSHoy','homeowner','Block 2, Lot 15','pending',NULL,NULL),
 (10,'Ramon Perez','ramon@example.com','$2y$10$Ig/DBqPdnCAISIYMiXyVA.JRukUCj5RrIZ1W2arGRxDRFH8TiSHoy','tenant','Block 7, Lot 8','pending','Jose Rivera',NULL);

INSERT INTO amenities (id,name,blurb,fee_type,member_rate,guest_rate,rental_fee,needs_approval,residents_only,capacity,max_hours) VALUES
 ('court','Basketball Court','Covered court for pick-up games and tournaments.','per_hour',100,200,0,1,0,30,NULL),
 ('pool','Swimming Pool','Join open swim with other residents, or rent the whole pool for your group.','per_guest',150,200,4000,1,0,30,NULL),
 ('tennis','Table Tennis','Free table in the clubhouse, residents only.','free',0,0,0,0,1,4,NULL),
 ('events','Events Area','Clubhouse hall for parties and community events.','per_hour',300,600,0,1,0,80,8);

INSERT INTO bank_records (reference_no, amount) VALUES
 ('REF-2026-001',1000),('REF-2026-002',1000),('REF-2026-003',2000),('REF-2026-010',1000),('REF-2026-011',1000),
 ('REF-2026-020',2000),('CHK-554120',3000),('REF-2026-030',200),('REF-2026-031',200),('REF-2026-032',600),
 ('REF-2026-033',600),('REF-2026-034',750),('REF-2026-035',850),('REF-2026-036',1200),('REF-2026-037',4000);
