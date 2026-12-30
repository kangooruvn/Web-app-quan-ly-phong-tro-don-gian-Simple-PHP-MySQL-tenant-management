<?php
/* Trình cài đặt tự động: tạo CSDL + bảng + tài khoản admin mặc định */
$errors  = [];
$success = false;
$info = ['host' => 'localhost', 'name' => 'phongtro_db', 'user' => 'root', 'pass' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($info as $k => $v) { $info[$k] = trim((string)($_POST[$k] ?? $v)); }
    try {
        $pdo = new PDO('mysql:host=' . $info['host'] . ';charset=utf8mb4', $info['user'], $info['pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . $info['name'] . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $pdo->exec('USE `' . $info['name'] . '`');
        $sql = file_get_contents(__DIR__ . '/database.sql');
        foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) as $stmt) {
            $stmt = trim(preg_replace('/^\s*--.*$/m', '', $stmt));
            if ($stmt !== '') $pdo->exec($stmt);
        }
        $st = $pdo->query('SELECT COUNT(*) FROM users');
        if ((int)$st->fetchColumn() === 0) {
            $ins = $pdo->prepare("INSERT INTO users (username, password_hash, full_name, role, active)
                                  VALUES ('admin', ?, 'Quản trị viên', 'admin', 1)");
            $ins->execute([password_hash('admin123', PASSWORD_DEFAULT)]);
        }
        $success = true;
    } catch (PDOException $e) {
        $errors[] = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Cài đặt – Quản lý phòng trọ</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gradient-to-br from-indigo-50 via-white to-emerald-50 min-h-screen grid place-items-center p-4">
<div class="w-full max-w-lg">
  <div class="text-center mb-6">
    <div class="mx-auto grid h-14 w-14 place-items-center rounded-2xl bg-indigo-600 text-2xl text-white shadow-lg">🗄️</div>
    <h1 class="mt-3 text-2xl font-bold text-slate-800">Cài đặt cơ sở dữ liệu</h1>
    <p class="text-sm text-slate-500">Tự tạo CSDL, bảng và tài khoản admin mặc định</p>
  </div>
  <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    <?php if ($success): ?>
      <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-700 mb-4">
        ✅ Cài đặt thành công!
      </div>
      <p class="text-sm text-slate-600 mb-3">Nếu bạn dùng tên CSDL/tài khoản khác với mặc định, hãy cập nhật <b>config.php</b>:</p>
      <pre class="overflow-x-auto rounded-lg bg-slate-900 p-3 text-xs text-emerald-300">define('DB_HOST', '<?= htmlspecialchars($info['host']) ?>');
define('DB_NAME', '<?= htmlspecialchars($info['name']) ?>');
define('DB_USER', '<?= htmlspecialchars($info['user']) ?>');
define('DB_PASS', '<?= htmlspecialchars($info['pass']) ?>');</pre>
      <div class="mt-4 flex items-center justify-between gap-3">
        <p class="text-xs text-amber-600">⚠️ Nên xoá file install.php sau khi cài xong.</p>
        <a href="index.php" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Đăng nhập →</a>
      </div>
      <p class="mt-3 text-xs text-slate-400">Tài khoản mặc định: <b>admin</b> / <b>admin123</b> — hãy đổi mật khẩu ngay sau khi đăng nhập.</p>
    <?php else: ?>
      <?php if ($errors): ?>
        <div class="mb-4 rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-700">
          ❌ Lỗi: <?= htmlspecialchars($errors[0]) ?>
        </div>
      <?php endif; ?>
      <form method="post" class="grid gap-4 sm:grid-cols-2">
        <div><label class="mb-1 block text-xs font-semibold text-slate-600">Host</label>
          <input name="host" value="<?= htmlspecialchars($info['host']) ?>" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
        <div><label class="mb-1 block text-xs font-semibold text-slate-600">Tên CSDL</label>
          <input name="name" value="<?= htmlspecialchars($info['name']) ?>" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
        <div><label class="mb-1 block text-xs font-semibold text-slate-600">User MySQL</label>
          <input name="user" value="<?= htmlspecialchars($info['user']) ?>" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
        <div><label class="mb-1 block text-xs font-semibold text-slate-600">Mật khẩu MySQL</label>
          <input name="pass" value="<?= htmlspecialchars($info['pass']) ?>" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
        <div class="sm:col-span-2"><button class="w-full rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">⚡ Cài đặt ngay</button></div>
      </form>
    <?php endif; ?>
  </div>
</div>
</body>
</html>