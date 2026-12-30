<?php
require 'config.php';
require_login();
$pdo = db();
$uid = (int)$_SESSION['u']['id'];
$user = getUser($pdo, $uid);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $a = $_POST['action'] ?? '';
    if ($a === 'info') {
        $full = trim((string)($_POST['full_name'] ?? ''));
        $idNum = trim((string)($_POST['id_number'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        if ($full === '') {
            flash('Vui lòng nhập họ tên.', 'error');
        } else {
            $pdo->prepare('UPDATE users SET full_name=?, id_number=?, phone=? WHERE id=?')->execute([$full, $idNum, $phone, $uid]);
            $_SESSION['u']['name'] = $full;
            flash('Đã cập nhật thông tin cá nhân.');
        }
    } elseif ($a === 'pass') {
        $cur = (string)($_POST['current'] ?? '');
        $new = (string)($_POST['new'] ?? '');
        $conf = (string)($_POST['confirm'] ?? '');
        if (!password_verify($cur, $user['password_hash'])) {
            flash('Mật khẩu hiện tại không đúng.', 'error');
        } elseif (strlen($new) < 6) {
            flash('Mật khẩu mới phải có ít nhất 6 ký tự.', 'error');
        } elseif ($new !== $conf) {
            flash('Xác nhận mật khẩu mới không khớp.', 'error');
        } else {
            $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
            flash('Đã đổi mật khẩu thành công.');
        }
    }
    redirect('profile.php');
}
$pageTitle = 'Thông tin cá nhân';
require 'partials/header.php';
?>

<div class="grid gap-5 lg:grid-cols-2">
  <div class="card p-5">
    <h2 class="mb-4 font-bold text-slate-800">👤 Thông tin cá nhân</h2>
    <form method="post" class="grid gap-4 sm:grid-cols-2">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="info">
      <div><label class="label">Tên đăng nhập</label><input class="input bg-slate-100" value="<?= e($user['username']) ?>" readonly></div>
      <div><label class="label">Vai trò</label>
        <input class="input bg-slate-100" value="<?= $user['role'] === 'admin' ? 'Admin – Quản trị' : 'Tenant – Người thuê' ?>" readonly></div>
      <div class="sm:col-span-2"><label class="label">Họ tên *</label><input name="full_name" required class="input" value="<?= e($user['full_name']) ?>"></div>
      <div><label class="label">Số Căn cước / CMND</label><input name="id_number" class="input" value="<?= e($user['id_number']) ?>"></div>
      <div><label class="label">Số điện thoại</label><input name="phone" class="input" value="<?= e($user['phone']) ?>"></div>
      <div class="sm:col-span-2"><button class="btn-primary">💾 Lưu thông tin</button></div>
    </form>
  </div>

  <div class="card p-5">
    <h2 class="mb-4 font-bold text-slate-800">🔒 Đổi mật khẩu</h2>
    <form method="post" class="space-y-4">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="pass">
      <div><label class="label">Mật khẩu hiện tại</label><input type="password" name="current" required class="input"></div>
      <div><label class="label">Mật khẩu mới (tối thiểu 6 ký tự)</label><input type="password" name="new" required minlength="6" class="input"></div>
      <div><label class="label">Xác nhận mật khẩu mới</label><input type="password" name="confirm" required class="input"></div>
      <div><button class="btn-primary">Đổi mật khẩu</button></div>
    </form>
    <?php if (!is_admin()): ?>
      <p class="mt-4 text-xs text-slate-400">Bạn là người thuê (Tenant): chỉ chỉnh sửa được Tên, số Căn cước, số điện thoại và mật khẩu của mình.</p>
    <?php endif; ?>
  </div>
</div>
<?php require 'partials/footer.php'; ?>