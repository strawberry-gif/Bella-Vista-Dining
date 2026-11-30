


























SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS restaurant_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE restaurant_db;

CREATE TABLE IF NOT EXISTS users (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  first_name     VARCHAR(60)   DEFAULT NULL,
  last_name      VARCHAR(60)   DEFAULT NULL,
  name           VARCHAR(100)  NOT NULL,
  email          VARCHAR(150)  NOT NULL,
  contact_number VARCHAR(20)   DEFAULT NULL,
  username       VARCHAR(60)   DEFAULT NULL,
  password       VARCHAR(255)  NOT NULL,
  role           ENUM('customer','staff','kitchen','manager','admin') NOT NULL DEFAULT 'customer',
  is_active      TINYINT(1)    NOT NULL DEFAULT 1,
  theme_preference ENUM('dark','light') NOT NULL DEFAULT 'light',
  password_changed_at DATETIME   DEFAULT NULL,
  created_at     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,

  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_username (username),
  KEY        idx_users_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tables (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  table_number  VARCHAR(20)      NOT NULL,
  table_type    ENUM('standard','family','vip') NOT NULL DEFAULT 'standard',
  capacity      TINYINT UNSIGNED NOT NULL,
  status        ENUM('available','reserved','occupied','cleaning') NOT NULL DEFAULT 'available',
  position_x    DECIMAL(5,2)     NOT NULL DEFAULT 0.00,
  position_y    DECIMAL(5,2)     NOT NULL DEFAULT 0.00,
  is_active     TINYINT(1)       NOT NULL DEFAULT 1,
  qr_token      CHAR(32)         DEFAULT NULL,
  created_at    TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,

  UNIQUE KEY uq_tables_number (table_number),
  UNIQUE KEY uq_tables_qr_token (qr_token),
  KEY        idx_tables_status (status),
  KEY        idx_tables_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reservations (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id           INT UNSIGNED     NOT NULL,
  table_id          INT UNSIGNED     NOT NULL,
  reservation_date  DATE             NOT NULL,
  reservation_time  TIME             NOT NULL,
  reservation_end   TIME             NOT NULL,
  guest_count       TINYINT UNSIGNED NOT NULL,
  reservation_fee   DECIMAL(10,2)    NOT NULL DEFAULT 0.00,
  special_requests  VARCHAR(500)     DEFAULT NULL,
  fee_forfeited     TINYINT(1)       NOT NULL DEFAULT 0,
  terms_accepted_at DATETIME         DEFAULT NULL,
  payment_method    ENUM('online_downpayment','online_full','onsite_cash','onsite_card') DEFAULT NULL,
  status            ENUM('pending','confirmed','checked_in','completed',
                         'cancelled','rejected','no_show')
                    NOT NULL DEFAULT 'pending',
  qr_code           CHAR(32)         NOT NULL,
  created_at        TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP
                                     ON UPDATE CURRENT_TIMESTAMP,

  UNIQUE KEY uq_reservations_qr (qr_code),
  KEY idx_reservations_slot        (table_id, reservation_date, reservation_time, reservation_end),
  KEY idx_reservations_date_status (reservation_date, status),
  KEY idx_reservations_user        (user_id),

  CONSTRAINT fk_reservations_user
    FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE RESTRICT ON UPDATE CASCADE,

  CONSTRAINT fk_reservations_table
    FOREIGN KEY (table_id) REFERENCES tables(id)
    ON DELETE RESTRICT ON UPDATE CASCADE,

  CONSTRAINT chk_reservations_guest_count
    CHECK (guest_count >= 1),

  CONSTRAINT chk_reservations_time_order
    CHECK (reservation_end > reservation_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reservation_logs (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reservation_id  INT UNSIGNED NOT NULL,
  action          VARCHAR(50)  NOT NULL,
  performed_by    INT UNSIGNED DEFAULT NULL,
  notes           VARCHAR(255) DEFAULT NULL,
  created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

  KEY idx_rlogs_reservation (reservation_id),
  KEY idx_rlogs_created     (created_at),

  CONSTRAINT fk_rlogs_reservation
    FOREIGN KEY (reservation_id) REFERENCES reservations(id)
    ON DELETE CASCADE ON UPDATE CASCADE,

  CONSTRAINT fk_rlogs_user
    FOREIGN KEY (performed_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS activity_logs (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED DEFAULT NULL,
  action      VARCHAR(100) NOT NULL,
  details     VARCHAR(255) DEFAULT NULL,
  created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

  KEY idx_activity_user    (user_id),
  KEY idx_activity_created (created_at),

  CONSTRAINT fk_activity_user
    FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS menu_items (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name         VARCHAR(120)   NOT NULL,
  description  TEXT,
  price        DECIMAL(10,2)  NOT NULL,
  category     VARCHAR(50)    NOT NULL,
  image        VARCHAR(255)   DEFAULT NULL,
  status       ENUM('available','unavailable') NOT NULL DEFAULT 'available',
  created_at   TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP,

  KEY idx_menu_category (category),
  KEY idx_menu_status   (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;




CREATE TABLE IF NOT EXISTS menu_categories (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(50)  NOT NULL,
  sort_order  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uq_menu_categories_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orders (
  id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reservation_id       INT UNSIGNED  NOT NULL,
  user_id              INT UNSIGNED  NOT NULL,
  status               ENUM('pending','preparing','ready','served','cancelled') NOT NULL DEFAULT 'pending',
  special_instructions VARCHAR(300)  DEFAULT NULL,
  subtotal             DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  status_changed_by    INT UNSIGNED  DEFAULT NULL,
  status_changed_at    DATETIME      DEFAULT NULL,
  created_at           TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  KEY idx_orders_reservation (reservation_id),
  KEY idx_orders_status      (status, created_at),
  KEY idx_orders_user        (user_id),

  CONSTRAINT fk_orders_reservation FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_orders_user        FOREIGN KEY (user_id)        REFERENCES users(id)        ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_orders_changed_by  FOREIGN KEY (status_changed_by) REFERENCES users(id)     ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_items (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id      INT UNSIGNED  NOT NULL,
  menu_item_id  INT UNSIGNED  DEFAULT NULL,
  item_name     VARCHAR(120)  NOT NULL,
  unit_price    DECIMAL(10,2) NOT NULL,
  quantity      SMALLINT UNSIGNED NOT NULL,
  line_total    DECIMAL(10,2) NOT NULL,

  KEY idx_order_items_order (order_id),
  KEY idx_order_items_menu  (menu_item_id),

  CONSTRAINT fk_order_items_order FOREIGN KEY (order_id)     REFERENCES orders(id)     ON DELETE CASCADE  ON UPDATE CASCADE,
  CONSTRAINT fk_order_items_menu  FOREIGN KEY (menu_item_id) REFERENCES menu_items(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT chk_order_items_qty  CHECK (quantity >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_status_history (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id     INT UNSIGNED NOT NULL,
  from_status  VARCHAR(20)  DEFAULT NULL,
  to_status    VARCHAR(20)  NOT NULL,
  changed_by   INT UNSIGNED DEFAULT NULL,
  created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

  KEY idx_osh_order (order_id, created_at),

  CONSTRAINT fk_osh_order FOREIGN KEY (order_id)   REFERENCES orders(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_osh_user  FOREIGN KEY (changed_by) REFERENCES users(id)  ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ingredients (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(100)  NOT NULL,
  unit        VARCHAR(20)   NOT NULL,
  quantity    DECIMAL(12,3) NOT NULL DEFAULT 0.000,
  min_stock   DECIMAL(12,3) NOT NULL DEFAULT 0.000,
  is_active   TINYINT(1)    NOT NULL DEFAULT 1,
  created_at  TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  UNIQUE KEY uq_ingredients_name (name),
  CONSTRAINT chk_ingredients_qty CHECK (quantity >= 0),
  CONSTRAINT chk_ingredients_min CHECK (min_stock >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_movements (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ingredient_id   INT UNSIGNED  NOT NULL,
  change_qty      DECIMAL(12,3) NOT NULL,
  quantity_after  DECIMAL(12,3) NOT NULL,
  reason          VARCHAR(20)   NOT NULL,   
  note            VARCHAR(255)  DEFAULT NULL,
  order_id        INT UNSIGNED  DEFAULT NULL,
  user_id         INT UNSIGNED  DEFAULT NULL,
  created_at      TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,

  KEY idx_stock_mov_ingredient (ingredient_id, created_at),
  KEY idx_stock_mov_order      (order_id, reason),

  CONSTRAINT fk_stock_mov_ingredient FOREIGN KEY (ingredient_id) REFERENCES ingredients(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_stock_mov_order      FOREIGN KEY (order_id)      REFERENCES orders(id)      ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_stock_mov_user       FOREIGN KEY (user_id)       REFERENCES users(id)       ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



CREATE TABLE IF NOT EXISTS menu_item_ingredients (
  menu_item_id     INT UNSIGNED  NOT NULL,
  ingredient_id    INT UNSIGNED  NOT NULL,
  qty_per_serving  DECIMAL(12,3) NOT NULL,

  PRIMARY KEY (menu_item_id, ingredient_id),
  KEY idx_mii_ingredient (ingredient_id),

  CONSTRAINT fk_mii_menu       FOREIGN KEY (menu_item_id)  REFERENCES menu_items(id)  ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_mii_ingredient FOREIGN KEY (ingredient_id) REFERENCES ingredients(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT chk_mii_qty CHECK (qty_per_serving > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reservation_id  INT UNSIGNED  NOT NULL,
  user_id         INT UNSIGNED  NOT NULL,
  method          ENUM('online_downpayment','online_full','onsite_cash','onsite_card') NOT NULL,
  amount          DECIMAL(10,2) NOT NULL,
  status          ENUM('pending','pending_verification','paid','failed','refund_due','refunded') NOT NULL DEFAULT 'pending',
  reference       VARCHAR(60)   DEFAULT NULL,
  verified_by     INT UNSIGNED  DEFAULT NULL,
  verified_at     DATETIME      DEFAULT NULL,
  created_at      TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,

  KEY idx_payments_reservation (reservation_id),
  KEY idx_payments_status      (status, created_at),

  CONSTRAINT fk_payments_reservation FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_payments_user        FOREIGN KEY (user_id)        REFERENCES users(id)        ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_payments_verified_by FOREIGN KEY (verified_by)    REFERENCES users(id)        ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT chk_payments_amount     CHECK (amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  setting_key    VARCHAR(50)  NOT NULL,
  setting_value  VARCHAR(100) NOT NULL,
  updated_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
                              ON UPDATE CURRENT_TIMESTAMP,

  UNIQUE KEY uq_settings_key (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS contact_messages (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED DEFAULT NULL,
  name        VARCHAR(100) NOT NULL,
  email       VARCHAR(150) NOT NULL,
  subject     VARCHAR(200) NOT NULL,
  message     TEXT         NOT NULL,
  status      ENUM('new','read','replied') NOT NULL DEFAULT 'new',
  created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

  KEY idx_contact_status  (status),
  KEY idx_contact_created (created_at),
  KEY idx_contact_user    (user_id),

  CONSTRAINT fk_contact_user
    FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shifts (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  shift_date  DATE         NOT NULL,
  start_time  TIME         NOT NULL,
  end_time    TIME         NOT NULL,
  notes       VARCHAR(255) DEFAULT NULL,
  created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

  KEY idx_shifts_user (user_id),
  KEY idx_shifts_date (shift_date),

  CONSTRAINT fk_shifts_user
    FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE CASCADE ON UPDATE CASCADE,

  CONSTRAINT chk_shifts_time_order CHECK (end_time > start_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;












CREATE TABLE IF NOT EXISTS conversations (
  id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kind               ENUM('customer','internal','direct') NOT NULL DEFAULT 'customer',
  subject            VARCHAR(200)  NOT NULL,
  customer_id        INT UNSIGNED  DEFAULT NULL,
  assigned_staff_id  INT UNSIGNED  DEFAULT NULL,
  participant_one_id INT UNSIGNED  DEFAULT NULL,
  participant_two_id INT UNSIGNED  DEFAULT NULL,
  audience           ENUM('staff','admin','manager','kitchen') NOT NULL DEFAULT 'staff',
  status             ENUM('open','waiting','resolved','archived') NOT NULL DEFAULT 'open',
  reservation_id     INT UNSIGNED  DEFAULT NULL,
  escalated          TINYINT(1)    NOT NULL DEFAULT 0,
  created_by         INT UNSIGNED  DEFAULT NULL,
  legacy_contact_id  INT UNSIGNED  DEFAULT NULL,
  last_message_at    TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at         TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,

  UNIQUE KEY uq_conv_legacy (legacy_contact_id),
  KEY idx_conv_customer (customer_id, last_message_at),
  KEY idx_conv_staff    (assigned_staff_id, last_message_at),
  KEY idx_conv_status   (status, audience, last_message_at),
  KEY idx_conv_res      (reservation_id),
  KEY idx_conv_direct   (participant_one_id, participant_two_id),

  CONSTRAINT fk_conv_customer FOREIGN KEY (customer_id)       REFERENCES users(id)        ON DELETE CASCADE  ON UPDATE CASCADE,
  CONSTRAINT fk_conv_staff    FOREIGN KEY (assigned_staff_id) REFERENCES users(id)        ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_conv_p1       FOREIGN KEY (participant_one_id) REFERENCES users(id)       ON DELETE CASCADE  ON UPDATE CASCADE,
  CONSTRAINT fk_conv_p2       FOREIGN KEY (participant_two_id) REFERENCES users(id)       ON DELETE CASCADE  ON UPDATE CASCADE,
  CONSTRAINT fk_conv_creator  FOREIGN KEY (created_by)        REFERENCES users(id)        ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_conv_res      FOREIGN KEY (reservation_id)    REFERENCES reservations(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS messages (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  conversation_id  INT UNSIGNED NOT NULL,
  sender_id        INT UNSIGNED DEFAULT NULL,
  sender_role      ENUM('customer','staff','admin','manager','kitchen','system') NOT NULL,
  body             TEXT         NOT NULL,
  created_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

  KEY idx_msg_conv   (conversation_id, id),
  KEY idx_msg_sender (sender_id, created_at),

  CONSTRAINT fk_msg_conv   FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE  ON UPDATE CASCADE,
  CONSTRAINT fk_msg_sender FOREIGN KEY (sender_id)       REFERENCES users(id)         ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS conversation_reads (
  conversation_id       INT UNSIGNED NOT NULL,
  user_id               INT UNSIGNED NOT NULL,
  last_read_message_id  INT UNSIGNED NOT NULL DEFAULT 0,
  updated_at            TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  PRIMARY KEY (conversation_id, user_id),
  KEY idx_reads_user (user_id),

  CONSTRAINT fk_reads_conv FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_reads_user FOREIGN KEY (user_id)         REFERENCES users(id)         ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;







CREATE TABLE IF NOT EXISTS notifications (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       INT UNSIGNED NOT NULL,
  role          ENUM('customer','staff','kitchen','manager','admin') NOT NULL,
  type          VARCHAR(40)  NOT NULL,
  title         VARCHAR(160) NOT NULL,
  body          VARCHAR(500) DEFAULT NULL,
  link          VARCHAR(255) DEFAULT NULL,
  related_type  VARCHAR(30)  DEFAULT NULL,
  related_id    INT UNSIGNED DEFAULT NULL,
  dedupe_key    VARCHAR(190) DEFAULT NULL,
  is_read       TINYINT(1)   NOT NULL DEFAULT 0,
  read_at       DATETIME     DEFAULT NULL,
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

  UNIQUE KEY uq_notifications_dedupe (user_id, dedupe_key),
  KEY idx_notifications_user   (user_id, is_read, created_at),
  KEY idx_notifications_created (created_at),

  CONSTRAINT fk_notifications_user
    FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;






CREATE TABLE IF NOT EXISTS table_requests (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  table_id        INT UNSIGNED NOT NULL,
  request_type    ENUM('assistance','water','bill','other') NOT NULL DEFAULT 'assistance',
  note            VARCHAR(200) DEFAULT NULL,
  status          ENUM('open','acknowledged','done') NOT NULL DEFAULT 'open',
  client_hash     CHAR(64)     DEFAULT NULL,
  handled_by      INT UNSIGNED DEFAULT NULL,
  created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  handled_at      TIMESTAMP    NULL DEFAULT NULL,

  KEY idx_treq_table  (table_id, status),
  KEY idx_treq_status (status, created_at),
  KEY idx_treq_client (client_hash, created_at),

  CONSTRAINT fk_treq_table FOREIGN KEY (table_id)   REFERENCES tables(id) ON DELETE CASCADE  ON UPDATE CASCADE,
  CONSTRAINT fk_treq_user  FOREIGN KEY (handled_by) REFERENCES users(id)  ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;









CREATE TABLE IF NOT EXISTS password_recovery_requests (
  id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id             INT UNSIGNED NOT NULL,
  status              ENUM('pending','approved','rejected','completed','expired') NOT NULL DEFAULT 'pending',
  is_open             TINYINT(1)   DEFAULT 1,
  request_ip          VARCHAR(45)  DEFAULT NULL,
  requested_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_by         INT UNSIGNED DEFAULT NULL,
  reviewed_at         DATETIME     DEFAULT NULL,
  verification_method ENUM('in_person','trusted_channel','other_documented') DEFAULT NULL,
  verification_notes  VARCHAR(500) DEFAULT NULL,
  decision_note       VARCHAR(500) DEFAULT NULL,
  completed_at        DATETIME     DEFAULT NULL,

  UNIQUE KEY uq_prr_one_open (user_id, is_open),
  KEY idx_prr_status    (status, requested_at),
  KEY idx_prr_requested (requested_at),

  CONSTRAINT fk_prr_user     FOREIGN KEY (user_id)     REFERENCES users(id) ON DELETE CASCADE  ON UPDATE CASCADE,
  CONSTRAINT fk_prr_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_recovery_codes (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  request_id      INT UNSIGNED NOT NULL,
  user_id         INT UNSIGNED NOT NULL,
  selector        CHAR(6)      NOT NULL,
  code_hash       VARCHAR(255) NOT NULL,
  issued_by       INT UNSIGNED DEFAULT NULL,
  issued_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at      DATETIME     NOT NULL,
  failed_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  used_at         DATETIME     DEFAULT NULL,
  invalidated_at  DATETIME     DEFAULT NULL,

  UNIQUE KEY uq_prc_selector (selector),
  KEY idx_prc_request (request_id),
  KEY idx_prc_user    (user_id, expires_at),

  CONSTRAINT fk_prc_request FOREIGN KEY (request_id) REFERENCES password_recovery_requests(id) ON DELETE CASCADE  ON UPDATE CASCADE,
  CONSTRAINT fk_prc_user    FOREIGN KEY (user_id)    REFERENCES users(id)                      ON DELETE CASCADE  ON UPDATE CASCADE,
  CONSTRAINT fk_prc_issuer  FOREIGN KEY (issued_by)  REFERENCES users(id)                      ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_recovery_events (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  request_id    INT UNSIGNED NOT NULL,
  actor_user_id INT UNSIGNED DEFAULT NULL,
  event         VARCHAR(40)  NOT NULL,
  note          VARCHAR(500) DEFAULT NULL,
  ip_address    VARCHAR(45)  DEFAULT NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,

  KEY idx_pre_request (request_id, id),
  KEY idx_pre_created (created_at),

  CONSTRAINT fk_pre_request FOREIGN KEY (request_id)    REFERENCES password_recovery_requests(id) ON DELETE CASCADE  ON UPDATE CASCADE,
  CONSTRAINT fk_pre_actor   FOREIGN KEY (actor_user_id) REFERENCES users(id)                      ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;






ALTER TABLE users
  ADD COLUMN IF NOT EXISTS first_name     VARCHAR(60) DEFAULT NULL AFTER id,
  ADD COLUMN IF NOT EXISTS last_name      VARCHAR(60) DEFAULT NULL AFTER first_name,
  ADD COLUMN IF NOT EXISTS contact_number VARCHAR(20) DEFAULT NULL AFTER email,
  ADD COLUMN IF NOT EXISTS username       VARCHAR(60) DEFAULT NULL AFTER contact_number;

ALTER TABLE users ADD UNIQUE KEY IF NOT EXISTS uq_users_username (username);

ALTER TABLE conversations
  ADD COLUMN IF NOT EXISTS participant_one_id INT UNSIGNED DEFAULT NULL AFTER assigned_staff_id,
  ADD COLUMN IF NOT EXISTS participant_two_id INT UNSIGNED DEFAULT NULL AFTER participant_one_id;

ALTER TABLE conversations
  MODIFY COLUMN kind     ENUM('customer','internal','direct') NOT NULL DEFAULT 'customer',
  MODIFY COLUMN audience ENUM('staff','admin','manager','kitchen') NOT NULL DEFAULT 'staff';

ALTER TABLE messages
  MODIFY COLUMN sender_role ENUM('customer','staff','admin','manager','kitchen','system') NOT NULL;

ALTER TABLE conversations
  ADD INDEX IF NOT EXISTS idx_conv_direct (participant_one_id, participant_two_id);



ALTER TABLE users
  ADD COLUMN IF NOT EXISTS theme_preference ENUM('dark','light') NOT NULL DEFAULT 'light' AFTER is_active;


ALTER TABLE users
  ADD COLUMN IF NOT EXISTS password_changed_at DATETIME DEFAULT NULL AFTER theme_preference;

ALTER TABLE tables
  ADD COLUMN IF NOT EXISTS position_x DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER status,
  ADD COLUMN IF NOT EXISTS position_y DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER position_x,
  ADD COLUMN IF NOT EXISTS is_active  TINYINT(1)   NOT NULL DEFAULT 1    AFTER position_y,
  ADD COLUMN IF NOT EXISTS qr_token   CHAR(32)     DEFAULT NULL          AFTER is_active;

ALTER TABLE tables ADD UNIQUE KEY IF NOT EXISTS uq_tables_qr_token (qr_token);
ALTER TABLE tables ADD KEY IF NOT EXISTS idx_tables_active (is_active);

ALTER TABLE reservations
  ADD COLUMN IF NOT EXISTS reservation_fee   DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER guest_count,
  ADD COLUMN IF NOT EXISTS fee_forfeited     TINYINT(1)    NOT NULL DEFAULT 0    AFTER special_requests,
  ADD COLUMN IF NOT EXISTS terms_accepted_at DATETIME      DEFAULT NULL          AFTER fee_forfeited,
  ADD COLUMN IF NOT EXISTS payment_method    ENUM('online_downpayment','online_full','onsite_cash','onsite_card') DEFAULT NULL AFTER terms_accepted_at;



UPDATE IGNORE users SET email = 'admin@bellavista'     WHERE email = 'admin@bellavista.test';
UPDATE IGNORE users SET email = 'manager@bellavista'   WHERE email = 'manager@bellavista.test';
UPDATE IGNORE users SET email = 'kitchen@bellavista'   WHERE email = 'kitchen@bellavista.test';
UPDATE IGNORE users SET email = 'staff1@bellavista'    WHERE email = 'staff1@bellavista.test';
UPDATE IGNORE users SET email = 'staff2@bellavista'    WHERE email = 'staff2@bellavista.test';
UPDATE IGNORE users SET email = 'customer1@bellavista' WHERE email = 'customer1@bellavista.test';
UPDATE IGNORE users SET email = 'customer2@bellavista' WHERE email = 'customer2@bellavista.test';
UPDATE IGNORE users SET email = 'customer3@bellavista' WHERE email = 'customer3@bellavista.test';


UPDATE users
SET first_name = SUBSTRING_INDEX(TRIM(name), ' ', 1),
    last_name  = NULLIF(TRIM(SUBSTRING(TRIM(name), LENGTH(SUBSTRING_INDEX(TRIM(name), ' ', 1)) + 1)), '')
WHERE first_name IS NULL OR first_name = '' OR last_name IS NULL;



UPDATE IGNORE users
SET username = LOWER(SUBSTRING_INDEX(email, '@', 1))
WHERE username IS NULL OR username = '';

UPDATE users
SET username = CONCAT('user', id)
WHERE username IS NULL OR username = '';

UPDATE IGNORE users SET username = 'admin'     WHERE email = 'admin@bellavista';
UPDATE IGNORE users SET username = 'manager'   WHERE email = 'manager@bellavista';
UPDATE IGNORE users SET username = 'kitchen'   WHERE email = 'kitchen@bellavista';
UPDATE IGNORE users SET username = 'staff1'    WHERE email = 'staff1@bellavista';
UPDATE IGNORE users SET username = 'staff2'    WHERE email = 'staff2@bellavista';
UPDATE IGNORE users SET username = 'customer1' WHERE email = 'customer1@bellavista';
UPDATE IGNORE users SET username = 'customer2' WHERE email = 'customer2@bellavista';
UPDATE IGNORE users SET username = 'customer3' WHERE email = 'customer3@bellavista';



INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
  ('restaurant_name',             'Bella Vista'),
  ('restaurant_phone',            ''),
  ('restaurant_email',            ''),
  ('restaurant_address',          ''),
  ('opening_time',                '10:00'),
  ('closing_time',                '22:00'),
  ('closed_days',                 '1'),
  ('slot_interval_minutes',       '120'),
  ('allow_custom_start_times',    '0'),
  ('public_base_url',             ''),
  ('reservation_duration_minutes','120'),
  ('turnover_buffer_minutes',     '0'),
  ('advance_booking_days',        '30'),
  ('max_party_size',              '20'),
  ('cancellation_cutoff_minutes', '1440'),
  ('floor_poll_interval_seconds', '10'),
  ('max_upcoming_reservations_per_customer', '3'),
  ('checkin_grace_minutes',       '15'),
  ('checkin_early_minutes',       '30');







INSERT IGNORE INTO menu_categories (name, sort_order) VALUES
  ('Main Courses / Specialties', 1),
  ('Appetizers & Soups', 2),
  ('Desserts & Drinks', 3);




INSERT IGNORE INTO users (first_name, last_name, name, email, contact_number, username, password, role) VALUES
  ('Cj', 'Bantilo',   'Cj Bantilo',   'admin@bellavista',     '09170000001', 'admin',     '$2y$12$PSXxr1EB.7LqKKTg2hGxY.k0YXTKEwkhDszaZl9DCTxnB2J6YB1gG', 'admin'),
  ('Kai', 'Rico', 'Kai Rico', 'manager@bellavista',   '09170000002', 'manager',   '$2y$12$PSXxr1EB.7LqKKTg2hGxY.k0YXTKEwkhDszaZl9DCTxnB2J6YB1gG', 'manager'),
  ('Chris Zytte', 'Macandili', 'Chris Zytte Macandili',      'kitchen@bellavista',   '09170000003', 'kitchen',   '$2y$12$PSXxr1EB.7LqKKTg2hGxY.k0YXTKEwkhDszaZl9DCTxnB2J6YB1gG', 'kitchen'),
  ('Kerby',      'Magracia',   'Kerby Magracia',        'staff1@bellavista',    '09170000004', 'staff1',    '$2y$12$PSXxr1EB.7LqKKTg2hGxY.k0YXTKEwkhDszaZl9DCTxnB2J6YB1gG', 'staff'),
  ('Aaron',       'Agno','Aaron Agno',      'staff2@bellavista',    '09170000005', 'staff2',    '$2y$12$PSXxr1EB.7LqKKTg2hGxY.k0YXTKEwkhDszaZl9DCTxnB2J6YB1gG', 'staff'),
  ('Ben',        'Simmons',    'Ben Simmons',          'customer1@bellavista', '09170000006', 'customer1', '$2y$12$PSXxr1EB.7LqKKTg2hGxY.k0YXTKEwkhDszaZl9DCTxnB2J6YB1gG', 'customer'),
  ('Kristina',        'Montero',  'Kristina Montero',         'customer2@bellavista', '09170000007', 'customer2', '$2y$12$PSXxr1EB.7LqKKTg2hGxY.k0YXTKEwkhDszaZl9DCTxnB2J6YB1gG', 'customer'),
  ('Gehlee',      'Tin', 'Gehlee Tin',      'customer3@bellavista', '09170000008', 'customer3', '$2y$12$PSXxr1EB.7LqKKTg2hGxY.k0YXTKEwkhDszaZl9DCTxnB2J6YB1gG', 'customer');


INSERT IGNORE INTO tables (table_number, table_type, capacity, status, position_x, position_y) VALUES
  ('S1',         'standard',  4, 'available',  22.22, 24.24),
  ('S2',         'standard',  4, 'available',  41.67, 24.24),
  ('S3',         'standard',  4, 'available',  22.22, 51.52),
  ('S4',         'standard',  4, 'available',  41.67, 51.52),
  ('F1',         'family',    8, 'available',  63.89, 18.18),
  ('F2',         'family',    8, 'available',  63.89, 51.52),
  ('F3',         'family',    8, 'available',  86.11, 33.33),
  ('VIP Room 1', 'vip',      20, 'available',  97.22,  0.00),
  ('VIP Room 2', 'vip',      20, 'available',  97.22, 63.64);




UPDATE tables SET position_x = 22.22, position_y = 24.24 WHERE table_number = 'S1'         AND table_type = 'standard' AND position_x = 10.00 AND position_y = 18.00;
UPDATE tables SET position_x = 41.67, position_y = 24.24 WHERE table_number = 'S2'         AND table_type = 'standard' AND position_x = 26.00 AND position_y = 18.00;
UPDATE tables SET position_x = 22.22, position_y = 51.52 WHERE table_number = 'S3'         AND table_type = 'standard' AND position_x = 10.00 AND position_y = 42.00;
UPDATE tables SET position_x = 41.67, position_y = 51.52 WHERE table_number = 'S4'         AND table_type = 'standard' AND position_x = 26.00 AND position_y = 42.00;
UPDATE tables SET position_x = 63.89, position_y = 18.18 WHERE table_number = 'F1'         AND table_type = 'family'   AND position_x = 46.00 AND position_y = 18.00;
UPDATE tables SET position_x = 63.89, position_y = 51.52 WHERE table_number = 'F2'         AND table_type = 'family'   AND position_x = 46.00 AND position_y = 42.00;
UPDATE tables SET position_x = 86.11, position_y = 33.33 WHERE table_number = 'F3'         AND table_type = 'family'   AND position_x = 46.00 AND position_y = 66.00;
UPDATE tables SET position_x = 97.22, position_y =  0.00 WHERE table_number = 'VIP Room 1' AND table_type = 'vip'      AND position_x = 76.00 AND position_y = 24.00;
UPDATE tables SET position_x = 97.22, position_y = 63.64 WHERE table_number = 'VIP Room 2' AND table_type = 'vip'      AND position_x = 76.00 AND position_y = 62.00;


UPDATE menu_items m SET m.name = 'Pork Sisig', m.description = 'Sizzling chopped pork with onion, chili and calamansi, topped with a runny egg.', m.price = 380.00, m.image = 'pork-sisig.jpg'
WHERE m.name = 'Grilled Salmon' AND m.category = 'Main Courses / Specialties'
  AND NOT EXISTS (SELECT 1 FROM (SELECT name FROM menu_items) x WHERE x.name = 'Pork Sisig')
  AND NOT EXISTS (SELECT 1 FROM menu_item_ingredients i WHERE i.menu_item_id = m.id);
UPDATE menu_items m SET m.name = 'Beef Caldereta', m.description = 'Tender beef stewed in a rich tomato sauce with potatoes, carrots and bell peppers.', m.price = 520.00, m.image = 'beef-caldereta.jpg'
WHERE m.name = 'Grilled Ribeye' AND m.category = 'Main Courses / Specialties'
  AND NOT EXISTS (SELECT 1 FROM (SELECT name FROM menu_items) x WHERE x.name = 'Beef Caldereta')
  AND NOT EXISTS (SELECT 1 FROM menu_item_ingredients i WHERE i.menu_item_id = m.id);
UPDATE menu_items m SET m.name = 'Chicken Adobo', m.description = 'Chicken braised in soy sauce, vinegar, garlic and bay leaf, served with garlic rice.', m.price = 360.00, m.image = 'chicken-adobo.jpg'
WHERE m.name = 'Truffle Carbonara' AND m.category = 'Main Courses / Specialties'
  AND NOT EXISTS (SELECT 1 FROM (SELECT name FROM menu_items) x WHERE x.name = 'Chicken Adobo')
  AND NOT EXISTS (SELECT 1 FROM menu_item_ingredients i WHERE i.menu_item_id = m.id);
UPDATE menu_items m SET m.name = 'Lumpiang Shanghai', m.description = 'Crispy pork spring rolls with sweet chili dip.', m.price = 280.00, m.image = 'lumpiang-shanghai.jpg'
WHERE m.name = 'Calamari Fritti' AND m.category = 'Appetizers & Soups'
  AND NOT EXISTS (SELECT 1 FROM (SELECT name FROM menu_items) x WHERE x.name = 'Lumpiang Shanghai')
  AND NOT EXISTS (SELECT 1 FROM menu_item_ingredients i WHERE i.menu_item_id = m.id);
UPDATE menu_items m SET m.name = 'Tinolang Manok', m.description = 'Chicken in ginger broth with green papaya and chili leaves.', m.price = 290.00, m.image = 'tinolang-manok.jpg'
WHERE m.name = 'Mushroom Soup' AND m.category = 'Appetizers & Soups'
  AND NOT EXISTS (SELECT 1 FROM (SELECT name FROM menu_items) x WHERE x.name = 'Tinolang Manok')
  AND NOT EXISTS (SELECT 1 FROM menu_item_ingredients i WHERE i.menu_item_id = m.id);
UPDATE menu_items m SET m.name = 'Tokwa''t Baboy', m.description = 'Crispy tofu and boiled pork in soy-vinegar dip with onion and scallion.', m.price = 260.00, m.image = 'tokwa-t-baboy.jpg'
WHERE m.name = 'Burrata & Tomato' AND m.category = 'Appetizers & Soups'
  AND NOT EXISTS (SELECT 1 FROM (SELECT name FROM menu_items) x WHERE x.name = 'Tokwa''t Baboy')
  AND NOT EXISTS (SELECT 1 FROM menu_item_ingredients i WHERE i.menu_item_id = m.id);
UPDATE menu_items m SET m.name = 'Kinilaw na Tanigue', m.description = 'Fresh tanigue cured in cane vinegar and calamansi with ginger, red onion and chili.', m.price = 320.00, m.image = 'kinilaw-na-tanigue.jpg'
WHERE m.name = 'Caesar Salad' AND m.category = 'Appetizers & Soups'
  AND NOT EXISTS (SELECT 1 FROM (SELECT name FROM menu_items) x WHERE x.name = 'Kinilaw na Tanigue')
  AND NOT EXISTS (SELECT 1 FROM menu_item_ingredients i WHERE i.menu_item_id = m.id);
UPDATE menu_items m SET m.name = 'Halo-Halo', m.description = 'Shaved ice with sweet beans, jellies, ube, leche flan and evaporated milk.', m.price = 220.00, m.image = 'halo-halo.jpg'
WHERE m.name = 'Halo-Halo Cheesecake' AND m.category = 'Desserts & Drinks'
  AND NOT EXISTS (SELECT 1 FROM (SELECT name FROM menu_items) x WHERE x.name = 'Halo-Halo')
  AND NOT EXISTS (SELECT 1 FROM menu_item_ingredients i WHERE i.menu_item_id = m.id);
UPDATE menu_items m SET m.name = 'Leche Flan', m.description = 'Silky egg-yolk custard with a golden caramel topping.', m.price = 220.00, m.image = 'leche-flan.jpg'
WHERE m.name = 'Creme Brulee' AND m.category = 'Desserts & Drinks'
  AND NOT EXISTS (SELECT 1 FROM (SELECT name FROM menu_items) x WHERE x.name = 'Leche Flan')
  AND NOT EXISTS (SELECT 1 FROM menu_item_ingredients i WHERE i.menu_item_id = m.id);
UPDATE menu_items m SET m.name = 'Turon with Langka', m.description = 'Crispy banana and jackfruit rolls caramelised in brown sugar.', m.price = 160.00, m.image = 'turon.jpg'
WHERE m.name = 'Tiramisu' AND m.category = 'Desserts & Drinks'
  AND NOT EXISTS (SELECT 1 FROM (SELECT name FROM menu_items) x WHERE x.name = 'Turon with Langka')
  AND NOT EXISTS (SELECT 1 FROM menu_item_ingredients i WHERE i.menu_item_id = m.id);
UPDATE menu_items m SET m.name = 'Buko Pandan', m.description = 'Young coconut strips and pandan jelly in sweet cream.', m.price = 180.00, m.image = 'buko-pandan.jpg'
WHERE m.name = 'Fresh Fruit Shake' AND m.category = 'Desserts & Drinks'
  AND NOT EXISTS (SELECT 1 FROM (SELECT name FROM menu_items) x WHERE x.name = 'Buko Pandan')
  AND NOT EXISTS (SELECT 1 FROM menu_item_ingredients i WHERE i.menu_item_id = m.id);
UPDATE menu_items m SET m.name = 'Sago''t Gulaman', m.description = 'Cold brown-sugar drink with tapioca pearls and gulaman jelly.', m.price = 120.00, m.image = 'sago-gulaman.jpg'
WHERE m.name = 'Iced Tea' AND m.category = 'Desserts & Drinks'
  AND NOT EXISTS (SELECT 1 FROM (SELECT name FROM menu_items) x WHERE x.name = 'Sago''t Gulaman')
  AND NOT EXISTS (SELECT 1 FROM menu_item_ingredients i WHERE i.menu_item_id = m.id);
UPDATE menu_items m SET m.name = 'Calamansi Juice', m.description = 'Fresh calamansi juice, lightly sweetened, served over ice.', m.price = 130.00, m.image = 'calamansi-juice.jpg'
WHERE m.name = 'Sparkling Lemonade' AND m.category = 'Desserts & Drinks'
  AND NOT EXISTS (SELECT 1 FROM (SELECT name FROM menu_items) x WHERE x.name = 'Calamansi Juice')
  AND NOT EXISTS (SELECT 1 FROM menu_item_ingredients i WHERE i.menu_item_id = m.id);

INSERT INTO menu_items (name, description, price, category, image, status)
SELECT v.name, v.description, v.price, v.category, v.image, 'available' FROM (
  SELECT 'Crispy Pata' AS name, 'Deep-fried pork knuckle, crackling skin, soy-vinegar dip.' AS description, 899.0 AS price, 'Main Courses / Specialties' AS category, 'crispy-pata.jpg' AS image
  UNION ALL
  SELECT 'Beef Kare-Kare' AS name, 'Slow-braised ox tail and beef in peanut sauce with vegetables and bagoong.' AS description, 749.0 AS price, 'Main Courses / Specialties' AS category, 'beef-kare-kare.jpg' AS image
  UNION ALL
  SELECT 'Chicken Inasal' AS name, 'Calamansi-marinated grilled chicken with garlic rice.' AS description, 420.0 AS price, 'Main Courses / Specialties' AS category, 'chicken-inasal.jpg' AS image
  UNION ALL
  SELECT 'Pork Sisig' AS name, 'Sizzling chopped pork with onion, chili and calamansi, topped with a runny egg.' AS description, 380.0 AS price, 'Main Courses / Specialties' AS category, 'pork-sisig.jpg' AS image
  UNION ALL
  SELECT 'Beef Caldereta' AS name, 'Tender beef stewed in a rich tomato sauce with potatoes, carrots and bell peppers.' AS description, 520.0 AS price, 'Main Courses / Specialties' AS category, 'beef-caldereta.jpg' AS image
  UNION ALL
  SELECT 'Chicken Adobo' AS name, 'Chicken braised in soy sauce, vinegar, garlic and bay leaf, served with garlic rice.' AS description, 360.0 AS price, 'Main Courses / Specialties' AS category, 'chicken-adobo.jpg' AS image
  UNION ALL
  SELECT 'Lumpiang Shanghai' AS name, 'Crispy pork spring rolls with sweet chili dip.' AS description, 280.0 AS price, 'Appetizers & Soups' AS category, 'lumpiang-shanghai.jpg' AS image
  UNION ALL
  SELECT 'Sinigang na Hipon' AS name, 'Prawns in a sour tamarind broth with vegetables.' AS description, 390.0 AS price, 'Appetizers & Soups' AS category, 'sinigang-na-hipon.jpg' AS image
  UNION ALL
  SELECT 'Tinolang Manok' AS name, 'Chicken in ginger broth with green papaya and chili leaves.' AS description, 290.0 AS price, 'Appetizers & Soups' AS category, 'tinolang-manok.jpg' AS image
  UNION ALL
  SELECT 'Tokwa''t Baboy' AS name, 'Crispy tofu and boiled pork in soy-vinegar dip with onion and scallion.' AS description, 260.0 AS price, 'Appetizers & Soups' AS category, 'tokwa-t-baboy.jpg' AS image
  UNION ALL
  SELECT 'Kinilaw na Tanigue' AS name, 'Fresh tanigue cured in cane vinegar and calamansi with ginger, red onion and chili.' AS description, 320.0 AS price, 'Appetizers & Soups' AS category, 'kinilaw-na-tanigue.jpg' AS image
  UNION ALL
  SELECT 'Bulalo' AS name, 'Slow-simmered beef shank and bone marrow soup with corn and cabbage.' AS description, 650.0 AS price, 'Appetizers & Soups' AS category, 'bulalo.jpg' AS image
  UNION ALL
  SELECT 'Halo-Halo' AS name, 'Shaved ice with sweet beans, jellies, ube, leche flan and evaporated milk.' AS description, 220.0 AS price, 'Desserts & Drinks' AS category, 'halo-halo.jpg' AS image
  UNION ALL
  SELECT 'Leche Flan' AS name, 'Silky egg-yolk custard with a golden caramel topping.' AS description, 220.0 AS price, 'Desserts & Drinks' AS category, 'leche-flan.jpg' AS image
  UNION ALL
  SELECT 'Turon with Langka' AS name, 'Crispy banana and jackfruit rolls caramelised in brown sugar.' AS description, 160.0 AS price, 'Desserts & Drinks' AS category, 'turon.jpg' AS image
  UNION ALL
  SELECT 'Buko Pandan' AS name, 'Young coconut strips and pandan jelly in sweet cream.' AS description, 180.0 AS price, 'Desserts & Drinks' AS category, 'buko-pandan.jpg' AS image
  UNION ALL
  SELECT 'Sago''t Gulaman' AS name, 'Cold brown-sugar drink with tapioca pearls and gulaman jelly.' AS description, 120.0 AS price, 'Desserts & Drinks' AS category, 'sago-gulaman.jpg' AS image
  UNION ALL
  SELECT 'Calamansi Juice' AS name, 'Fresh calamansi juice, lightly sweetened, served over ice.' AS description, 130.0 AS price, 'Desserts & Drinks' AS category, 'calamansi-juice.jpg' AS image
) v
WHERE NOT EXISTS (SELECT 1 FROM menu_items m WHERE m.name = v.name);

UPDATE menu_items SET image = 'crispy-pata.jpg' WHERE name = 'Crispy Pata' AND (image IS NULL OR image = '');
UPDATE menu_items SET image = 'beef-kare-kare.jpg' WHERE name = 'Beef Kare-Kare' AND (image IS NULL OR image = '');
UPDATE menu_items SET image = 'chicken-inasal.jpg' WHERE name = 'Chicken Inasal' AND (image IS NULL OR image = '');
UPDATE menu_items SET image = 'pork-sisig.jpg' WHERE name = 'Pork Sisig' AND (image IS NULL OR image = '');
UPDATE menu_items SET image = 'beef-caldereta.jpg' WHERE name = 'Beef Caldereta' AND (image IS NULL OR image = '');
UPDATE menu_items SET image = 'chicken-adobo.jpg' WHERE name = 'Chicken Adobo' AND (image IS NULL OR image = '');
UPDATE menu_items SET image = 'lumpiang-shanghai.jpg' WHERE name = 'Lumpiang Shanghai' AND (image IS NULL OR image = '');
UPDATE menu_items SET image = 'sinigang-na-hipon.jpg' WHERE name = 'Sinigang na Hipon' AND (image IS NULL OR image = '');
UPDATE menu_items SET image = 'tinolang-manok.jpg' WHERE name = 'Tinolang Manok' AND (image IS NULL OR image = '');
UPDATE menu_items SET image = 'tokwa-t-baboy.jpg' WHERE name = 'Tokwa''t Baboy' AND (image IS NULL OR image = '');
UPDATE menu_items SET image = 'kinilaw-na-tanigue.jpg' WHERE name = 'Kinilaw na Tanigue' AND (image IS NULL OR image = '');
UPDATE menu_items SET image = 'bulalo.jpg' WHERE name = 'Bulalo' AND (image IS NULL OR image = '');
UPDATE menu_items SET image = 'halo-halo.jpg' WHERE name = 'Halo-Halo' AND (image IS NULL OR image = '');
UPDATE menu_items SET image = 'leche-flan.jpg' WHERE name = 'Leche Flan' AND (image IS NULL OR image = '');
UPDATE menu_items SET image = 'turon.jpg' WHERE name = 'Turon with Langka' AND (image IS NULL OR image = '');
UPDATE menu_items SET image = 'buko-pandan.jpg' WHERE name = 'Buko Pandan' AND (image IS NULL OR image = '');
UPDATE menu_items SET image = 'sago-gulaman.jpg' WHERE name = 'Sago''t Gulaman' AND (image IS NULL OR image = '');
UPDATE menu_items SET image = 'calamansi-juice.jpg' WHERE name = 'Calamansi Juice' AND (image IS NULL OR image = '');

INSERT INTO shifts (user_id, shift_date, start_time, end_time, notes)
SELECT u.id, CURDATE(), '10:00:00', '18:00:00', 'Opening shift'
FROM users u
WHERE u.email = 'staff1@bellavista'
  AND NOT EXISTS (SELECT 1 FROM shifts x WHERE x.user_id = u.id AND x.shift_date = CURDATE());

INSERT INTO shifts (user_id, shift_date, start_time, end_time, notes)
SELECT u.id, CURDATE(), '16:00:00', '22:00:00', 'Closing shift'
FROM users u
WHERE u.email = 'staff2@bellavista'
  AND NOT EXISTS (SELECT 1 FROM shifts x WHERE x.user_id = u.id AND x.shift_date = CURDATE());







SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payments' AND COLUMN_NAME = 'active_online_reference');
SET @sql := IF(@col = 0,
  'ALTER TABLE payments ADD COLUMN active_online_reference VARCHAR(60) GENERATED ALWAYS AS (CASE WHEN method IN (''online_downpayment'',''online_full'') AND status IN (''pending_verification'',''paid'',''refund_due'',''refunded'') THEN reference ELSE NULL END) STORED',
  'SELECT ''active_online_reference column already present'' AS info');
PREPARE s1 FROM @sql; EXECUTE s1; DEALLOCATE PREPARE s1;

SET @dups := (SELECT COUNT(*) FROM (
                SELECT reference FROM payments
                WHERE reference IS NOT NULL AND method IN ('online_downpayment','online_full')
                  AND status IN ('pending_verification','paid','refund_due','refunded')
                GROUP BY reference HAVING COUNT(*) > 1) d);
SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payments' AND INDEX_NAME = 'uq_payments_active_online_reference');
SET @sql := IF(@idx > 0, 'SELECT ''unique index already present'' AS info',
            IF(@dups > 0, 'SELECT ''SKIPPED: duplicate online references exist - see STEP 0, fix them, then re-run'' AS info',
               'ALTER TABLE payments ADD UNIQUE KEY uq_payments_active_online_reference (active_online_reference)'));
PREPARE s2 FROM @sql; EXECUTE s2; DEALLOCATE PREPARE s2;

-- Demo account display names
UPDATE users SET first_name='Cj', last_name='Bantilo', name='Cj Bantilo' WHERE username='admin';
UPDATE users SET first_name='Kai', last_name='Rico', name='Kai Rico' WHERE username='manager';
UPDATE users SET first_name='Kerby', last_name='Magracia', name='Kerby Magracia' WHERE username='staff1';
UPDATE users SET first_name='Aaron', last_name='Agno', name='Aaron Agno' WHERE username='staff2';
UPDATE users SET first_name='Chris Zytte', last_name='Macandili', name='Chris Zytte Macandili' WHERE username='kitchen';
UPDATE users SET first_name='Ben', last_name='Simmons', name='Ben Simmons' WHERE username='customer1';
UPDATE users SET first_name='Kristina', last_name='Montero', name='Kristina Montero' WHERE username='customer2';
UPDATE users SET first_name='Gehlee', last_name='Tin', name='Gehlee Tin' WHERE username='customer3';


-- =========================================================
-- BELLA VISTA DEMO INVENTORY + RECIPE SEED
-- =========================================================
-- Bella Vista demo inventory seed (sample opening stock; manager should verify before real operation).
-- Safe to re-import: ingredient inserts are ignored when the ingredient name already exists.
INSERT IGNORE INTO ingredients (name, unit, quantity, min_stock) VALUES
  ('Chicken','kg',12.000,2.000),
  ('Pork','kg',10.000,2.000),
  ('Beef','kg',8.000,1.500),
  ('Prawn','kg',4.000,1.000),
  ('Tanigue','kg',3.000,0.800),
  ('Tofu','kg',4.000,0.800),
  ('Rice','kg',20.000,5.000),
  ('Garlic','kg',2.000,0.400),
  ('Onion','kg',3.000,0.500),
  ('Ginger','kg',1.500,0.300),
  ('Calamansi','kg',3.000,0.500),
  ('Vinegar','l',5.000,1.000),
  ('Soy Sauce','l',5.000,1.000),
  ('Cooking Oil','l',8.000,2.000),
  ('Tomato Sauce','l',4.000,1.000),
  ('Potato','kg',5.000,1.000),
  ('Carrot','kg',3.000,0.500),
  ('Bell Pepper','kg',2.000,0.400),
  ('Cabbage','kg',4.000,1.000),
  ('Green Papaya','kg',4.000,1.000),
  ('Corn','kg',3.000,0.500),
  ('Tamarind Mix','kg',2.000,0.500),
  ('Peanut Sauce','kg',3.000,0.600),
  ('Bagoong','kg',1.500,0.300),
  ('Egg','pcs',60.000,12.000),
  ('Pork Liver','kg',2.000,0.500),
  ('Spring Roll Wrapper','pack',20.000,5.000),
  ('Banana','kg',5.000,1.000),
  ('Jackfruit','kg',2.000,0.500),
  ('Brown Sugar','kg',3.000,0.500),
  ('Milk','l',8.000,2.000),
  ('Evaporated Milk','l',6.000,1.500),
  ('Coconut','pcs',20.000,5.000),
  ('Pandan Jelly','kg',2.000,0.500),
  ('Ube','kg',3.000,0.500),
  ('Sago Pearls','kg',2.000,0.500),
  ('Gulaman','kg',2.000,0.500),
  ('Ice','kg',20.000,5.000),
  ('Sugar','kg',5.000,1.000),
  ('Flour','kg',5.000,1.000),
  ('Salt','kg',2.000,0.500),
  ('Black Pepper','kg',1.000,0.200),
  ('Bay Leaves','pack',10.000,2.000),
  ('Chili','kg',1.000,0.200),
  ('Lemongrass','kg',1.500,0.300),
  ('Chicken Marinade','l',3.000,0.500),
  ('Annatto Oil','l',2.000,0.500),
  ('Pork Skin','kg',5.000,1.000),
  ('Peanuts','kg',3.000,0.500),
  ('Taro','kg',3.000,0.500),
  ('Fish Sauce','l',3.000,0.500),
  ('Pandan Extract','l',1.000,0.200),
  ('Caramel','kg',2.000,0.500),
  ('Egg Yolk','pcs',100.000,20.000);

-- Record opening stock movements once per seeded ingredient.
INSERT INTO stock_movements (ingredient_id, change_qty, quantity_after, reason, note, user_id)
SELECT i.id, i.quantity, i.quantity, 'initial', 'Demo opening stock seed', NULL FROM ingredients i
WHERE i.quantity > 0 AND i.name IN ('Chicken','Pork','Beef','Prawn','Tanigue','Tofu','Rice','Garlic','Onion','Ginger','Calamansi','Vinegar','Soy Sauce','Cooking Oil','Tomato Sauce','Potato','Carrot','Bell Pepper','Cabbage','Green Papaya','Corn','Tamarind Mix','Peanut Sauce','Bagoong','Egg','Pork Liver','Spring Roll Wrapper','Banana','Jackfruit','Brown Sugar','Milk','Evaporated Milk','Coconut','Pandan Jelly','Ube','Sago Pearls','Gulaman','Ice','Sugar','Flour','Salt','Black Pepper','Bay Leaves','Chili','Lemongrass','Chicken Marinade','Annatto Oil','Pork Skin','Peanuts','Taro','Fish Sauce','Pandan Extract','Caramel','Egg Yolk')
AND NOT EXISTS (SELECT 1 FROM stock_movements sm WHERE sm.ingredient_id = i.id AND sm.reason = 'initial' AND sm.note = 'Demo opening stock seed');

-- Recipe mappings use the menu's actual names and are idempotent.
INSERT INTO menu_item_ingredients (menu_item_id, ingredient_id, qty_per_serving)
SELECT m.id, i.id, r.qty FROM menu_items m JOIN (
SELECT 'Chicken Inasal' AS dish, 'Chicken' AS ingredient, 0.350 AS qty
UNION ALL
SELECT 'Chicken Inasal' AS dish, 'Rice' AS ingredient, 0.200 AS qty
UNION ALL
SELECT 'Chicken Inasal' AS dish, 'Calamansi' AS ingredient, 0.025 AS qty
UNION ALL
SELECT 'Chicken Inasal' AS dish, 'Chicken Marinade' AS ingredient, 0.080 AS qty
UNION ALL
SELECT 'Chicken Inasal' AS dish, 'Annatto Oil' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Chicken Inasal' AS dish, 'Garlic' AS ingredient, 0.010 AS qty
UNION ALL
SELECT 'Chicken Inasal' AS dish, 'Cooking Oil' AS ingredient, 0.015 AS qty
UNION ALL
SELECT 'Chicken Adobo' AS dish, 'Chicken' AS ingredient, 0.300 AS qty
UNION ALL
SELECT 'Chicken Adobo' AS dish, 'Rice' AS ingredient, 0.200 AS qty
UNION ALL
SELECT 'Chicken Adobo' AS dish, 'Soy Sauce' AS ingredient, 0.040 AS qty
UNION ALL
SELECT 'Chicken Adobo' AS dish, 'Vinegar' AS ingredient, 0.040 AS qty
UNION ALL
SELECT 'Chicken Adobo' AS dish, 'Garlic' AS ingredient, 0.015 AS qty
UNION ALL
SELECT 'Chicken Adobo' AS dish, 'Bay Leaves' AS ingredient, 0.001 AS qty
UNION ALL
SELECT 'Chicken Adobo' AS dish, 'Black Pepper' AS ingredient, 0.002 AS qty
UNION ALL
SELECT 'Beef Caldereta' AS dish, 'Beef' AS ingredient, 0.300 AS qty
UNION ALL
SELECT 'Beef Caldereta' AS dish, 'Tomato Sauce' AS ingredient, 0.080 AS qty
UNION ALL
SELECT 'Beef Caldereta' AS dish, 'Potato' AS ingredient, 0.100 AS qty
UNION ALL
SELECT 'Beef Caldereta' AS dish, 'Carrot' AS ingredient, 0.060 AS qty
UNION ALL
SELECT 'Beef Caldereta' AS dish, 'Bell Pepper' AS ingredient, 0.040 AS qty
UNION ALL
SELECT 'Beef Caldereta' AS dish, 'Garlic' AS ingredient, 0.010 AS qty
UNION ALL
SELECT 'Beef Caldereta' AS dish, 'Onion' AS ingredient, 0.030 AS qty
UNION ALL
SELECT 'Beef Caldereta' AS dish, 'Cooking Oil' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Beef Kare-Kare' AS dish, 'Beef' AS ingredient, 0.300 AS qty
UNION ALL
SELECT 'Beef Kare-Kare' AS dish, 'Peanut Sauce' AS ingredient, 0.100 AS qty
UNION ALL
SELECT 'Beef Kare-Kare' AS dish, 'Taro' AS ingredient, 0.080 AS qty
UNION ALL
SELECT 'Beef Kare-Kare' AS dish, 'Cabbage' AS ingredient, 0.080 AS qty
UNION ALL
SELECT 'Beef Kare-Kare' AS dish, 'Bagoong' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Beef Kare-Kare' AS dish, 'Peanuts' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Beef Kare-Kare' AS dish, 'Cooking Oil' AS ingredient, 0.015 AS qty
UNION ALL
SELECT 'Pork Sisig' AS dish, 'Pork' AS ingredient, 0.250 AS qty
UNION ALL
SELECT 'Pork Sisig' AS dish, 'Pork Liver' AS ingredient, 0.040 AS qty
UNION ALL
SELECT 'Pork Sisig' AS dish, 'Onion' AS ingredient, 0.050 AS qty
UNION ALL
SELECT 'Pork Sisig' AS dish, 'Chili' AS ingredient, 0.005 AS qty
UNION ALL
SELECT 'Pork Sisig' AS dish, 'Calamansi' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Pork Sisig' AS dish, 'Egg' AS ingredient, 1.000 AS qty
UNION ALL
SELECT 'Pork Sisig' AS dish, 'Cooking Oil' AS ingredient, 0.010 AS qty
UNION ALL
SELECT 'Crispy Pata' AS dish, 'Pork Skin' AS ingredient, 0.250 AS qty
UNION ALL
SELECT 'Crispy Pata' AS dish, 'Pork' AS ingredient, 0.400 AS qty
UNION ALL
SELECT 'Crispy Pata' AS dish, 'Garlic' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Crispy Pata' AS dish, 'Bay Leaves' AS ingredient, 0.002 AS qty
UNION ALL
SELECT 'Crispy Pata' AS dish, 'Black Pepper' AS ingredient, 0.003 AS qty
UNION ALL
SELECT 'Crispy Pata' AS dish, 'Cooking Oil' AS ingredient, 0.200 AS qty
UNION ALL
SELECT 'Crispy Pata' AS dish, 'Vinegar' AS ingredient, 0.040 AS qty
UNION ALL
SELECT 'Crispy Pata' AS dish, 'Soy Sauce' AS ingredient, 0.030 AS qty
UNION ALL
SELECT 'Lumpiang Shanghai' AS dish, 'Pork' AS ingredient, 0.080 AS qty
UNION ALL
SELECT 'Lumpiang Shanghai' AS dish, 'Carrot' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Lumpiang Shanghai' AS dish, 'Onion' AS ingredient, 0.010 AS qty
UNION ALL
SELECT 'Lumpiang Shanghai' AS dish, 'Spring Roll Wrapper' AS ingredient, 0.150 AS qty
UNION ALL
SELECT 'Lumpiang Shanghai' AS dish, 'Cooking Oil' AS ingredient, 0.050 AS qty
UNION ALL
SELECT 'Lumpiang Shanghai' AS dish, 'Garlic' AS ingredient, 0.005 AS qty
UNION ALL
SELECT 'Sinigang na Hipon' AS dish, 'Prawn' AS ingredient, 0.200 AS qty
UNION ALL
SELECT 'Sinigang na Hipon' AS dish, 'Tamarind Mix' AS ingredient, 0.025 AS qty
UNION ALL
SELECT 'Sinigang na Hipon' AS dish, 'Tomato Sauce' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Sinigang na Hipon' AS dish, 'Cabbage' AS ingredient, 0.050 AS qty
UNION ALL
SELECT 'Sinigang na Hipon' AS dish, 'Green Papaya' AS ingredient, 0.080 AS qty
UNION ALL
SELECT 'Sinigang na Hipon' AS dish, 'Onion' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Sinigang na Hipon' AS dish, 'Chili' AS ingredient, 0.003 AS qty
UNION ALL
SELECT 'Tinolang Manok' AS dish, 'Chicken' AS ingredient, 0.250 AS qty
UNION ALL
SELECT 'Tinolang Manok' AS dish, 'Ginger' AS ingredient, 0.015 AS qty
UNION ALL
SELECT 'Tinolang Manok' AS dish, 'Green Papaya' AS ingredient, 0.100 AS qty
UNION ALL
SELECT 'Tinolang Manok' AS dish, 'Lemongrass' AS ingredient, 0.010 AS qty
UNION ALL
SELECT 'Tinolang Manok' AS dish, 'Onion' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Tinolang Manok' AS dish, 'Fish Sauce' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Tokwa''t Baboy' AS dish, 'Tofu' AS ingredient, 0.150 AS qty
UNION ALL
SELECT 'Tokwa''t Baboy' AS dish, 'Pork' AS ingredient, 0.120 AS qty
UNION ALL
SELECT 'Tokwa''t Baboy' AS dish, 'Soy Sauce' AS ingredient, 0.025 AS qty
UNION ALL
SELECT 'Tokwa''t Baboy' AS dish, 'Vinegar' AS ingredient, 0.030 AS qty
UNION ALL
SELECT 'Tokwa''t Baboy' AS dish, 'Onion' AS ingredient, 0.030 AS qty
UNION ALL
SELECT 'Tokwa''t Baboy' AS dish, 'Garlic' AS ingredient, 0.005 AS qty
UNION ALL
SELECT 'Tokwa''t Baboy' AS dish, 'Cooking Oil' AS ingredient, 0.025 AS qty
UNION ALL
SELECT 'Kinilaw na Tanigue' AS dish, 'Tanigue' AS ingredient, 0.180 AS qty
UNION ALL
SELECT 'Kinilaw na Tanigue' AS dish, 'Vinegar' AS ingredient, 0.050 AS qty
UNION ALL
SELECT 'Kinilaw na Tanigue' AS dish, 'Calamansi' AS ingredient, 0.030 AS qty
UNION ALL
SELECT 'Kinilaw na Tanigue' AS dish, 'Ginger' AS ingredient, 0.010 AS qty
UNION ALL
SELECT 'Kinilaw na Tanigue' AS dish, 'Onion' AS ingredient, 0.030 AS qty
UNION ALL
SELECT 'Kinilaw na Tanigue' AS dish, 'Chili' AS ingredient, 0.003 AS qty
UNION ALL
SELECT 'Bulalo' AS dish, 'Beef' AS ingredient, 0.350 AS qty
UNION ALL
SELECT 'Bulalo' AS dish, 'Corn' AS ingredient, 0.080 AS qty
UNION ALL
SELECT 'Bulalo' AS dish, 'Cabbage' AS ingredient, 0.050 AS qty
UNION ALL
SELECT 'Bulalo' AS dish, 'Onion' AS ingredient, 0.030 AS qty
UNION ALL
SELECT 'Bulalo' AS dish, 'Black Pepper' AS ingredient, 0.002 AS qty
UNION ALL
SELECT 'Bulalo' AS dish, 'Salt' AS ingredient, 0.003 AS qty
UNION ALL
SELECT 'Halo-Halo' AS dish, 'Evaporated Milk' AS ingredient, 0.080 AS qty
UNION ALL
SELECT 'Halo-Halo' AS dish, 'Ube' AS ingredient, 0.040 AS qty
UNION ALL
SELECT 'Halo-Halo' AS dish, 'Coconut' AS ingredient, 0.050 AS qty
UNION ALL
SELECT 'Halo-Halo' AS dish, 'Pandan Jelly' AS ingredient, 0.040 AS qty
UNION ALL
SELECT 'Halo-Halo' AS dish, 'Sago Pearls' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Halo-Halo' AS dish, 'Gulaman' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Halo-Halo' AS dish, 'Ice' AS ingredient, 0.250 AS qty
UNION ALL
SELECT 'Halo-Halo' AS dish, 'Sugar' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Halo-Halo' AS dish, 'Caramel' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Leche Flan' AS dish, 'Egg Yolk' AS ingredient, 3.000 AS qty
UNION ALL
SELECT 'Leche Flan' AS dish, 'Milk' AS ingredient, 0.050 AS qty
UNION ALL
SELECT 'Leche Flan' AS dish, 'Sugar' AS ingredient, 0.025 AS qty
UNION ALL
SELECT 'Leche Flan' AS dish, 'Caramel' AS ingredient, 0.025 AS qty
UNION ALL
SELECT 'Turon with Langka' AS dish, 'Banana' AS ingredient, 0.150 AS qty
UNION ALL
SELECT 'Turon with Langka' AS dish, 'Jackfruit' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Turon with Langka' AS dish, 'Spring Roll Wrapper' AS ingredient, 0.100 AS qty
UNION ALL
SELECT 'Turon with Langka' AS dish, 'Brown Sugar' AS ingredient, 0.025 AS qty
UNION ALL
SELECT 'Turon with Langka' AS dish, 'Cooking Oil' AS ingredient, 0.030 AS qty
UNION ALL
SELECT 'Buko Pandan' AS dish, 'Coconut' AS ingredient, 0.150 AS qty
UNION ALL
SELECT 'Buko Pandan' AS dish, 'Pandan Jelly' AS ingredient, 0.080 AS qty
UNION ALL
SELECT 'Buko Pandan' AS dish, 'Milk' AS ingredient, 0.050 AS qty
UNION ALL
SELECT 'Buko Pandan' AS dish, 'Sugar' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Buko Pandan' AS dish, 'Pandan Extract' AS ingredient, 0.003 AS qty
UNION ALL
SELECT 'Buko Pandan' AS dish, 'Ice' AS ingredient, 0.080 AS qty
UNION ALL
SELECT 'Sago''t Gulaman' AS dish, 'Sago Pearls' AS ingredient, 0.040 AS qty
UNION ALL
SELECT 'Sago''t Gulaman' AS dish, 'Gulaman' AS ingredient, 0.040 AS qty
UNION ALL
SELECT 'Sago''t Gulaman' AS dish, 'Brown Sugar' AS ingredient, 0.030 AS qty
UNION ALL
SELECT 'Sago''t Gulaman' AS dish, 'Ice' AS ingredient, 0.200 AS qty
UNION ALL
SELECT 'Calamansi Juice' AS dish, 'Calamansi' AS ingredient, 0.050 AS qty
UNION ALL
SELECT 'Calamansi Juice' AS dish, 'Sugar' AS ingredient, 0.025 AS qty
UNION ALL
SELECT 'Calamansi Juice' AS dish, 'Ice' AS ingredient, 0.200 AS qty
) r ON r.dish = m.name JOIN ingredients i ON i.name = r.ingredient
ON DUPLICATE KEY UPDATE qty_per_serving = VALUES(qty_per_serving);

-- =========================================================
-- BELLA VISTA ALL-IN-ONE DEMO INVENTORY + RECIPE SEED
-- =========================================================
-- =========================================================
-- BELLA VISTA DEMO INVENTORY + RECIPE SEED
-- =========================================================
-- Bella Vista demo inventory seed (sample opening stock; manager should verify before real operation).
-- Safe to re-import: ingredient inserts are ignored when the ingredient name already exists.
INSERT IGNORE INTO ingredients (name, unit, quantity, min_stock) VALUES
  ('Chicken','kg',12.000,2.000),
  ('Pork','kg',10.000,2.000),
  ('Beef','kg',8.000,1.500),
  ('Prawn','kg',4.000,1.000),
  ('Tanigue','kg',3.000,0.800),
  ('Tofu','kg',4.000,0.800),
  ('Rice','kg',20.000,5.000),
  ('Garlic','kg',2.000,0.400),
  ('Onion','kg',3.000,0.500),
  ('Ginger','kg',1.500,0.300),
  ('Calamansi','kg',3.000,0.500),
  ('Vinegar','l',5.000,1.000),
  ('Soy Sauce','l',5.000,1.000),
  ('Cooking Oil','l',8.000,2.000),
  ('Tomato Sauce','l',4.000,1.000),
  ('Potato','kg',5.000,1.000),
  ('Carrot','kg',3.000,0.500),
  ('Bell Pepper','kg',2.000,0.400),
  ('Cabbage','kg',4.000,1.000),
  ('Green Papaya','kg',4.000,1.000),
  ('Corn','kg',3.000,0.500),
  ('Tamarind Mix','kg',2.000,0.500),
  ('Peanut Sauce','kg',3.000,0.600),
  ('Bagoong','kg',1.500,0.300),
  ('Egg','pcs',60.000,12.000),
  ('Pork Liver','kg',2.000,0.500),
  ('Spring Roll Wrapper','pack',20.000,5.000),
  ('Banana','kg',5.000,1.000),
  ('Jackfruit','kg',2.000,0.500),
  ('Brown Sugar','kg',3.000,0.500),
  ('Milk','l',8.000,2.000),
  ('Evaporated Milk','l',6.000,1.500),
  ('Coconut','pcs',20.000,5.000),
  ('Pandan Jelly','kg',2.000,0.500),
  ('Ube','kg',3.000,0.500),
  ('Sago Pearls','kg',2.000,0.500),
  ('Gulaman','kg',2.000,0.500),
  ('Ice','kg',20.000,5.000),
  ('Sugar','kg',5.000,1.000),
  ('Flour','kg',5.000,1.000),
  ('Salt','kg',2.000,0.500),
  ('Black Pepper','kg',1.000,0.200),
  ('Bay Leaves','pack',10.000,2.000),
  ('Chili','kg',1.000,0.200),
  ('Lemongrass','kg',1.500,0.300),
  ('Chicken Marinade','l',3.000,0.500),
  ('Annatto Oil','l',2.000,0.500),
  ('Pork Skin','kg',5.000,1.000),
  ('Peanuts','kg',3.000,0.500),
  ('Taro','kg',3.000,0.500),
  ('Fish Sauce','l',3.000,0.500),
  ('Pandan Extract','l',1.000,0.200),
  ('Caramel','kg',2.000,0.500),
  ('Egg Yolk','pcs',100.000,20.000);

-- Record opening stock movements once per seeded ingredient.
INSERT INTO stock_movements (ingredient_id, change_qty, quantity_after, reason, note, user_id)
SELECT i.id, i.quantity, i.quantity, 'initial', 'Demo opening stock seed', NULL FROM ingredients i
WHERE i.quantity > 0 AND i.name IN ('Chicken','Pork','Beef','Prawn','Tanigue','Tofu','Rice','Garlic','Onion','Ginger','Calamansi','Vinegar','Soy Sauce','Cooking Oil','Tomato Sauce','Potato','Carrot','Bell Pepper','Cabbage','Green Papaya','Corn','Tamarind Mix','Peanut Sauce','Bagoong','Egg','Pork Liver','Spring Roll Wrapper','Banana','Jackfruit','Brown Sugar','Milk','Evaporated Milk','Coconut','Pandan Jelly','Ube','Sago Pearls','Gulaman','Ice','Sugar','Flour','Salt','Black Pepper','Bay Leaves','Chili','Lemongrass','Chicken Marinade','Annatto Oil','Pork Skin','Peanuts','Taro','Fish Sauce','Pandan Extract','Caramel','Egg Yolk')
AND NOT EXISTS (SELECT 1 FROM stock_movements sm WHERE sm.ingredient_id = i.id AND sm.reason = 'initial' AND sm.note = 'Demo opening stock seed');

-- Recipe mappings use the menu's actual names and are idempotent.
INSERT INTO menu_item_ingredients (menu_item_id, ingredient_id, qty_per_serving)
SELECT m.id, i.id, r.qty FROM menu_items m JOIN (
SELECT 'Chicken Inasal' AS dish, 'Chicken' AS ingredient, 0.350 AS qty
UNION ALL
SELECT 'Chicken Inasal' AS dish, 'Rice' AS ingredient, 0.200 AS qty
UNION ALL
SELECT 'Chicken Inasal' AS dish, 'Calamansi' AS ingredient, 0.025 AS qty
UNION ALL
SELECT 'Chicken Inasal' AS dish, 'Chicken Marinade' AS ingredient, 0.080 AS qty
UNION ALL
SELECT 'Chicken Inasal' AS dish, 'Annatto Oil' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Chicken Inasal' AS dish, 'Garlic' AS ingredient, 0.010 AS qty
UNION ALL
SELECT 'Chicken Inasal' AS dish, 'Cooking Oil' AS ingredient, 0.015 AS qty
UNION ALL
SELECT 'Chicken Adobo' AS dish, 'Chicken' AS ingredient, 0.300 AS qty
UNION ALL
SELECT 'Chicken Adobo' AS dish, 'Rice' AS ingredient, 0.200 AS qty
UNION ALL
SELECT 'Chicken Adobo' AS dish, 'Soy Sauce' AS ingredient, 0.040 AS qty
UNION ALL
SELECT 'Chicken Adobo' AS dish, 'Vinegar' AS ingredient, 0.040 AS qty
UNION ALL
SELECT 'Chicken Adobo' AS dish, 'Garlic' AS ingredient, 0.015 AS qty
UNION ALL
SELECT 'Chicken Adobo' AS dish, 'Bay Leaves' AS ingredient, 0.001 AS qty
UNION ALL
SELECT 'Chicken Adobo' AS dish, 'Black Pepper' AS ingredient, 0.002 AS qty
UNION ALL
SELECT 'Beef Caldereta' AS dish, 'Beef' AS ingredient, 0.300 AS qty
UNION ALL
SELECT 'Beef Caldereta' AS dish, 'Tomato Sauce' AS ingredient, 0.080 AS qty
UNION ALL
SELECT 'Beef Caldereta' AS dish, 'Potato' AS ingredient, 0.100 AS qty
UNION ALL
SELECT 'Beef Caldereta' AS dish, 'Carrot' AS ingredient, 0.060 AS qty
UNION ALL
SELECT 'Beef Caldereta' AS dish, 'Bell Pepper' AS ingredient, 0.040 AS qty
UNION ALL
SELECT 'Beef Caldereta' AS dish, 'Garlic' AS ingredient, 0.010 AS qty
UNION ALL
SELECT 'Beef Caldereta' AS dish, 'Onion' AS ingredient, 0.030 AS qty
UNION ALL
SELECT 'Beef Caldereta' AS dish, 'Cooking Oil' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Beef Kare-Kare' AS dish, 'Beef' AS ingredient, 0.300 AS qty
UNION ALL
SELECT 'Beef Kare-Kare' AS dish, 'Peanut Sauce' AS ingredient, 0.100 AS qty
UNION ALL
SELECT 'Beef Kare-Kare' AS dish, 'Taro' AS ingredient, 0.080 AS qty
UNION ALL
SELECT 'Beef Kare-Kare' AS dish, 'Cabbage' AS ingredient, 0.080 AS qty
UNION ALL
SELECT 'Beef Kare-Kare' AS dish, 'Bagoong' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Beef Kare-Kare' AS dish, 'Peanuts' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Beef Kare-Kare' AS dish, 'Cooking Oil' AS ingredient, 0.015 AS qty
UNION ALL
SELECT 'Pork Sisig' AS dish, 'Pork' AS ingredient, 0.250 AS qty
UNION ALL
SELECT 'Pork Sisig' AS dish, 'Pork Liver' AS ingredient, 0.040 AS qty
UNION ALL
SELECT 'Pork Sisig' AS dish, 'Onion' AS ingredient, 0.050 AS qty
UNION ALL
SELECT 'Pork Sisig' AS dish, 'Chili' AS ingredient, 0.005 AS qty
UNION ALL
SELECT 'Pork Sisig' AS dish, 'Calamansi' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Pork Sisig' AS dish, 'Egg' AS ingredient, 1.000 AS qty
UNION ALL
SELECT 'Pork Sisig' AS dish, 'Cooking Oil' AS ingredient, 0.010 AS qty
UNION ALL
SELECT 'Crispy Pata' AS dish, 'Pork Skin' AS ingredient, 0.250 AS qty
UNION ALL
SELECT 'Crispy Pata' AS dish, 'Pork' AS ingredient, 0.400 AS qty
UNION ALL
SELECT 'Crispy Pata' AS dish, 'Garlic' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Crispy Pata' AS dish, 'Bay Leaves' AS ingredient, 0.002 AS qty
UNION ALL
SELECT 'Crispy Pata' AS dish, 'Black Pepper' AS ingredient, 0.003 AS qty
UNION ALL
SELECT 'Crispy Pata' AS dish, 'Cooking Oil' AS ingredient, 0.200 AS qty
UNION ALL
SELECT 'Crispy Pata' AS dish, 'Vinegar' AS ingredient, 0.040 AS qty
UNION ALL
SELECT 'Crispy Pata' AS dish, 'Soy Sauce' AS ingredient, 0.030 AS qty
UNION ALL
SELECT 'Lumpiang Shanghai' AS dish, 'Pork' AS ingredient, 0.080 AS qty
UNION ALL
SELECT 'Lumpiang Shanghai' AS dish, 'Carrot' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Lumpiang Shanghai' AS dish, 'Onion' AS ingredient, 0.010 AS qty
UNION ALL
SELECT 'Lumpiang Shanghai' AS dish, 'Spring Roll Wrapper' AS ingredient, 0.150 AS qty
UNION ALL
SELECT 'Lumpiang Shanghai' AS dish, 'Cooking Oil' AS ingredient, 0.050 AS qty
UNION ALL
SELECT 'Lumpiang Shanghai' AS dish, 'Garlic' AS ingredient, 0.005 AS qty
UNION ALL
SELECT 'Sinigang na Hipon' AS dish, 'Prawn' AS ingredient, 0.200 AS qty
UNION ALL
SELECT 'Sinigang na Hipon' AS dish, 'Tamarind Mix' AS ingredient, 0.025 AS qty
UNION ALL
SELECT 'Sinigang na Hipon' AS dish, 'Tomato Sauce' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Sinigang na Hipon' AS dish, 'Cabbage' AS ingredient, 0.050 AS qty
UNION ALL
SELECT 'Sinigang na Hipon' AS dish, 'Green Papaya' AS ingredient, 0.080 AS qty
UNION ALL
SELECT 'Sinigang na Hipon' AS dish, 'Onion' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Sinigang na Hipon' AS dish, 'Chili' AS ingredient, 0.003 AS qty
UNION ALL
SELECT 'Tinolang Manok' AS dish, 'Chicken' AS ingredient, 0.250 AS qty
UNION ALL
SELECT 'Tinolang Manok' AS dish, 'Ginger' AS ingredient, 0.015 AS qty
UNION ALL
SELECT 'Tinolang Manok' AS dish, 'Green Papaya' AS ingredient, 0.100 AS qty
UNION ALL
SELECT 'Tinolang Manok' AS dish, 'Lemongrass' AS ingredient, 0.010 AS qty
UNION ALL
SELECT 'Tinolang Manok' AS dish, 'Onion' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Tinolang Manok' AS dish, 'Fish Sauce' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Tokwa''t Baboy' AS dish, 'Tofu' AS ingredient, 0.150 AS qty
UNION ALL
SELECT 'Tokwa''t Baboy' AS dish, 'Pork' AS ingredient, 0.120 AS qty
UNION ALL
SELECT 'Tokwa''t Baboy' AS dish, 'Soy Sauce' AS ingredient, 0.025 AS qty
UNION ALL
SELECT 'Tokwa''t Baboy' AS dish, 'Vinegar' AS ingredient, 0.030 AS qty
UNION ALL
SELECT 'Tokwa''t Baboy' AS dish, 'Onion' AS ingredient, 0.030 AS qty
UNION ALL
SELECT 'Tokwa''t Baboy' AS dish, 'Garlic' AS ingredient, 0.005 AS qty
UNION ALL
SELECT 'Tokwa''t Baboy' AS dish, 'Cooking Oil' AS ingredient, 0.025 AS qty
UNION ALL
SELECT 'Kinilaw na Tanigue' AS dish, 'Tanigue' AS ingredient, 0.180 AS qty
UNION ALL
SELECT 'Kinilaw na Tanigue' AS dish, 'Vinegar' AS ingredient, 0.050 AS qty
UNION ALL
SELECT 'Kinilaw na Tanigue' AS dish, 'Calamansi' AS ingredient, 0.030 AS qty
UNION ALL
SELECT 'Kinilaw na Tanigue' AS dish, 'Ginger' AS ingredient, 0.010 AS qty
UNION ALL
SELECT 'Kinilaw na Tanigue' AS dish, 'Onion' AS ingredient, 0.030 AS qty
UNION ALL
SELECT 'Kinilaw na Tanigue' AS dish, 'Chili' AS ingredient, 0.003 AS qty
UNION ALL
SELECT 'Bulalo' AS dish, 'Beef' AS ingredient, 0.350 AS qty
UNION ALL
SELECT 'Bulalo' AS dish, 'Corn' AS ingredient, 0.080 AS qty
UNION ALL
SELECT 'Bulalo' AS dish, 'Cabbage' AS ingredient, 0.050 AS qty
UNION ALL
SELECT 'Bulalo' AS dish, 'Onion' AS ingredient, 0.030 AS qty
UNION ALL
SELECT 'Bulalo' AS dish, 'Black Pepper' AS ingredient, 0.002 AS qty
UNION ALL
SELECT 'Bulalo' AS dish, 'Salt' AS ingredient, 0.003 AS qty
UNION ALL
SELECT 'Halo-Halo' AS dish, 'Evaporated Milk' AS ingredient, 0.080 AS qty
UNION ALL
SELECT 'Halo-Halo' AS dish, 'Ube' AS ingredient, 0.040 AS qty
UNION ALL
SELECT 'Halo-Halo' AS dish, 'Coconut' AS ingredient, 0.050 AS qty
UNION ALL
SELECT 'Halo-Halo' AS dish, 'Pandan Jelly' AS ingredient, 0.040 AS qty
UNION ALL
SELECT 'Halo-Halo' AS dish, 'Sago Pearls' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Halo-Halo' AS dish, 'Gulaman' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Halo-Halo' AS dish, 'Ice' AS ingredient, 0.250 AS qty
UNION ALL
SELECT 'Halo-Halo' AS dish, 'Sugar' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Halo-Halo' AS dish, 'Caramel' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Leche Flan' AS dish, 'Egg Yolk' AS ingredient, 3.000 AS qty
UNION ALL
SELECT 'Leche Flan' AS dish, 'Milk' AS ingredient, 0.050 AS qty
UNION ALL
SELECT 'Leche Flan' AS dish, 'Sugar' AS ingredient, 0.025 AS qty
UNION ALL
SELECT 'Leche Flan' AS dish, 'Caramel' AS ingredient, 0.025 AS qty
UNION ALL
SELECT 'Turon with Langka' AS dish, 'Banana' AS ingredient, 0.150 AS qty
UNION ALL
SELECT 'Turon with Langka' AS dish, 'Jackfruit' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Turon with Langka' AS dish, 'Spring Roll Wrapper' AS ingredient, 0.100 AS qty
UNION ALL
SELECT 'Turon with Langka' AS dish, 'Brown Sugar' AS ingredient, 0.025 AS qty
UNION ALL
SELECT 'Turon with Langka' AS dish, 'Cooking Oil' AS ingredient, 0.030 AS qty
UNION ALL
SELECT 'Buko Pandan' AS dish, 'Coconut' AS ingredient, 0.150 AS qty
UNION ALL
SELECT 'Buko Pandan' AS dish, 'Pandan Jelly' AS ingredient, 0.080 AS qty
UNION ALL
SELECT 'Buko Pandan' AS dish, 'Milk' AS ingredient, 0.050 AS qty
UNION ALL
SELECT 'Buko Pandan' AS dish, 'Sugar' AS ingredient, 0.020 AS qty
UNION ALL
SELECT 'Buko Pandan' AS dish, 'Pandan Extract' AS ingredient, 0.003 AS qty
UNION ALL
SELECT 'Buko Pandan' AS dish, 'Ice' AS ingredient, 0.080 AS qty
UNION ALL
SELECT 'Sago''t Gulaman' AS dish, 'Sago Pearls' AS ingredient, 0.040 AS qty
UNION ALL
SELECT 'Sago''t Gulaman' AS dish, 'Gulaman' AS ingredient, 0.040 AS qty
UNION ALL
SELECT 'Sago''t Gulaman' AS dish, 'Brown Sugar' AS ingredient, 0.030 AS qty
UNION ALL
SELECT 'Sago''t Gulaman' AS dish, 'Ice' AS ingredient, 0.200 AS qty
UNION ALL
SELECT 'Calamansi Juice' AS dish, 'Calamansi' AS ingredient, 0.050 AS qty
UNION ALL
SELECT 'Calamansi Juice' AS dish, 'Sugar' AS ingredient, 0.025 AS qty
UNION ALL
SELECT 'Calamansi Juice' AS dish, 'Ice' AS ingredient, 0.200 AS qty
) r ON r.dish = m.name JOIN ingredients i ON i.name = r.ingredient
ON DUPLICATE KEY UPDATE qty_per_serving = VALUES(qty_per_serving);
