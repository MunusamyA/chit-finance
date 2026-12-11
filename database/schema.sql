-- =====================================================================
-- Chit Finance — core schema (MySQL 5.7+ / MariaDB 10.3+), based on the PHP starter kit
-- Same design as the distributor app:
--   roles.role_type  1 = plan (Basic/Medium/Premium)  2 = platform  3 = business role
--   permissions      = menu.available_action_ids ∩ role actions (∩ branch plan for type 3)
-- Fresh install: import this file, then open platform-register.php once.
-- =====================================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- Tenants
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS companies (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_name  VARCHAR(150) NOT NULL,
  company_code  VARCHAR(30)  NOT NULL,
  gstin         VARCHAR(15)  NULL,
  email         VARCHAR(150) NULL,
  mobile        VARCHAR(15)  NULL,
  address       VARCHAR(255) NULL,
  city          VARCHAR(80)  NULL,
  state_code    CHAR(2)      NULL,
  pincode       VARCHAR(6)   NULL,
  logo_path     VARCHAR(255) NULL,
  status        TINYINT(1)   NOT NULL DEFAULT 1,
  created_by    INT UNSIGNED NULL,
  created_at    DATETIME     NOT NULL,
  updated_at    DATETIME     NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_company_code (company_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS branches (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id   INT UNSIGNED NOT NULL,
  branch_name  VARCHAR(150) NOT NULL,
  branch_code  VARCHAR(30)  NOT NULL,
  role_id      INT UNSIGNED NULL COMMENT 'plan role (roles.role_type = 1)',
  subscription_cycle    VARCHAR(10) NULL COMMENT 'current: trial | monthly | yearly | lifetime. NULL = no subscription limit',
  subscription_ends_on  DATE        NULL COMMENT 'last valid day of the current subscription; NULL with lifetime = never ends',
  state_code   CHAR(2)      NULL,
  mobile       VARCHAR(15)  NULL,
  email        VARCHAR(150) NULL,
  address      VARCHAR(255) NULL,
  status       TINYINT(1)   NOT NULL DEFAULT 1,
  created_by   INT UNSIGNED NULL,
  created_at   DATETIME     NOT NULL,
  updated_at   DATETIME     NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_branch_code (company_id, branch_code),
  KEY ix_branch_plan (role_id),
  KEY ix_branch_expiry (subscription_ends_on),
  CONSTRAINT fk_branch_company FOREIGN KEY (company_id) REFERENCES companies (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Roles, users
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS roles (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  branch_id   INT UNSIGNED NULL COMMENT 'business roles: branch that created it (shared by the whole business). NULL for plan and platform roles',
  role_name   VARCHAR(80)  NOT NULL,
  role_type   TINYINT      NOT NULL COMMENT '1 plan, 2 platform, 3 business',
  status      TINYINT(1)   NOT NULL DEFAULT 1,
  created_by  INT UNSIGNED NULL,
  created_at  DATETIME     NOT NULL,
  updated_at  DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY ix_role_branch (branch_id, role_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  branch_id      INT UNSIGNED NULL COMMENT 'NULL = platform user; business comes from branches.company_id',
  role_id        INT UNSIGNED NOT NULL,
  name           VARCHAR(120) NOT NULL,
  username       VARCHAR(60)  NOT NULL,
  email          VARCHAR(150) NULL,
  mobile         VARCHAR(15)  NULL,
  password_hash  VARCHAR(255) NOT NULL,
  token_version  INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'bump to sign out everywhere',
  last_login_at  DATETIME     NULL,
  status         TINYINT(1)   NOT NULL DEFAULT 1,
  created_by     INT UNSIGNED NULL,
  created_at     DATETIME     NOT NULL,
  updated_at     DATETIME     NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_username (username),
  KEY ix_user_branch (branch_id),
  CONSTRAINT fk_user_role FOREIGN KEY (role_id) REFERENCES roles (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Permissions
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS permission_actions (
  id           INT UNSIGNED NOT NULL,
  action_name  VARCHAR(60)  NOT NULL,
  purpose      VARCHAR(255) NULL,
  group_id     TINYINT      NOT NULL DEFAULT 1,
  sort_order   INT          NOT NULL DEFAULT 0,
  status       TINYINT(1)   NOT NULL DEFAULT 1,
  created_by   INT UNSIGNED NULL,
  updated_by   INT UNSIGNED NULL,
  created_at   DATETIME     NOT NULL,
  updated_at   DATETIME     NOT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS menus (
  id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  parent_id             INT UNSIGNED NULL,
  menu_name             VARCHAR(80)  NOT NULL,
  menu_path             VARCHAR(120) NOT NULL COMMENT 'page file, or a group key',
  icon                  VARCHAR(60)  NULL COMMENT 'lucide icon name',
  available_action_ids  VARCHAR(255) NOT NULL DEFAULT '1',
  show_in_sidebar       TINYINT(1)   NOT NULL DEFAULT 1,
  platform_only         TINYINT(1)   NOT NULL DEFAULT 0,
  sort_order            INT          NOT NULL DEFAULT 0,
  status                TINYINT(1)   NOT NULL DEFAULT 1,
  created_at            DATETIME     NOT NULL,
  updated_at            DATETIME     NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_menu_path (menu_path),
  KEY ix_menu_parent (parent_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS role_permissions (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  role_id     INT UNSIGNED NOT NULL,
  menu_id     INT UNSIGNED NOT NULL,
  action_ids  VARCHAR(255) NOT NULL DEFAULT '',
  status      TINYINT(1)   NOT NULL DEFAULT 1,
  created_at  DATETIME     NOT NULL,
  updated_at  DATETIME     NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_role_menu (role_id, menu_id),
  CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE,
  CONSTRAINT fk_rp_menu FOREIGN KEY (menu_id) REFERENCES menus (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Settings
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS app_settings (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  branch_id      INT UNSIGNED NULL COMMENT 'NULL = platform-wide value',
  setting_key    VARCHAR(80)  NOT NULL,
  setting_value  TEXT         NULL,
  description    VARCHAR(255) NULL,
  updated_by     INT UNSIGNED NULL,
  created_at     DATETIME     NOT NULL,
  updated_at     DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY ix_setting (setting_key, branch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS email_settings (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  branch_id        INT UNSIGNED NULL COMMENT 'NULL = platform default',
  smtp_host        VARCHAR(150) NOT NULL,
  smtp_port        INT          NOT NULL DEFAULT 587,
  smtp_encryption  VARCHAR(10)  NOT NULL DEFAULT 'tls',
  smtp_auth        TINYINT(1)   NOT NULL DEFAULT 1,
  smtp_username    VARCHAR(150) NULL,
  smtp_password    TEXT         NULL COMMENT 'encrypted with APP_ENCRYPTION_KEY',
  from_email       VARCHAR(150) NOT NULL,
  from_name        VARCHAR(120) NULL,
  reply_to_email   VARCHAR(150) NULL,
  reply_to_name    VARCHAR(120) NULL,
  timeout_seconds  INT          NOT NULL DEFAULT 20,
  status           TINYINT(1)   NOT NULL DEFAULT 1,
  created_by       INT UNSIGNED NULL,
  created_at       DATETIME     NOT NULL,
  updated_at       DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY ix_mail_branch (branch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS number_series (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  branch_id      INT UNSIGNED NOT NULL,
  document_type  VARCHAR(40)  NOT NULL,
  prefix         VARCHAR(20)  NOT NULL DEFAULT '',
  pad_length     TINYINT      NOT NULL DEFAULT 5,
  yearly_reset   TINYINT(1)   NOT NULL DEFAULT 1,
  period_key     VARCHAR(10)  NOT NULL DEFAULT '',
  next_number    INT UNSIGNED NOT NULL DEFAULT 1,
  updated_at     DATETIME     NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_series (branch_id, document_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Generic masters (units, categories, brands, routes, ...)
-- One table for every simple master; the list of types lives in include/masters-config.php
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS masters (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  branch_id    INT UNSIGNED NOT NULL COMMENT 'branch that created it; shared by every branch of the business (via branches.company_id)',
  master_type  VARCHAR(40)  NOT NULL,
  code         VARCHAR(30)  NULL,
  name         VARCHAR(150) NOT NULL,
  extra        TEXT         NULL COMMENT 'JSON for type-specific fields',
  sort_order   INT          NOT NULL DEFAULT 0,
  status       TINYINT(1)   NOT NULL DEFAULT 1,
  created_by   INT UNSIGNED NULL,
  created_at   DATETIME     NOT NULL,
  updated_at   DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY ix_master_type (branch_id, master_type, status),
  KEY ix_master_name (master_type, name)   -- "no duplicate name per business" is checked in api/masters.php
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Subscriptions (per branch). The plan itself is branches.role_id.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS plan_prices (
  id             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  role_id        INT UNSIGNED  NOT NULL COMMENT 'plan (roles.role_type = 1)',
  billing_cycle  VARCHAR(10)   NOT NULL COMMENT 'monthly | yearly | lifetime',
  price          DECIMAL(12,2) NOT NULL,
  updated_at     DATETIME      NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_plan_cycle (role_id, billing_cycle)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS subscriptions (
  id             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  branch_id      INT UNSIGNED  NOT NULL,
  role_id        INT UNSIGNED  NOT NULL COMMENT 'plan bought',
  billing_cycle  VARCHAR(10)   NOT NULL COMMENT 'trial | monthly | yearly | lifetime',
  starts_on      DATE          NOT NULL,
  ends_on        DATE          NULL COMMENT 'NULL = lifetime',
  amount         DECIMAL(12,2) NOT NULL DEFAULT 0,
  payment_mode   VARCHAR(20)   NULL COMMENT 'Cash | UPI | Bank transfer | Card | Cheque | Free',
  payment_ref    VARCHAR(60)   NULL,
  note           VARCHAR(255)  NULL,
  created_by     INT UNSIGNED  NULL,
  created_at     DATETIME      NOT NULL,
  PRIMARY KEY (id),
  KEY ix_sub_branch (branch_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Security & audit
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS login_attempts (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username      VARCHAR(60)  NOT NULL,
  branch_id     INT UNSIGNED NULL COMMENT 'NULL when the username does not exist or is a platform user',
  ip_address    VARCHAR(45)  NOT NULL,
  success       TINYINT(1)   NOT NULL DEFAULT 0,
  attempted_at  DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY ix_attempt_user (username, attempted_at),
  KEY ix_attempt_ip (ip_address, attempted_at),
  KEY ix_attempt_branch (branch_id, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_logs (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  branch_id   INT UNSIGNED NULL COMMENT 'business comes from branches.company_id; NULL = platform-only action',
  user_id     INT UNSIGNED NOT NULL,
  menu_id     INT UNSIGNED NULL,
  action_id   INT UNSIGNED NOT NULL,
  record_id   INT UNSIGNED NULL,
  old_data    MEDIUMTEXT   NULL,
  new_data    MEDIUMTEXT   NULL,
  ip_address  VARCHAR(45)  NULL,
  created_at  DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY ix_audit_branch (branch_id, id),
  KEY ix_audit_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- Chit fund tables
--   chit_members : people who join chits. Shared by every branch of the business
--                  (branch_id = branch that registered them; business = branches.company_id)
--   chit_groups  : one chit group, run by one branch
--   chit_tickets : a member's seat in a group (one member can hold several tickets)
-- Money columns are DECIMAL(14,2) — never FLOAT for money.
-- =====================================================================
CREATE TABLE IF NOT EXISTS chit_members (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  branch_id        INT UNSIGNED NOT NULL COMMENT 'branch that registered the member; shared by the whole business',
  member_code      VARCHAR(30)  NOT NULL,
  name             VARCHAR(120) NOT NULL,
  guardian_name    VARCHAR(120) NULL COMMENT 'father / husband name',
  mobile           VARCHAR(15)  NOT NULL,
  alt_mobile       VARCHAR(15)  NULL,
  email            VARCHAR(150) NULL,
  date_of_birth    DATE         NULL,
  occupation       VARCHAR(100) NULL,
  address          VARCHAR(255) NULL,
  city             VARCHAR(80)  NULL,
  pincode          VARCHAR(6)   NULL,
  id_proof_type    VARCHAR(30)  NULL COMMENT 'Aadhaar / PAN / Voter ID / Driving licence / Ration card',
  id_proof_number  VARCHAR(30)  NULL,
  nominee_name     VARCHAR(120) NULL,
  nominee_relation VARCHAR(40)  NULL,
  nominee_mobile   VARCHAR(15)  NULL,
  notes            VARCHAR(255) NULL,
  is_company       TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '1 = this member is the company / foreman (holds the company ticket)',
  status           TINYINT(1)   NOT NULL DEFAULT 1,
  created_by       INT UNSIGNED NULL,
  created_at       DATETIME     NOT NULL,
  updated_at       DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY ix_member_branch (branch_id, status),
  KEY ix_member_code (member_code),
  KEY ix_member_mobile (mobile)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chit_groups (
  id                     INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  branch_id              INT UNSIGNED  NOT NULL COMMENT 'branch that runs the group',
  group_code             VARCHAR(30)   NOT NULL,
  group_name             VARCHAR(120)  NOT NULL,
  registration_no        VARCHAR(60)   NULL COMMENT 'registrar / PSO number, if registered',
  chit_value             DECIMAL(14,2) NOT NULL COMMENT 'full prize amount, e.g. 100000.00',
  total_tickets          SMALLINT UNSIGNED NOT NULL COMMENT 'seats in the group = prizes in total (every ticket wins once; winners per draw can vary)',
  collection_frequency   VARCHAR(12)   NOT NULL DEFAULT 'monthly' COMMENT 'daily | weekly | fortnightly | monthly',
  installment_count      SMALLINT UNSIGNED NOT NULL COMMENT 'how many times each ticket pays',
  installment_amount     DECIMAL(14,2) NOT NULL COMMENT 'full due per installment before dividend = chit_value / installment_count',
  draw_every             TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'usual gap between draws (each draw decides its own winners until every ticket has won)',
  draw_unit              VARCHAR(8)    NOT NULL DEFAULT 'month' COMMENT 'week | month',
  selection_method       VARCHAR(20)   NOT NULL DEFAULT 'auction' COMMENT 'auction | tender | draw | auction_draw (auction, draw when no bids)',
  max_discount_percent   DECIMAL(5,2)  NULL COMMENT 'highest discount a bid may offer (auction/tender); NULL = no cap',
  commission_percent     DECIMAL(5,2)  NOT NULL DEFAULT 5.00 COMMENT 'foreman commission on chit value',
  company_first_prize    TINYINT(1)    NOT NULL DEFAULT 0 COMMENT '1 = draw 1 goes to the company''s own ticket (a member marked is_company), no auction',
  dividend_mode          VARCHAR(20)   NOT NULL DEFAULT 'reduce_next_due' COMMENT 'reduce_next_due | pay_cash',
  late_fee_type          VARCHAR(10)   NOT NULL DEFAULT 'none' COMMENT 'none | flat | percent',
  late_fee_value         DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  grace_days             TINYINT UNSIGNED NOT NULL DEFAULT 0,
  start_date             DATE          NOT NULL COMMENT 'first installment date',
  group_state            VARCHAR(10)   NOT NULL DEFAULT 'forming' COMMENT 'forming | running | closed',
  notes                  VARCHAR(255)  NULL,
  status                 TINYINT(1)    NOT NULL DEFAULT 1,
  created_by             INT UNSIGNED  NULL,
  created_at             DATETIME      NOT NULL,
  updated_at             DATETIME      NOT NULL,
  PRIMARY KEY (id),
  KEY ix_group_branch (branch_id, status),
  KEY ix_group_code (group_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chit_tickets (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  group_id    INT UNSIGNED NOT NULL,
  member_id   INT UNSIGNED NOT NULL,
  ticket_no   SMALLINT UNSIGNED NOT NULL COMMENT '1..total_tickets inside the group',
  joined_on   DATE         NOT NULL,
  notes       VARCHAR(255) NULL,
  status      TINYINT(1)   NOT NULL DEFAULT 1 COMMENT '0 = removed from the group (seat is free again)',
  created_by  INT UNSIGNED NULL,
  created_at  DATETIME     NOT NULL,
  updated_at  DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY ix_ticket_no (group_id, ticket_no, status),   -- "one active ticket per seat" is checked in api/chit-tickets.php
  KEY ix_ticket_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- Dues, prizes and collections
--   chit_dues           : one row per ticket per installment, made when the group starts (Running)
--                         net due = amount - dividend; paid_amount grows with receipts
--   chit_draws          : one draw of a group (draw_no 1, 2, …)
--   chit_prizes         : winner(s) of a draw: discount, commission, prize, dividend share; payout
--   chit_dividend_items : where each draw's dividend was taken off (so a draw can be undone)
--   chit_receipts       : money received from a member (RCT/26-27/00001); status 0 = cancelled
--   chit_receipt_items  : which dues a receipt paid
-- =====================================================================
CREATE TABLE IF NOT EXISTS chit_dues (
  id              INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  group_id        INT UNSIGNED  NOT NULL,
  ticket_id       INT UNSIGNED  NOT NULL,
  installment_no  SMALLINT UNSIGNED NOT NULL,
  due_date        DATE          NOT NULL,
  amount          DECIMAL(14,2) NOT NULL COMMENT 'installment before dividend',
  dividend        DECIMAL(14,2) NOT NULL DEFAULT 0.00 COMMENT 'taken off by draws',
  paid_amount     DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  created_at      DATETIME      NOT NULL,
  updated_at      DATETIME      NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY ux_due (ticket_id, installment_no),
  KEY ix_due_group (group_id, installment_no),
  KEY ix_due_date (due_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chit_draws (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  group_id    INT UNSIGNED NOT NULL,
  draw_no     SMALLINT UNSIGNED NOT NULL,
  draw_date   DATE         NOT NULL,
  dividend_per_ticket DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  notes       VARCHAR(255) NULL,
  created_by  INT UNSIGNED NULL,
  created_at  DATETIME     NOT NULL,
  updated_at  DATETIME     NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY ux_draw (group_id, draw_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chit_prizes (
  id                 INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  draw_id            INT UNSIGNED  NOT NULL,
  group_id           INT UNSIGNED  NOT NULL,
  ticket_id          INT UNSIGNED  NOT NULL,
  is_company         TINYINT(1)    NOT NULL DEFAULT 0 COMMENT '1 = first prize to the company (no discount)',
  discount_amount    DECIMAL(14,2) NOT NULL DEFAULT 0.00 COMMENT 'bid / discount given up by the winner',
  commission_amount  DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  dividend_amount    DECIMAL(14,2) NOT NULL DEFAULT 0.00 COMMENT 'discount - commission, shared by all tickets',
  prize_amount       DECIMAL(14,2) NOT NULL COMMENT 'chit value - discount',
  paid_on            DATE          NULL,
  deducted_amount    DECIMAL(14,2) NOT NULL DEFAULT 0.00 COMMENT 'pending dues taken off at payout',
  paid_amount        DECIMAL(14,2) NOT NULL DEFAULT 0.00 COMMENT 'cash/bank actually given',
  payout_mode        VARCHAR(20)   NULL,
  payout_reference   VARCHAR(60)   NULL,
  payout_receipt_id  INT UNSIGNED  NULL COMMENT 'receipt that paid the deducted dues',
  created_at         DATETIME      NOT NULL,
  updated_at         DATETIME      NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY ux_prize_ticket (ticket_id) COMMENT 'every ticket wins once',
  KEY ix_prize_draw (draw_id),
  KEY ix_prize_group (group_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chit_dividend_items (
  id        INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  draw_id   INT UNSIGNED  NOT NULL,
  due_id    INT UNSIGNED  NOT NULL,
  amount    DECIMAL(14,2) NOT NULL,
  PRIMARY KEY (id),
  KEY ix_div_draw (draw_id),
  KEY ix_div_due (due_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chit_receipts (
  id            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  branch_id     INT UNSIGNED  NOT NULL COMMENT 'branch that took the money',
  receipt_no    VARCHAR(40)   NOT NULL,
  member_id     INT UNSIGNED  NOT NULL,
  receipt_date  DATE          NOT NULL,
  amount        DECIMAL(14,2) NOT NULL,
  mode          VARCHAR(20)   NOT NULL COMMENT 'cash | upi | bank | cheque | prize (taken from a prize)',
  reference     VARCHAR(60)   NULL COMMENT 'UPI / cheque / bank ref',
  notes         VARCHAR(255)  NULL,
  status        TINYINT(1)    NOT NULL DEFAULT 1 COMMENT '0 = cancelled',
  cancelled_by  INT UNSIGNED  NULL,
  cancelled_at  DATETIME      NULL,
  created_by    INT UNSIGNED  NULL,
  created_at    DATETIME      NOT NULL,
  updated_at    DATETIME      NOT NULL,
  PRIMARY KEY (id),
  KEY ix_receipt_branch (branch_id, receipt_date),
  KEY ix_receipt_member (member_id),
  KEY ix_receipt_no (receipt_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chit_receipt_items (
  id          INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  receipt_id  INT UNSIGNED  NOT NULL,
  due_id      INT UNSIGNED  NOT NULL,
  amount      DECIMAL(14,2) NOT NULL,
  PRIMARY KEY (id),
  KEY ix_item_receipt (receipt_id),
  KEY ix_item_due (due_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
