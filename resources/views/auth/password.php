<div class="login-layout">
    <section class="login-brand-panel">
        <a class="brand brand-on-dark" href="<?= e(url()) ?>"><span class="brand-mark">P</span><span>people<span class="brand-light">desk</span></span></a>
        <div class="login-message"><div class="eyebrow">BẢO MẬT TÀI KHOẢN</div><h1>Chỉ bạn<br>biết mật khẩu.</h1><p>Thiết lập mật khẩu cá nhân để tiếp tục sử dụng PeopleDesk an toàn.</p></div>
        <small class="panel-footer">PeopleDesk · Hệ thống quản lý nhân sự</small>
    </section>
    <section class="login-form-panel"><div class="login-form-wrap"><div class="mobile-brand"><span class="brand-mark">P</span> PeopleDesk</div><div class="eyebrow">CẬP NHẬT BẢO MẬT</div><h2>Đổi mật khẩu</h2><p class="muted">Tài khoản cần thay đổi mật khẩu trước khi tiếp tục.</p>
        <?php if ($message = flash('error')): ?><div class="toast toast-error" role="alert"><?= e($message) ?></div><?php endif; ?>
        <form method="post" action="<?= e(url('password/change')) ?>" class="form-stack">
            <?= csrf_field() ?>
            <label>Mật khẩu hiện tại<input type="password" name="current_password" autocomplete="current-password" required></label>
            <label>Mật khẩu mới<input type="password" name="password" autocomplete="new-password" minlength="12" required><small class="muted">Ít nhất 12 ký tự, gồm chữ cái và chữ số.</small></label>
            <button type="submit" class="button button-primary button-wide">Cập nhật mật khẩu <span>→</span></button>
        </form>
    </div><div class="login-copyright">© <?= date('Y') ?> PeopleDesk.</div></section>
</div>
