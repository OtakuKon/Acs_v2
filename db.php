<?php
require_once __DIR__.'/app/branch_pdo.php';
require_once __DIR__.'/app/account_template.php';
require_once __DIR__.'/app/sync_foundation.php';
$GLOBALS['erpBranchContext']=(int)($_SESSION['branch_id']??$_POST['branch_id']??$_GET['branch_id']??1);
$GLOBALS['erpBranchReady']=false;
$host = 'localhost'; $dbname = 'acs_erp'; $username = 'root'; $password = '';
try {
    $pdo = new ErpBranchPDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_general_ci"
    ]);
} catch (PDOException $e) {
    die("<div style='direction:rtl;font-family:tahoma;padding:20px;background:#fee2e2;color:#991b1b;'>خطأ في الاتصال بقاعدة البيانات acs_erp. تأكد من استيراد schema.sql.</div>");
}
erpEnsureSyncFoundation($pdo);
erpSyncRegisterDevice($pdo,(int)($GLOBALS['erpBranchContext']??1),'hybrid');
function erpNextItemCode(PDO $pdo): string {
    $next = (int)$pdo->query("SELECT COALESCE(MAX(CAST(item_code AS UNSIGNED)),0)+1 FROM items WHERE item_code REGEXP '^[0-9]+$'")->fetchColumn();
    return (string)max(1, $next);
}
$itemTypeColumn=$pdo->query("SHOW COLUMNS FROM items LIKE 'item_type'")->fetch();
if(!$itemTypeColumn){
    $pdo->exec("ALTER TABLE items ADD item_type VARCHAR(30) NOT NULL DEFAULT 'standard' AFTER group_code");
}
$pdo->exec("CREATE TABLE IF NOT EXISTS production_performers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    performer_name VARCHAR(150) NOT NULL,
    phone VARCHAR(50) DEFAULT '',
    notes VARCHAR(255) DEFAULT '',
    is_active TINYINT NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_production_performer_name (performer_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$performerAccountColumn=$pdo->query("SHOW COLUMNS FROM production_performers LIKE 'account_code'")->fetch();
if(!$performerAccountColumn)$pdo->exec("ALTER TABLE production_performers ADD account_code VARCHAR(30) DEFAULT NULL AFTER performer_name");
$pdo->exec("CREATE TABLE IF NOT EXISTS advanced_production_operations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    operation_no VARCHAR(40) NOT NULL UNIQUE,
    work_order_no VARCHAR(40) NOT NULL DEFAULT '',
    operation_date DATE NOT NULL,
    stage_type VARCHAR(30) NOT NULL,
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
    notes VARCHAR(255) DEFAULT '',
    is_posted TINYINT NOT NULL DEFAULT 0,
    journal_id INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_advanced_production_date (operation_date),
    INDEX idx_advanced_production_performer (performer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS advanced_production_materials (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$advancedOperationColumns=$pdo->query("SHOW COLUMNS FROM advanced_production_operations")->fetchAll(PDO::FETCH_COLUMN,0);
if(!in_array('work_order_no',$advancedOperationColumns,true))$pdo->exec("ALTER TABLE advanced_production_operations ADD work_order_no VARCHAR(40) NOT NULL DEFAULT '' AFTER operation_no");
if(!in_array('output_unit_name',$advancedOperationColumns,true))$pdo->exec("ALTER TABLE advanced_production_operations ADD output_unit_name VARCHAR(50) DEFAULT NULL AFTER output_item_code");
if(!in_array('output_factor',$advancedOperationColumns,true))$pdo->exec("ALTER TABLE advanced_production_operations ADD output_factor DECIMAL(10,3) NOT NULL DEFAULT 1 AFTER output_unit_name");
if(!in_array('stage_status',$advancedOperationColumns,true))$pdo->exec("ALTER TABLE advanced_production_operations ADD stage_status VARCHAR(30) NOT NULL DEFAULT 'draft' AFTER stage_type");
if(!in_array('send_journal_id',$advancedOperationColumns,true))$pdo->exec("ALTER TABLE advanced_production_operations ADD send_journal_id INT DEFAULT NULL AFTER journal_id");
if(!in_array('work_cost',$advancedOperationColumns,true))$pdo->exec("ALTER TABLE advanced_production_operations ADD work_cost DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER labor_cost");
if(!in_array('currency_code',$advancedOperationColumns,true))$pdo->exec("ALTER TABLE advanced_production_operations ADD currency_code VARCHAR(10) NOT NULL DEFAULT 'YER' AFTER operation_date");
if(!in_array('exchange_rate',$advancedOperationColumns,true))$pdo->exec("ALTER TABLE advanced_production_operations ADD exchange_rate DECIMAL(15,4) NOT NULL DEFAULT 1.0000 AFTER currency_code");
$productionOrderColumns=$pdo->query("SHOW COLUMNS FROM production_orders")->fetchAll(PDO::FETCH_COLUMN,0);
if(!in_array('fg_unit_name',$productionOrderColumns,true))$pdo->exec("ALTER TABLE production_orders ADD fg_unit_name VARCHAR(50) DEFAULT NULL AFTER fg_item_code");
if(!in_array('fg_unit_factor',$productionOrderColumns,true))$pdo->exec("ALTER TABLE production_orders ADD fg_unit_factor DECIMAL(10,3) NOT NULL DEFAULT 1 AFTER fg_unit_name");
if(!in_array('currency_code',$productionOrderColumns,true))$pdo->exec("ALTER TABLE production_orders ADD currency_code VARCHAR(10) NOT NULL DEFAULT 'YER' AFTER order_date");
if(!in_array('exchange_rate',$productionOrderColumns,true))$pdo->exec("ALTER TABLE production_orders ADD exchange_rate DECIMAL(15,4) NOT NULL DEFAULT 1.0000 AFTER currency_code");
$advancedMaterialColumns=$pdo->query("SHOW COLUMNS FROM advanced_production_materials")->fetchAll(PDO::FETCH_COLUMN,0);
if(!in_array('unit_name',$advancedMaterialColumns,true))$pdo->exec("ALTER TABLE advanced_production_materials ADD unit_name VARCHAR(50) DEFAULT NULL AFTER item_code");
if(!in_array('factor',$advancedMaterialColumns,true))$pdo->exec("ALTER TABLE advanced_production_materials ADD factor DECIMAL(10,3) NOT NULL DEFAULT 1 AFTER unit_name");
$pdo->exec("CREATE TABLE IF NOT EXISTS advanced_production_receipts (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$advancedReceiptColumns=$pdo->query("SHOW COLUMNS FROM advanced_production_receipts")->fetchAll(PDO::FETCH_COLUMN,0);
if(!in_array('currency_code',$advancedReceiptColumns,true))$pdo->exec("ALTER TABLE advanced_production_receipts ADD currency_code VARCHAR(10) NOT NULL DEFAULT 'YER' AFTER labor_cost");
if(!in_array('exchange_rate',$advancedReceiptColumns,true))$pdo->exec("ALTER TABLE advanced_production_receipts ADD exchange_rate DECIMAL(15,4) NOT NULL DEFAULT 1.0000 AFTER currency_code");
$stockOperationColumn=$pdo->query("SHOW COLUMNS FROM stock_headers LIKE 'op_type'")->fetch();
if($stockOperationColumn){
    $pdo->exec("ALTER TABLE stock_headers MODIFY op_type VARCHAR(50) NOT NULL");
}
$invoiceTypeColumn=$pdo->query("SHOW COLUMNS FROM invoice_headers LIKE 'inv_type'")->fetch();
if($invoiceTypeColumn){
    $pdo->exec("ALTER TABLE invoice_headers MODIFY inv_type ENUM('sales','purchases','sales_return','purchases_return') NOT NULL");
}
$invoiceSourceColumn=$pdo->query("SHOW COLUMNS FROM invoice_headers LIKE 'source_invoice_id'")->fetch();
if(!$invoiceSourceColumn){
    $pdo->exec("ALTER TABLE invoice_headers ADD source_invoice_id INT DEFAULT NULL AFTER inv_type");
}
$stockCurrencyColumn=$pdo->query("SHOW COLUMNS FROM stock_headers LIKE 'currency_code'")->fetch();
if(!$stockCurrencyColumn){
    $pdo->exec("ALTER TABLE stock_headers ADD currency_code VARCHAR(10) DEFAULT 'YER' AFTER wh_id, ADD exchange_rate DECIMAL(15,4) DEFAULT 1.0000 AFTER currency_code");
}
$pdo->exec("CREATE TABLE IF NOT EXISTS inventory_count_headers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    count_no VARCHAR(40) NOT NULL UNIQUE,
    count_date DATE NOT NULL,
    wh_id INT NOT NULL,
    currency_code VARCHAR(10) DEFAULT 'YER',
    exchange_rate DECIMAL(15,4) DEFAULT 1.0000,
    notes VARCHAR(255) DEFAULT '',
    is_reconciled TINYINT DEFAULT 0,
    adjustment_id INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$periodColumns=$pdo->query("SHOW COLUMNS FROM fiscal_periods")->fetchAll(PDO::FETCH_COLUMN,0);
if(!in_array('closed_at',$periodColumns,true))$pdo->exec("ALTER TABLE fiscal_periods ADD closed_at DATETIME NULL AFTER is_closed");
if(!in_array('closed_by',$periodColumns,true))$pdo->exec("ALTER TABLE fiscal_periods ADD closed_by INT NULL AFTER closed_at");
if(!in_array('closing_journal_id',$periodColumns,true))$pdo->exec("ALTER TABLE fiscal_periods ADD closing_journal_id INT NULL AFTER closed_by");
$pdo->exec("CREATE TABLE IF NOT EXISTS fiscal_opening_balances (
    id INT AUTO_INCREMENT PRIMARY KEY,
    period_id INT NOT NULL,
    branch_id INT NOT NULL DEFAULT 1,
    account_code VARCHAR(30) NOT NULL,
    debit DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    credit DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    UNIQUE KEY uq_fiscal_opening_account (period_id,branch_id,account_code),
    INDEX idx_fiscal_opening_period (period_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS fiscal_opening_stock (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS fiscal_months (
    id INT AUTO_INCREMENT PRIMARY KEY,
    period_id INT NOT NULL,
    month_no TINYINT NOT NULL,
    month_start DATE NOT NULL,
    month_end DATE NOT NULL,
    is_closed TINYINT DEFAULT 0,
    closed_at DATETIME NULL,
    closed_by INT NULL,
    UNIQUE KEY uq_fiscal_month (period_id,month_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS inventory_count_details (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$journalTypeColumn=$pdo->query("SHOW COLUMNS FROM journal_headers LIKE 'voucher_type'")->fetch();
if($journalTypeColumn){
    $pdo->exec("ALTER TABLE journal_headers MODIFY voucher_type VARCHAR(50) NOT NULL");
}
$currencyExchangeUnit=$pdo->query("SHOW COLUMNS FROM currencies LIKE 'exchange_unit'")->fetch();
if(!$currencyExchangeUnit){
    $pdo->exec("ALTER TABLE currencies ADD exchange_unit VARCHAR(80) DEFAULT '' AFTER exchange_rate");
    $pdo->exec("UPDATE currencies SET exchange_unit=currency_name WHERE exchange_unit='' ");
}
$pdo->exec("CREATE TABLE IF NOT EXISTS production_materials (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS embroidery_factories (
    id INT AUTO_INCREMENT PRIMARY KEY, factory_code VARCHAR(30) NOT NULL UNIQUE, factory_name VARCHAR(150) NOT NULL,
    phone VARCHAR(50) DEFAULT '', notes VARCHAR(255) DEFAULT '', is_active TINYINT DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$factoryAccountColumn=$pdo->query("SHOW COLUMNS FROM embroidery_factories LIKE 'account_code'")->fetch();
if(!$factoryAccountColumn)$pdo->exec("ALTER TABLE embroidery_factories ADD account_code VARCHAR(30) DEFAULT NULL AFTER factory_name");
$pdo->exec("CREATE TABLE IF NOT EXISTS embroidery_orders (
    id INT AUTO_INCREMENT PRIMARY KEY, order_no VARCHAR(40) NOT NULL UNIQUE, order_date DATE NOT NULL, currency_code VARCHAR(10) DEFAULT 'YER',
    factory_id INT NOT NULL, customer_id INT DEFAULT NULL, issue_wh_id INT NOT NULL, raw_item_code VARCHAR(50) NOT NULL, raw_unit VARCHAR(50) DEFAULT NULL, raw_factor DECIMAL(10,3) DEFAULT 1, raw_qty DECIMAL(15,3) NOT NULL,
    pattern_item_code VARCHAR(50) DEFAULT NULL, pattern_name VARCHAR(150) DEFAULT NULL, pattern_unit VARCHAR(50) DEFAULT NULL, pattern_factor DECIMAL(10,3) DEFAULT 1, pattern_qty DECIMAL(15,3) NOT NULL DEFAULT 1, pattern_price DECIMAL(15,2) NOT NULL DEFAULT 0,
    notes VARCHAR(255) DEFAULT '', status ENUM('sent','received','cancelled') DEFAULT 'sent', is_posted TINYINT DEFAULT 0, journal_id INT DEFAULT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_embroidery_factory_status (factory_id,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$embOrderCols=array_column($pdo->query("SHOW COLUMNS FROM embroidery_orders")->fetchAll(),'Field');
if(!in_array('exchange_rate',$embOrderCols,true))$pdo->exec("ALTER TABLE embroidery_orders ADD exchange_rate DECIMAL(15,4) NOT NULL DEFAULT 1.0000 AFTER currency_code");
if(in_array('pattern_name',$embOrderCols,true)){$pdo->exec("ALTER TABLE embroidery_orders MODIFY pattern_item_code VARCHAR(50) DEFAULT NULL, MODIFY pattern_name VARCHAR(150) DEFAULT NULL");}
if(!in_array('pattern_unit',$embOrderCols,true)){$pdo->exec("ALTER TABLE embroidery_orders ADD pattern_unit VARCHAR(50) DEFAULT NULL AFTER pattern_name");}
if(!in_array('journal_id',$embOrderCols,true)){$pdo->exec("ALTER TABLE embroidery_orders ADD journal_id INT DEFAULT NULL AFTER is_posted");}
if(!in_array('raw_unit',$embOrderCols,true)){$pdo->exec("ALTER TABLE embroidery_orders ADD raw_unit VARCHAR(50) DEFAULT NULL AFTER raw_item_code");}
if(!in_array('raw_factor',$embOrderCols,true)){$pdo->exec("ALTER TABLE embroidery_orders ADD raw_factor DECIMAL(10,3) DEFAULT 1 AFTER raw_unit");}
if(!in_array('pattern_factor',$embOrderCols,true)){$pdo->exec("ALTER TABLE embroidery_orders ADD pattern_factor DECIMAL(10,3) DEFAULT 1 AFTER pattern_unit");}
$pdo->exec("CREATE TABLE IF NOT EXISTS embroidery_receipts (
    id INT AUTO_INCREMENT PRIMARY KEY, order_id INT NOT NULL, receipt_no VARCHAR(40) NOT NULL UNIQUE, receipt_date DATE NOT NULL,
    fabric_wh_id INT NOT NULL, pattern_wh_id INT NOT NULL, embroidered_qty DECIMAL(15,3) NOT NULL, returned_qty DECIMAL(15,3) NOT NULL DEFAULT 0,
    pattern_qty DECIMAL(15,3) NOT NULL, currency_code VARCHAR(10) NOT NULL DEFAULT 'YER', exchange_rate DECIMAL(15,4) NOT NULL DEFAULT 1.0000, journal_id INT DEFAULT NULL, notes VARCHAR(255) DEFAULT '', is_posted TINYINT DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES embroidery_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$embReceiptCols=array_column($pdo->query("SHOW COLUMNS FROM embroidery_receipts")->fetchAll(),'Field');
if(!in_array('currency_code',$embReceiptCols,true))$pdo->exec("ALTER TABLE embroidery_receipts ADD currency_code VARCHAR(10) NOT NULL DEFAULT 'YER' AFTER pattern_qty");
if(!in_array('exchange_rate',$embReceiptCols,true))$pdo->exec("ALTER TABLE embroidery_receipts ADD exchange_rate DECIMAL(15,4) NOT NULL DEFAULT 1.0000 AFTER currency_code");
if(!in_array('journal_id',$embReceiptCols,true)){$pdo->exec("ALTER TABLE embroidery_receipts ADD journal_id INT DEFAULT NULL AFTER pattern_qty");}
foreach($pdo->query("SHOW INDEX FROM embroidery_receipts")->fetchAll() as $idx){
    if((int)$idx['Non_unique']===0 && $idx['Key_name']!=='PRIMARY' && $idx['Column_name']==='order_id'){
        $hasFkIndex=$pdo->query("SHOW INDEX FROM embroidery_receipts WHERE Key_name='emb_receipts_order_fk_idx'")->fetch();
        if(!$hasFkIndex){$pdo->exec('ALTER TABLE embroidery_receipts ADD INDEX emb_receipts_order_fk_idx (order_id)');}
        $pdo->exec('ALTER TABLE embroidery_receipts DROP INDEX `'.$idx['Key_name'].'`');
    }
}
if(!in_array('pattern_item_code',$embReceiptCols,true)){$pdo->exec("ALTER TABLE embroidery_receipts ADD pattern_item_code VARCHAR(50) DEFAULT NULL AFTER pattern_qty");}
if(!in_array('pattern_name',$embReceiptCols,true)){$pdo->exec("ALTER TABLE embroidery_receipts ADD pattern_name VARCHAR(150) DEFAULT NULL AFTER pattern_item_code");}
if(!in_array('pattern_unit',$embReceiptCols,true)){$pdo->exec("ALTER TABLE embroidery_receipts ADD pattern_unit VARCHAR(50) DEFAULT NULL AFTER pattern_name");}
if(!in_array('pattern_factor',$embReceiptCols,true)){$pdo->exec("ALTER TABLE embroidery_receipts ADD pattern_factor DECIMAL(10,3) DEFAULT 1 AFTER pattern_unit");}
if(!in_array('pattern_price',$embReceiptCols,true)){$pdo->exec("ALTER TABLE embroidery_receipts ADD pattern_price DECIMAL(15,2) DEFAULT 0 AFTER pattern_factor");}
$pdo->exec("CREATE TABLE IF NOT EXISTS embroidery_order_lines (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$embOrdCols2=array_column($pdo->query("SHOW COLUMNS FROM embroidery_orders")->fetchAll(),'Field');
if(in_array('raw_item_code',$embOrdCols2,true)){$pdo->exec("ALTER TABLE embroidery_orders MODIFY raw_item_code VARCHAR(50) DEFAULT NULL");}
if(in_array('raw_qty',$embOrdCols2,true)){$pdo->exec("ALTER TABLE embroidery_orders MODIFY raw_qty DECIMAL(15,3) DEFAULT NULL");}
if(in_array('raw_unit',$embOrdCols2,true)){$pdo->exec("ALTER TABLE embroidery_orders MODIFY raw_unit VARCHAR(50) DEFAULT NULL");}
if(in_array('raw_factor',$embOrdCols2,true)){$pdo->exec("ALTER TABLE embroidery_orders MODIFY raw_factor DECIMAL(10,3) DEFAULT NULL");}
$pdo->exec("CREATE TABLE IF NOT EXISTS cost_centers (branch_id INT NOT NULL DEFAULT 1,id INT AUTO_INCREMENT PRIMARY KEY,center_code VARCHAR(30) NOT NULL,center_name VARCHAR(150) NOT NULL,is_active TINYINT NOT NULL DEFAULT 1,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY uq_br_cost_centers_code (branch_id,center_code)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS employee_positions (branch_id INT NOT NULL DEFAULT 1,id INT AUTO_INCREMENT PRIMARY KEY,position_name VARCHAR(150) NOT NULL,is_active TINYINT NOT NULL DEFAULT 1,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY uq_br_employee_positions_name (branch_id,position_name)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS employees (branch_id INT NOT NULL DEFAULT 1,id INT AUTO_INCREMENT PRIMARY KEY,employee_no VARCHAR(30) NOT NULL,full_name VARCHAR(180) NOT NULL,job_title_id INT DEFAULT NULL,hire_date DATE NOT NULL,base_salary DECIMAL(15,2) NOT NULL DEFAULT 0,salary_currency_code VARCHAR(10) NOT NULL DEFAULT 'YER',salary_expense_account VARCHAR(30) NOT NULL DEFAULT '5401',salary_payable_account VARCHAR(30) NOT NULL DEFAULT '',phone VARCHAR(50) DEFAULT '',address VARCHAR(255) DEFAULT '',notes TEXT DEFAULT NULL,account_code VARCHAR(30) NOT NULL,payroll_start_date DATE DEFAULT NULL,payroll_stop_date DATE DEFAULT NULL,payroll_event_id INT DEFAULT NULL,is_active TINYINT NOT NULL DEFAULT 1,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,UNIQUE KEY uq_br_employees_no (branch_id,employee_no),UNIQUE KEY uq_br_employees_account (branch_id,account_code),INDEX idx_br_employees_name (branch_id,full_name),INDEX idx_br_employees_position (branch_id,job_title_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$employeePayrollStartColumn=$pdo->query("SHOW COLUMNS FROM employees LIKE 'payroll_start_date'")->fetch();
if(!$employeePayrollStartColumn)$pdo->exec('ALTER TABLE employees ADD payroll_start_date DATE DEFAULT NULL AFTER account_code');
$employeePayrollStopColumn=$pdo->query("SHOW COLUMNS FROM employees LIKE 'payroll_stop_date'")->fetch();
if(!$employeePayrollStopColumn)$pdo->exec('ALTER TABLE employees ADD payroll_stop_date DATE DEFAULT NULL AFTER payroll_start_date');
$employeeSalaryExpenseColumn=$pdo->query("SHOW COLUMNS FROM employees LIKE 'salary_expense_account'")->fetch();
if(!$employeeSalaryExpenseColumn)$pdo->exec("ALTER TABLE employees ADD salary_expense_account VARCHAR(30) NOT NULL DEFAULT '5401' AFTER salary_currency_code");
$employeeSalaryPayableColumn=$pdo->query("SHOW COLUMNS FROM employees LIKE 'salary_payable_account'")->fetch();
if(!$employeeSalaryPayableColumn)$pdo->exec("ALTER TABLE employees ADD salary_payable_account VARCHAR(30) NOT NULL DEFAULT '' AFTER salary_expense_account");
elseif((string)$employeeSalaryPayableColumn['Default']!=='')$pdo->exec("ALTER TABLE employees MODIFY salary_payable_account VARCHAR(30) NOT NULL DEFAULT ''");
$employeePayrollEventColumn=$pdo->query("SHOW COLUMNS FROM employees LIKE 'payroll_event_id'")->fetch();
if(!$employeePayrollEventColumn)$pdo->exec('ALTER TABLE employees ADD payroll_event_id INT DEFAULT NULL AFTER payroll_stop_date');
$pdo->exec("CREATE TABLE IF NOT EXISTS employee_absences (branch_id INT NOT NULL DEFAULT 1,id INT AUTO_INCREMENT PRIMARY KEY,employee_id INT NOT NULL,absence_date DATE NOT NULL,absence_type ENUM('excused','unexcused') NOT NULL,duration_type ENUM('hours','half_day','day') NOT NULL,hours DECIMAL(6,2) DEFAULT NULL,start_time TIME DEFAULT NULL,end_time TIME DEFAULT NULL,notes VARCHAR(255) DEFAULT '',created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX idx_br_employee_absence_date (branch_id,employee_id,absence_date)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS employee_leaves (branch_id INT NOT NULL DEFAULT 1,id INT AUTO_INCREMENT PRIMARY KEY,employee_id INT NOT NULL,leave_type ENUM('paid','unpaid') NOT NULL,start_date DATE NOT NULL,end_date DATE NOT NULL,day_count DECIMAL(7,2) NOT NULL,notes VARCHAR(255) DEFAULT '',created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX idx_br_employee_leave_dates (branch_id,employee_id,start_date,end_date)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$absenceDeductionColumn=$pdo->query("SHOW COLUMNS FROM employee_absences LIKE 'deduction_amount'")->fetch();
if(!$absenceDeductionColumn)$pdo->exec('ALTER TABLE employee_absences ADD deduction_amount DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER notes');
$absenceJournalColumn=$pdo->query("SHOW COLUMNS FROM employee_absences LIKE 'journal_id'")->fetch();
if(!$absenceJournalColumn)$pdo->exec('ALTER TABLE employee_absences ADD journal_id INT DEFAULT NULL AFTER deduction_amount');
$leaveDeductionColumn=$pdo->query("SHOW COLUMNS FROM employee_leaves LIKE 'deduction_amount'")->fetch();
if(!$leaveDeductionColumn)$pdo->exec('ALTER TABLE employee_leaves ADD deduction_amount DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER notes');
$leaveJournalColumn=$pdo->query("SHOW COLUMNS FROM employee_leaves LIKE 'journal_id'")->fetch();
if(!$leaveJournalColumn)$pdo->exec('ALTER TABLE employee_leaves ADD journal_id INT DEFAULT NULL AFTER deduction_amount');
$pdo->exec("CREATE TABLE IF NOT EXISTS employee_payroll_events (branch_id INT NOT NULL DEFAULT 1,id INT AUTO_INCREMENT PRIMARY KEY,employee_id INT NOT NULL,event_type ENUM('start','stop','date_edit','cancel_stop','resume') NOT NULL,old_start_date DATE DEFAULT NULL,new_start_date DATE DEFAULT NULL,old_stop_date DATE DEFAULT NULL,new_stop_date DATE DEFAULT NULL,created_by INT DEFAULT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX idx_br_employee_payroll_events (branch_id,employee_id,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$payrollEventTypeColumn=$pdo->query("SHOW COLUMNS FROM employee_payroll_events LIKE 'event_type'")->fetch();
if($payrollEventTypeColumn&&!str_contains((string)$payrollEventTypeColumn['Type'],"'resume'"))$pdo->exec("ALTER TABLE employee_payroll_events MODIFY event_type ENUM('start','stop','date_edit','cancel_stop','resume') NOT NULL");
$pdo->exec("CREATE TABLE IF NOT EXISTS employee_payroll_accruals (branch_id INT NOT NULL DEFAULT 1,id INT AUTO_INCREMENT PRIMARY KEY,employee_id INT NOT NULL,payroll_event_id INT NOT NULL,month_start DATE NOT NULL,covered_through DATE NOT NULL,amount DECIMAL(15,2) NOT NULL,journal_id INT NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX idx_br_payroll_accrual_event (branch_id,employee_id,payroll_event_id,month_start),INDEX idx_br_payroll_accrual_journal (branch_id,journal_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$legacyPayrollRows=$pdo->query('SELECT id,payroll_start_date,payroll_stop_date FROM employees WHERE payroll_start_date IS NOT NULL AND payroll_event_id IS NULL')->fetchAll();
foreach($legacyPayrollRows as$legacyPayroll){$pdo->prepare("INSERT INTO employee_payroll_events(employee_id,event_type,old_start_date,new_start_date,old_stop_date,new_stop_date,created_by) VALUES(?,'start',NULL,?,NULL,NULL,?)")->execute([(int)$legacyPayroll['id'],$legacyPayroll['payroll_start_date'],$_SESSION['user_id']??null]);$legacyEventId=(int)$pdo->lastInsertId();$pdo->prepare('UPDATE employees SET payroll_event_id=? WHERE id=?')->execute([$legacyEventId,(int)$legacyPayroll['id']]);}
$journalEmployeeColumn=$pdo->query("SHOW COLUMNS FROM journal_details LIKE 'employee_id'")->fetch();
if(!$journalEmployeeColumn)$pdo->exec('ALTER TABLE journal_details ADD employee_id INT DEFAULT NULL AFTER account_code');
$invoiceCostCenterColumn=$pdo->query("SHOW COLUMNS FROM invoice_headers LIKE 'cost_center_id'")->fetch();
if(!$invoiceCostCenterColumn)$pdo->exec('ALTER TABLE invoice_headers ADD cost_center_id INT DEFAULT NULL AFTER partner_id');
$invoiceDiscountColumn=$pdo->query("SHOW COLUMNS FROM invoice_headers LIKE 'discount_amount'")->fetch();
if(!$invoiceDiscountColumn)$pdo->exec('ALTER TABLE invoice_headers ADD discount_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER total_amount');
$pdo->exec("CREATE TABLE IF NOT EXISTS erp_schema_migrations (migration_key VARCHAR(100) PRIMARY KEY, applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS erp_user_system_permissions (user_id INT NOT NULL,system_key VARCHAR(40) NOT NULL,can_access TINYINT NOT NULL DEFAULT 0,PRIMARY KEY(user_id,system_key),FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS erp_user_screen_permissions (user_id INT NOT NULL,screen_key VARCHAR(80) NOT NULL,can_view TINYINT NOT NULL DEFAULT 0,can_create TINYINT NOT NULL DEFAULT 0,can_edit TINYINT NOT NULL DEFAULT 0,can_print TINYINT NOT NULL DEFAULT 0,can_post TINYINT NOT NULL DEFAULT 0,can_unpost TINYINT NOT NULL DEFAULT 0,can_delete TINYINT NOT NULL DEFAULT 0,PRIMARY KEY(user_id,screen_key),FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS erp_user_warehouse_permissions (user_id INT NOT NULL,scope_key VARCHAR(40) NOT NULL,warehouse_id INT NOT NULL,PRIMARY KEY(user_id,scope_key,warehouse_id),INDEX idx_user_wh(warehouse_id),FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS erp_user_account_permissions (user_id INT NOT NULL,payment_group VARCHAR(40) NOT NULL,parent_account_code VARCHAR(40) NOT NULL,PRIMARY KEY(user_id,payment_group,parent_account_code),FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS user_home_shortcuts (id INT AUTO_INCREMENT PRIMARY KEY,user_id INT NOT NULL,shortcut_key VARCHAR(100) NOT NULL,sort_order INT NOT NULL DEFAULT 0,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY uq_user_home_shortcut (user_id,shortcut_key),INDEX idx_user_home_shortcuts_order (user_id,sort_order,id),FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$branchLogoColumn=$pdo->query("SHOW COLUMNS FROM branches LIKE 'logo_path'")->fetch();
if(!$branchLogoColumn)$pdo->exec("ALTER TABLE branches ADD logo_path VARCHAR(255) DEFAULT NULL");
$branchEnglishNameColumn=$pdo->query("SHOW COLUMNS FROM branches LIKE 'branch_name_en'")->fetch();
if(!$branchEnglishNameColumn)$pdo->exec("ALTER TABLE branches ADD branch_name_en VARCHAR(100) DEFAULT ''");
$branchMigration=$pdo->prepare('SELECT migration_key FROM erp_schema_migrations WHERE migration_key=?');$branchMigration->execute(['branch_isolation_v3']);
if(!$branchMigration->fetchColumn()){
$branchScopedTables=ERP_BRANCH_TABLES;
$branchMigratedTables=[];
foreach($branchScopedTables as$branchTable){
    if(!$pdo->query("SHOW TABLES LIKE ".$pdo->quote($branchTable))->fetchColumn())continue;
    $branchColumn=$pdo->query("SHOW COLUMNS FROM `{$branchTable}` LIKE 'branch_id'")->fetch();
    if(!$branchColumn){$pdo->exec("ALTER TABLE `{$branchTable}` ADD branch_id INT NOT NULL DEFAULT 1");$branchMigratedTables[]=$branchTable;}
}
if($pdo->query("SHOW TABLES LIKE 'stock_headers'")->fetchColumn()&&$pdo->query("SHOW TABLES LIKE 'warehouses'")->fetchColumn())$pdo->exec('UPDATE stock_headers h JOIN warehouses w ON w.id=h.wh_id SET h.branch_id=w.branch_id');
if($pdo->query("SHOW TABLES LIKE 'invoice_headers'")->fetchColumn()&&$pdo->query("SHOW TABLES LIKE 'warehouses'")->fetchColumn())$pdo->exec('UPDATE invoice_headers h JOIN warehouses w ON w.id=h.wh_id SET h.branch_id=w.branch_id');
if($pdo->query("SHOW TABLES LIKE 'inventory_count_headers'")->fetchColumn()&&$pdo->query("SHOW TABLES LIKE 'warehouses'")->fetchColumn())$pdo->exec('UPDATE inventory_count_headers h JOIN warehouses w ON w.id=h.wh_id SET h.branch_id=w.branch_id');
if($pdo->query("SHOW TABLES LIKE 'production_orders'")->fetchColumn()&&$pdo->query("SHOW TABLES LIKE 'warehouses'")->fetchColumn())$pdo->exec('UPDATE production_orders p JOIN warehouses w ON w.id=p.raw_wh_id SET p.branch_id=w.branch_id');
if($pdo->query("SHOW TABLES LIKE 'advanced_production_operations'")->fetchColumn()&&$pdo->query("SHOW TABLES LIKE 'warehouses'")->fetchColumn())$pdo->exec('UPDATE advanced_production_operations p JOIN warehouses w ON w.id=p.source_wh_id SET p.branch_id=w.branch_id');
if($pdo->query("SHOW TABLES LIKE 'embroidery_orders'")->fetchColumn()&&$pdo->query("SHOW TABLES LIKE 'warehouses'")->fetchColumn())$pdo->exec('UPDATE embroidery_orders o JOIN warehouses w ON w.id=o.issue_wh_id SET o.branch_id=w.branch_id');
foreach([['journal_details','journal_headers','header_id'],['invoice_details','invoice_headers','inv_id'],['stock_details','stock_headers','header_id'],['inventory_count_details','inventory_count_headers','count_id'],['production_materials','production_orders','order_id'],['advanced_production_materials','advanced_production_operations','operation_id'],['embroidery_order_lines','embroidery_orders','order_id'],['embroidery_receipts','embroidery_orders','order_id']]as[$child,$parent,$key])if($pdo->query("SHOW TABLES LIKE ".$pdo->quote($child))->fetchColumn()&&$pdo->query("SHOW TABLES LIKE ".$pdo->quote($parent))->fetchColumn())$pdo->exec("UPDATE `{$child}` c JOIN `{$parent}` p ON p.id=c.`{$key}` SET c.branch_id=p.branch_id");
$branchUniqueColumns=['currencies'=>['currency_code'],'accounts'=>['account_code'],'partners'=>['partner_code'],'warehouses'=>['wh_code'],'units_master'=>['unit_name'],'item_groups'=>['group_name'],'items'=>['item_code'],'journal_headers'=>['voucher_no'],'invoice_headers'=>['inv_no'],'stock_headers'=>['doc_no'],'inventory_count_headers'=>['count_no'],'production_orders'=>['order_no'],'production_performers'=>['performer_name'],'advanced_production_operations'=>['operation_no'],'embroidery_factories'=>['factory_code'],'embroidery_orders'=>['order_no'],'embroidery_receipts'=>['receipt_no']];
foreach($branchUniqueColumns as$table=>$columns){
    if(!$pdo->query("SHOW TABLES LIKE ".$pdo->quote($table))->fetchColumn())continue;
    $indexes=$pdo->query("SHOW INDEX FROM `{$table}`")->fetchAll();$grouped=[];foreach($indexes as$index)$grouped[$index['Key_name']][]=$index;
    foreach($grouped as$name=>$parts){usort($parts,fn($a,$b)=>(int)$a['Seq_in_index']<=>(int)$b['Seq_in_index']);if($name==='PRIMARY'||(int)$parts[0]['Non_unique']!==0)continue;$existing=array_column($parts,'Column_name');foreach($columns as$column)if($existing===[$column]){$pdo->exec("ALTER TABLE `{$table}` DROP INDEX `{$name}`");break;}}
    foreach($columns as$column){$wanted='uq_br_'.substr($table,0,24).'_'.substr($column,0,24);$has=false;foreach($grouped as$parts){usort($parts,fn($a,$b)=>(int)$a['Seq_in_index']<=>(int)$b['Seq_in_index']);if(array_column($parts,'Column_name')===['branch_id',$column]&&(int)$parts[0]['Non_unique']===0)$has=true;}if(!$has)$pdo->exec("ALTER TABLE `{$table}` ADD UNIQUE KEY `{$wanted}` (branch_id,`{$column}`)");}
}
foreach(ERP_BRANCH_TABLES as$branchTable){if(!$pdo->query("SHOW TABLES LIKE ".$pdo->quote($branchTable))->fetchColumn())continue;$hasBranchIndex=false;foreach($pdo->query("SHOW INDEX FROM `{$branchTable}`")->fetchAll()as$index)if($index['Column_name']==='branch_id'&&(int)$index['Seq_in_index']===1)$hasBranchIndex=true;if(!$hasBranchIndex)$pdo->exec("ALTER TABLE `{$branchTable}` ADD INDEX `idx_br_".substr($branchTable,0,48)."` (branch_id)");}
foreach(['company_info','accounting_settings']as$singletonTable){if(!$pdo->query("SHOW TABLES LIKE ".$pdo->quote($singletonTable))->fetchColumn())continue;$pk=$pdo->query("SHOW INDEX FROM `{$singletonTable}` WHERE Key_name='PRIMARY'")->fetchAll();if(array_column($pk,'Column_name')===['id'])$pdo->exec("ALTER TABLE `{$singletonTable}` DROP PRIMARY KEY, ADD PRIMARY KEY(id,branch_id)");}
$defaultPeriod=$pdo->query('SELECT period_name,start_date,end_date FROM fiscal_periods WHERE branch_id=1 AND is_current=1 AND is_closed=0 ORDER BY id DESC LIMIT 1')->fetch();
foreach($pdo->query('SELECT id,branch_name FROM branches WHERE is_active=1')->fetchAll()as$branchRow){$branchId=(int)$branchRow['id'];$settings=$pdo->prepare('INSERT IGNORE INTO accounting_settings(id,branch_id) VALUES(1,?)');$settings->execute([$branchId]);$companyCheck=$pdo->prepare('SELECT COUNT(*) FROM company_info WHERE id=1 AND branch_id=?');$companyCheck->execute([$branchId]);if(!(int)$companyCheck->fetchColumn())$pdo->prepare('INSERT INTO company_info(id,branch_id,company_name) VALUES(1,?,?)')->execute([$branchId,$branchRow['branch_name']]);$periodCheck=$pdo->prepare('SELECT COUNT(*) FROM fiscal_periods WHERE branch_id=?');$periodCheck->execute([$branchId]);if(!(int)$periodCheck->fetchColumn()&&$defaultPeriod)$pdo->prepare('INSERT INTO fiscal_periods(period_name,start_date,end_date,is_closed,is_current,branch_id) VALUES(?,?,?,0,1,?)')->execute([$defaultPeriod['period_name'],$defaultPeriod['start_date'],$defaultPeriod['end_date'],$branchId]);}
$pdo->prepare('INSERT INTO erp_schema_migrations(migration_key) VALUES(?)')->execute(['branch_isolation_v3']);
}
$pdo->exec("CREATE TABLE IF NOT EXISTS erp_account_templates (
    account_code VARCHAR(30) PRIMARY KEY,
    account_name VARCHAR(150) NOT NULL,
    account_type ENUM('أصول','خصوم','حقوق ملكية','إيرادات','مصروفات') NOT NULL,
    parent_code VARCHAR(30) DEFAULT NULL,
    is_transactional TINYINT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$discountAllowedColumn=$pdo->query("SHOW COLUMNS FROM accounting_settings LIKE 'discount_allowed_account'")->fetch();
if(!$discountAllowedColumn)$pdo->exec("ALTER TABLE accounting_settings ADD discount_allowed_account VARCHAR(30) DEFAULT '4202' AFTER opening_account");
$discountEarnedColumn=$pdo->query("SHOW COLUMNS FROM accounting_settings LIKE 'discount_earned_account'")->fetch();
if(!$discountEarnedColumn)$pdo->exec("ALTER TABLE accounting_settings ADD discount_earned_account VARCHAR(30) DEFAULT '4302' AFTER discount_allowed_account");
$embroideryPayableParentColumn=$pdo->query("SHOW COLUMNS FROM accounting_settings LIKE 'embroidery_payable_parent_account'")->fetch();
if(!$embroideryPayableParentColumn)$pdo->exec("ALTER TABLE accounting_settings ADD embroidery_payable_parent_account VARCHAR(30) DEFAULT NULL AFTER discount_earned_account");
$externalPerformerPayableParentColumn=$pdo->query("SHOW COLUMNS FROM accounting_settings LIKE 'external_performer_payable_parent_account'")->fetch();
if(!$externalPerformerPayableParentColumn)$pdo->exec("ALTER TABLE accounting_settings ADD external_performer_payable_parent_account VARCHAR(30) DEFAULT NULL AFTER embroidery_payable_parent_account");
$chartMigration=$pdo->prepare('SELECT migration_key FROM erp_schema_migrations WHERE migration_key=?');$chartMigration->execute(['default_chart_v1']);
if(!$chartMigration->fetchColumn()){
    $pdo->exec("ALTER TABLE accounting_settings MODIFY opening_account VARCHAR(30) DEFAULT '3102'");
    $pdo->beginTransaction();
    try{
    $templateInsert=$pdo->prepare('INSERT INTO erp_account_templates(account_code,account_name,account_type,parent_code,is_transactional) VALUES(?,?,?,?,?)');
    foreach(erpDefaultAccountTemplate()as[$code,$name,$type,$parent,$transactional]){$templateInsert->execute([$code,$name,$type,$parent,$transactional]);}
    foreach($pdo->query('SELECT id FROM branches')->fetchAll(PDO::FETCH_COLUMN)as$branchId){
        $branchId=(int)$branchId;$count=$pdo->prepare('SELECT COUNT(*) FROM accounts WHERE branch_id=?');$count->execute([$branchId]);$isEmpty=(int)$count->fetchColumn()===0;
        erpSeedBranchAccountTemplate($pdo,$branchId,$isEmpty);
        $pdo->prepare("UPDATE accounts SET account_name='الأصول' WHERE branch_id=? AND account_code='1' AND account_name='الاصول الثابتة'")->execute([$branchId]);
    }
    $pdo->prepare('INSERT INTO erp_schema_migrations(migration_key) VALUES(?)')->execute(['default_chart_v1']);
    $pdo->commit();
    }catch(Throwable$e){if($pdo->inTransaction())$pdo->rollBack();throw$e;}
}
$chartMigration->execute(['default_chart_v2']);
if(!$chartMigration->fetchColumn()){
    $pdo->prepare("UPDATE accounts SET parent_code='122' WHERE branch_id=1 AND account_code='12301' AND account_type='أصول' AND parent_code IS NULL")->execute();
    $pdo->prepare('INSERT INTO erp_schema_migrations(migration_key) VALUES(?)')->execute(['default_chart_v2']);
}
$chartMigration->execute(['default_chart_v3']);
if(!$chartMigration->fetchColumn()){
    $pdo->prepare("UPDATE accounts SET parent_code='57' WHERE account_code='5103' AND account_type='مصروفات'")->execute();
    $pdo->prepare("DELETE FROM erp_account_templates WHERE account_code='5103'")->execute();
    $pdo->prepare('INSERT INTO erp_schema_migrations(migration_key) VALUES(?)')->execute(['default_chart_v3']);
}
$chartMigration->execute(['default_chart_v4']);
if(!$chartMigration->fetchColumn()){
    $pdo->prepare("INSERT INTO erp_account_templates(account_code,account_name,account_type,parent_code,is_transactional) VALUES('5103','مصروفات تشغيل أخرى','مصروفات','57',1) ON DUPLICATE KEY UPDATE account_name=VALUES(account_name),account_type=VALUES(account_type),parent_code=VALUES(parent_code),is_transactional=VALUES(is_transactional)")->execute();
    foreach($pdo->query('SELECT id FROM branches')->fetchAll(PDO::FETCH_COLUMN)as$branchId)erpSeedBranchAccountTemplate($pdo,(int)$branchId,false);
    $pdo->prepare('INSERT INTO erp_schema_migrations(migration_key) VALUES(?)')->execute(['default_chart_v4']);
}
$chartMigration->execute(['default_chart_v5']);
if(!$chartMigration->fetchColumn()){
    $newCodes=['212','21201','226','22601'];$templateRows=[];foreach(erpDefaultAccountTemplate()as$row)if(in_array($row[0],$newCodes,true))$templateRows[]=$row;
    $insert=$pdo->prepare('INSERT IGNORE INTO erp_account_templates(account_code,account_name,account_type,parent_code,is_transactional) VALUES(?,?,?,?,?)');foreach($templateRows as[$code,$name,$type,$parent,$transactional])$insert->execute([$code,$name,$type,$parent,$transactional]);
    foreach($pdo->query('SELECT id FROM branches')->fetchAll(PDO::FETCH_COLUMN)as$branchId)erpSeedBranchAccountTemplate($pdo,(int)$branchId,false);
    $pdo->prepare('INSERT INTO erp_schema_migrations(migration_key) VALUES(?)')->execute(['default_chart_v5']);
}
$chartMigration->execute(['default_chart_v6']);
if(!$chartMigration->fetchColumn()){
    $discountTemplate=$pdo->prepare("INSERT INTO erp_account_templates(account_code,account_name,account_type,parent_code,is_transactional) VALUES('4302','الخصومات المكتسبة من الموردين','إيرادات','43',1) ON DUPLICATE KEY UPDATE account_name=VALUES(account_name),account_type=VALUES(account_type),parent_code=VALUES(parent_code),is_transactional=VALUES(is_transactional)");$discountTemplate->execute();
    foreach($pdo->query('SELECT id FROM branches')->fetchAll(PDO::FETCH_COLUMN)as$branchId)erpSeedBranchAccountTemplate($pdo,(int)$branchId,false);
    $pdo->prepare('INSERT INTO erp_schema_migrations(migration_key) VALUES(?)')->execute(['default_chart_v6']);
}
$chartMigration->execute(['employee_subledger_v1']);
if(!$chartMigration->fetchColumn()){
    $pdo->prepare("INSERT INTO erp_account_templates(account_code,account_name,account_type,parent_code,is_transactional) VALUES('12203','سلف وعهد الموظفين','أصول','122',0) ON DUPLICATE KEY UPDATE account_name=VALUES(account_name),account_type=VALUES(account_type),parent_code=VALUES(parent_code),is_transactional=VALUES(is_transactional)")->execute();
    foreach($pdo->query('SELECT id FROM branches')->fetchAll(PDO::FETCH_COLUMN)as$branchId)erpSeedBranchAccountTemplate($pdo,(int)$branchId,false);
    $pdo->prepare('INSERT INTO erp_schema_migrations(migration_key) VALUES(?)')->execute(['employee_subledger_v1']);
}
$chartMigration->execute(['employee_account_label_v1']);
if(!$chartMigration->fetchColumn()){
    $pdo->exec("UPDATE accounts a JOIN employees e ON e.branch_id=a.branch_id AND e.account_code=a.account_code SET a.account_name=CONCAT('موظف / ',e.full_name) WHERE a.account_role='employee_subledger'");
    $pdo->prepare('INSERT INTO erp_schema_migrations(migration_key) VALUES(?)')->execute(['employee_account_label_v1']);
}
$chartMigration->execute(['payroll_journal_type_v1']);
if(!$chartMigration->fetchColumn()){
    $pdo->exec("UPDATE journal_headers SET voucher_type='journal' WHERE voucher_type='payroll_accrual'");
    $pdo->prepare('INSERT INTO erp_schema_migrations(migration_key) VALUES(?)')->execute(['payroll_journal_type_v1']);
}
$accountRoleColumn=$pdo->query("SHOW COLUMNS FROM accounts LIKE 'account_role'")->fetch();
if(!$accountRoleColumn)$pdo->exec("ALTER TABLE accounts ADD account_role VARCHAR(32) NOT NULL DEFAULT 'general' AFTER account_type");
$invoiceCounterColumn=$pdo->query("SHOW COLUMNS FROM invoice_headers LIKE 'counter_account_code'")->fetch();
if(!$invoiceCounterColumn)$pdo->exec('ALTER TABLE invoice_headers ADD counter_account_code VARCHAR(30) DEFAULT NULL AFTER partner_id');
$stockDestinationColumn=$pdo->query("SHOW COLUMNS FROM stock_headers LIKE 'destination_wh_id'")->fetch();
if(!$stockDestinationColumn)$pdo->exec('ALTER TABLE stock_headers ADD destination_wh_id INT DEFAULT NULL AFTER wh_id');
$stockCounterColumn=$pdo->query("SHOW COLUMNS FROM stock_headers LIKE 'counter_account_code'")->fetch();
if(!$stockCounterColumn)$pdo->exec('ALTER TABLE stock_headers ADD counter_account_code VARCHAR(30) DEFAULT NULL AFTER destination_wh_id');
$stockSourceColumn=$pdo->query("SHOW COLUMNS FROM stock_headers LIKE 'source_stock_id'")->fetch();
if(!$stockSourceColumn)$pdo->exec('ALTER TABLE stock_headers ADD source_stock_id INT DEFAULT NULL AFTER counter_account_code');
$countCounterColumn=$pdo->query("SHOW COLUMNS FROM inventory_count_headers LIKE 'counter_account_code'")->fetch();
if(!$countCounterColumn)$pdo->exec('ALTER TABLE inventory_count_headers ADD counter_account_code VARCHAR(30) DEFAULT NULL AFTER wh_id');
$pdo->exec("UPDATE accounts a JOIN accounting_settings s ON s.branch_id=a.branch_id SET a.account_role=CASE WHEN a.account_code=s.cash_account THEN 'cash' WHEN a.account_code=s.bank_account THEN 'bank' WHEN a.account_code=s.customers_account THEN 'receivable' WHEN a.account_code=s.suppliers_account THEN 'payable' WHEN a.account_code=s.inventory_account THEN 'inventory' WHEN a.account_code=s.wip_account THEN 'wip' WHEN a.account_code=s.sales_account THEN 'sales_revenue' WHEN a.account_code=s.purchases_account THEN 'cost_of_sales' WHEN a.account_code=s.adjustment_account THEN 'inventory_adjustment' WHEN a.account_code=s.opening_account THEN 'opening_equity' WHEN a.account_code=s.discount_allowed_account THEN 'discount_allowed' WHEN a.account_code=s.discount_earned_account THEN 'discount_earned' ELSE a.account_role END WHERE a.account_role='general'");
$pdo->exec("UPDATE accounts SET account_role=CASE account_code WHEN '11101' THEN 'cash' WHEN '11102' THEN 'bank' WHEN '11103' THEN 'cash' WHEN '11201' THEN 'receivable' WHEN '2101' THEN 'payable' WHEN '11301' THEN 'inventory' WHEN '11302' THEN 'wip' WHEN '4101' THEN 'sales_revenue' WHEN '4202' THEN 'discount_allowed' WHEN '4302' THEN 'discount_earned' WHEN '5101' THEN 'cost_of_sales' WHEN '5102' THEN 'inventory_adjustment' WHEN '5201' THEN 'production_cost_expense' WHEN '22202' THEN 'production_payable' WHEN '3102' THEN 'opening_equity' ELSE account_role END WHERE account_role='general'");
$employeePayableTemplate=$pdo->prepare("INSERT INTO erp_account_templates(account_code,account_name,account_type,parent_code,is_transactional) VALUES('22204','رواتب مستحقة للموظفين','خصوم','222',0) ON DUPLICATE KEY UPDATE account_name=VALUES(account_name),account_type=VALUES(account_type),parent_code=VALUES(parent_code),is_transactional=VALUES(is_transactional)");
$employeePayableTemplate->execute();
$chartMigration->execute(['employee_payable_subledger_v1']);
if(!$chartMigration->fetchColumn()){
    $previousEmployeeBranchOverride=$GLOBALS['erpBranchOverride']??null;
    try{
        foreach($pdo->query('SELECT id FROM branches')->fetchAll(PDO::FETCH_COLUMN)as$employeeBranchId){
            $employeeBranchId=(int)$employeeBranchId;$GLOBALS['erpBranchOverride']=$employeeBranchId;
            erpSeedBranchAccountTemplate($pdo,$employeeBranchId,false);
            $pdo->beginTransaction();
            $employeeRowsStmt=$pdo->prepare('SELECT id,full_name,account_code,salary_payable_account FROM employees WHERE branch_id=?');$employeeRowsStmt->execute([$employeeBranchId]);$employeeRows=$employeeRowsStmt->fetchAll();
            foreach($employeeRows as$employeeRow){
                $payableCode=(string)($employeeRow['salary_payable_account']??'');
                $accountStmt=$pdo->prepare('SELECT account_code,parent_code FROM accounts WHERE branch_id=? AND account_code=?');$accountStmt->execute([$employeeBranchId,$payableCode]);$existingEmployeePayable=$accountStmt->fetch();
                if(!$existingEmployeePayable||$existingEmployeePayable['parent_code']!=='22204'){
                    $nextSubaccountStmt=$pdo->prepare("SELECT COALESCE(MAX(CAST(SUBSTRING(account_code,6) AS UNSIGNED)),0)+1 FROM accounts WHERE branch_id=? AND account_code LIKE '22204%' AND account_code REGEXP '^[0-9]+$'");$nextSubaccountStmt->execute([$employeeBranchId]);$nextSubaccount=(int)$nextSubaccountStmt->fetchColumn();
                    $payableCode='22204'.str_pad((string)$nextSubaccount,4,'0',STR_PAD_LEFT);
                    $pdo->prepare("UPDATE accounts SET is_transactional=0 WHERE branch_id=? AND account_code='22204'")->execute([$employeeBranchId]);
                    $pdo->prepare("INSERT INTO accounts(branch_id,account_code,account_name,account_type,account_role,parent_code,is_transactional) VALUES(?,?,?,'خصوم','employee_payable','22204',1)")->execute([$employeeBranchId,$payableCode,'موظف / '.$employeeRow['full_name']]);
                    $pdo->prepare('UPDATE employees SET salary_payable_account=? WHERE branch_id=? AND id=?')->execute([$payableCode,$employeeBranchId,(int)$employeeRow['id']]);
                }else{
                    $pdo->prepare("UPDATE accounts SET account_name=?,account_type='خصوم',account_role='employee_payable',is_transactional=1 WHERE branch_id=? AND account_code=?")->execute(['موظف / '.$employeeRow['full_name'],$employeeBranchId,$payableCode]);
                }
                $pdo->prepare("UPDATE accounts SET account_name=? WHERE branch_id=? AND account_code=? AND account_role='employee_subledger'")->execute(['سلف وعهد / '.$employeeRow['full_name'],$employeeBranchId,(string)$employeeRow['account_code']]);
            }
            $relinkPayrollDetails=$pdo->prepare("UPDATE journal_details d JOIN journal_headers h ON h.id=d.header_id JOIN employees e ON e.id=d.employee_id SET d.account_code=e.salary_payable_account WHERE d.branch_id=? AND d.account_code='22202' AND (h.reference_no LIKE 'PAY-%' OR h.reference_no LIKE 'ABS-%' OR h.reference_no LIKE 'LEV-%')");$relinkPayrollDetails->execute([$employeeBranchId]);
            $pdo->commit();
        }
    }catch(Throwable$employeeMigrationError){if($pdo->inTransaction())$pdo->rollBack();throw$employeeMigrationError;}
    finally{if($previousEmployeeBranchOverride===null)unset($GLOBALS['erpBranchOverride']);else$GLOBALS['erpBranchOverride']=$previousEmployeeBranchOverride;}
    $pdo->prepare('INSERT INTO erp_schema_migrations(migration_key) VALUES(?)')->execute(['employee_payable_subledger_v1']);
}
$GLOBALS['erpBranchReady']=true;
function getUserPerms($pdo) {
    $uid = $_SESSION['user_id'] ?? 1;
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?"); $stmt->execute([$uid]);
    $user=$stmt->fetch() ?: ['id'=>$uid,'role'=>'admin','can_add'=>1,'can_edit'=>1,'can_delete'=>1,'can_post'=>1,'can_unpost'=>1];
    $user['system_permissions']=[];$user['screen_permissions']=[];$user['warehouse_permissions']=[];$user['account_permissions']=[];
    if(erpIsAdministrator($user)){$user['can_add']=1;$user['can_edit']=1;$user['can_delete']=1;$user['can_post']=1;$user['can_unpost']=1;}
    if(!erpIsAdministrator($user)){
        foreach($pdo->query('SELECT system_key,can_access FROM erp_user_system_permissions WHERE user_id='.(int)$uid)->fetchAll() as$r)$user['system_permissions'][$r['system_key']]=(int)$r['can_access'];
        foreach($pdo->query('SELECT * FROM erp_user_screen_permissions WHERE user_id='.(int)$uid)->fetchAll() as$r)$user['screen_permissions'][$r['screen_key']]=$r;
        foreach($pdo->query('SELECT scope_key,warehouse_id FROM erp_user_warehouse_permissions WHERE user_id='.(int)$uid)->fetchAll() as$r)$user['warehouse_permissions'][$r['scope_key']][]=(int)$r['warehouse_id'];
        foreach($pdo->query('SELECT payment_group,parent_account_code FROM erp_user_account_permissions WHERE user_id='.(int)$uid)->fetchAll() as$r)$user['account_permissions'][$r['payment_group']][]=$r['parent_account_code'];
    }
    return $user;
}
function erpIsAdministrator(array $perms):bool{return in_array(strtolower((string)($perms['role']??'')),['admin','administrator'],true);}
function erpPermissionCatalog():array{return [
    'systems'=>['financial'=>'النظام المالي','inventory'=>'النظام المخزني','sales'=>'المبيعات','purchases'=>'المشتريات','production'=>'الإنتاج','embroidery'=>'التطريز','employees'=>'شؤون الموظفين','reports'=>'التقارير'],
    'screens'=>[
        'financial.opening'=>'المالي · الرصيد الافتتاحي','financial.journal'=>'المالي · قيد اليومية','financial.payment'=>'المالي · سند الصرف','financial.receipt'=>'المالي · سند القبض','financial.setup'=>'المالي · التهيئة','financial.reports'=>'المالي · تقارير النظام المالي',
        'inventory.opening'=>'المخزون · رصيد افتتاحي','inventory.stocktaking'=>'المخزون · الجرد','inventory.supply'=>'المخزون · التوريد','inventory.supply_return'=>'المخزون · مردود التوريد','inventory.adjustment'=>'المخزون · التسويات','inventory.issue'=>'المخزون · أوامر الصرف','inventory.issue_return'=>'المخزون · مردود الصرف','inventory.transfer'=>'المخزون · التحويلات','inventory.items'=>'المخزون · الأصناف والتهيئة',
        'sales.invoice'=>'المبيعات · الفواتير','sales.return'=>'المبيعات · المرتجعات','purchases.invoice'=>'المشتريات · الفواتير','purchases.return'=>'المشتريات · المرتجعات',
        'production.manufacturing'=>'الإنتاج · تصنيع','production.advanced'=>'الإنتاج · خياطة','production.movements'=>'الإنتاج · الحركة','production.performers'=>'الإنتاج · المنفذون',
        'embroidery.send'=>'التطريز · إرسال','embroidery.receive'=>'التطريز · استلام','embroidery.setup'=>'التطريز · المعامل والتهيئة',
        'employees.records'=>'الموظفون · البيانات والمسميات','employees.payroll'=>'الموظفون · الرواتب','employees.attendance'=>'الموظفون · الغياب والإجازات',
        'reports.journal_detail'=>'التقارير · اليومية العامة','reports.item_movement'=>'التقارير · حركة الصنف','reports.stock'=>'التقارير · أرصدة المخازن','reports.statement'=>'التقارير · كشف الحساب','reports.trial'=>'التقارير · ميزان المراجعة','reports.general'=>'التقارير · تقارير أخرى',
        'dashboard.accounts'=>'الرئيسية · كشف الحساب','dashboard.items'=>'الرئيسية · حركة الأصناف'
    ],
    'actions'=>['can_view'=>'عرض','can_create'=>'جديد وحفظ','can_edit'=>'تعديل','can_print'=>'طباعة','can_post'=>'ترحيل','can_unpost'=>'إلغاء الترحيل','can_delete'=>'حذف'],
    'warehouse_scopes'=>['stock_source'=>'المخازن المصدر','stock_destination'=>'المخازن الوجهة','sales'=>'مخازن المبيعات','purchases'=>'مخازن المشتريات','production_source'=>'مخازن خام الإنتاج','production_destination'=>'مخازن منتج الإنتاج','embroidery_source'=>'مخازن خام التطريز','embroidery_destination'=>'مخازن منتج التطريز'],
    'account_groups'=>['cash'=>'الصناديق','credit_customer'=>'العملاء','credit_supplier'=>'الموردون','bank'=>'البنوك والمحافظ','general'=>'الحسابات العامة']
];}
function erpUserCanSystem(array $perms,string $system):bool{return erpIsAdministrator($perms)||!empty($perms['system_permissions'][$system]);}
function erpUserCanScreen(array $perms,string $screen,string $action='can_view'):bool{if(erpIsAdministrator($perms))return true;$row=$perms['screen_permissions'][$screen]??null;if(!$row)return false;return !empty($row[$action]);}
function erpUserWarehouseIds(array $perms,string $scope):?array{if(erpIsAdministrator($perms))return null;return $perms['warehouse_permissions'][$scope]??[];}
function erpUserAccountParents(array $perms,string $group):?array{if(erpIsAdministrator($perms))return null;return $perms['account_permissions'][$group]??[];}
function erpUserCanUseWarehouse(array $perms,string $scope,int $warehouseId):bool{$ids=erpUserWarehouseIds($perms,$scope);return $ids===null||in_array($warehouseId,$ids,true);}
function erpUserCanUseAccount(PDO $pdo,array $perms,string $group,string $accountCode):bool{static $accountParentsByContext=[];$parents=erpUserAccountParents($perms,$group);if($parents===null)return true;if($parents===[])return false;$context=spl_object_id($pdo).':'.(int)($_SESSION['branch_id']??1).':'.(int)($GLOBALS['erpBranchOverride']??0);if(!isset($accountParentsByContext[$context])){$st=$pdo->prepare('SELECT account_code,parent_code FROM accounts');$st->execute();$map=[];foreach($st->fetchAll()as$r)$map[(string)$r['account_code']]=$r['parent_code'];$accountParentsByContext[$context]=$map;}$map=$accountParentsByContext[$context];$cursor=$accountCode;$seen=[];while($cursor!==''&&!isset($seen[$cursor])){if(in_array($cursor,$parents,true))return true;$seen[$cursor]=true;$cursor=(string)($map[$cursor]??'');}return false;}
function erpAssertUserWarehouse(PDO $pdo,array $perms,string $scope,int $warehouseId):void{if(!$warehouseId)throw new Exception('حدد المخزن.');if(!erpUserCanUseWarehouse($perms,$scope,$warehouseId))throw new Exception('المخزن المحدد خارج نطاق صلاحياتك لهذه العملية.');$st=$pdo->prepare('SELECT COUNT(*) FROM warehouses WHERE id=?');$st->execute([$warehouseId]);if(!(int)$st->fetchColumn())throw new Exception('المخزن المحدد غير موجود.');}
function erpAssertUserAccount(PDO $pdo,array $perms,string $group,string $accountCode):void{if($accountCode===''||!erpUserCanUseAccount($pdo,$perms,$group,$accountCode))throw new Exception('الحساب المحدد خارج نطاق صلاحياتك لطريقة الدفع.');}
function erpUserCanUseAnyAccount(PDO $pdo,array $perms,array $groups,string $accountCode):bool{foreach($groups as$group)if(erpUserCanUseAccount($pdo,$perms,$group,$accountCode))return true;return false;}
function erpResolveCurrencyRate(PDO $pdo,string $currencyCode,float $requestedRate):float{$stmt=$pdo->prepare('SELECT is_local,exchange_rate FROM currencies WHERE currency_code=?');$stmt->execute([$currencyCode]);$currency=$stmt->fetch();if(!$currency)throw new Exception('العملة المحددة غير معرفة في دليل العملات.');if((int)$currency['is_local']===1)return 1.0;$rate=$requestedRate>0?$requestedRate:(float)$currency['exchange_rate'];if($rate<=0)throw new Exception('سعر الصرف يجب أن يكون أكبر من صفر.');return $rate;}
function erpPageSystemKey(string $page):string{return ['financial'=>'financial','inventory'=>'inventory','sales'=>'sales','purchases'=>'purchases','production'=>'production','embroidery'=>'embroidery','employees'=>'employees','reports'=>'reports','system_setup'=>'system_setup'][$page]??'financial';}
function erpResolveScreenKey(string $page,array $query):string{$tab=(string)($query['tab']??'');$sub=(string)($query['sub']??'');if($page==='financial'){if($tab==='setup')return 'financial.setup';if($tab==='reports')return 'financial.reports';return match($sub){'opening'=>'financial.opening','payment'=>'financial.payment','receipt'=>'financial.receipt',default=>'financial.journal'};}if($page==='inventory'){if($tab==='setup'||$sub==='items')return 'inventory.items';return match($sub){'opening_stock'=>'inventory.opening','stocktaking'=>'inventory.stocktaking','supply'=>'inventory.supply','supply_return'=>'inventory.supply_return','adjustment'=>'inventory.adjustment','issue'=>'inventory.issue','issue_return'=>'inventory.issue_return','transfer'=>'inventory.transfer',default=>'inventory.supply'};}if($page==='sales'||$page==='purchases')return !empty($query['return'])?$page.'.return':$page.'.invoice';if($page==='production')return $tab==='advanced'?'production.advanced':($tab==='movements'?'production.movements':($tab==='performers'?'production.performers':'production.manufacturing'));if($page==='embroidery')return $tab==='receive'?'embroidery.receive':($tab==='send'?'embroidery.send':'embroidery.setup');if($page==='employees')return $sub==='payroll'?'employees.payroll':(in_array($sub,['absence','leaves'],true)?'employees.attendance':'employees.records');if($page==='reports')return match($sub){'journal_detail'=>'reports.journal_detail','item_movement'=>'reports.item_movement','stock'=>'reports.stock','statement'=>'reports.statement','trial'=>'reports.trial',default=>'reports.general'};if($page==='cost_centers'||$page==='partners')return 'financial.setup';return $page.'.main';}
function getAccSettings($pdo) {$settings=$pdo->query("SELECT * FROM accounting_settings WHERE id=1")->fetch();if(!$settings){$pdo->prepare('INSERT IGNORE INTO accounting_settings(id) VALUES(1)')->execute();$settings=$pdo->query("SELECT * FROM accounting_settings WHERE id=1")->fetch();}return $settings?:[];}
function erpAccountCodeByRole(PDO $pdo,string $role,string $fallback=''):string{$st=$pdo->prepare('SELECT account_code FROM accounts WHERE account_role=? AND is_transactional=1 ORDER BY account_code LIMIT 1');$st->execute([$role]);return(string)($st->fetchColumn()?:$fallback);}
function erpEnsureLinkedPayableAccount(PDO $pdo,string $parentCode,string $childName,string $existingCode=''):string{
    $parentCode=trim($parentCode);
    if($existingCode!==''){
        $existing=$pdo->prepare('SELECT account_code,account_name,account_type,is_transactional FROM accounts WHERE account_code=?');$existing->execute([$existingCode]);$existingRow=$existing->fetch();
        if($existingRow&&$existingRow['account_type']==='خصوم'&&(int)$existingRow['is_transactional']===1){$pdo->prepare("UPDATE accounts SET account_name=?,account_role='payable' WHERE account_code=?")->execute([$childName,$existingCode]);return $existingCode;}
    }
    if($parentCode==='')throw new Exception('حدد حساب الأب من شاشة الحسابات الوسيطة أولاً.');
    $parent=$pdo->prepare('SELECT account_code,account_name,account_type,is_transactional FROM accounts WHERE account_code=?');$parent->execute([$parentCode]);$parentRow=$parent->fetch();
    if(!$parentRow||$parentRow['account_type']!=='خصوم'||(int)$parentRow['is_transactional']!==0)throw new Exception('حساب الأب المحدد يجب أن يكون حساباً تجميعياً من نوع الخصوم.');
    $children=$pdo->prepare('SELECT account_code FROM accounts WHERE parent_code=?');$children->execute([$parentCode]);$next=1;$prefixLen=strlen($parentCode);
    foreach($children->fetchAll(PDO::FETCH_COLUMN) as $code){$suffix=substr((string)$code,$prefixLen);if($suffix!==''&&ctype_digit($suffix))$next=max($next,(int)$suffix+1);}
    do{$childCode=$parentCode.str_pad((string)$next,4,'0',STR_PAD_LEFT);$next++;$check=$pdo->prepare('SELECT COUNT(*) FROM accounts WHERE account_code=?');$check->execute([$childCode]);}while((int)$check->fetchColumn()>0);
    $pdo->prepare("INSERT INTO accounts(account_code,account_name,account_type,account_role,parent_code,is_transactional) VALUES(?,?,'خصوم','payable',?,1)")->execute([$childCode,$childName,$parentCode]);
    return $childCode;
}
function erpAssertAccountingDateOpen(PDO $pdo,string $date):void{
    $periodId=(int)($_SESSION['period_id']??1);$st=$pdo->prepare("SELECT * FROM fiscal_periods WHERE id=?");$st->execute([$periodId]);$period=$st->fetch();if(!$period||$period['is_closed'])throw new Exception('الفترة المالية الحالية مغلقة. لا يمكن إضافة أو ترحيل عمليات.');if($date<$period['start_date']||$date>$period['end_date'])throw new Exception('تاريخ العملية خارج حدود السنة المالية المحددة.');
    $monthNo=(int)date('n',strtotime($date));$monthStart=date('Y-m-01',strtotime($date));$monthEnd=date('Y-m-t',strtotime($date));$m=$pdo->prepare("SELECT * FROM fiscal_months WHERE period_id=? AND month_no=?");$m->execute([$periodId,$monthNo]);$row=$m->fetch();if(!$row){$pdo->prepare("INSERT INTO fiscal_months(period_id,month_no,month_start,month_end) VALUES(?,?,?,?)")->execute([$periodId,$monthNo,$monthStart,$monthEnd]);}elseif($row['is_closed'])throw new Exception('الشهر المحاسبي مغلق. لا يمكن إضافة أو ترحيل أو إلغاء ترحيل العملية.');
}
function createAutoJournal($pdo, $type, $refNo, $date, $desc, $lines) {
    if(!in_array($type,['year_close','opening'],true))erpAssertAccountingDateOpen($pdo,$date);
    $pdo->prepare("DELETE FROM journal_headers WHERE reference_no = ? AND voucher_type = ?")->execute([$refNo, $type]);
    $vNo = 'JV-' . strtoupper(substr($type, 0, 3)) . '-' . date('His') . rand(10,99);
    $branchId=(int)($_SESSION['branch_id']??1);$periodId=(int)($_SESSION['period_id']??1);
    $pdo->prepare("INSERT INTO journal_headers (voucher_no, voucher_type, voucher_date, branch_id, period_id, reference_no, description, is_posted, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)")
        ->execute([$vNo, $type, $date, $branchId, $periodId, $refNo, $desc, $_SESSION['user_id'] ?? 1]);
    $jId = $pdo->lastInsertId();
    $ins = $pdo->prepare("INSERT INTO journal_details (header_id, account_code, currency_code, exchange_rate, debit_foreign, credit_foreign, debit_local, credit_local, line_notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    foreach ($lines as $l) {
        $r = $l['rate'] ?? 1; $df = $l['debit'] ?? 0; $cf = $l['credit'] ?? 0;
        $ins->execute([$jId, $l['account'], $l['currency'] ?? 'YER', $r, $df, $cf, $df*$r, $cf*$r, $l['notes'] ?? $desc]);
    }
    erpSyncQueueAggregate($pdo, 'journal_aggregate', $type.':'.$refNo, [
        'voucher_no'=>$vNo,
        'voucher_type'=>$type,
        'voucher_date'=>$date,
        'branch_id'=>$branchId,
        'period_id'=>$periodId,
        'reference_no'=>$refNo,
        'description'=>$desc,
        'is_posted'=>1,
        'created_by'=>(int)($_SESSION['user_id']??1),
        'details'=>array_map(static function(array $line) use ($desc): array {
            $rate=(float)($line['rate']??1);$debit=(float)($line['debit']??0);$credit=(float)($line['credit']??0);
            return ['account_code'=>(string)$line['account'],'currency_code'=>(string)($line['currency']??'YER'),'exchange_rate'=>$rate,'debit_foreign'=>$debit,'credit_foreign'=>$credit,'debit_local'=>$debit*$rate,'credit_local'=>$credit*$rate,'line_notes'=>(string)($line['notes']??$desc)];
        }, $lines),
    ], $branchId);
    return $jId;
}
function getItemStock($pdo, $itemCode, $whId = null) {
    $qty = 0.0;
    $periodId=(int)($_SESSION['period_id']??1);$periodStmt=$pdo->prepare("SELECT start_date,end_date FROM fiscal_periods WHERE id=?");$periodStmt->execute([$periodId]);$period=$periodStmt->fetch();$periodStart=$period['start_date']??'1900-01-01';$periodEnd=$period['end_date']??'2999-12-31';
    $opening=$pdo->prepare("SELECT COALESCE(SUM(quantity),0) FROM fiscal_opening_stock WHERE period_id=? AND branch_id=? AND item_code=?" );$opening->execute([$periodId,(int)($_SESSION['branch_id']??1),$itemCode]);$qty+=(float)$opening->fetchColumn();
    $sql = "SELECT sh.op_type, sd.qty, sd.book_qty, sd.factor FROM stock_details sd JOIN stock_headers sh ON sd.header_id = sh.id WHERE sh.is_posted = 1 AND sd.item_code = ? AND sh.doc_date BETWEEN ? AND ?";
    $params = [$itemCode,$periodStart,$periodEnd];
    if ($whId) { $sql .= " AND sh.wh_id = ?"; $params[] = $whId; }
    $st = $pdo->prepare($sql); $st->execute($params);
    foreach ($st->fetchAll() as $r) {
        $rq = floatval($r['qty']);
        if (in_array($r['op_type'], ['opening_stock', 'supply', 'production_receipt', 'embroidery_receive','issue_return','transfer_in'])) $qty += $rq;
        elseif (in_array($r['op_type'], ['supply_return', 'production_issue', 'embroidery_send','issue','transfer_out'])) $qty -= $rq;
        elseif (in_array($r['op_type'], ['stocktaking', 'adjustment'])) $qty += floatval($r['qty']) - floatval($r['book_qty']);
    }

    $sql2 = "SELECT ih.inv_type, idt.qty, idt.factor FROM invoice_details idt JOIN invoice_headers ih ON idt.inv_id = ih.id WHERE ih.is_posted = 1 AND idt.item_code = ? AND ih.inv_date BETWEEN ? AND ?";
    $params2 = [$itemCode,$periodStart,$periodEnd];
    if ($whId) { $sql2 .= " AND ih.wh_id = ?"; $params2[] = $whId; }
    $st2 = $pdo->prepare($sql2); $st2->execute($params2);
    foreach ($st2->fetchAll() as $r) {
        $rq = floatval($r['qty']) * floatval($r['factor']);
        if (in_array($r['inv_type'], ['purchases','sales_return'], true)) $qty += $rq;
        if (in_array($r['inv_type'], ['sales','purchases_return'], true)) $qty -= $rq;
    }

    $sql3 = "SELECT SUM(po.raw_qty_used) FROM production_orders po WHERE po.is_posted = 1 AND po.raw_item_code = ? AND po.order_date BETWEEN ? AND ? AND NOT EXISTS (SELECT 1 FROM production_materials pm WHERE pm.order_id=po.id)";
    $params3 = [$itemCode,$periodStart,$periodEnd];
    if ($whId) { $sql3 .= " AND raw_wh_id = ?"; $params3[] = $whId; }
    $st3 = $pdo->prepare($sql3); $st3->execute($params3); $qty -= floatval($st3->fetchColumn());

    $sql4 = "SELECT SUM(po.fg_qty_produced*COALESCE(po.fg_unit_factor,1)) FROM production_orders po WHERE po.is_posted = 1 AND po.fg_item_code = ? AND po.order_date BETWEEN ? AND ? AND NOT EXISTS (SELECT 1 FROM production_materials pm WHERE pm.order_id=po.id)";
    $params4 = [$itemCode,$periodStart,$periodEnd];
    if ($whId) { $sql4 .= " AND fg_wh_id = ?"; $params4[] = $whId; }
    $st4 = $pdo->prepare($sql4); $st4->execute($params4); $qty += floatval($st4->fetchColumn());

    return round($qty, 3);
}

function erpItemUnit($pdo, $itemCode, $unitName) {
    $st = $pdo->prepare("SELECT factor, sale_price FROM item_units WHERE item_code=? AND unit_name=? LIMIT 1");
    $st->execute([$itemCode, $unitName]);
    $row = $st->fetch();
    if ($row) return $row;
    $st = $pdo->prepare("SELECT unit_code AS unit_name, 1.000 AS factor, sale_price FROM items WHERE item_code=? LIMIT 1");
    $st->execute([$itemCode]);
    return $st->fetch() ?: ['unit_name'=>$unitName, 'factor'=>1, 'sale_price'=>0];
}

function erpPostJournal(PDO $pdo, $headerId) {
    $pdo->prepare("UPDATE journal_headers SET is_posted=1 WHERE id=?")->execute([$headerId]);
}

function erpUnpostJournal(PDO $pdo, $headerId) {
    $pdo->prepare("UPDATE journal_headers SET is_posted=0 WHERE id=?")->execute([$headerId]);
}

function recalculateItemAverageCost(PDO $pdo, string $itemCode): void {
    $purchase = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN h.inv_type IN ('purchases','sales_return') THEN d.qty*d.factor ELSE -(d.qty*d.factor) END),0) AS quantity, COALESCE(SUM(CASE WHEN h.inv_type IN ('purchases','sales_return') THEN d.total*h.exchange_rate ELSE -(d.total*h.exchange_rate) END),0) AS value FROM invoice_details d JOIN invoice_headers h ON h.id=d.inv_id WHERE h.is_posted=1 AND h.inv_type IN ('purchases','purchases_return','sales_return') AND d.item_code=?");
    $purchase->execute([$itemCode]);
    $purchases = $purchase->fetch();

    $stock = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN h.op_type IN ('opening_stock','supply','production_receipt','issue_return','transfer_in') THEN d.qty WHEN h.op_type IN ('supply_return','production_issue','embroidery_send','issue','transfer_out') THEN -d.qty WHEN h.op_type IN ('stocktaking','adjustment') THEN d.qty-d.book_qty ELSE 0 END),0) AS quantity, COALESCE(SUM(CASE WHEN h.op_type IN ('opening_stock','supply','production_receipt','issue_return','transfer_in') THEN d.total_cost WHEN h.op_type IN ('supply_return','production_issue','embroidery_send','issue','transfer_out') THEN -d.total_cost WHEN h.op_type IN ('stocktaking','adjustment') AND d.qty>=d.book_qty THEN d.total_cost WHEN h.op_type IN ('stocktaking','adjustment') THEN -d.total_cost ELSE 0 END),0) AS value FROM stock_details d JOIN stock_headers h ON h.id=d.header_id WHERE h.is_posted=1 AND d.item_code=?");
    $stock->execute([$itemCode]);
    $stockReceipts = $stock->fetch();

    $quantity = floatval($purchases['quantity']) + floatval($stockReceipts['quantity']);
    $value = floatval($purchases['value']) + floatval($stockReceipts['value']);
    if ($quantity > 0 && $value > 0) {
        $pdo->prepare("UPDATE items SET cost_price=? WHERE item_code=?")->execute([round($value/$quantity, 2), $itemCode]);
    }
}
?>
