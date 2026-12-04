<?php
$success = flash('success');
$error = flash('error');
$user = current_user();
$active = $active ?? '';
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(($title ?? 'Tổng quan') . ' · ' . app_config('name')) ?></title>
    <link rel="stylesheet" href="<?= e(url('public/assets/css/app.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('public/assets/css/expenses.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('public/assets/css/assistant.css')) ?>">
    <script defer src="<?= e(url('public/assets/js/app.js')) ?>"></script>
    <script defer src="<?= e(url('public/assets/js/assistant.js')) ?>"></script>
</head>
<body>
<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <a class="brand" href="<?= e(url()) ?>"><span class="brand-mark">P</span><span>people<span class="brand-light">desk</span></span></a>
        <div class="workspace-label">WORKSPACE</div>
        <nav class="navigation">
            <a class="nav-link <?= $active === 'dashboard' ? 'active' : '' ?>" href="<?= e(url()) ?>"><span class="nav-icon">⌂</span>Tổng quan</a>
            <div class="nav-caption">NHÂN SỰ</div>
            <?php if (can('employees.view')): ?><a class="nav-link <?= $active === 'employees' ? 'active' : '' ?>" href="<?= e(url('employees')) ?>"><span class="nav-icon">♙</span>Nhân viên</a><?php endif; ?>
            <?php if (can('departments.manage')): ?><a class="nav-link <?= $active === 'departments' ? 'active' : '' ?>" href="<?= e(url('departments')) ?>"><span class="nav-icon">▦</span>Phòng ban</a><?php endif; ?>
            <?php if (can('positions.manage')): ?><a class="nav-link <?= $active === 'positions' ? 'active' : '' ?>" href="<?= e(url('positions')) ?>"><span class="nav-icon">◈</span>Chức vụ</a><?php endif; ?>
            <?php if (can('expenses.view') || can('expenses.view_department') || can('expenses.view_self')): ?>
                <div class="nav-caption">TÀI CHÍNH NHÂN SỰ</div>
                <a class="nav-link <?= $active === 'expenses' ? 'active' : '' ?>" href="<?= e(url('expenses')) ?>"><span class="nav-icon">◉</span>Chi phí</a>
                <?php if (can('expenses.budgets_view')): ?><a class="nav-link <?= $active === 'budgets' ? 'active' : '' ?>" href="<?= e(url('budgets')) ?>"><span class="nav-icon">▤</span>Ngân sách</a><?php endif; ?>
                <?php if (can('expenses.approve_manager') || can('expenses.approve_accounting') || can('expenses.approve_executive')): ?><a class="nav-link <?= $active === 'approvals' ? 'active' : '' ?>" href="<?= e(url('approvals')) ?>"><span class="nav-icon">✓</span>Phê duyệt</a><?php endif; ?>
            <?php endif; ?>
        </nav>
        <div class="sidebar-bottom">
            <div class="help-card"><span class="help-icon">✦</span><strong>PeopleDesk</strong><p>Quản lý đội ngũ của bạn trong một nơi.</p></div>
            <div class="sidebar-user"><span class="avatar"><?= e(mb_substr($user['name'], 0, 1)) ?></span><span class="user-meta"><strong><?= e($user['name']) ?></strong><small><?= e($user['role']) ?></small></span><form method="post" action="<?= e(url('logout')) ?>"><?= csrf_field() ?><button class="logout-button" aria-label="Đăng xuất" title="Đăng xuất">↪</button></form></div>
        </div>
    </aside>
    <main class="main-area">
        <header class="topbar"><button class="mobile-menu" data-sidebar-toggle aria-label="Mở menu">☰</button><div class="breadcrumbs">PeopleDesk <span>/</span> <strong><?= e($title ?? 'Tổng quan') ?></strong></div><div class="topbar-right"><span class="today"><?= e(date('d/m/Y')) ?></span><button class="theme-toggle" type="button" data-theme-toggle aria-label="Đổi giao diện sáng/tối" title="Đổi giao diện">◐</button><span class="top-avatar"><?= e(mb_substr($user['name'], 0, 1)) ?></span></div></header>
        <div class="page-content">
            <?php if ($success): ?><div class="toast toast-success" role="status"><?= e($success) ?></div><?php endif; ?>
            <?php if ($error): ?><div class="toast toast-error" role="alert"><?= e($error) ?></div><?php endif; ?>
            <?= $content ?? '' ?>
        </div>
    </main>
</div>
<?php require ROOT_PATH . '/resources/views/assistant/chatbox.php'; ?>
</body>
</html>
