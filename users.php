<?php
require 'config.php';
require_admin();
$pdo = db();
$me = $_SESSION['u'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $a = $_POST['action'] ?? '';
    if ($a === 'create' || $a === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $username = trim((string)($_POST['username'] ?? ''));
        $full = trim((string)($_POST['full_name'] ?? ''));
        $idNum = trim((string)($_POST['id_number'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        if ($username === '' || $full === '') {
            flash('Vui lòng nhập tên đăng nhập và họ tên.', 'error');
        } else {
            $st = $pdo->prepare('SELECT id FROM users WHERE username = ? AND id <> ?');
            $st->execute([$username, $id]);
            if ($st->fetch()) {
                flash('Tên đăng nhập đã tồn tại.', 'error');
            } else {
                if ($a === 'create') {
                    $role = (($_POST['role'] ?? 'tenant') === 'admin') ? 'admin' : 'tenant';
                    $pass = (string)($_POST['password'] ?? '');
                    if (strlen($pass) < 6) {
                        flash('Mật khẩu phải có ít nhất 6 ký tự.', 'error');
                    } else {
                        $ins = $pdo->prepare('INSERT INTO users (username, password_hash, full_name, id_number, phone, role, active) VALUES (?,?,?,?,?,?,1)');
                        $ins->execute([$username, password_hash($pass, PASSWORD_DEFAULT), $full, $idNum, $phone, $role]);
                        flash('Đã thêm ' . ($role === 'admin' ? 'quản trị viên' : 'người thuê') . ' "' . $full . '" (tên đăng nhập: ' . $username . ').');
                    }
                } else {
                    $active = (($_POST['active'] ?? '1') === '1') ? 1 : 0;
                    $pdo->prepare('UPDATE users SET username=?, full_name=?, id_number=?, phone=?, active=? WHERE id=?')
                        ->execute([$username, $full, $idNum, $phone, $active, $id]);
                    flash('Đã cập nhật thông tin.');
                }
            }
        }
    } elseif ($a === 'password') {
        $id = (int)($_POST['id'] ?? 0);
        $pass = (string)($_POST['password'] ?? '');
        $u = getUser($pdo, $id);
        if (!$u) {
            flash('Không tìm thấy người dùng.', 'error');
        } elseif (strlen($pass) < 6) {
            flash('Mật khẩu mới phải có ít nhất 6 ký tự.', 'error');
        } else {
            $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($pass, PASSWORD_DEFAULT), $id]);
            flash('Đã đặt mật khẩu mới cho "' . $u['username'] . '".');
        }
    } elseif ($a === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id === (int)$me['id']) {
            flash('Không thể vô hiệu chính mình.', 'error');
        } else {
            $pdo->prepare('UPDATE users SET active = 1 - active WHERE id=?')->execute([$id]);
            flash('Đã đổi trạng thái tài khoản.');
        }
    } elseif ($a === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id === (int)$me['id']) {
            flash('Không thể xoá chính mình.', 'error');
        } else {
            $u = getUser($pdo, $id);
            if (!$u) {
                flash('Không tìm thấy người dùng.', 'error');
            } else {
                $st = $pdo->prepare('SELECT COUNT(*) FROM contracts WHERE tenant_id=?');
                $st->execute([$id]);
                if ((int)$st->fetchColumn() > 0) {
                    flash('Không thể xoá "' . $u['username'] . '": đang có hợp đồng (kể cả đã kết thúc) để lưu lịch sử.', 'error');
                } else {
                    $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
                    flash('Đã xoá "' . $u['username'] . '".');
                }
            }
        }
    }
    redirect('users.php');
}

$edit = null;
if (isset($_GET['edit'])) {
    $edit = getUser($pdo, (int)$_GET['edit']);
    if (!$edit) { flash('Không tìm thấy người dùng.', 'error'); redirect('users.php'); }
}
$users = $pdo->query('SELECT * FROM users ORDER BY (role = "admin") DESC, full_name')->fetchAll();
$pageTitle = 'Người dùng';
require 'partials/header.php';
?>

<div class="card p-5 mb-5">
  <div class="mb-4 flex items-center justify-between">
    <h2 class="font-bold text-slate-800"><?= $edit ? '✏️ Sửa: ' . e($edit['full_name']) : '➕ Thêm người dùng mới' ?></h2>
    <?php if ($edit): ?><a class="btn-ghost btn-sm" href="users.php">Huỷ</a><?php endif; ?>
  </div>
  <form method="post" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="<?= $edit ? 'update' : 'create' ?>">
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
    <?php if (!$edit): ?>
      <div><label class="label">Vai trò</label>
        <select name="role" class="input">
          <option value="tenant">Tenant – Người thuê nhà</option>
          <option value="admin">Admin – Quản trị</option>
        </select></div>
    <?php endif; ?>
    <div><label class="label">Tên đăng nhập *</label><input name="username" required class="input" value="<?= e($edit['username'] ?? '') ?>"></div>
    <?php if (!$edit): ?>
      <div><label class="label">Mật khẩu * (tối thiểu 6 ký tự)</label><input type="password" name="password" required minlength="6" class="input" placeholder="••••••"></div>
    <?php endif; ?>
    <div><label class="label">Họ tên *</label><input name="full_name" required class="input" value="<?= e($edit['full_name'] ?? '') ?>"></div>
    <div><label class="label">Số Căn cước / CMND</label><input name="id_number" class="input" value="<?= e($edit['id_number'] ?? '') ?>"></div>
    <div><label class="label">Số điện thoại</label><input name="phone" class="input" value="<?= e($edit['phone'] ?? '') ?>"></div>
    <?php if ($edit): ?>
      <div><label class="label">Trạng thái</label>
        <select name="active" class="input">
          <option value="1" <?= $edit['active'] ? 'selected' : '' ?>>Đang hoạt động</option>
          <option value="0" <?= !$edit['active'] ? 'selected' : '' ?>>Tắt (không đăng nhập được)</option>
        </select></div>
    <?php endif; ?>
    <div class="flex items-end"><button class="btn-primary"><?= $edit ? '💾 Lưu thay đổi' : '➕ Thêm mới' ?></button></div>
  </form>
</div>

<div class="card overflow-hidden">
  <div class="overflow-x-auto">
    <table class="min-w-full">
      <thead>
        <tr><th class="th">Người dùng</th><th class="th">CCCD/CMND</th><th class="th">SĐT</th><th class="th">Vai trò</th><th class="th">Trạng thái</th><th class="th"></th></tr>
      </thead>
      <tbody>
        <?php foreach ($users as $u): $isSelf = (int)$u['id'] === (int)$me['id']; ?>
          <tr class="hover:bg-slate-50">
            <td class="td">
              <div class="font-semibold text-slate-800"><?= e($u['full_name']) ?><?= $isSelf ? ' <span class="text-xs text-slate-400">(bạn)</span>' : '' ?></div>
              <div class="text-xs text-slate-400">@<?= e($u['username']) ?></div>
            </td>
            <td class="td"><?= e($u['id_number']) ?: '—' ?></td>
            <td class="td"><?= e($u['phone']) ?: '—' ?></td>
            <td class="td"><?= $u['role'] === 'admin' ? '<span class="badge bg-indigo-100 text-indigo-700">Admin</span>' : '<span class="badge bg-sky-100 text-sky-700">Tenant</span>' ?></td>
            <td class="td"><?= $u['active'] ? '<span class="badge bg-emerald-100 text-emerald-700">Hoạt động</span>' : '<span class="badge bg-slate-200 text-slate-500">Tắt</span>' ?></td>
            <td class="td whitespace-nowrap text-right">
              <a class="btn-ghost btn-sm" href="users.php?edit=<?= (int)$u['id'] ?>">Sửa</a>
              <form method="post" class="inline-flex items-center gap-1" onsubmit="return confirmSubmit('Đặt lại mật khẩu cho người dùng này?')">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="password"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                <input type="password" name="password" minlength="6" required placeholder="Mật khẩu mới" class="input-x w-28">
                <button class="btn-ghost btn-sm">Đặt MK</button>
              </form>
              <?php if (!$isSelf): ?>
                <form method="post" class="inline">
                  <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                  <button class="btn-ghost btn-sm <?= $u['active'] ? 'text-amber-600' : 'text-emerald-600' ?>"><?= $u['active'] ? 'Tắt' : 'Bật' ?></button>
                </form>
                <form method="post" class="inline" onsubmit="return confirmSubmit('Xoá người dùng này?')">
                  <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                  <button class="btn-danger btn-sm">Xoá</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require 'partials/footer.php'; ?>