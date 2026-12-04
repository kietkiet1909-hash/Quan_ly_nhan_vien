CREATE DATABASE IF NOT EXISTS `qlnv(2)` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `qlnv(2)`;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS activity_logs, password_resets, salary_records, leave_requests, leave_types,
    attendance, contracts, employees, departments, positions, user_roles, role_permissions,
    permissions, roles, users, settings, login_attempts;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE roles (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(60) NOT NULL UNIQUE,
    description VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE permissions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    permission_key VARCHAR(100) NOT NULL UNIQUE,
    description VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE role_permissions (
    role_id BIGINT UNSIGNED NOT NULL,
    permission_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (role_id, permission_id),
    CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
    CONSTRAINT fk_rp_permission FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    status ENUM('active','locked') NOT NULL DEFAULT 'active',
    must_change_password TINYINT(1) NOT NULL DEFAULT 0,
    last_login_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_users_status (status)
) ENGINE=InnoDB;

CREATE TABLE user_roles (
    user_id BIGINT UNSIGNED NOT NULL,
    role_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id, role_id),
    CONSTRAINT fk_ur_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_ur_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE departments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL UNIQUE,
    description TEXT NULL,
    manager_employee_id BIGINT UNSIGNED NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_departments_status (status)
) ENGINE=InnoDB;

CREATE TABLE positions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL UNIQUE,
    description TEXT NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE employees (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NULL UNIQUE,
    employee_code VARCHAR(40) NOT NULL UNIQUE,
    full_name VARCHAR(150) NOT NULL,
    avatar_path VARCHAR(255) NULL,
    birth_date DATE NULL,
    gender ENUM('male','female','other') NULL,
    phone VARCHAR(30) NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    address VARCHAR(255) NULL,
    identity_number VARCHAR(50) NULL,
    department_id BIGINT UNSIGNED NULL,
    position_id BIGINT UNSIGNED NULL,
    manager_employee_id BIGINT UNSIGNED NULL,
    hire_date DATE NOT NULL,
    contract_type VARCHAR(60) NULL,
    employment_status ENUM('working','on_leave','resigned') NOT NULL DEFAULT 'working',
    emergency_contact_name VARCHAR(150) NULL,
    emergency_contact_phone VARCHAR(30) NULL,
    notes TEXT NULL,
    deleted_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_employees_name (full_name),
    INDEX idx_employees_department (department_id),
    INDEX idx_employees_position (position_id),
    INDEX idx_employees_status (employment_status),
    INDEX idx_employees_hire_date (hire_date),
    CONSTRAINT fk_employee_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_employee_department FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT,
    CONSTRAINT fk_employee_position FOREIGN KEY (position_id) REFERENCES positions(id) ON DELETE RESTRICT,
    CONSTRAINT fk_employee_manager FOREIGN KEY (manager_employee_id) REFERENCES employees(id) ON DELETE SET NULL
) ENGINE=InnoDB;

ALTER TABLE departments ADD CONSTRAINT fk_department_manager
    FOREIGN KEY (manager_employee_id) REFERENCES employees(id) ON DELETE SET NULL;

    CREATE TABLE contracts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    contract_code VARCHAR(60) NOT NULL UNIQUE,
    employee_id BIGINT UNSIGNED NOT NULL,
    contract_type VARCHAR(80) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NULL,
    base_salary DECIMAL(14,2) NOT NULL DEFAULT 0,
    status ENUM('active','expired','terminated') NOT NULL DEFAULT 'active',
    notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_contract_end (end_date, status),
    CONSTRAINT fk_contract_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE attendance (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employee_id BIGINT UNSIGNED NOT NULL,
    work_date DATE NOT NULL,
    check_in DATETIME NULL,
    check_out DATETIME NULL,
    status ENUM('present','late','leave','absent') NOT NULL DEFAULT 'present',
    notes VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_attendance_employee_date (employee_id, work_date),
    INDEX idx_attendance_date (work_date),
    CONSTRAINT fk_attendance_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE leave_types (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL UNIQUE,
    annual_limit DECIMAL(5,2) NULL,
    is_paid TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE leave_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employee_id BIGINT UNSIGNED NOT NULL,
    leave_type_id BIGINT UNSIGNED NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    reason TEXT NOT NULL,
    status ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
    reviewed_by BIGINT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_leave_status_dates (status, start_date, end_date),
    CONSTRAINT fk_leave_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE RESTRICT,
    CONSTRAINT fk_leave_type FOREIGN KEY (leave_type_id) REFERENCES leave_types(id) ON DELETE RESTRICT,
    CONSTRAINT fk_leave_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE salary_records (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employee_id BIGINT UNSIGNED NOT NULL,
    period_month TINYINT UNSIGNED NOT NULL,
    period_year SMALLINT UNSIGNED NOT NULL,
    base_salary DECIMAL(14,2) NOT NULL DEFAULT 0,
    allowance DECIMAL(14,2) NOT NULL DEFAULT 0,
    bonus DECIMAL(14,2) NOT NULL DEFAULT 0,
    deduction DECIMAL(14,2) NOT NULL DEFAULT 0,
    notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_salary_employee_period (employee_id, period_month, period_year),
    CONSTRAINT fk_salary_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE RESTRICT,
    CHECK (period_month BETWEEN 1 AND 12)
) ENGINE=InnoDB;

CREATE TABLE password_resets (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_password_reset_expiry (expires_at),
    CONSTRAINT fk_reset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE activity_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NULL,
    action VARCHAR(100) NOT NULL,
    entity_type VARCHAR(80) NULL,
    entity_id BIGINT UNSIGNED NULL,
    ip_address VARCHAR(45) NULL,
    details JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_activity_created (created_at),
    INDEX idx_activity_entity (entity_type, entity_id),
    CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE settings (
    setting_key VARCHAR(100) PRIMARY KEY,
    setting_value TEXT NULL,
    is_secret TINYINT(1) NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE login_attempts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    identity_key VARCHAR(190) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    attempted_at DATETIME NOT NULL,
    INDEX idx_login_attempts_identity (identity_key, attempted_at),
    INDEX idx_login_attempts_ip (ip_address, attempted_at)
) ENGINE=InnoDB;

INSERT INTO roles (name, description) VALUES
('Super Admin','Quản trị hệ thống cao nhất'),
('Admin','Quản trị viên'),
('HR Manager','Quản lý nhân sự'),
('HR Staff','Nhân viên nhân sự'),
('Employee','Nhân viên');

INSERT INTO permissions (permission_key, description) VALUES
('dashboard.view','Xem dashboard'),
('employees.view','Xem hồ sơ nhân viên'),
('employees.create','Thêm hồ sơ nhân viên'),
('employees.update','Sửa hồ sơ nhân viên'),
('employees.delete','Lưu trữ hồ sơ nhân viên'),
('departments.manage','Quản lý phòng ban'),
('positions.manage','Quản lý chức vụ'),
('attendance.manage','Quản lý chấm công'),
('leave.view','Xem đơn nghỉ phép'),
('leave.request','Gửi đơn nghỉ phép'),
('leave.approve','Duyệt đơn nghỉ phép'),
('contracts.view','Xem hợp đồng'),
('salary.view','Xem dữ liệu lương'),
('salary.manage','Quản lý dữ liệu lương'),
('reports.export','Xuất báo cáo'),
('users.manage','Quản lý tài khoản'),
('settings.manage','Quản lý cấu hình'),
('activity.view','Xem nhật ký hoạt động');

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p WHERE r.name IN ('Super Admin','Admin');
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.permission_key IN (
    'dashboard.view','employees.view','employees.create','employees.update','employees.delete',
    'departments.manage','positions.manage','attendance.manage','leave.view','leave.approve',
    'contracts.view','salary.view','salary.manage','reports.export','activity.view'
) WHERE r.name = 'HR Manager';
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.permission_key IN (
    'dashboard.view','employees.view','employees.create','employees.update','departments.manage',
    'positions.manage','attendance.manage','leave.view','leave.approve','contracts.view'
) WHERE r.name = 'HR Staff';
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.permission_key IN (
    'dashboard.view','leave.request'
) WHERE r.name = 'Employee';

INSERT INTO leave_types (name, annual_limit, is_paid) VALUES
('Nghỉ phép năm',12,1),('Nghỉ ốm',NULL,1),('Nghỉ không lương',NULL,0);
INSERT INTO settings (setting_key, setting_value, is_secret) VALUES
('site_name','PeopleDesk',0),('default_language','vi',0),('pagination_size','15',0);

USE `qlnv(2)`;

-- 1. DANH MUC CHI PHI
CREATE TABLE IF NOT EXISTS expense_categories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_key VARCHAR(50) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL,
    category_group ENUM('allowance','variable','travel','people','other') NOT NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. NGAN SACH
CREATE TABLE IF NOT EXISTS expense_budgets (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    department_id BIGINT UNSIGNED NULL,
    scope_id BIGINT UNSIGNED GENERATED ALWAYS AS (IFNULL(department_id, 0)) STORED,
    period_type ENUM('monthly','annual') NOT NULL DEFAULT 'monthly',
    period_month TINYINT UNSIGNED NOT NULL DEFAULT 0,
    period_year SMALLINT UNSIGNED NOT NULL,
    amount DECIMAL(16,2) NOT NULL,
    notes VARCHAR(500) NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_expense_budget_period (scope_id, period_type, period_year, period_month),
    INDEX idx_expense_budget_department (department_id),
    CONSTRAINT fk_expense_budget_department
        FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT,
    CONSTRAINT fk_expense_budget_creator
        FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_expense_budget_amount CHECK (amount >= 0),
    CONSTRAINT chk_expense_budget_period CHECK (
        (period_type = 'annual' AND period_month = 0)
        OR (period_type = 'monthly' AND period_month BETWEEN 1 AND 12)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. DE XUAT CHI PHI NHAN VIEN
CREATE TABLE IF NOT EXISTS employee_expenses (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    transaction_code VARCHAR(32) NOT NULL UNIQUE,
    employee_id BIGINT UNSIGNED NOT NULL,
    department_id BIGINT UNSIGNED NULL,
    category_id BIGINT UNSIGNED NOT NULL,
    expense_date DATE NOT NULL,
    amount DECIMAL(14,2) NOT NULL,
    description VARCHAR(500) NOT NULL,
    vendor VARCHAR(190) NULL,
    proposed_by BIGINT UNSIGNED NOT NULL,
    status ENUM(
        'pending_manager','pending_accounting','pending_executive',
        'approved','paid','rejected'
    ) NOT NULL DEFAULT 'pending_manager',
    reviewed_by BIGINT UNSIGNED NULL,
    paid_by BIGINT UNSIGNED NULL,
    paid_at DATETIME NULL,
    payment_reference VARCHAR(120) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_expense_date_status (expense_date, status),
    INDEX idx_expense_employee_date (employee_id, expense_date),
    INDEX idx_expense_department_date (department_id, expense_date),
    INDEX idx_expense_approval_queue (status, department_id, created_at),
    CONSTRAINT fk_expense_employee
        FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE RESTRICT,
    CONSTRAINT fk_expense_department
        FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT,
    CONSTRAINT fk_expense_category
        FOREIGN KEY (category_id) REFERENCES expense_categories(id) ON DELETE RESTRICT,
    CONSTRAINT fk_expense_proposer
        FOREIGN KEY (proposed_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_expense_reviewer
        FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_expense_payer
        FOREIGN KEY (paid_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_employee_expense_amount CHECK (amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. NHAT KY DUYET CHI PHI
CREATE TABLE IF NOT EXISTS expense_approval_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    expense_id BIGINT UNSIGNED NOT NULL,
    actor_user_id BIGINT UNSIGNED NOT NULL,
    stage ENUM('submission','manager','accounting','executive','payment','system') NOT NULL,
    action ENUM('submitted','approved','rejected','paid','updated','deleted') NOT NULL,
    previous_status VARCHAR(32) NULL,
    new_status VARCHAR(32) NULL,
    comment VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_expense_approval_history (expense_id, created_at),
    CONSTRAINT fk_expense_log_expense
        FOREIGN KEY (expense_id) REFERENCES employee_expenses(id) ON DELETE CASCADE,
    CONSTRAINT fk_expense_log_actor
        FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. CAU HINH CHI PHI
CREATE TABLE IF NOT EXISTS expense_settings (
    setting_key VARCHAR(80) PRIMARY KEY,
    setting_value VARCHAR(255) NOT NULL,
    updated_by BIGINT UNSIGNED NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_expense_setting_user
        FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. DU LIEU DANH MUC MAC DINH
INSERT INTO expense_categories (category_key, name, category_group) VALUES
('meal_allowance','Phụ cấp ăn uống','allowance'),
('transport_allowance','Phụ cấp đi lại','allowance'),
('phone_allowance','Phụ cấp điện thoại','allowance'),
('business_trip','Công tác phí','travel'),
('kpi_bonus','Thưởng KPI','variable'),
('training','Chi phí đào tạo','people'),
('recruitment','Chi phí tuyển dụng','people'),
('insurance','Bảo hiểm','people'),
('benefits','Phúc lợi nhân viên','people'),
('other','Chi phí khác','other')
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    category_group = VALUES(category_group);

INSERT IGNORE INTO expense_settings (setting_key, setting_value) VALUES
('executive_approval_threshold','50000000'),
('budget_warning_thresholds','80,90,100');

-- 7. BO SUNG VAI TRO
INSERT INTO roles (name, description) VALUES
('Ban giám đốc','Xem báo cáo tổng thể và phê duyệt chi phí vượt hạn mức'),
('Kế toán','Quản lý giao dịch, ngân sách và thanh toán'),
('Trưởng phòng','Theo dõi ngân sách và phê duyệt chi phí phòng ban')
ON DUPLICATE KEY UPDATE description = VALUES(description);

-- 8. BO SUNG QUYEN
INSERT INTO permissions (permission_key, description) VALUES
('expenses.view','Xem toàn bộ chi phí và báo cáo'),
('expenses.view_department','Xem chi phí phòng ban được phụ trách'),
('expenses.view_self','Xem chi phí cá nhân'),
('expenses.create','Tạo và quản lý đề xuất chi phí'),
('expenses.create_self','Gửi đề xuất chi phí cá nhân'),
('expenses.approve_manager','Duyệt đề xuất ở cấp trưởng phòng'),
('expenses.approve_accounting','Xác nhận đề xuất ở cấp kế toán'),
('expenses.approve_executive','Phê duyệt cấp ban giám đốc'),
('expenses.pay','Xác nhận thanh toán chi phí'),
('expenses.budgets_view','Xem ngân sách nhân sự'),
('expenses.budgets_manage','Thiết lập ngân sách nhân sự'),
('expenses.export','Xuất báo cáo chi phí'),
('expenses.payroll_view','Xem quỹ lương và chi tiết lương nhân viên')
ON DUPLICATE KEY UPDATE description = VALUES(description);

-- 9. GAN QUYEN CHO SUPER ADMIN / ADMIN
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
CROSS JOIN permissions p
WHERE r.name IN ('Super Admin','Admin');

-- 10. GAN QUYEN CHO HR MANAGER / HR STAFF
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.permission_key IN (
    'expenses.view','expenses.create','expenses.budgets_view','expenses.export'
)
WHERE r.name IN ('HR Manager','HR Staff');

-- 11. GAN QUYEN CHO KE TOAN
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.permission_key IN (
    'expenses.view','expenses.approve_accounting','expenses.pay',
    'expenses.budgets_view','expenses.budgets_manage','expenses.export'
)
WHERE r.name = 'Kế toán';

-- 12. GAN QUYEN CHO BAN GIAM DOC
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.permission_key IN (
    'expenses.view','expenses.approve_executive',
    'expenses.budgets_view','expenses.export'
)
WHERE r.name = 'Ban giám đốc';

-- 13. GAN QUYEN CHO TRUONG PHONG
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.permission_key IN (
    'expenses.view_department','expenses.create','expenses.approve_manager',
    'expenses.budgets_view','expenses.export'
)
WHERE r.name = 'Trưởng phòng';

-- 14. GAN QUYEN CHO NHAN VIEN
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.permission_key IN (
    'expenses.view_self','expenses.create_self'
)
WHERE r.name = 'Employee';

-- 15. QUYEN XEM QUY LUONG
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.permission_key = 'expenses.payroll_view'
WHERE r.name IN ('Super Admin','Admin','HR Manager','Ban giám đốc','Kế toán');

-- HR Staff khong duoc xem ngan sach theo cau hinh phan quyen nay.
DELETE rp
FROM role_permissions rp
JOIN roles r ON r.id = rp.role_id
JOIN permissions p ON p.id = rp.permission_id
WHERE r.name = 'HR Staff'
  AND p.permission_key = 'expenses.budgets_view';

-- 16. KIEM TRA CAC BANG DA TAO
SELECT
    TABLE_NAME
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN (
    'expense_categories',
    'expense_budgets',
    'employee_expenses',
    'expense_approval_logs',
    'expense_settings'
  )
ORDER BY TABLE_NAME;