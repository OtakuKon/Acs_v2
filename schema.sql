CREATE DATABASE IF NOT EXISTS acs_erp CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE acs_erp;

CREATE TABLE IF NOT EXISTS erp_schema_migrations (
    migration_key VARCHAR(100) PRIMARY KEY,
    applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS company_info (
    branch_id INT NOT NULL DEFAULT 1,
    id INT NOT NULL DEFAULT 1,
    company_name VARCHAR(150) NOT NULL,
    tax_number VARCHAR(50) DEFAULT '',
    phone VARCHAR(50) DEFAULT '',
    address VARCHAR(255) DEFAULT '',
    PRIMARY KEY (id,branch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO company_info (id, company_name, tax_number, phone, address) 
VALUES (1, 'مؤسسة الأفق للتجارة والخياطة', '300123456700003', '777000000', 'صنعاء - شارع الستين');

CREATE TABLE IF NOT EXISTS branches (
    id INT AUTO_INCREMENT PRIMARY KEY,
    branch_code VARCHAR(20) NOT NULL UNIQUE,
    branch_name VARCHAR(100) NOT NULL,
    branch_name_en VARCHAR(100) DEFAULT '',
    address VARCHAR(200) DEFAULT '',
    logo_path VARCHAR(255) DEFAULT NULL,
    is_active TINYINT DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO branches (branch_code, branch_name, address) VALUES ('BR-01', 'المركز الرئيسي', 'صنعاء');

CREATE TABLE IF NOT EXISTS fiscal_periods (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    period_name VARCHAR(50) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    is_closed TINYINT DEFAULT 0,
    closed_at DATETIME NULL,
    closed_by INT DEFAULT NULL,
    closing_journal_id INT DEFAULT NULL,
    is_current TINYINT DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO fiscal_periods (id, period_name, start_date, end_date, is_current) 
VALUES (1, 'السنة المالية 2026', '2026-01-01', '2026-12-31', 1);

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    role VARCHAR(30) DEFAULT 'admin',
    can_add TINYINT DEFAULT 1,
    can_edit TINYINT DEFAULT 1,
    can_delete TINYINT DEFAULT 1,
    can_post TINYINT DEFAULT 1,
    can_unpost TINYINT DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS erp_user_system_permissions (
    user_id INT NOT NULL,
    system_key VARCHAR(40) NOT NULL,
    can_access TINYINT NOT NULL DEFAULT 0,
    PRIMARY KEY (user_id, system_key),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS erp_user_screen_permissions (
    user_id INT NOT NULL,
    screen_key VARCHAR(80) NOT NULL,
    can_view TINYINT NOT NULL DEFAULT 0,
    can_create TINYINT NOT NULL DEFAULT 0,
    can_edit TINYINT NOT NULL DEFAULT 0,
    can_print TINYINT NOT NULL DEFAULT 0,
    can_post TINYINT NOT NULL DEFAULT 0,
    can_unpost TINYINT NOT NULL DEFAULT 0,
    can_delete TINYINT NOT NULL DEFAULT 0,
    PRIMARY KEY (user_id, screen_key),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS erp_user_warehouse_permissions (
    user_id INT NOT NULL,
    scope_key VARCHAR(40) NOT NULL,
    warehouse_id INT NOT NULL,
    PRIMARY KEY (user_id, scope_key, warehouse_id),
    INDEX idx_user_warehouse (warehouse_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS erp_user_account_permissions (
    user_id INT NOT NULL,
    payment_group VARCHAR(40) NOT NULL,
    parent_account_code VARCHAR(40) NOT NULL,
    PRIMARY KEY (user_id, payment_group, parent_account_code),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS user_home_shortcuts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    shortcut_key VARCHAR(100) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_home_shortcut (user_id, shortcut_key),
    INDEX idx_user_home_shortcuts_order (user_id, sort_order, id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO users (id, username, password, full_name, role, can_add, can_edit, can_delete, can_post, can_unpost)
VALUES (1, 'admin', 'admin123', 'المدير العام', 'admin', 1, 1, 1, 1, 1);

CREATE TABLE IF NOT EXISTS currencies (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    currency_code VARCHAR(10) NOT NULL,
    currency_name VARCHAR(50) NOT NULL,
    exchange_rate DECIMAL(15,4) DEFAULT 1.0000,
    exchange_unit VARCHAR(80) DEFAULT '',
    is_local TINYINT DEFAULT 0,
    UNIQUE KEY uq_br_currencies_currency_code (branch_id,currency_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO currencies (currency_code, currency_name, exchange_rate, is_local) VALUES 
('YER', 'ريال يمني', 1.0000, 1),
('SAR', 'ريال سعودي', 140.0000, 0),
('USD', 'دولار أمريكي', 530.0000, 0);

CREATE TABLE IF NOT EXISTS accounts (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    account_code VARCHAR(30) NOT NULL,
    account_name VARCHAR(150) NOT NULL,
    account_type ENUM('أصول','خصوم','حقوق ملكية','إيرادات','مصروفات') NOT NULL,
    account_role VARCHAR(32) NOT NULL DEFAULT 'general',
    parent_code VARCHAR(30) DEFAULT NULL,
    is_transactional TINYINT DEFAULT 1,
    UNIQUE KEY uq_br_accounts_account_code (branch_id,account_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS erp_account_templates (
    account_code VARCHAR(30) PRIMARY KEY,
    account_name VARCHAR(150) NOT NULL,
    account_type ENUM('أصول','خصوم','حقوق ملكية','إيرادات','مصروفات') NOT NULL,
    parent_code VARCHAR(30) DEFAULT NULL,
    is_transactional TINYINT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO accounts (account_code, account_name, account_type, is_transactional) VALUES
('11101', 'الصندوق الرئيسي', 'أصول', 1),
('11102', 'البنك / الكريمي', 'أصول', 1),
('11201', 'ذمم العملاء (المدينون)', 'أصول', 1),
('11301', 'مخزون البضاعة (حساب وسيط للمخزون)', 'أصول', 1),
('11302', 'مخزون تحت التشغيل - معمل الخياطة', 'أصول', 1),
('2101', 'ذمم الموردين (الدائنون)', 'خصوم', 1),
('3101', 'رأس المال والأرصدة الافتتاحية', 'حقوق ملكية', 1),
('4101', 'إيرادات المبيعات', 'إيرادات', 1),
('5101', 'تكلفة المبيعات / المشتريات', 'مصروفات', 1),
('5102', 'تسويات وعجز المخزون', 'مصروفات', 1),
('5201', 'مصروفات تشغيل وأجور خياطة', 'مصروفات', 1);

CREATE TABLE IF NOT EXISTS accounting_settings (
    branch_id INT NOT NULL DEFAULT 1,
    id INT NOT NULL DEFAULT 1,
    cash_account VARCHAR(30) DEFAULT '11101',
    bank_account VARCHAR(30) DEFAULT '11102',
    customers_account VARCHAR(30) DEFAULT '11201',
    suppliers_account VARCHAR(30) DEFAULT '2101',
    inventory_account VARCHAR(30) DEFAULT '11301',
    wip_account VARCHAR(30) DEFAULT '11302',
    sales_account VARCHAR(30) DEFAULT '4101',
    purchases_account VARCHAR(30) DEFAULT '5101',
    adjustment_account VARCHAR(30) DEFAULT '5102',
    opening_account VARCHAR(30) DEFAULT '3102',
    discount_allowed_account VARCHAR(30) DEFAULT '4202',
    discount_earned_account VARCHAR(30) DEFAULT '4302',
    embroidery_payable_parent_account VARCHAR(30) DEFAULT NULL,
    external_performer_payable_parent_account VARCHAR(30) DEFAULT NULL,
    PRIMARY KEY (id,branch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO accounting_settings (id) VALUES (1);

CREATE TABLE IF NOT EXISTS partners (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    partner_code VARCHAR(30) NOT NULL,
    partner_name VARCHAR(150) NOT NULL,
    partner_type ENUM('customer','supplier','both') NOT NULL DEFAULT 'customer',
    phone VARCHAR(50) DEFAULT '',
    address VARCHAR(200) DEFAULT '',
    account_code VARCHAR(30) DEFAULT '1201',
    UNIQUE KEY uq_br_partners_partner_code (branch_id,partner_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS cost_centers (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    center_code VARCHAR(30) NOT NULL,
    center_name VARCHAR(150) NOT NULL,
    is_active TINYINT NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_br_cost_centers_code (branch_id,center_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS employee_positions (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    position_name VARCHAR(150) NOT NULL,
    is_active TINYINT NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_br_employee_positions_name (branch_id,position_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS employees (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_no VARCHAR(30) NOT NULL,
    full_name VARCHAR(180) NOT NULL,
    job_title_id INT DEFAULT NULL,
    hire_date DATE NOT NULL,
    base_salary DECIMAL(15,2) NOT NULL DEFAULT 0,
    salary_currency_code VARCHAR(10) NOT NULL DEFAULT 'YER',
    salary_expense_account VARCHAR(30) NOT NULL DEFAULT '5401',
    salary_payable_account VARCHAR(30) NOT NULL DEFAULT '',
    phone VARCHAR(50) DEFAULT '',
    address VARCHAR(255) DEFAULT '',
    notes TEXT DEFAULT NULL,
    account_code VARCHAR(30) NOT NULL,
    payroll_start_date DATE DEFAULT NULL,
    payroll_stop_date DATE DEFAULT NULL,
    payroll_event_id INT DEFAULT NULL,
    is_active TINYINT NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_br_employees_no (branch_id,employee_no),
    UNIQUE KEY uq_br_employees_account (branch_id,account_code),
    INDEX idx_br_employees_name (branch_id,full_name),
    INDEX idx_br_employees_position (branch_id,job_title_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS employee_absences (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    absence_date DATE NOT NULL,
    absence_type ENUM('excused','unexcused') NOT NULL,
    duration_type ENUM('hours','half_day','day') NOT NULL,
    hours DECIMAL(6,2) DEFAULT NULL,
    start_time TIME DEFAULT NULL,
    end_time TIME DEFAULT NULL,
    deduction_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
    journal_id INT DEFAULT NULL,
    notes VARCHAR(255) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_br_employee_absence_date (branch_id,employee_id,absence_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS employee_leaves (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    leave_type ENUM('paid','unpaid') NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    day_count DECIMAL(7,2) NOT NULL,
    notes VARCHAR(255) DEFAULT '',
    deduction_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
    journal_id INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_br_employee_leave_dates (branch_id,employee_id,start_date,end_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS employee_payroll_events (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    event_type ENUM('start','stop','date_edit','cancel_stop','resume') NOT NULL,
    old_start_date DATE DEFAULT NULL,
    new_start_date DATE DEFAULT NULL,
    old_stop_date DATE DEFAULT NULL,
    new_stop_date DATE DEFAULT NULL,
    created_by INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_br_employee_payroll_events (branch_id,employee_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS employee_payroll_accruals (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    payroll_event_id INT NOT NULL,
    month_start DATE NOT NULL,
    covered_through DATE NOT NULL,
    amount DECIMAL(15,2) NOT NULL,
    journal_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_br_payroll_accrual_event (branch_id,employee_id,payroll_event_id,month_start),
    INDEX idx_br_payroll_accrual_journal (branch_id,journal_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO partners (partner_code, partner_name, partner_type, phone, account_code) VALUES
('C-001', 'عميل نقدي عام', 'customer', '000000', '11201'),
('S-001', 'مورد أقمشة الجملة', 'supplier', '771111111', '2101');

CREATE TABLE IF NOT EXISTS warehouses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    wh_code VARCHAR(20) NOT NULL,
    wh_name VARCHAR(100) NOT NULL,
    branch_id INT DEFAULT 1,
    UNIQUE KEY uq_br_warehouses_wh_code (branch_id,wh_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO warehouses (wh_code, wh_name, branch_id) VALUES 
('WH-01', 'المخزن الرئيسي (الأقمشة)', 1),
('WH-02', 'مخزن المعمل والإنتاج الجاهز', 1);

CREATE TABLE IF NOT EXISTS units_master (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    unit_name VARCHAR(50) NOT NULL,
    UNIQUE KEY uq_br_units_master_unit_name (branch_id,unit_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO units_master (unit_name) VALUES ('وار'), ('متر'), ('طاقة'), ('حبة'), ('درزن'), ('كرتون');

CREATE TABLE IF NOT EXISTS item_groups (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    group_name VARCHAR(100) NOT NULL,
    notes VARCHAR(255) DEFAULT '',
    UNIQUE KEY uq_br_item_groups_group_name (branch_id,group_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO item_groups (group_name, notes) VALUES ('أقمشة خام', 'مواد أولية للخياطة'), ('ملبوسات جاهزة', 'منتجات المعمل');

CREATE TABLE IF NOT EXISTS items (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    item_code VARCHAR(50) NOT NULL,
    item_name VARCHAR(150) NOT NULL,
    group_code VARCHAR(100) DEFAULT 'أقمشة خام',
    item_type VARCHAR(30) NOT NULL DEFAULT 'standard',
    unit_code VARCHAR(50) DEFAULT 'وار',
    cost_price DECIMAL(15,2) DEFAULT 0.00,
    sale_price DECIMAL(15,2) DEFAULT 0.00,
    UNIQUE KEY uq_br_items_item_code (branch_id,item_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS item_units (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    item_code VARCHAR(50) NOT NULL,
    unit_name VARCHAR(50) NOT NULL,
    factor DECIMAL(10,3) DEFAULT 1.000,
    sale_price DECIMAL(15,2) DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS journal_headers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    voucher_no VARCHAR(40) NOT NULL,
    voucher_type VARCHAR(50) NOT NULL,
    voucher_date DATE NOT NULL,
    branch_id INT DEFAULT 1,
    period_id INT DEFAULT 1,
    reference_no VARCHAR(50) DEFAULT '',
    description VARCHAR(255) DEFAULT '',
    is_posted TINYINT DEFAULT 0,
    created_by INT DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_br_journal_headers_voucher_no (branch_id,voucher_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS journal_details (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    header_id INT NOT NULL,
    account_code VARCHAR(30) NOT NULL,
    employee_id INT DEFAULT NULL,
    currency_code VARCHAR(10) DEFAULT 'YER',
    exchange_rate DECIMAL(15,4) DEFAULT 1.0000,
    debit_foreign DECIMAL(15,2) DEFAULT 0.00,
    credit_foreign DECIMAL(15,2) DEFAULT 0.00,
    debit_local DECIMAL(15,2) DEFAULT 0.00,
    credit_local DECIMAL(15,2) DEFAULT 0.00,
    line_notes VARCHAR(255) DEFAULT '',
    FOREIGN KEY (header_id) REFERENCES journal_headers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS invoice_headers (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    inv_no VARCHAR(40) NOT NULL,
    inv_type ENUM('sales','purchases','sales_return','purchases_return') NOT NULL,
    source_invoice_id INT DEFAULT NULL,
    inv_date DATE NOT NULL,
    partner_id INT DEFAULT NULL,
    cost_center_id INT DEFAULT NULL,
    counter_account_code VARCHAR(30) DEFAULT NULL,
    wh_id INT DEFAULT 1,
    payment_method ENUM('cash','credit','bank') DEFAULT 'cash',
    currency_code VARCHAR(10) DEFAULT 'YER',
    exchange_rate DECIMAL(15,4) DEFAULT 1.0000,
    total_amount DECIMAL(15,2) DEFAULT 0.00,
    discount_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    notes VARCHAR(255) DEFAULT '',
    is_posted TINYINT DEFAULT 0,
    journal_id INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_br_invoice_headers_inv_no (branch_id,inv_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS invoice_details (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    inv_id INT NOT NULL,
    item_code VARCHAR(50) NOT NULL,
    unit_name VARCHAR(50) NOT NULL,
    factor DECIMAL(10,3) DEFAULT 1.000,
    qty DECIMAL(15,3) NOT NULL,
    price DECIMAL(15,2) NOT NULL,
    total DECIMAL(15,2) NOT NULL,
    FOREIGN KEY (inv_id) REFERENCES invoice_headers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS stock_headers (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    doc_no VARCHAR(40) NOT NULL,
    op_type VARCHAR(50) NOT NULL,
    doc_date DATE NOT NULL,
    wh_id INT DEFAULT 1,
    destination_wh_id INT DEFAULT NULL,
    counter_account_code VARCHAR(30) DEFAULT NULL,
    source_stock_id INT DEFAULT NULL,
    currency_code VARCHAR(10) DEFAULT 'YER',
    exchange_rate DECIMAL(15,4) DEFAULT 1.0000,
    notes VARCHAR(255) DEFAULT '',
    is_posted TINYINT DEFAULT 0,
    journal_id INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_br_stock_headers_doc_no (branch_id,doc_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS inventory_count_headers (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    count_no VARCHAR(40) NOT NULL,
    count_date DATE NOT NULL,
    wh_id INT NOT NULL,
    counter_account_code VARCHAR(30) DEFAULT NULL,
    currency_code VARCHAR(10) DEFAULT 'YER',
    exchange_rate DECIMAL(15,4) DEFAULT 1.0000,
    notes VARCHAR(255) DEFAULT '',
    is_reconciled TINYINT DEFAULT 0,
    adjustment_id INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_br_inventory_count_headers_count_no (branch_id,count_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS inventory_count_details (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    count_id INT NOT NULL,
    item_code VARCHAR(50) NOT NULL,
    unit_name VARCHAR(50) NOT NULL,
    factor DECIMAL(10,3) DEFAULT 1.000,
    book_qty DECIMAL(15,3) DEFAULT 0.000,
    counted_qty DECIMAL(15,3) NOT NULL,
    cost_price DECIMAL(15,2) DEFAULT 0.00,
    FOREIGN KEY (count_id) REFERENCES inventory_count_headers(id) ON DELETE CASCADE,
    INDEX idx_inventory_count_item (item_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS fiscal_opening_balances (
    id INT AUTO_INCREMENT PRIMARY KEY,
    period_id INT NOT NULL,
    branch_id INT NOT NULL DEFAULT 1,
    account_code VARCHAR(30) NOT NULL,
    debit DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    credit DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    UNIQUE KEY uq_fiscal_opening_account (period_id,branch_id,account_code),
    INDEX idx_fiscal_opening_period (period_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS fiscal_opening_stock (
    id INT AUTO_INCREMENT PRIMARY KEY,
    period_id INT NOT NULL,
    branch_id INT NOT NULL DEFAULT 1,
    wh_id INT NOT NULL,
    item_code VARCHAR(50) NOT NULL,
    unit_name VARCHAR(50) NOT NULL,
    factor DECIMAL(10,3) NOT NULL DEFAULT 1.000,
    quantity DECIMAL(15,3) NOT NULL DEFAULT 0.000,
    cost_price DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    UNIQUE KEY uq_fiscal_opening_stock (period_id,branch_id,wh_id,item_code,unit_name),
    INDEX idx_fiscal_opening_stock_period (period_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS fiscal_months (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    period_id INT NOT NULL,
    month_no TINYINT NOT NULL,
    month_start DATE NOT NULL,
    month_end DATE NOT NULL,
    is_closed TINYINT DEFAULT 0,
    closed_at DATETIME NULL,
    closed_by INT DEFAULT NULL,
    UNIQUE KEY uq_fiscal_month (period_id,month_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS stock_details (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    header_id INT NOT NULL,
    item_code VARCHAR(50) NOT NULL,
    unit_name VARCHAR(50) NOT NULL,
    factor DECIMAL(10,3) DEFAULT 1.000,
    book_qty DECIMAL(15,3) DEFAULT 0.000,
    qty DECIMAL(15,3) NOT NULL,
    cost_price DECIMAL(15,2) DEFAULT 0.00,
    total_cost DECIMAL(15,2) DEFAULT 0.00,
    FOREIGN KEY (header_id) REFERENCES stock_headers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS production_orders (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_no VARCHAR(40) NOT NULL,
    order_date DATE NOT NULL,
    currency_code VARCHAR(10) NOT NULL DEFAULT 'YER',
    exchange_rate DECIMAL(15,4) NOT NULL DEFAULT 1.0000,
    raw_wh_id INT DEFAULT 1,
    fg_wh_id INT DEFAULT 2,
    raw_item_code VARCHAR(50) NOT NULL,
    raw_qty_used DECIMAL(15,3) NOT NULL,
    raw_unit_cost DECIMAL(15,2) NOT NULL,
    labor_cost DECIMAL(15,2) DEFAULT 0.00,
    fg_item_code VARCHAR(50) NOT NULL,
    fg_unit_name VARCHAR(50) DEFAULT NULL,
    fg_unit_factor DECIMAL(10,3) NOT NULL DEFAULT 1,
    fg_qty_produced DECIMAL(15,3) NOT NULL,
    fg_unit_cost DECIMAL(15,2) NOT NULL,
    notes VARCHAR(255) DEFAULT '',
    is_posted TINYINT DEFAULT 0,
    journal_id INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_br_production_orders_order_no (branch_id,order_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS production_materials (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    item_code VARCHAR(50) NOT NULL,
    unit_name VARCHAR(50) NOT NULL,
    factor DECIMAL(10,3) NOT NULL DEFAULT 1.000,
    qty DECIMAL(15,3) NOT NULL,
    unit_cost DECIMAL(15,2) NOT NULL,
    total_cost DECIMAL(15,2) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES production_orders(id) ON DELETE CASCADE,
    INDEX idx_production_materials_item (item_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS production_performers (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    performer_name VARCHAR(150) NOT NULL,
    account_code VARCHAR(30) DEFAULT NULL,
    phone VARCHAR(50) DEFAULT '',
    notes VARCHAR(255) DEFAULT '',
    is_active TINYINT NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_br_production_performers_performer_name (branch_id,performer_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS advanced_production_operations (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    operation_no VARCHAR(40) NOT NULL,
    work_order_no VARCHAR(40) NOT NULL DEFAULT '',
    operation_date DATE NOT NULL,
    currency_code VARCHAR(10) NOT NULL DEFAULT 'YER',
    exchange_rate DECIMAL(15,4) NOT NULL DEFAULT 1.0000,
    stage_type VARCHAR(30) NOT NULL,
    stage_status VARCHAR(30) NOT NULL DEFAULT 'draft',
    source_item_code VARCHAR(50) NOT NULL,
    source_wh_id INT NOT NULL,
    source_qty DECIMAL(15,3) NOT NULL,
    output_item_code VARCHAR(50) NOT NULL,
    output_unit_name VARCHAR(50) DEFAULT NULL,
    output_factor DECIMAL(10,3) NOT NULL DEFAULT 1,
    output_wh_id INT NOT NULL,
    output_qty DECIMAL(15,3) NOT NULL,
    supply_item_code VARCHAR(50) DEFAULT NULL,
    supply_qty DECIMAL(15,3) NOT NULL DEFAULT 0,
    performer_id INT DEFAULT NULL,
    labor_cost DECIMAL(15,2) NOT NULL DEFAULT 0,
    work_cost DECIMAL(15,2) NOT NULL DEFAULT 0,
    notes VARCHAR(255) DEFAULT '',
    is_posted TINYINT NOT NULL DEFAULT 0,
    journal_id INT DEFAULT NULL,
    send_journal_id INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_advanced_production_date (operation_date),
    INDEX idx_advanced_production_performer (performer_id),
    UNIQUE KEY uq_br_advanced_production_operations_operation_no (branch_id,operation_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS advanced_production_materials (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    operation_id INT NOT NULL,
    item_code VARCHAR(50) NOT NULL,
    unit_name VARCHAR(50) DEFAULT NULL,
    factor DECIMAL(10,3) NOT NULL DEFAULT 1,
    qty DECIMAL(15,3) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_advanced_material_operation (operation_id),
    INDEX idx_advanced_material_item (item_code),
    CONSTRAINT fk_advanced_material_operation FOREIGN KEY (operation_id) REFERENCES advanced_production_operations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS advanced_production_receipts (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    operation_id INT NOT NULL,
    receipt_no VARCHAR(50) NOT NULL,
    receipt_date DATE NOT NULL,
    output_qty DECIMAL(15,3) NOT NULL,
    labor_cost DECIMAL(15,2) NOT NULL DEFAULT 0,
    currency_code VARCHAR(10) NOT NULL DEFAULT 'YER',
    exchange_rate DECIMAL(15,4) NOT NULL DEFAULT 1.0000,
    stock_doc_no VARCHAR(60) DEFAULT NULL,
    journal_id INT DEFAULT NULL,
    is_posted TINYINT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_adv_prod_receipt_no (branch_id,receipt_no),
    INDEX idx_adv_prod_receipt_operation (branch_id,operation_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS embroidery_factories (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    factory_code VARCHAR(30) NOT NULL,
    factory_name VARCHAR(150) NOT NULL,
    account_code VARCHAR(30) DEFAULT NULL,
    phone VARCHAR(50) DEFAULT '', notes VARCHAR(255) DEFAULT '', is_active TINYINT DEFAULT 1,
    UNIQUE KEY uq_br_embroidery_factories_factory_code (branch_id,factory_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS embroidery_orders (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY, order_no VARCHAR(40) NOT NULL, order_date DATE NOT NULL,
    currency_code VARCHAR(10) DEFAULT 'YER', exchange_rate DECIMAL(15,4) NOT NULL DEFAULT 1.0000, factory_id INT NOT NULL, customer_id INT DEFAULT NULL, issue_wh_id INT NOT NULL,
    raw_item_code VARCHAR(50) DEFAULT NULL, raw_unit VARCHAR(50) DEFAULT NULL, raw_factor DECIMAL(10,3) DEFAULT NULL, raw_qty DECIMAL(15,3) DEFAULT NULL, pattern_item_code VARCHAR(50) DEFAULT NULL,
    pattern_name VARCHAR(150) DEFAULT NULL, pattern_unit VARCHAR(50) DEFAULT NULL, pattern_factor DECIMAL(10,3) DEFAULT 1, pattern_qty DECIMAL(15,3) NOT NULL DEFAULT 1, pattern_price DECIMAL(15,2) NOT NULL DEFAULT 0,
    notes VARCHAR(255) DEFAULT '', status ENUM('sent','received','cancelled') DEFAULT 'sent', is_posted TINYINT DEFAULT 0, journal_id INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_embroidery_factory_status (factory_id,status),
    UNIQUE KEY uq_br_embroidery_orders_order_no (branch_id,order_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS embroidery_order_lines (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    item_code VARCHAR(50) NOT NULL,
    item_name VARCHAR(150) DEFAULT '',
    unit_name VARCHAR(50) NOT NULL,
    factor DECIMAL(10,3) NOT NULL DEFAULT 1.000,
    qty DECIMAL(15,3) NOT NULL,
    price DECIMAL(15,2) NOT NULL DEFAULT 0,
    total DECIMAL(15,2) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES embroidery_orders(id) ON DELETE CASCADE,
    INDEX idx_embroidery_order_lines_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS embroidery_receipts (
    branch_id INT NOT NULL DEFAULT 1,
    id INT AUTO_INCREMENT PRIMARY KEY, order_id INT NOT NULL, receipt_no VARCHAR(40) NOT NULL,
    receipt_date DATE NOT NULL, fabric_wh_id INT NOT NULL, pattern_wh_id INT NOT NULL, embroidered_qty DECIMAL(15,3) NOT NULL,
    returned_qty DECIMAL(15,3) NOT NULL DEFAULT 0, pattern_qty DECIMAL(15,3) NOT NULL, currency_code VARCHAR(10) NOT NULL DEFAULT 'YER', exchange_rate DECIMAL(15,4) NOT NULL DEFAULT 1.0000, journal_id INT DEFAULT NULL, notes VARCHAR(255) DEFAULT '',
    is_posted TINYINT DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES embroidery_orders(id) ON DELETE CASCADE,
    INDEX idx_embroidery_receipt_order (order_id),
    UNIQUE KEY uq_br_embroidery_receipts_receipt_no (branch_id,receipt_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
