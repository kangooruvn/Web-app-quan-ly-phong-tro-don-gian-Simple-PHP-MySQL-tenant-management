<?php
require 'config.php';
require_login();
$pdo = db();
$isAdmin = is_admin();
list($m, $y) = prev_month();

if ($isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $a = $_POST['action'] ?? '';
    $iid = (int)($_POST['id'] ?? 0);
    $st = $pdo->prepare('SELECT month, year FROM invoices WHERE id=?');
    $st->execute([$iid]);
    $row = $st->fetch();
    if (!$row) {
        flash('Không tìm thấy hoá đơn.', 'error');
    } elseif ((int)$row['month'] !== (int)$m || (int)$row['year'] !== (int)$y) {
        flash('Chỉ được thao tác hoá đơn của tháng liền trước (tháng ' . $m . '/' . $y . ').', 'error');
    } elseif ($a === 'toggle_paid') {
        $pdo->prepare('UPDATE invoices SET paid = 1 - paid WHERE id=?')->execute([$iid]);
        flash('Đã đổi trạng thái thanh toán.');
    } elseif ($a === 'delete') {
        $pdo->prepare('DELETE FROM invoices WHERE id=?')->execute([$iid]);
        flash('Đã xoá hoá đơn.');
    }
    redirect('invoices.php');
}

$where = '';
$params = [];
if (!$isAdmin) { $where = 'WHERE u.id = ?'; $params[] = (int)$_SESSION['u']['id']; }
if (isset($_GET['m'], $_GET['y'])) {
    $fm = (int)$_GET['m']; $fy = (int)$_GET['y'];
    if ($fm >= 1 && $fm <= 12) {
        $where .= ($where !== '' ? ' AND ' : ' WHERE ') . 'i.month = ? AND i.year = ?';
        $params[] = $fm; $params[] = $fy;
    }
}
$st = $pdo->prepare("SELECT i.*, c.contract_name, c.tenant_id, r.name AS room_name, u.full_name AS tenant_name
                     FROM invoices i
                     JOIN contracts c ON c.id = i.contract_id
                     JOIN rooms r ON r.id = c.room_id
                     JOIN users u ON u.id = c.tenant_id
                     $where
                     ORDER BY i.year DESC, i.month DESC, i.id DESC");
$st->execute($params);
$invs = $st->fetchAll();

$sw = 'WHERE month = ? AND year = ?' . (!$isAdmin ? ' AND ' . 'false' : '');
$st = $pdo->prepare("SELECT COUNT(*) AS cnt,
                 COALESCE(SUM(CASE WHEN paid=1 THEN total ELSE 0 END),0) AS paid_sum,
                 COALESCE(SUM(CASE WHEN paid=0 THEN total ELSE 0 END),0) AS due_sum
                 FROM invoices i
                 JOIN contracts c ON c.id = i.contract_id
                 JOIN users u ON u.id = c.tenant_id
                 WHERE month = ? AND year = ?" . (!$isAdmin ? ' AND u.id = ?' : ''));
$st->execute($isAdmin ? [$m, $y] : [$m, $y, (int)$_SESSION['u']['id']]);
$sum = $st->fetch();

$quick = [];
if ($isAdmin) {
    list($first, $last) = month_range($m, $y);
    $st = $pdo->prepare("SELECT c.*, r.name AS room_name, u.full_name AS tenant_name
                         FROM contracts c
                         JOIN rooms r ON r.id = c.room_id
                         JOIN users u ON u.id = c.tenant_id
                         WHERE c.start_date <= ? AND c.end_date >= ?
                           AND NOT EXISTS (SELECT 1 FROM invoices i WHERE i.contract_id = c.id AND i.month = ? AND i.year = ?)
                         ORDER BY r.name");
    $st->execute([$last, $first, $m, $y]);
    $quick = $st->fetchAll();
}
$years = range((int)date('Y') - 2, (int)date('Y') + 1);
$pageTitle = $isAdmin ? 'Hoá đơn' : 'Hoá đơn của tôi';
require 'partials/header.php';
?>

<div class="mb-5 flex flex-wrap items-center justify-between gap-3">
  <div>
    <h1 class="text-xl font-bold text-slate-800"><?= $isAdmin ? '🧾 Hoá đơn theo tháng' : '🧾 Hoá đơn của tôi' ?></h1>
    <?php if ($isAdmin): ?>
      <p class="text-sm text-slate-500">Chỉ tạo / sửa / xoá hoá đơn cho <b>tháng liền trước</b>: <b>tháng <?= $m ?>/<?= $y ?></b></p>
    <?php endif; ?>
  </div>
  <?php if ($isAdmin): ?>
    <a class="btn-primary" href="invoice_form.php">＋ Tạo hoá đơn tháng <?= $m ?>/<?= $y ?></a>
  <?php endif; ?>
</div>

<div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
  <div class="card p-4"><div class="text-xs font-semibold text-slate-500">Số hoá đơn tháng <?= $m ?>/<?= $y ?></div><div class="mt-1 text-lg font-bold"><?= (int)$sum['cnt'] ?></div></div>
  <div class="card p-4"><div class="text-xs font-semibold text-slate-500">Đã thu (đã thanh toán)</div><div class="mt-1 text-lg font-bold text-emerald-600"><?= vnd($sum['paid_sum']) ?></div></div>
  <div class="card p-4"><div class="text-xs font-semibold text-slate-500">Còn phải thu</div><div class="mt-1 text-lg font-bold text-amber-600"><?= vnd($sum['due_sum']) ?></div></div>
</div>

<?php if ($isAdmin && $quick): ?>
  <div class="card mt-4 p-4">
    <div class="mb-2 text-sm font-bold text-slate-700">Tạo nhanh hoá đơn tháng <?= $m ?>/<?= $y ?> (phòng đang thuê, chưa có hoá đơn):</div>
    <div class="flex flex-wrap gap-2">
      <?php foreach ($quick as $q): ?>
        <a class="badge bg-emerald-100 text-emerald-700 hover:bg-emerald-200" href="invoice_form.php?cid=<?= (int)$q['id'] ?>">＋ <?= e($q['room_name']) ?> – <?= e($q['tenant_name']) ?></a>
      <?php endforeach; ?>
    </div>
  </div>
<?php endif; ?>

<form method="get" class="mt-4 flex items-center gap-2">
  <span class="text-xs font-semibold text-slate-500">Lọc theo tháng:</span>
  <select name="m" class="input-x w-24" onchange="this.form.submit()">
    <?php for ($mm = 1; $mm <= 12; $mm++): ?><option value="<?= $mm ?>" <?= (!isset($_GET['m']) || (int)$_GET['m'] === $mm) ? 'selected' : '' ?>>Tháng <?= $mm ?></option><?php endfor; ?>
  </select>
  <select name="y" class="input-x w-24" onchange="this.form.submit()">
    <?php foreach ($years as $yy): ?><option value="<?= $yy ?>" <?= (!isset($_GET['y']) || (int)$_GET['y'] === $yy) ? 'selected' : '' ?>><?= $yy ?></option><?php endforeach; ?>
  </select>
</form>

<div class="card mt-4 overflow-hidden">
  <div class="overflow-x-auto">
    <table class="min-w-full">
      <thead>
        <tr>
          <th class="th">Hoá đơn</th><th class="th">Phòng – Người thuê</th><th class="th">Tháng</th>
          <th class="th">Tiền thuê</th><th class="th">Điện</th><th class="th">Nước</th>
          <th class="th">Tổng thu</th><th class="th">Thanh toán</th><th class="th"></th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$invs): ?>
          <tr><td class="td text-slate-400" colspan="9">Chưa có hoá đơn nào.</td></tr>
        <?php endif; ?>
        <?php foreach ($invs as $i):
            $canManage = $isAdmin && (int)$i['month'] === (int)$m && (int)$i['year'] === (int)$y;
        ?>
          <tr class="hover:bg-slate-50">
            <td class="td font-medium"><?= e($i['invoice_name']) ?></td>
            <td class="td"><?= e($i['room_name']) ?> – <?= e($i['tenant_name']) ?></td>
            <td class="td whitespace-nowrap"><b><?= (int)$i['month'] ?>/<?= (int)$i['year'] ?></b></td>
            <td class="td"><?= vnd($i['rent']) ?></td>
            <td class="td"><span class="text-xs text-slate-400"><?= num1($i['electric_usage']) ?> kWh</span><br><?= vnd($i['electric_amount']) ?></td>
            <td class="td"><span class="text-xs text-slate-400"><?= num4($i['water_usage']) ?> khối</span><br><?= vnd($i['water_amount']) ?></td>
            <td class="td font-bold text-indigo-700"><?= vnd($i['total']) ?></td>
            <td class="td"><?= $i['paid'] ? '<span class="badge bg-emerald-100 text-emerald-700">Đã thanh toán</span>' : '<span class="badge bg-amber-100 text-amber-700">Chưa thanh toán</span>' ?></td>
            <td class="td whitespace-nowrap text-right">
              <a class="btn-ghost btn-sm" href="invoice_print.php?id=<?= (int)$i['id'] ?>">In</a>
              <?php if ($canManage): ?>
                <a class="btn-ghost btn-sm" href="invoice_form.php?id=<?= (int)$i['id'] ?>">Sửa</a>
                <form method="post" class="inline">
                  <?= csrf_field() ?><input type="hidden" name="action" value="toggle_paid"><input type="hidden" name="id" value="<?= (int)$i['id'] ?>">
                  <button class="btn-ghost btn-sm <?= $i['paid'] ? 'text-amber-600' : 'text-emerald-600' ?>"><?= $i['paid'] ? '→ Chưa TT' : '→ Đã TT' ?></button>
                </form>
                <form method="post" class="inline" onsubmit="return confirmSubmit('Xoá hoá đơn này?')">
                  <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$i['id'] ?>">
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