<?php
declare(strict_types=1);
if (session_status() === PHP_SESSION_NONE) session_start();

/* ============ CẤU HÌNH CƠ SỞ DỮ LIỆU ============ */
define('DB_HOST', 'localhost');
define('DB_NAME', 'phongtro_db');
define('DB_USER', 'root');
define('DB_PASS', '');
define('APP_NAME', 'Phòng Trọ Pro');

function db()
{
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER, DB_PASS,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
                ]
            );
        } catch (PDOException $e) {
            http_response_code(500);
            echo '<!DOCTYPE html><html lang="vi"><head><meta charset="utf-8"><title>Lỗi CSDL</title></head>
            <body style="font-family:system-ui;background:#f8fafc;display:grid;place-items:center;min-height:100vh;margin:0">
            <div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:32px;max-width:500px;text-align:center">
              <h2 style="color:#e11d48;margin-top:0">Không thể kết nối Cơ sở dữ liệu</h2>
              <p style="color:#64748b;font-size:14px;">' . htmlspecialchars($e->getMessage()) . '</p>
              <p style="color:#334155;font-size:13px;">Hãy kiểm tra lại tên CSDL, username hoặc password trong file <b>config.php</b>.</p>
            </div></body></html>';
            exit;
        }
    }
    return $pdo;
}

/* Tự khởi tạo Admin mặc định nếu bảng users trống (An toàn tuyệt đối) */
try {
    $pdo = db();
    $chk = $pdo->query("SHOW TABLES LIKE 'users'")->fetch();
    if ($chk) {
        $cnt = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        if ($cnt === 0) {
            $st = $pdo->prepare("INSERT INTO users (username, password_hash, full_name, role, active)
                                VALUES ('admin', ?, 'Quản trị viên', 'admin', 1)");
            $st->execute([password_hash('admin123', PASSWORD_DEFAULT)]);
        }
    }
    $chkSet = $pdo->query("SHOW TABLES LIKE 'meter_settings'")->fetch();
    if ($chkSet) {
        $pdo->exec("INSERT IGNORE INTO meter_settings (id, electric_price, water_limit, water_price1, water_price2)
                    VALUES (1, 3500, 5, 16000, 27000)");
    }
} catch (Exception $e) {
    // Bỏ qua lỗi khởi tạo ngầm để không bao giờ làm sập trang
}

/* ------------------- HELPERS & CÁC HÀM XỬ LÝ ------------------- */
function e($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function redirect($url) { header('Location: ' . $url); exit; }

function vnd($n) { return number_format((float)$n, 0, '.', '') . ' ₫'; }
function money_fmt($n) { return number_format((float)$n, 0, '.', ''); }
function num1($n) { return number_format((float)$n, 1, ',', ''); }
function num4($n) { return number_format((float)$n, 4, ',', ''); }
function d($s) { $s = (string)$s; return ($s && $s !== '0000-00-00') ? date('d/m/Y', strtotime($s)) : '—'; }

function parse_money($v)
{
    $v = trim((string)$v);
    $v = str_replace(['.', ' ', "\u{00A0}"], '', $v);
    if (strpos($v, ',') !== false) $v = str_replace(',', '.', $v);
    return (float)$v;
}
function parse_num($v)
{
    $v = trim((string)$v);
    if (strpos($v, ',') !== false && strpos($v, '.') === false) $v = str_replace(',', '.', $v);
    return (float)$v;
}

function flash($msg = null, $type = 'success')
{
    if ($msg !== null) { $_SESSION['flash'] = [$msg, $type]; return; }
    if (isset($_SESSION['flash'])) { $f = $_SESSION['flash']; unset($_SESSION['flash']); return $f; }
    return null;
}
function csrf_field()
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}
function check_csrf()
{
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
        flash('Phiên làm việc hết hạn, vui lòng đăng nhập lại.', 'error');
        redirect('index.php');
    }
}
function require_login() { if (!isset($_SESSION['u'])) redirect('login.php'); }
function require_admin() { require_login(); if ($_SESSION['u']['role'] !== 'admin') redirect('dashboard.php'); }
function is_admin() { return isset($_SESSION['u']) && $_SESSION['u']['role'] === 'admin'; }

function prev_month($m = null, $y = null)
{
    if ($m === null) { $m = (int)date('n'); $y = (int)date('Y'); }
    $m = (int)$m;
    if (--$m < 1) { $m = 12; $y = (int)$y - 1; }
    return [$m, (int)$y];
}
function month_range($m, $y)
{
    $first = sprintf('%04d-%02d-01', $y, $m);
    return [$first, date('Y-m-t', strtotime($first))];
}
function valid_date($d) { return (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d) && strtotime((string)$d) !== false; }

function get_settings(PDO $pdo)
{
    try {
        $st = $pdo->query('SELECT * FROM meter_settings WHERE id = 1');
        $s = $st->fetch();
        if ($s) return $s;
    } catch (Exception $e) {}
    return ['electric_price' => 3500, 'water_limit' => 5, 'water_price1' => 16000, 'water_price2' => 27000];
}

function calc_water_amount($usage, $limit, $p1, $p2)
{
    $usage = max(0, (float)$usage);
    $limit = max(0, (float)$limit);
    $base  = min($usage, $limit);
    $extra = $usage - $base;
    return ['base' => $base, 'extra' => $extra, 'amount' => (float)round($base * $p1 + $extra * $p2)];
}

function meter_usage(PDO $pdo, $roomId, $type, $m, $y)
{
    try {
        $st = $pdo->prepare('SELECT `usage` FROM meters WHERE room_id = ? AND type = ? AND month = ? AND year = ?');
        $st->execute([$roomId, $type, $m, $y]);
        $v = $st->fetchColumn();
        return $v === false ? 0.0 : (float)$v;
    } catch (Exception $e) {
        return 0.0;
    }
}

function sync_room_status(PDO $pdo, $roomId)
{
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM contracts WHERE room_id = ? AND status = 'active'");
        $st->execute([$roomId]);
        $pdo->prepare('UPDATE rooms SET status = ? WHERE id = ?')
            ->execute([(int)$st->fetchColumn() > 0 ? 'rented' : 'empty', $roomId]);
    } catch (Exception $e) {}
}

function getUser(PDO $pdo, $id)
{
    $st = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([(int)$id]);
    $u = $st->fetch();
    return $u ?: null;
}
function getRoom(PDO $pdo, $id)
{
    $st = $pdo->prepare('SELECT * FROM rooms WHERE id = ?');
    $st->execute([(int)$id]);
    $r = $st->fetch();
    return $r ?: null;
}
function getContract(PDO $pdo, $id)
{
    $st = $pdo->prepare('SELECT * FROM contracts WHERE id = ?');
    $st->execute([(int)$id]);
    $c = $st->fetch();
    return $c ?: null;
}
function getActiveContractByRoom(PDO $pdo, $roomId)
{
    $st = $pdo->prepare("SELECT c.*, u.full_name AS tenant_name FROM contracts c
                         JOIN users u ON u.id = c.tenant_id
                         WHERE c.room_id = ? AND c.status = 'active' LIMIT 1");
    $st->execute([$roomId]);
    $c = $st->fetch();
    return $c ?: null;
}