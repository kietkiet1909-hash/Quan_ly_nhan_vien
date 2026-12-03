<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Dashboard;

final class DashboardController
{
    public static function index(): void
    {
        require_auth();
        $stats = Dashboard::summary();
        view('dashboard/index', ['title' => 'Tổng quan', 'stats' => $stats, 'active' => 'dashboard']);
    }
}
