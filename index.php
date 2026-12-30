<?php
// ... các dòng code cũ bên dưới giữ nguyên ...
require 'config.php';
if (isset($_SESSION['u'])) redirect('dashboard.php');
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $st = db()->prepare('SELECT * FROM users WHERE username = ? AND active = 1');
    $st->execute([$username]);
    $row = $st->fetch();
    if ($row && password_verify($password, $row['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['u'] = ['id' => (int)$row['id'], 'role' => $row['role'], 'name' => $row['full_name'], 'username' => $row['username']];
        redirect('dashboard.php');
    }
    $error = 'Sai tên đăng nhập hoặc mật khẩu, hoặc tài khoản đã bị khoá.';
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Đăng nhập – <?= e(APP_NAME) ?></title>
<script src="https://cdn.tailwindcss.com"></script>
<style type="text/tailwindcss">
  .input { @apply w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-200; }
  .label { @apply mb-1 block text-xs font-semibold text-slate-600; }
</style>
</head>
<body class="bg-gradient-to-br from-indigo-50 via-white to-emerald-50 grid min-h-screen place-items-center p-4">
<div class="w-full max-w-md">
  <div class="mb-6 text-center">
    <div class="mx-auto grid h-14 w-14 place-items-center rounded-2xl bg-indigo-600 text-2xl text-white shadow-lg">🏠</div>
    <h1 class="mt-3 text-2xl font-bold text-slate-800"><?= e(APP_NAME) ?></h1>
    <p class="text-sm text-slate-500">Phần mềm quản lý phòng trọ cho thuê</p>
  </div>
  <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    <h2 class="mb-4 font-bold text-slate-800">Đăng nhập</h2>
    <?php if ($error): ?>
      <div class="mb-4 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700"><?= e($error) ?></div>
    <?php endif; ?>
    <form method="post" class="space-y-4">
      <?= csrf_field() ?>
      <div><label class="label">Tên đăng nhập</label>
        <input name="username" required autofocus class="input" placeholder="VD: admin"></div>
      <div><label class="label">Mật khẩu</label>
        <input type="password" name="password" required class="input" placeholder="••••••"></div>
      <button class="w-full rounded-lg bg-indigo-600 py-2.5 text-sm font-semibold text-white transition hover:bg-indigo-700">Đăng nhập</button>
    </form>
    <p class="mt-4 text-center text-xs text-slate-400">Mặc định: <b>admin</b> / <b>admin123</b> — hãy đổi sau khi đăng nhập.<br>Người thuê (Tenant) chỉ đăng nhập được sau khi Admin tạo tài khoản.</p>
  </div>
</div>
</body>
</html>