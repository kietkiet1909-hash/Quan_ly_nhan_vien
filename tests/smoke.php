<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$required = [
    '/public/front-controller.php',
    '/.htaccess',
    '/.env.example',
    '/routes/web.php',
    '/app/Core/Database.php',
    '/app/Core/Router.php',
    '/app/Controllers/AuthController.php',
    '/app/Controllers/EmployeeController.php',
    '/app/Controllers/ExpenseController.php',
    '/app/Models/Expense.php',
    '/resources/views/dashboard/index.php',
    '/resources/views/expenses/index.php',
    '/public/assets/css/app.css',
    '/public/assets/css/expenses.css',
];
$schemaFile = is_file($root . '/database/database.sql')
    ? '/database/database.sql'
    : '/database/schema.sql';
$required[] = $schemaFile;
$failed = [];
foreach ($required as $file) {
    if (!is_file($root . $file)) {
        $failed[] = $file;
    }
}
$sql = file_get_contents($root . $schemaFile);
foreach (['users','roles','permissions','employees','departments','positions','attendance','leave_requests','salary_records','activity_logs','expense_categories','expense_budgets','employee_expenses','expense_approval_logs','expense_settings'] as $table) {
    $pattern = '/CREATE TABLE(?: IF NOT EXISTS)?\s+`?' . preg_quote($table, '/') . '`?\s*\(/i';
    if (!preg_match($pattern, (string) $sql)) {
        $failed[] = 'database table: ' . $table;
    }
}
if ($failed) {
    fwrite(STDERR, "Smoke check thất bại:\n - " . implode("\n - ", $failed) . PHP_EOL);
    exit(1);
}
fwrite(STDOUT, "Smoke check OK: cấu trúc, front controller và schema cơ bản đã có.\n");
