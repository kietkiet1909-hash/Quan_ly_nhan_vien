<div class="login-layout">
    <section class="login-brand-panel">
        <a class="brand brand-on-dark" href="<?= e(url('login')) ?>"><span class="brand-mark">P</span><span>people<span class="brand-light">desk</span></span></a>
        <div class="login-message"><div class="eyebrow">PEOPLE FIRST. ALWAYS.</div><h1>Mọi người.<br>Trong tầm tay.</h1><p>Nền tảng quản lý nhân sự hiện đại giúp đội ngũ của bạn làm việc tốt hơn mỗi ngày.</p><div class="login-decoration"><span></span><span></span><span></span><span></span><span></span><span></span><span></span><span></span></div></div>
        <small class="panel-footer">PeopleDesk · Hệ thống quản lý nhân sự</small>
    </section>
    <section class="login-form-panel"><div class="login-form-wrap"><div class="mobile-brand"><span class="brand-mark">P</span> PeopleDesk</div><div class="eyebrow">CHÀO MỪNG TRỞ LẠI</div><h2>Đăng nhập</h2><p class="muted">Nhập thông tin tài khoản để tiếp tục.</p>
        <?php if ($message = flash('error')): ?><div class="toast toast-error" role="alert"><?= e($message) ?></div><?php endif; ?>
        <form method="post" action="<?= e(url('login')) ?>" class="form-stack">
            <?= csrf_field() ?>
            <label>Email công việc<input type="email" name="email" autocomplete="username" placeholder="ten@congty.vn" required autofocus></label>
            <label>Mật khẩu<input type="password" name="password" autocomplete="current-password" placeholder="Nhập mật khẩu" required></label>
            <button type="submit" class="button button-primary button-wide">Đăng nhập <span>→</span></button>
        </form>
        <p class="login-note">Chưa có tài khoản? Liên hệ quản trị viên hệ thống.</p>
    </div><div class="login-copyright">© <?= date('Y') ?> PeopleDesk. Bảo lưu mọi quyền.</div></section>
</div>
