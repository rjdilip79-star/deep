CREATE TABLE businesses (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(180) NOT NULL,
 country CHAR(2) NOT NULL DEFAULT 'NP',
 currency CHAR(3) NOT NULL DEFAULT 'NPR',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE branches (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 business_id BIGINT UNSIGNED NOT NULL,
 name VARCHAR(150) NOT NULL,
 timezone VARCHAR(60) NOT NULL DEFAULT 'Asia/Kathmandu',
 active BOOLEAN NOT NULL DEFAULT TRUE,
 FOREIGN KEY (business_id) REFERENCES businesses(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE users (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 business_id BIGINT UNSIGNED NOT NULL,
 name VARCHAR(120) NOT NULL,
 email VARCHAR(190) NOT NULL,
 password_hash VARCHAR(255) NOT NULL,
 role ENUM('owner','admin','manager','cashier','accountant') NOT NULL DEFAULT 'cashier',
 active BOOLEAN NOT NULL DEFAULT TRUE,
 UNIQUE KEY uq_user_business_email(business_id,email),
 FOREIGN KEY (business_id) REFERENCES businesses(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE products (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 business_id BIGINT UNSIGNED NOT NULL,
 sku VARCHAR(80) NOT NULL,
 barcode VARCHAR(100) NULL,
 name VARCHAR(190) NOT NULL,
 category VARCHAR(120) NULL,
 unit VARCHAR(30) NOT NULL DEFAULT 'pcs',
 cost_price DECIMAL(14,2) NOT NULL DEFAULT 0,
 selling_price DECIMAL(14,2) NOT NULL DEFAULT 0,
 reorder_level DECIMAL(14,3) NOT NULL DEFAULT 0,
 active BOOLEAN NOT NULL DEFAULT TRUE,
 UNIQUE KEY uq_product_sku(business_id,sku),
 UNIQUE KEY uq_product_barcode(business_id,barcode),
 INDEX idx_product_name(business_id,name),
 FOREIGN KEY (business_id) REFERENCES businesses(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE branch_stock (
 branch_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 qty DECIMAL(14,3) NOT NULL DEFAULT 0,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(branch_id,product_id),
 FOREIGN KEY (branch_id) REFERENCES branches(id),
 FOREIGN KEY (product_id) REFERENCES products(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE sales (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 business_id BIGINT UNSIGNED NOT NULL,
 branch_id BIGINT UNSIGNED NOT NULL,
 client_uuid CHAR(36) NOT NULL,
 invoice_no VARCHAR(48) NOT NULL,
 subtotal DECIMAL(14,2) NOT NULL,
 discount DECIMAL(14,2) NOT NULL DEFAULT 0,
 vat_percent DECIMAL(6,3) NOT NULL DEFAULT 0,
 vat_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
 total DECIMAL(14,2) NOT NULL,
 payment_method ENUM('cash','card','qr','credit') NOT NULL,
 sync_status ENUM('synced','review') NOT NULL DEFAULT 'synced',
 cashier_id BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL,
 UNIQUE KEY uq_sale_client_uuid(business_id,client_uuid),
 UNIQUE KEY uq_sale_invoice(business_id,invoice_no),
 FOREIGN KEY (business_id) REFERENCES businesses(id),
 FOREIGN KEY (branch_id) REFERENCES branches(id),
 FOREIGN KEY (cashier_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE sale_items (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 sale_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 product_name VARCHAR(190) NOT NULL,
 qty DECIMAL(14,3) NOT NULL,
 unit_price DECIMAL(14,2) NOT NULL,
 unit_cost DECIMAL(14,2) NOT NULL,
 line_total DECIMAL(14,2) NOT NULL,
 FOREIGN KEY (sale_id) REFERENCES sales(id),
 FOREIGN KEY (product_id) REFERENCES products(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE stock_movements (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 branch_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 movement_type ENUM('opening','purchase','sale','transfer_in','transfer_out','return','damage','adjustment') NOT NULL,
 qty_change DECIMAL(14,3) NOT NULL,
 reference VARCHAR(100) NULL,
 user_id BIGINT UNSIGNED NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (branch_id) REFERENCES branches(id),
 FOREIGN KEY (product_id) REFERENCES products(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE sync_receipts (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 business_id BIGINT UNSIGNED NOT NULL,
 client_uuid CHAR(36) NOT NULL,
 result_json JSON NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_sync_uuid(business_id,client_uuid),
 FOREIGN KEY (business_id) REFERENCES businesses(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE audit_logs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 business_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NULL,
 action VARCHAR(100) NOT NULL,
 entity_type VARCHAR(80) NOT NULL,
 entity_id VARCHAR(80) NULL,
 details JSON NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_audit_business_date(business_id,created_at),
 FOREIGN KEY (business_id) REFERENCES businesses(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- International configuration: Nepal is the default market, not a hard-coded limit.
CREATE TABLE business_settings (
 business_id BIGINT UNSIGNED PRIMARY KEY,
 locale VARCHAR(20) NOT NULL DEFAULT 'ne-NP',
 timezone VARCHAR(64) NOT NULL DEFAULT 'Asia/Kathmandu',
 date_format VARCHAR(24) NOT NULL DEFAULT 'Y-m-d',
 number_format VARCHAR(24) NOT NULL DEFAULT 'en-IN',
 tax_inclusive_prices BOOLEAN NOT NULL DEFAULT FALSE,
 tax_registration_number VARCHAR(100) NULL,
 invoice_prefix VARCHAR(24) NOT NULL DEFAULT 'INV',
 FOREIGN KEY (business_id) REFERENCES businesses(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE business_tax_rates (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 business_id BIGINT UNSIGNED NOT NULL,
 tax_name VARCHAR(80) NOT NULL,
 tax_code VARCHAR(32) NULL,
 rate_percent DECIMAL(8,4) NOT NULL,
 is_compound BOOLEAN NOT NULL DEFAULT FALSE,
 active BOOLEAN NOT NULL DEFAULT TRUE,
 effective_from DATE NULL,
 effective_to DATE NULL,
 INDEX idx_tax_business_active(business_id,active),
 FOREIGN KEY (business_id) REFERENCES businesses(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE business_payment_methods (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 business_id BIGINT UNSIGNED NOT NULL,
 method_code VARCHAR(32) NOT NULL,
 display_name VARCHAR(80) NOT NULL,
 active BOOLEAN NOT NULL DEFAULT TRUE,
 UNIQUE KEY uq_payment_method(business_id,method_code),
 FOREIGN KEY (business_id) REFERENCES businesses(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE currency_exchange_rates (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 business_id BIGINT UNSIGNED NOT NULL,
 base_currency CHAR(3) NOT NULL,
 quote_currency CHAR(3) NOT NULL,
 exchange_rate DECIMAL(20,8) NOT NULL,
 effective_at DATETIME NOT NULL,
 source VARCHAR(80) NULL,
 INDEX idx_fx_business_date(business_id,effective_at),
 FOREIGN KEY (business_id) REFERENCES businesses(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE sale_taxes (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 sale_id BIGINT UNSIGNED NOT NULL,
 tax_name VARCHAR(80) NOT NULL,
 tax_code VARCHAR(32) NULL,
 rate_percent DECIMAL(8,4) NOT NULL,
 taxable_amount DECIMAL(14,2) NOT NULL,
 tax_amount DECIMAL(14,2) NOT NULL,
 FOREIGN KEY (sale_id) REFERENCES sales(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Supplier purchasing and accounts payable.
CREATE TABLE suppliers (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 business_id BIGINT UNSIGNED NOT NULL,
 name VARCHAR(180) NOT NULL,
 phone VARCHAR(40) NULL,
 email VARCHAR(190) NULL,
 tax_number VARCHAR(100) NULL,
 address VARCHAR(255) NULL,
 active BOOLEAN NOT NULL DEFAULT TRUE,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_supplier_business_name(business_id,name),
 FOREIGN KEY (business_id) REFERENCES businesses(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE purchases (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 business_id BIGINT UNSIGNED NOT NULL,
 branch_id BIGINT UNSIGNED NOT NULL,
 supplier_id BIGINT UNSIGNED NOT NULL,
 invoice_no VARCHAR(80) NOT NULL,
 purchase_date DATE NOT NULL,
 subtotal DECIMAL(14,2) NOT NULL,
 tax_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
 discount DECIMAL(14,2) NOT NULL DEFAULT 0,
 total DECIMAL(14,2) NOT NULL,
 notes VARCHAR(500) NULL,
 created_by BIGINT UNSIGNED NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_purchase_invoice(business_id,invoice_no),
 INDEX idx_purchase_business_date(business_id,purchase_date),
 FOREIGN KEY (business_id) REFERENCES businesses(id),
 FOREIGN KEY (branch_id) REFERENCES branches(id),
 FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
 FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE purchase_items (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 purchase_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 product_name VARCHAR(190) NOT NULL,
 qty DECIMAL(14,3) NOT NULL,
 unit_cost DECIMAL(14,2) NOT NULL,
 line_total DECIMAL(14,2) NOT NULL,
 FOREIGN KEY (purchase_id) REFERENCES purchases(id),
 FOREIGN KEY (product_id) REFERENCES products(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE supplier_payments (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 business_id BIGINT UNSIGNED NOT NULL,
 supplier_id BIGINT UNSIGNED NOT NULL,
 purchase_id BIGINT UNSIGNED NULL,
 amount DECIMAL(14,2) NOT NULL,
 payment_method VARCHAR(32) NOT NULL DEFAULT 'cash',
 reference VARCHAR(100) NULL,
 paid_at DATETIME NOT NULL,
 created_by BIGINT UNSIGNED NOT NULL,
 FOREIGN KEY (business_id) REFERENCES businesses(id),
 FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
 FOREIGN KEY (purchase_id) REFERENCES purchases(id),
 FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
