<?php
declare(strict_types=1);

namespace App\Models;

final class Expense
{
    public static function managedDepartmentIds(int $userId): array
    {
        $stmt = db()->prepare(
            'SELECT DISTINCT department_id FROM employees
             WHERE user_id=? AND department_id IS NOT NULL AND deleted_at IS NULL'
        );
        $stmt->execute([$userId]);
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    public static function employeeForUser(int $userId): ?array
    {
        $stmt = db()->prepare(
            'SELECT id,employee_code,full_name,department_id FROM employees
             WHERE user_id=? AND deleted_at IS NULL LIMIT 1'
        );
        $stmt->execute([$userId]);
        return $stmt->fetch() ?: null;
    }

    public static function scopeWhere(string $alias = 'x'): array
    {
        if (can('expenses.view')) {
            return ['', []];
        }
        if (can('expenses.view_department')) {
            $departments = self::managedDepartmentIds((int) current_user()['id']);
            if (!$departments) {
                return [' AND 1=0', []];
            }
            return [' AND ' . $alias . '.department_id IN (' . implode(',', array_fill(0, count($departments), '?')) . ')', $departments];
        }
        if (can('expenses.view_self')) {
            $employee = self::employeeForUser((int) current_user()['id']);
            return $employee
                ? [' AND ' . $alias . '.employee_id=?', [(int) $employee['id']]]
                : [' AND 1=0', []];
        }
        return [' AND 1=0', []];
    }

    public static function dashboard(string $period): array
    {
        [$year, $month] = array_map('intval', explode('-', $period));
        [$scope, $scopeParams] = self::scopeWhere('x');
        $dateFrom = sprintf('%04d-%02d-01', $year, $month);
        $dateTo = date('Y-m-d', strtotime($dateFrom . ' +1 month'));

        $payroll = ['base_salary' => 0, 'allowance' => 0, 'bonus' => 0, 'deduction' => 0];
        if (can('expenses.payroll_view')) {
            $salary = db()->prepare(
                'SELECT COALESCE(SUM(s.base_salary),0) base_salary,
                    COALESCE(SUM(s.allowance),0) allowance,
                    COALESCE(SUM(s.bonus),0) bonus,
                    COALESCE(SUM(s.deduction),0) deduction
             FROM salary_records s JOIN employees e ON e.id=s.employee_id
             WHERE s.period_year=? AND s.period_month=? AND e.deleted_at IS NULL'
                 . self::salaryScope('e')
            );
            $salaryParams = [$year, $month];
            if (!can('expenses.view') && can('expenses.view_department')) {
                $ids = self::managedDepartmentIds((int) current_user()['id']);
                $salaryParams = array_merge($salaryParams, $ids);
            } elseif (!can('expenses.view') && can('expenses.view_self')) {
                $employee = self::employeeForUser((int) current_user()['id']);
                $salaryParams[] = (int) ($employee['id'] ?? 0);
            }
            $salary->execute($salaryParams);
            $payroll = $salary->fetch() ?: $payroll;
        }

        $expenseStmt = db()->prepare(
            "SELECT COALESCE(SUM(x.amount),0) AS expense_total,
                    COALESCE(SUM(CASE WHEN c.category_group='allowance' THEN x.amount ELSE 0 END),0) AS allowances,
                    COALESCE(SUM(CASE WHEN c.category_group='variable' THEN x.amount ELSE 0 END),0) AS bonuses,
                    COALESCE(SUM(CASE WHEN c.category_group='travel' THEN x.amount ELSE 0 END),0) AS travel,
                    COALESCE(SUM(CASE WHEN c.category_group NOT IN ('allowance','variable','travel') THEN x.amount ELSE 0 END),0) AS other_cost,
                    COUNT(DISTINCT x.employee_id) AS expense_employees
             FROM employee_expenses x JOIN expense_categories c ON c.id=x.category_id
             WHERE x.expense_date>=? AND x.expense_date<? AND x.status IN ('approved','paid') $scope"
        );
        $expenseStmt->execute(array_merge([$dateFrom, $dateTo], $scopeParams));
        $costs = $expenseStmt->fetch() ?: [];

        $budget = self::budgetSummary($year, $month);
        $departmentRows = self::departmentCosts($year, $month);
        $categoryRows = self::categoryCosts($dateFrom, $dateTo, $scope, $scopeParams);
        $trend = self::monthlyTrend($year, $month);
        $employeeRows = self::employeeCosts($year, $month, $scope, $scopeParams);

        $payrollTotal = max(0, (float) $payroll['base_salary'] + (float) $payroll['allowance'] + (float) $payroll['bonus'] - (float) $payroll['deduction']);
        $expenseTotal = (float) ($costs['expense_total'] ?? 0);
        $total = $payrollTotal + $expenseTotal;
        $headcountStmt = db()->prepare(
            'SELECT COUNT(*) FROM employees e WHERE e.deleted_at IS NULL AND e.employment_status <> \'resigned\''
            . self::salaryScope('e')
        );
        $headcountParams = [];
        if (!can('expenses.view') && can('expenses.view_department')) {
            $headcountParams = self::managedDepartmentIds((int) current_user()['id']);
        } elseif (!can('expenses.view') && can('expenses.view_self')) {
            $headcountParams[] = (int) (self::employeeForUser((int) current_user()['id'])['id'] ?? 0);
        }
        $headcountStmt->execute($headcountParams);
        $headcount = (int) $headcountStmt->fetchColumn();

        $previousMonth = (new \DateTimeImmutable($dateFrom))->modify('-1 month');
        $previousPeriod = $previousMonth->format('Y-m');
        [$previousYear, $previousMonthNumber] = array_map('intval', explode('-', $previousPeriod));
        $previousPayrollTotal = 0.0;
        if (can('expenses.payroll_view')) {
            $previousPayroll = db()->prepare(
                'SELECT COALESCE(SUM(s.base_salary+s.allowance+s.bonus-s.deduction),0)
                 FROM salary_records s JOIN employees e ON e.id=s.employee_id
                 WHERE s.period_year=? AND s.period_month=? AND e.deleted_at IS NULL' . self::salaryScope('e')
            );
            $previousParams = [$previousYear, $previousMonthNumber];
            if (!can('expenses.view') && can('expenses.view_department')) {
                $previousParams = array_merge($previousParams, self::managedDepartmentIds((int) current_user()['id']));
            } elseif (!can('expenses.view') && can('expenses.view_self')) {
                $previousParams[] = (int) (self::employeeForUser((int) current_user()['id'])['id'] ?? 0);
            }
            $previousPayroll->execute($previousParams);
            $previousPayrollTotal = (float) $previousPayroll->fetchColumn();
        }
        $previousExpense = db()->prepare(
            "SELECT COALESCE(SUM(x.amount),0) FROM employee_expenses x
             WHERE x.expense_date>=? AND x.expense_date<? AND x.status IN ('approved','paid') $scope"
        );
        $previousStart = $previousMonth->format('Y-m-01');
        $previousEnd = $previousMonth->modify('+1 month')->format('Y-m-d');
        $previousExpense->execute(array_merge([$previousStart, $previousEnd], $scopeParams));
        $previousTotal = $previousPayrollTotal + (float) $previousExpense->fetchColumn();

        return [
            'period' => $period,
            'headcount' => $headcount,
            'payroll' => $payroll,
            'costs' => $costs,
            'total' => $total,
            'average' => $headcount ? $total / $headcount : 0,
            'budget' => $budget,
            'budget_percent' => $budget['amount'] > 0 ? min(999, ($total / $budget['amount']) * 100) : null,
            'previous_total' => $previousTotal,
            'change_percent' => $previousTotal > 0 ? (($total - $previousTotal) / $previousTotal) * 100 : null,
            'departments' => $departmentRows,
            'categories' => $categoryRows,
            'trend' => $trend,
            'employees' => $employeeRows,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
        ];
    }

    private static function salaryScope(string $alias): string
    {
        if (can('expenses.view')) {
            return '';
        }
        if (can('expenses.view_department')) {
            $ids = self::managedDepartmentIds((int) current_user()['id']);
            return ' AND ' . $alias . '.department_id IN (' . ($ids ? implode(',', array_fill(0, count($ids), '?')) : '0') . ')';
        }
        if (!can('expenses.view') && can('expenses.view_self')) {
            return ' AND ' . $alias . '.id=?';
        }
        return '';
    }

    public static function budgetSummary(int $year, int $month): array
    {
        $scope = '';
        $params = [$year, $month];
        if (!can('expenses.view') && can('expenses.view_department')) {
            $departments = self::managedDepartmentIds((int) current_user()['id']);
            if (!$departments) {
                return ['amount' => 0.0, 'company' => 0.0, 'departments' => 0.0, 'annual' => 0.0];
            }
            $scope = ' AND department_id IN (' . implode(',', array_fill(0, count($departments), '?')) . ')';
            $params = array_merge($params, $departments);
        }
        $stmt = db()->prepare(
            "SELECT COALESCE(SUM(CASE WHEN department_id IS NULL THEN amount ELSE 0 END),0) AS company,
                    COALESCE(SUM(CASE WHEN department_id IS NOT NULL THEN amount ELSE 0 END),0) AS departments
             FROM expense_budgets WHERE period_type='monthly' AND period_year=? AND period_month=? $scope"
        );
        $stmt->execute($params);
        $row = $stmt->fetch() ?: ['company' => 0, 'departments' => 0];

        $annualScope = '';
        $annualParams = [$year];
        if (!can('expenses.view') && can('expenses.view_department')) {
            $departments = self::managedDepartmentIds((int) current_user()['id']);
            if (!$departments) {
                return ['amount' => 0.0, 'company' => 0.0, 'departments' => 0.0, 'annual' => 0.0];
            }
            $annualScope = ' AND department_id IN (' . implode(',', array_fill(0, count($departments), '?')) . ')';
            $annualParams = array_merge($annualParams, $departments);
        }
        $annualStmt = db()->prepare(
            "SELECT COALESCE(SUM(amount),0) FROM expense_budgets WHERE period_type='annual' AND period_year=? $annualScope"
        );
        $annualStmt->execute($annualParams);
        $companyBudget = (float) $row['company'];
        $departmentBudget = (float) $row['departments'];
        return [
            'amount' => $companyBudget > 0 ? $companyBudget : $departmentBudget,
            'company' => $companyBudget,
            'departments' => $departmentBudget,
            'annual' => (float) $annualStmt->fetchColumn(),
        ];
    }

    private static function departmentCosts(int $year, int $month): array
    {
        if (!can('expenses.view') && can('expenses.view_self')) {
            return [];
        }
        $showPayroll = can('expenses.payroll_view');
        $departmentScope = '';
        $params = $showPayroll ? [$year, $month, $year, $month] : [$year, $month];
        if (!can('expenses.view') && can('expenses.view_department')) {
            $ids = self::managedDepartmentIds((int) current_user()['id']);
            if (!$ids) {
                return [];
            }
            $departmentScope = ' AND d.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            $params = array_merge($params, $ids);
        } elseif (!can('expenses.view') && can('expenses.view_self')) {
            $employee = self::employeeForUser((int) current_user()['id']);
            $departmentScope = ' AND d.id <=> ?';
            $params[] = $employee['department_id'] ?? null;
        }
        $salaryColumns = $showPayroll
            ? 'COALESCE(SUM(s.base_salary),0) AS payroll,
               COALESCE(SUM(s.allowance),0) AS salary_allowance,
               COALESCE(SUM(s.bonus),0) AS salary_bonus,'
            : '0 AS payroll,0 AS salary_allowance,0 AS salary_bonus,';
        $salaryJoin = $showPayroll
            ? 'LEFT JOIN salary_records s ON s.employee_id=e.id AND s.period_year=? AND s.period_month=?'
            : '';
        $orderByPayroll = $showPayroll ? 'COALESCE(SUM(s.base_salary),0)+' : '';
        $stmt = db()->prepare(
            "SELECT d.id,d.name,COUNT(DISTINCT e.id) AS headcount,
                    $salaryColumns
                    COALESCE(x.expenses,0) AS expenses
             FROM departments d
             LEFT JOIN employees e ON e.department_id=d.id AND e.deleted_at IS NULL AND e.employment_status<>'resigned'
             $salaryJoin
             LEFT JOIN (
                SELECT department_id,SUM(amount) expenses FROM employee_expenses
                WHERE YEAR(expense_date)=? AND MONTH(expense_date)=? AND status IN ('approved','paid')
                GROUP BY department_id
             ) x ON x.department_id=d.id
             WHERE d.status='active' $departmentScope
             GROUP BY d.id,d.name,x.expenses ORDER BY ($orderByPayroll COALESCE(x.expenses,0)) DESC"
        );
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['total'] = (float) $row['payroll'] + (float) $row['salary_allowance'] + (float) $row['salary_bonus'] + (float) $row['expenses'];
            $row['average'] = (int) $row['headcount'] > 0 ? $row['total'] / (int) $row['headcount'] : 0;
        }
        unset($row);
        return $rows;
    }

    private static function categoryCosts(string $dateFrom, string $dateTo, string $scope, array $params): array
    {
        $stmt = db()->prepare(
            "SELECT c.id,c.name,c.category_group,COALESCE(SUM(x.amount),0) total,COUNT(x.id) transactions
             FROM expense_categories c
             LEFT JOIN employee_expenses x ON x.category_id=c.id AND x.expense_date>=? AND x.expense_date<?
                AND x.status IN ('approved','paid') $scope
             WHERE c.status='active'
             GROUP BY c.id,c.name,c.category_group ORDER BY total DESC"
        );
        $stmt->execute(array_merge([$dateFrom, $dateTo], $params));
        return $stmt->fetchAll();
    }

    private static function monthlyTrend(int $year, int $month): array
    {
        $lastMonth = new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
        $firstMonth = $lastMonth->modify('-5 months');
        $scope = '';
        $params = [$firstMonth->format('Y-m-d'), $lastMonth->modify('+1 month')->format('Y-m-d')];
        if (!can('expenses.view') && can('expenses.view_department')) {
            $ids = self::managedDepartmentIds((int) current_user()['id']);
            if (!$ids) {
                return [];
            }
            $scope = ' AND department_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            $params = array_merge($params, $ids);
        } elseif (!can('expenses.view') && can('expenses.view_self')) {
            $employee = self::employeeForUser((int) current_user()['id']);
            $scope = ' AND employee_id=?';
            $params[] = (int) ($employee['id'] ?? 0);
        }
        $stmt = db()->prepare(
            "SELECT DATE_FORMAT(expense_date,'%Y-%m') period,COALESCE(SUM(amount),0) total
             FROM employee_expenses WHERE expense_date>=? AND expense_date<? AND status IN ('approved','paid') $scope
             GROUP BY DATE_FORMAT(expense_date,'%Y-%m')"
        );
        $stmt->execute($params);
        $values = [];
        foreach ($stmt->fetchAll() as $row) {
            $values[$row['period']] = (float) $row['total'];
        }
        $result = [];
        for ($date = $firstMonth; $date <= $lastMonth; $date = $date->modify('+1 month')) {
            $key = $date->format('Y-m');
            $result[] = ['period' => $key, 'label' => $date->format('m/Y'), 'total' => $values[$key] ?? 0];
        }
        return $result;
    }

    private static function employeeCosts(int $year, int $month, string $scope, array $params): array
    {
        $where = '';
        $showPayroll = can('expenses.payroll_view');
        $employeeParams = $showPayroll ? [$year, $month, $year, $month] : [$year, $month];
        if (!can('expenses.view') && can('expenses.view_department')) {
            $ids = self::managedDepartmentIds((int) current_user()['id']);
            if (!$ids) {
                return [];
            }
            $where = ' AND e.department_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            $employeeParams = array_merge($employeeParams, $ids);
        } elseif (!can('expenses.view') && can('expenses.view_self')) {
            $employee = self::employeeForUser((int) current_user()['id']);
            $where = ' AND e.id=?';
            $employeeParams[] = (int) ($employee['id'] ?? 0);
        }
        $salaryColumns = $showPayroll
            ? 'COALESCE(s.base_salary,0) base_salary,COALESCE(s.allowance,0) salary_allowance,
               COALESCE(s.bonus,0) salary_bonus,COALESCE(s.deduction,0) deduction'
            : '0 base_salary,0 salary_allowance,0 salary_bonus,0 deduction';
        $payrollTotal = $showPayroll ? 'COALESCE(s.base_salary+s.allowance+s.bonus-s.deduction,0)' : '0';
        $salaryJoin = $showPayroll
            ? 'LEFT JOIN salary_records s ON s.employee_id=e.id AND s.period_year=? AND s.period_month=?'
            : '';
        $stmt = db()->prepare(
            "SELECT e.id,e.employee_code,e.full_name,d.name department_name,p.name position_name,
                    $salaryColumns,
                    COALESCE(x.allowances,0) allowances,COALESCE(x.bonuses,0) bonuses,
                    COALESCE(x.travel,0) travel,COALESCE(x.other_cost,0) other_cost,
                    $payrollTotal AS payroll_total,$payrollTotal + COALESCE(x.expenses,0) AS total_cost
             FROM employees e
             LEFT JOIN departments d ON d.id=e.department_id
             LEFT JOIN positions p ON p.id=e.position_id
             $salaryJoin
             LEFT JOIN (
                SELECT x.employee_id,SUM(x.amount) expenses,
                  SUM(CASE WHEN c.category_group='allowance' THEN x.amount ELSE 0 END) allowances,
                  SUM(CASE WHEN c.category_group='variable' THEN x.amount ELSE 0 END) bonuses,
                  SUM(CASE WHEN c.category_group='travel' THEN x.amount ELSE 0 END) travel,
                  SUM(CASE WHEN c.category_group NOT IN ('allowance','variable','travel') THEN x.amount ELSE 0 END) other_cost
                FROM employee_expenses x JOIN expense_categories c ON c.id=x.category_id
                WHERE YEAR(x.expense_date)=? AND MONTH(x.expense_date)=? AND x.status IN ('approved','paid')
                GROUP BY x.employee_id
             ) x ON x.employee_id=e.id
             WHERE e.deleted_at IS NULL AND e.employment_status<>'resigned' $where
             ORDER BY total_cost DESC,e.full_name LIMIT 100"
        );
        $stmt->execute($employeeParams);
        return $stmt->fetchAll();
    }

    public static function listing(array $filters, int $page = 1, int $pageSize = 15, bool $pendingOnly = false): array
    {
        [$scope, $scopeParams] = self::scopeWhere('x');
        $where = ['1=1'];
        $params = [];
        if (!empty($filters['period']) && preg_match('/^\d{4}-\d{2}$/', $filters['period'])) {
            $where[] = "DATE_FORMAT(x.expense_date,'%Y-%m')=?";
            $params[] = $filters['period'];
        }
        if (!empty($filters['q'])) {
            $where[] = '(e.full_name LIKE ? OR e.employee_code LIKE ? OR x.transaction_code LIKE ?)';
            $term = '%' . $filters['q'] . '%';
            array_push($params, $term, $term, $term);
        }
        if (!empty($filters['department']) && ctype_digit((string) $filters['department'])) {
            $where[] = 'x.department_id=?';
            $params[] = (int) $filters['department'];
        }
        if (!empty($filters['category']) && ctype_digit((string) $filters['category'])) {
            $where[] = 'x.category_id=?';
            $params[] = (int) $filters['category'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'x.status=?';
            $params[] = $filters['status'];
        }
        if ($pendingOnly) {
            $statuses = self::actionableStatuses();
            $where[] = 'x.status IN (' . implode(',', array_fill(0, count($statuses), '?')) . ')';
            array_push($params, ...$statuses);
        }
        $whereSql = implode(' AND ', $where) . $scope;
        $allParams = array_merge($params, $scopeParams);
        $count = db()->prepare(
            "SELECT COUNT(*) FROM employee_expenses x JOIN employees e ON e.id=x.employee_id WHERE $whereSql"
        );
        $count->execute($allParams);
        $total = (int) $count->fetchColumn();
        $offset = max(0, $page - 1) * $pageSize;
        $stmt = db()->prepare(
            "SELECT x.*,e.employee_code,e.full_name,d.name department_name,c.name category_name,
                    proposer.name proposer_name,reviewer.name reviewer_name,payer.name payer_name
             FROM employee_expenses x JOIN employees e ON e.id=x.employee_id
             LEFT JOIN departments d ON d.id=x.department_id
             JOIN expense_categories c ON c.id=x.category_id
             JOIN users proposer ON proposer.id=x.proposed_by
             LEFT JOIN users reviewer ON reviewer.id=x.reviewed_by
             LEFT JOIN users payer ON payer.id=x.paid_by
             WHERE $whereSql ORDER BY x.created_at DESC,x.id DESC LIMIT $pageSize OFFSET $offset"
        );
        $stmt->execute($allParams);
        return ['rows' => $stmt->fetchAll(), 'total' => $total, 'pages' => max(1, (int) ceil($total / $pageSize))];
    }

    public static function categories(): array
    {
        return db()->query("SELECT id,category_key,name,category_group FROM expense_categories WHERE status='active' ORDER BY name")->fetchAll();
    }

    public static function departments(): array
    {
        if (!can('expenses.view') && can('expenses.view_department')) {
            $ids = self::managedDepartmentIds((int) current_user()['id']);
            if (!$ids) {
                return [];
            }
            return db()->query(
                'SELECT id,name FROM departments WHERE id IN (' . implode(',', $ids) . ') ORDER BY name'
            )->fetchAll();
        }
        return db()->query("SELECT id,name FROM departments WHERE status='active' ORDER BY name")->fetchAll();
    }

    public static function employees(): array
    {
        if (!can('expenses.view') && can('expenses.create_self')) {
            $employee = self::employeeForUser((int) current_user()['id']);
            return $employee ? [$employee] : [];
        }
        $scope = '';
        if (!can('expenses.view') && can('expenses.view_department')) {
            $ids = self::managedDepartmentIds((int) current_user()['id']);
            $scope = $ids ? ' AND department_id IN (' . implode(',', $ids) . ')' : ' AND 1=0';
        } elseif (!can('expenses.view')) {
            return [];
        }
        return db()->query(
            "SELECT id,employee_code,full_name,department_id FROM employees
             WHERE deleted_at IS NULL AND employment_status<>'resigned' $scope ORDER BY full_name"
        )->fetchAll();
    }

    public static function find(int $id): ?array
    {
        [$scope, $scopeParams] = self::scopeWhere('x');
        $stmt = db()->prepare(
            "SELECT x.*,e.full_name,e.employee_code FROM employee_expenses x
             JOIN employees e ON e.id=x.employee_id WHERE x.id=? $scope"
        );
        $stmt->execute(array_merge([$id], $scopeParams));
        return $stmt->fetch() ?: null;
    }

    public static function budgetRows(int $year, int $month): array
    {
        $scope = '';
        if (!can('expenses.view') && can('expenses.view_department')) {
            $ids = self::managedDepartmentIds((int) current_user()['id']);
            $scope = $ids
                ? ' AND (b.department_id IS NULL OR b.department_id IN (' . implode(',', $ids) . '))'
                : ' AND 1=0';
        }
        $stmt = db()->prepare(
            "SELECT b.*,d.name department_name,
                COALESCE((SELECT SUM(x.amount) FROM employee_expenses x
                  WHERE x.status IN ('approved','paid')
                  AND YEAR(x.expense_date)=b.period_year
                  AND ((b.period_type='monthly' AND MONTH(x.expense_date)=b.period_month)
                       OR b.period_type='annual')
                  AND (b.department_id IS NULL OR x.department_id=b.department_id)),0)
                + CASE WHEN " . (can('expenses.payroll_view') || can('expenses.view_department') ? '1' : '0') . " = 1 THEN
                    COALESCE((SELECT SUM(s.base_salary+s.allowance+s.bonus-s.deduction)
                      FROM salary_records s JOIN employees e ON e.id=s.employee_id
                      WHERE s.period_year=b.period_year
                        AND (b.period_type='annual' OR s.period_month=b.period_month)
                        AND e.deleted_at IS NULL
                        AND (b.department_id IS NULL OR e.department_id=b.department_id)),0)
                  ELSE 0 END AS spent
             FROM expense_budgets b LEFT JOIN departments d ON d.id=b.department_id
             WHERE b.period_year=? AND (b.period_type='annual' OR b.period_month=?) $scope
             ORDER BY b.period_type,b.department_id"
        );
        $stmt->execute([$year, $month]);
        return $stmt->fetchAll();
    }

    public static function actionableStatuses(): array
    {
        $statuses = [];
        if (can('expenses.approve_manager')) {
            $statuses[] = 'pending_manager';
        }
        if (can('expenses.approve_accounting')) {
            $statuses[] = 'pending_accounting';
        }
        if (can('expenses.approve_executive')) {
            $statuses[] = 'pending_executive';
        }
        return $statuses;
    }

    public static function history(int $id): array
    {
        $stmt = db()->prepare(
            'SELECT l.*,u.name actor_name FROM expense_approval_logs l
             JOIN users u ON u.id=l.actor_user_id WHERE l.expense_id=? ORDER BY l.created_at DESC,l.id DESC'
        );
        $stmt->execute([$id]);
        return $stmt->fetchAll();
    }

    public static function setBudget(array $input): void
    {
        $stmt = db()->prepare(
            'INSERT INTO expense_budgets
                (department_id,period_type,period_month,period_year,amount,notes,created_by)
             VALUES (?,?,?,?,?,?,?)
             ON DUPLICATE KEY UPDATE amount=VALUES(amount),notes=VALUES(notes),created_by=VALUES(created_by)'
        );
        $stmt->execute([
            $input['department_id'],
            $input['period_type'],
            $input['period_month'],
            $input['period_year'],
            $input['amount'],
            $input['notes'],
            current_user()['id'],
        ]);
    }
}
