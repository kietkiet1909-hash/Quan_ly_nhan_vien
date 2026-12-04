<?php
$stats = isset($stats) && is_array($stats) ? $stats : [];
$stats += [
    'employees' => 0,
    'working' => 0,
    'new_this_month' => 0,
    'departments' => 0,
    'expiring_contracts' => 0,
    'pending_leave' => 0,
    'by_department' => [],
];
$byDepartment = is_array($stats['by_department']) ? $stats['by_department'] : [];
ob_start();
?>
<div class="page-heading"><div><div class="eyebrow">TỔNG QUAN</div><h1>Chào mừng, <?= e(current_user()['name']) ?> <span class="wave">✦</span></h1><p class="muted">Tình hình nhân sự được cập nhật theo dữ liệu hệ thống.</p></div><?php if (can('employees.create')): ?><a class="button button-primary" href="<?= e(url('employees/form')) ?>">＋ Thêm nhân viên</a><?php endif; ?></div>
<section class="stats-grid">
    <article class="stat-card"><div class="stat-top"><span>Tổng nhân viên</span><span class="stat-icon icon-blue">♙</span></div><strong><?= number_format($stats['employees']) ?></strong><small>Hồ sơ đang quản lý</small></article>
    <article class="stat-card"><div class="stat-top"><span>Đang làm việc</span><span class="stat-icon icon-green">✓</span></div><strong><?= number_format($stats['working']) ?></strong><small class="positive">Nhân sự hiện tại</small></article>
    <article class="stat-card"><div class="stat-top"><span>Nhân viên mới</span><span class="stat-icon icon-purple">✦</span></div><strong><?= number_format($stats['new_this_month']) ?></strong><small>Trong tháng này</small></article>
    <article class="stat-card"><div class="stat-top"><span>Phòng ban</span><span class="stat-icon icon-orange">▦</span></div><strong><?= number_format($stats['departments']) ?></strong><small>Cơ cấu tổ chức</small></article>
</section>
<div class="dashboard-grid">
    <section class="panel department-panel"><div class="panel-heading"><div><h2>Nhân sự theo phòng ban</h2><p class="muted">Phân bổ nhân viên hiện tại</p></div><?php if (can('departments.manage')): ?><a class="text-link" href="<?= e(url('departments')) ?>">Xem phòng ban →</a><?php endif; ?></div>
        <?php if (!$byDepartment): ?><div class="empty-state"><span>▦</span><strong>Chưa có dữ liệu nhân sự</strong><p>Thêm hồ sơ nhân viên để xem thống kê.</p></div><?php else: $max = max(array_column($byDepartment, 'total')); ?>
            <div class="bar-list"><?php foreach ($byDepartment as $item): ?><div class="bar-row"><div class="bar-label"><span><?= e($item['name']) ?></span><strong><?= (int) $item['total'] ?></strong></div><div class="bar-track"><span style="width:<?= (int) round(((int) $item['total'] / max(1, (int) $max)) * 100) ?>%"></span></div></div><?php endforeach; ?></div>
        <?php endif; ?>
    </section>
    <section class="panel attention-panel"><div class="panel-heading"><div><h2>Cần lưu ý</h2><p class="muted">Các đầu việc cần theo dõi</p></div><span class="more-dots">···</span></div>
        <a class="attention-item" href="<?= e(url('employees')) ?>"><span class="attention-icon amber">◷</span><span><strong>Hợp đồng sắp hết hạn</strong><small>Trong 30 ngày tới</small></span><b><?= number_format($stats['expiring_contracts']) ?></b></a>
        <div class="attention-item"><span class="attention-icon violet">▤</span><span><strong>Đơn nghỉ phép chờ duyệt</strong><small>Đang cần xử lý</small></span><b><?= number_format($stats['pending_leave']) ?></b></div>
        <div class="attention-note"><span>✦</span> Số liệu được truy vấn trực tiếp từ cơ sở dữ liệu.</div>
    </section>
</div>
<?php
$content = ob_get_clean();
require ROOT_PATH . '/resources/views/layouts/app.php';
?>
