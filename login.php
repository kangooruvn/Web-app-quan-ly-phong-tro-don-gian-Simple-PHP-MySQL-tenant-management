<?php
// login.php - Trang đăng nhập độc lập, không lỗi
declare(strict_types=1);
if (session_status() === PHP_SESSION_NONE) session_start();

// Kết nối database trực tiếp
$host = 'localhost';
$db   = 'phongtro_db';
$user = 'root';
$pass = '';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    
    try {
        $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]);
        
        $st = $pdo->prepare('SELECT * FROM users WHERE username = ? AND active = 1');
        $st->execute([$username]);
        $row = $st->fetch();
        
        if ($row && password_verify($password, $row['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['u'] = [
                'id' => (int)$row['id'], 
                'role' => $row['role'], 
                'name' => $row['full_name'], 
                'username' => $row['username']
            ];
            header('Location: dashboard.php');
            exit;
        } else {
            $error = 'Sai tên đăng nhập hoặc mật khẩu, hoặc tài khoản bị khóa!';
        }
    } catch (Exception $e) {
        $error = 'Lỗi CSDL: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Đăng nhập – Quản lý phòng trọ</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-100 grid min-h-screen place-items-center p-4">
<div class="w-full max-w-md bg-white rounded-xl border border-slate-200 p-6 shadow-sm">
  <div class="text-center mb-6">
    <div class="mx-auto grid h-12 w-12 place-items-center rounded-xl bg-indigo-600 text-xl text-white">🏠</div>
    <h1 class="mt-2 text-xl font-bold text-slate-800">Phòng Trọ Pro</h1>
    <p class="text-xs text-slate-500">Đăng nhập hệ thống quản lý</p>
  </div>
  <?php if ($error): ?>
    <div class="mb-4 rounded-lg bg-rose-50 border border-rose-200 p-3 text-xs text-rose-700"><?= htmlspecialchars($error) ?></div>
  <?php endif; ?>
  <form method="post" class="space-y-4">
    <div>
      <label class="block text-xs font-semibold text-slate-600 mb-1">Tên đăng nhập</label>
      <input name="username" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:border-indigo-500" value="admin">
    </div>
    <div>
      <label class="block text-xs font-semibold text-slate-600 mb-1">Mật khẩu</label>
      <input type="password" name="password" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:border-indigo-500" value="admin123">
    </div>
    <button class="w-full rounded-lg bg-indigo-600 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">Đăng nhập</button>
  </form>
  <p class="mt-4 text-center text-[11px] text-slate-400">Mặc định: <b>admin</b> / <b>admin123</b></p>
</div>
</body>
</html>