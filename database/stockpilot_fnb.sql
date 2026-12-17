-- =====================================================================
-- StockPilot AI - Database stockpilot_fnb
-- Target: MySQL 8 / MariaDB 10.4+ (XAMPP)
-- Cara import: HeidiSQL / phpMyAdmin -> Import, atau
--   mysql -u root < stockpilot_fnb.sql
-- Hanya struktur tabel (tanpa data). Import ulang tidak menimpa/menghapus tabel & data yang sudah ada.
-- Di hosting: hapus baris CREATE DATABASE & USE, lalu pilih database dari panel.
-- =====================================================================
CREATE DATABASE IF NOT EXISTS stockpilot_fnb CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE stockpilot_fnb;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------- GRUP 1: KAFE, USER, MENU, RESEP, STOK ----------
CREATE TABLE IF NOT EXISTS cafes (
  id_cafe INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama_cafe VARCHAR(120) NOT NULL,
  alamat VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS users (
  id_user INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_cafe INT UNSIGNED NOT NULL,
  nama VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('owner','cashier') NOT NULL DEFAULT 'cashier',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_cafe (id_cafe),
  CONSTRAINT fk_users_cafe FOREIGN KEY (id_cafe) REFERENCES cafes(id_cafe)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS categories (
  id_category INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_cafe INT UNSIGNED NOT NULL,
  nama_category VARCHAR(80) NOT NULL,
  KEY idx_cat_cafe (id_cafe),
  CONSTRAINT fk_cat_cafe FOREIGN KEY (id_cafe) REFERENCES cafes(id_cafe)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS menu_items (
  id_menu INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_cafe INT UNSIGNED NOT NULL,
  id_category INT UNSIGNED NOT NULL,
  nama_menu VARCHAR(120) NOT NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  KEY idx_menu_cafe (id_cafe),
  KEY idx_menu_cat (id_category),
  CONSTRAINT fk_menu_cafe FOREIGN KEY (id_cafe) REFERENCES cafes(id_cafe),
  CONSTRAINT fk_menu_cat FOREIGN KEY (id_category) REFERENCES categories(id_category)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS menu_variants (
  id_variant INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_menu INT UNSIGNED NOT NULL,
  nama_variant VARCHAR(60) NOT NULL,
  harga DECIMAL(12,2) NOT NULL,
  KEY idx_var_menu (id_menu),
  CONSTRAINT fk_var_menu FOREIGN KEY (id_menu) REFERENCES menu_items(id_menu) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS menu_addons (
  id_addon INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_cafe INT UNSIGNED NOT NULL,
  nama_addon VARCHAR(80) NOT NULL,
  harga DECIMAL(12,2) NOT NULL,
  KEY idx_addon_cafe (id_cafe),
  CONSTRAINT fk_addon_cafe FOREIGN KEY (id_cafe) REFERENCES cafes(id_cafe)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS menu_variant_addons (
  id_variant INT UNSIGNED NOT NULL,
  id_addon INT UNSIGNED NOT NULL,
  PRIMARY KEY (id_variant, id_addon),
  CONSTRAINT fk_mva_var FOREIGN KEY (id_variant) REFERENCES menu_variants(id_variant) ON DELETE CASCADE,
  CONSTRAINT fk_mva_addon FOREIGN KEY (id_addon) REFERENCES menu_addons(id_addon) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ingredients (
  id_ingredient INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_cafe INT UNSIGNED NOT NULL,
  nama_bahan VARCHAR(100) NOT NULL,
  satuan VARCHAR(20) NOT NULL,
  stok DECIMAL(14,2) NOT NULL DEFAULT 0,
  minimum_stok DECIMAL(14,2) NOT NULL DEFAULT 0,
  harga_rata2 DECIMAL(14,4) NOT NULL DEFAULT 0 COMMENT 'harga per satuan, untuk estimasi HPP',
  KEY idx_ing_cafe (id_cafe),
  CONSTRAINT fk_ing_cafe FOREIGN KEY (id_cafe) REFERENCES cafes(id_cafe)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS recipes (
  id_recipe INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_variant INT UNSIGNED NOT NULL,
  UNIQUE KEY uq_recipe_variant (id_variant),
  CONSTRAINT fk_recipe_var FOREIGN KEY (id_variant) REFERENCES menu_variants(id_variant) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS recipe_items (
  id_recipe INT UNSIGNED NOT NULL,
  id_ingredient INT UNSIGNED NOT NULL,
  jumlah_pemakaian DECIMAL(14,2) NOT NULL,
  PRIMARY KEY (id_recipe, id_ingredient),
  CONSTRAINT fk_ri_recipe FOREIGN KEY (id_recipe) REFERENCES recipes(id_recipe) ON DELETE CASCADE,
  CONSTRAINT fk_ri_ing FOREIGN KEY (id_ingredient) REFERENCES ingredients(id_ingredient)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS stock_movements (
  id_movement INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_ingredient INT UNSIGNED NOT NULL,
  jenis ENUM('sale','purchase','adjustment','waste') NOT NULL,
  jumlah DECIMAL(14,2) NOT NULL COMMENT 'negatif = stok keluar',
  ref_type VARCHAR(30) NULL COMMENT 'sale / purchase / manual',
  ref_id INT UNSIGNED NULL,
  tanggal DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_sm_ing (id_ingredient),
  KEY idx_sm_ref (ref_type, ref_id),
  CONSTRAINT fk_sm_ing FOREIGN KEY (id_ingredient) REFERENCES ingredients(id_ingredient)
) ENGINE=InnoDB;

-- ---------- GRUP 2: PENJUALAN & KASIR ----------
CREATE TABLE IF NOT EXISTS cash_sessions (
  id_session INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_cafe INT UNSIGNED NOT NULL,
  id_user INT UNSIGNED NOT NULL,
  waktu_buka DATETIME NOT NULL,
  waktu_tutup DATETIME NULL,
  saldo_awal DECIMAL(14,2) NOT NULL DEFAULT 0,
  saldo_ekspektasi DECIMAL(14,2) NULL,
  saldo_aktual DECIMAL(14,2) NULL,
  selisih DECIMAL(14,2) NULL,
  status ENUM('open','pending_close','closed') NOT NULL DEFAULT 'open',
  KEY idx_cs_cafe (id_cafe, waktu_buka),
  KEY idx_cs_user (id_user),
  CONSTRAINT fk_cs_cafe FOREIGN KEY (id_cafe) REFERENCES cafes(id_cafe),
  CONSTRAINT fk_cs_user FOREIGN KEY (id_user) REFERENCES users(id_user)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS cash_movements (
  id_movement INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_session INT UNSIGNED NOT NULL,
  jenis ENUM('cash_in','cash_out') NOT NULL,
  jumlah DECIMAL(14,2) NOT NULL,
  keterangan VARCHAR(255) NULL,
  waktu DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_cm_session (id_session),
  CONSTRAINT fk_cm_session FOREIGN KEY (id_session) REFERENCES cash_sessions(id_session) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS cash_counts (
  id_count INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_session INT UNSIGNED NOT NULL,
  nominal INT UNSIGNED NOT NULL,
  jumlah_lembar INT UNSIGNED NOT NULL,
  subtotal DECIMAL(14,2) NOT NULL,
  KEY idx_cc_session (id_session),
  CONSTRAINT fk_cc_session FOREIGN KEY (id_session) REFERENCES cash_sessions(id_session) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sales (
  id_sale INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_cafe INT UNSIGNED NOT NULL,
  id_session INT UNSIGNED NULL,
  id_user INT UNSIGNED NOT NULL,
  nomor_transaksi VARCHAR(30) NOT NULL,
  sumber ENUM('manual','ai') NOT NULL DEFAULT 'manual',
  tanggal DATETIME NOT NULL,
  subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,
  diskon DECIMAL(14,2) NOT NULL DEFAULT 0,
  total DECIMAL(14,2) NOT NULL DEFAULT 0,
  status ENUM('draft','paid','void','refunded') NOT NULL DEFAULT 'draft',
  UNIQUE KEY uq_sales_nomor (nomor_transaksi),
  KEY idx_sales_cafe_tgl (id_cafe, tanggal),
  KEY idx_sales_session (id_session),
  CONSTRAINT fk_sales_cafe FOREIGN KEY (id_cafe) REFERENCES cafes(id_cafe),
  CONSTRAINT fk_sales_session FOREIGN KEY (id_session) REFERENCES cash_sessions(id_session),
  CONSTRAINT fk_sales_user FOREIGN KEY (id_user) REFERENCES users(id_user)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sale_items (
  id_sale_item INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_sale INT UNSIGNED NOT NULL,
  id_variant INT UNSIGNED NOT NULL,
  jumlah INT UNSIGNED NOT NULL,
  harga_satuan DECIMAL(12,2) NOT NULL COMMENT 'salinan harga saat transaksi',
  subtotal DECIMAL(14,2) NOT NULL,
  KEY idx_si_sale (id_sale),
  KEY idx_si_var (id_variant),
  CONSTRAINT fk_si_sale FOREIGN KEY (id_sale) REFERENCES sales(id_sale) ON DELETE CASCADE,
  CONSTRAINT fk_si_var FOREIGN KEY (id_variant) REFERENCES menu_variants(id_variant)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sale_item_addons (
  id_sale_item INT UNSIGNED NOT NULL,
  id_addon INT UNSIGNED NOT NULL,
  harga DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (id_sale_item, id_addon),
  CONSTRAINT fk_sia_item FOREIGN KEY (id_sale_item) REFERENCES sale_items(id_sale_item) ON DELETE CASCADE,
  CONSTRAINT fk_sia_addon FOREIGN KEY (id_addon) REFERENCES menu_addons(id_addon)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payments (
  id_payment INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_sale INT UNSIGNED NOT NULL,
  metode ENUM('cash','qris','debit','transfer') NOT NULL,
  jumlah DECIMAL(14,2) NOT NULL,
  status ENUM('pending','paid','failed') NOT NULL DEFAULT 'paid',
  KEY idx_pay_sale (id_sale),
  CONSTRAINT fk_pay_sale FOREIGN KEY (id_sale) REFERENCES sales(id_sale) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS refunds (
  id_refund INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_sale INT UNSIGNED NOT NULL,
  jumlah DECIMAL(14,2) NOT NULL,
  metode ENUM('cash','qris','debit','transfer') NOT NULL,
  alasan VARCHAR(255) NULL,
  tanggal DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ref_sale (id_sale),
  CONSTRAINT fk_ref_sale FOREIGN KEY (id_sale) REFERENCES sales(id_sale)
) ENGINE=InnoDB;

-- ---------- GRUP 3: PEMBELIAN, PENGELUARAN, AI ----------
CREATE TABLE IF NOT EXISTS suppliers (
  id_supplier INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_cafe INT UNSIGNED NOT NULL,
  nama_supplier VARCHAR(120) NOT NULL,
  kontak VARCHAR(100) NULL,
  KEY idx_sup_cafe (id_cafe),
  CONSTRAINT fk_sup_cafe FOREIGN KEY (id_cafe) REFERENCES cafes(id_cafe)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS purchases (
  id_purchase INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_cafe INT UNSIGNED NOT NULL,
  id_supplier INT UNSIGNED NOT NULL,
  tanggal DATETIME NOT NULL,
  total DECIMAL(14,2) NOT NULL DEFAULT 0,
  status ENUM('draft','approved','sent','received','cancelled') NOT NULL DEFAULT 'draft',
  KEY idx_pur_cafe_tgl (id_cafe, tanggal),
  CONSTRAINT fk_pur_cafe FOREIGN KEY (id_cafe) REFERENCES cafes(id_cafe),
  CONSTRAINT fk_pur_sup FOREIGN KEY (id_supplier) REFERENCES suppliers(id_supplier)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS purchase_items (
  id_purchase_item INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_purchase INT UNSIGNED NOT NULL,
  id_ingredient INT UNSIGNED NOT NULL,
  jumlah DECIMAL(14,2) NOT NULL,
  harga_satuan DECIMAL(14,4) NOT NULL,
  KEY idx_pi_pur (id_purchase),
  CONSTRAINT fk_pi_pur FOREIGN KEY (id_purchase) REFERENCES purchases(id_purchase) ON DELETE CASCADE,
  CONSTRAINT fk_pi_ing FOREIGN KEY (id_ingredient) REFERENCES ingredients(id_ingredient)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS expense_categories (
  id_category INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_cafe INT UNSIGNED NOT NULL,
  nama_category VARCHAR(80) NOT NULL,
  KEY idx_ec_cafe (id_cafe),
  CONSTRAINT fk_ec_cafe FOREIGN KEY (id_cafe) REFERENCES cafes(id_cafe)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS expenses (
  id_expense INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_cafe INT UNSIGNED NOT NULL,
  id_category INT UNSIGNED NOT NULL,
  id_user INT UNSIGNED NOT NULL,
  jumlah DECIMAL(14,2) NOT NULL,
  metode_bayar ENUM('cash','transfer','qris','debit') NOT NULL DEFAULT 'transfer',
  keterangan VARCHAR(255) NULL,
  tanggal DATE NOT NULL,
  KEY idx_exp_cafe_tgl (id_cafe, tanggal),
  CONSTRAINT fk_exp_cafe FOREIGN KEY (id_cafe) REFERENCES cafes(id_cafe),
  CONSTRAINT fk_exp_cat FOREIGN KEY (id_category) REFERENCES expense_categories(id_category),
  CONSTRAINT fk_exp_user FOREIGN KEY (id_user) REFERENCES users(id_user)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS agent_runs (
  id_run INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_cafe INT UNSIGNED NOT NULL,
  id_user INT UNSIGNED NOT NULL,
  prompt TEXT NOT NULL,
  status ENUM('running','waiting_approval','completed','failed','cancelled') NOT NULL DEFAULT 'running',
  hasil MEDIUMTEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ar_cafe (id_cafe, created_at),
  CONSTRAINT fk_ar_cafe FOREIGN KEY (id_cafe) REFERENCES cafes(id_cafe),
  CONSTRAINT fk_ar_user FOREIGN KEY (id_user) REFERENCES users(id_user)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS agent_tool_logs (
  id_log INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_run INT UNSIGNED NOT NULL,
  nama_tool VARCHAR(80) NOT NULL,
  input LONGTEXT NULL COMMENT 'JSON',
  output LONGTEXT NULL COMMENT 'JSON',
  status ENUM('success','error') NOT NULL DEFAULT 'success',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_atl_run (id_run),
  CONSTRAINT fk_atl_run FOREIGN KEY (id_run) REFERENCES agent_runs(id_run) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS approval_requests (
  id_approval INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_run INT UNSIGNED NULL,
  id_cafe INT UNSIGNED NOT NULL,
  jenis_tindakan VARCHAR(50) NOT NULL COMMENT 'purchase / close_cash / sale_draft / ...',
  reference_id INT UNSIGNED NULL,
  ringkasan VARCHAR(255) NULL,
  idempotency_key VARCHAR(80) NOT NULL,
  status ENUM('pending','approved','rejected','executed','cancelled') NOT NULL DEFAULT 'pending',
  approved_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_apr_idem (idempotency_key),
  KEY idx_apr_status (id_cafe, status),
  CONSTRAINT fk_apr_run FOREIGN KEY (id_run) REFERENCES agent_runs(id_run) ON DELETE SET NULL,
  CONSTRAINT fk_apr_cafe FOREIGN KEY (id_cafe) REFERENCES cafes(id_cafe),
  CONSTRAINT fk_apr_user FOREIGN KEY (approved_by) REFERENCES users(id_user)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS approval_logs (
  id_log INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_approval INT UNSIGNED NOT NULL,
  id_user INT UNSIGNED NOT NULL,
  aksi ENUM('created','approved','rejected','executed','cancelled') NOT NULL,
  catatan VARCHAR(255) NULL,
  waktu DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_al_apr (id_approval),
  CONSTRAINT fk_al_apr FOREIGN KEY (id_approval) REFERENCES approval_requests(id_approval) ON DELETE CASCADE,
  CONSTRAINT fk_al_user FOREIGN KEY (id_user) REFERENCES users(id_user)
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------- VIEW BANTU ----------
-- Pengeluaran gabungan: pembelian bahan yang sudah diterima + biaya operasional
CREATE OR REPLACE VIEW v_pengeluaran AS
  SELECT p.id_cafe, DATE(p.tanggal) AS tanggal, 'Pembelian bahan' AS kategori, p.total AS jumlah, CONCAT('PO #',p.id_purchase) AS keterangan
    FROM purchases p WHERE p.status='received'
  UNION ALL
  SELECT e.id_cafe, e.tanggal, c.nama_category, e.jumlah, e.keterangan
    FROM expenses e JOIN expense_categories c ON c.id_category=e.id_category;
