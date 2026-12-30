<?php
require 'config.php';
require_admin();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $a = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    if ($a === 'end') {
        $c = getContract($pdo, $id);
        if ($c && $c['status'] === 'active') {
            $pdo->prepare("UPDATE contracts SET status='ended', ended_at=CURDATE() WHERE id=?")->execute([$id]);
            sync_room_status($pdo, (int)$c['room_id']);
            flash('Đã kết thúc hợp đồng "' . $c['contract_name'] . '" và chốt vào ngày hôm nay.');
        }
    } elseif ($a === 'delete') {
        $c = getContract($pdo, $id);
        if ($c) {
            $pdo->prepare('DELETE FROM contracts WHERE id=?')->execute([$id]);
            sync_room_status($pdo, (int)$c['room_id']);
            flash('Đã xoá hợp đồng (kèm hoá đơn liên quan).');
        }
    }
    redirect('contracts.php');
}

$tab = ($_GET['tab'] ?? 'active');
if (!in_array($tab, ['active', 'ended'], true)) $tab = 'active';
$st = $pdo->prepare("SELECT c.*, r.name AS room_name, u.full_name AS tenant_name
                     FROM contracts c
                     JOIN rooms r ON r.id = c.room_id
                     JOIN users u ON u.id = c.tenant_id
                     WHERE c.status = ?
                     ORDER BY c.end_date DESC, c.id DESC");
$st->execute([$tab]);
$contracts = $st->fetchAll();
$cntA = (int)$pdo->query("SELECT COUNT(*) FROM contracts WHERE status='active'")->fetchColumn();
$cntE = (int)$pdo->query("SELECT COUNT(*) FROM contracts WHERE status='ended'")->fetchColumn();
$pageTitle = 'Hợp đồng thuê';
require 'partials/header.php';
?>

<div class="mb-5 flex flex-wrap items-center justify-between gap-3">
  <div class="flex gap-2">
    <a href="contracts.php?tab=active" class="rounded-full px-4 py-1.5 text-sm font-semibold <?= $tab === 'active' ? 'bg-indigo-600 text-white' : 'bg-white border border-slate-300 text-slate-600 hover:bg-slate-50' ?>">Đang hoạt động (<?= $cntA ?>)</a>
    <a href="contracts.php?tab=ended" class="rounded-full px-4 py-1.5 text-sm font-semibold <?= $tab === 'ended' ? 'bg-indigo-600 text-white' : 'bg-white border border-slate-300 text-slate-600 hover:bg-slate-50' ?>">Đã kết thúc – lưu trữ (<?= $cntE ?>)</a>
  </div>
  <a class="btn-primary" href="contract_form.php">＋ Tạo hợp đồng</a>
</div>
<?php if ($tab === 'ended'): ?>
  <div class="mb-4 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-xs text-slate-500">🔒 Hợp đồng đã kết thúc được <b>chốt và lưu lại theo thời gian kết thúc</b> (không chỉnh sửa), chỉ có thể gia hạn hoặc xoá.</div>
<?php endif; ?>

<div class="card overflow-hidden">
  <div class="overflow-x-auto">
    <table class="min-w-full">
      <thead>
        <tr>
          <th class="th">Hợp đồng</th><th class="th">Phòng</th><th class="th">Người thuê</th>
          <th class="th">Thời gian thuê</th><th class="th">Tiền thuê</th><th class="th">Trạng thái</th><th class="th"></th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$contracts): ?>
          <tr><td class="td text-slate-400" colspan="7">Chưa có hợp đồng nào.</td></tr>
        <?php endif; ?>
        <?php foreach ($contracts as $c): ?>
          <tr class="hover:bg-slate-50">
            <td class="td font-semibold text-slate-800"><?= e($c['contract_name']) ?></td>
            <td class="td"><?= e($c['room_name']) ?></td>
            <td class="td"><?= e($c['tenant_name']) ?></td>
            <td class="td whitespace-nowrap"><?= d($c['start_date']) ?> <span class="text-slate-400">→</span> <?= d($c['end_date']) ?></td>
            <td class="td font-medium"><?= vnd($c['rent']) ?>/tháng</td>
            <td class="td">
              <?php if ($c['status'] === 'active'): ?>
                <span class="badge bg-emerald-100 text-emerald-700">Đang hoạt động</span>
              <?php else: ?>
                <span class="badge bg-slate-200 text-slate-500">Đã kết thúc · <?= d($c['ended_at']) ?></span>
              <?php endif; ?>
            </td>
            <td class="td whitespace-nowrap text-right">
              <?php if ($c['status'] === 'active'): ?>
                <a class="btn-ghost btn-sm" href="contract_form.php?id=<?= (int)$c['id'] ?>">Sửa</a>
                <form method="post" class="inline" onsubmit="return confirmSubmit('Kết thúc hợp đồng? Phòng sẽ chuyển về trạng thái trống.')">
                  <?= csrf_field() ?><input type="hidden" name="action" value="end"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                  <button class="btn-ghost btn-sm text-amber-600">Kết thúc</button>
                </form>
              <?php endif; ?>
              <a class="btn-ghost btn-sm text-indigo-600" href="contract_form.php?id=<?= (int)$c['id'] ?>&action=extend">⏩ Gia hạn</a>
              <form method="post" class="inline" onsubmit="return confirmSubmit('Xoá hợp đồng này? Toàn bộ hoá đơn của hợp đồng cũng sẽ bị xoá.')">
                <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                <button class="btn-danger btn-sm">Xoá</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require 'partials/footer.php'; ?>