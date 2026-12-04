<?php
declare(strict_types=1);

use App\Core\Router;
use App\Controllers\AuthController;
use App\Controllers\AssistantController;
use App\Controllers\CatalogController;
use App\Controllers\DashboardController;
use App\Controllers\EmployeeController;
use App\Controllers\ExpenseController;

$router = new Router();
$router->get('/', [DashboardController::class, 'index']);
$router->get('/login', [AuthController::class, 'form']);
$router->post('/login', [AuthController::class, 'login']);
$router->post('/logout', [AuthController::class, 'logout']);
$router->post('/assistant/ask', [AssistantController::class, 'ask']);
$router->get('/password/change', [AuthController::class, 'passwordForm']);
$router->post('/password/change', [AuthController::class, 'passwordUpdate']);
$router->get('/employees', [EmployeeController::class, 'index']);
$router->get('/employees/form', [EmployeeController::class, 'form']);
$router->post('/employees/save', [EmployeeController::class, 'save']);
$router->post('/employees/archive', [EmployeeController::class, 'archive']);
$router->get('/employees/export', [EmployeeController::class, 'export']);
$router->get('/departments', static fn() => CatalogController::index('departments'));
$router->get('/departments/form', static fn() => CatalogController::form('departments'));
$router->post('/departments/save', static fn() => CatalogController::save('departments'));
$router->get('/positions', static fn() => CatalogController::index('positions'));
$router->get('/positions/form', static fn() => CatalogController::form('positions'));
$router->post('/positions/save', static fn() => CatalogController::save('positions'));
$router->get('/expenses', [ExpenseController::class, 'index']);
$router->get('/expenses/form', [ExpenseController::class, 'form']);
$router->post('/expenses/save', [ExpenseController::class, 'save']);
$router->post('/expenses/remove', [ExpenseController::class, 'remove']);
$router->get('/expenses/history', [ExpenseController::class, 'history']);
$router->get('/expenses/export', [ExpenseController::class, 'export']);
$router->get('/approvals', [ExpenseController::class, 'approvals']);
$router->post('/approvals/decide', [ExpenseController::class, 'decide']);
$router->post('/expenses/pay', [ExpenseController::class, 'markPaid']);
$router->get('/budgets', [ExpenseController::class, 'budgets']);
$router->post('/budgets/save', [ExpenseController::class, 'saveBudget']);

return $router;
