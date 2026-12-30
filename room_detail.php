<?php
require 'config.php';
require_admin();
$pdo = db();
$id = (int)($_GET['id'] ?? 0);
$room = getRoom($pdo, $id);
if (!$room) { flash('Không tìm thấy phòng.', 'error'); redirect('rooms.php'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $a = $_POST['action'] ?? '';
    if ($a === 'add_asset' || $a === 'update_asset') {
        $aname = trim((string)($_POST['name'] ?? ''));
        $aqty = (int)($_POST['quantity'] ?? 1);
        $ast  = trim((string)($_POST['status'] ?? '')) !== '' ? trim((string)$_POST['status']) : 'Đạt';
        if ($aname === '') {
            flash('Vui lòng nhập tên tài sản.', 'error');
        } else {
            if ($aqty < 1) $aqty = 1;
            if ($a === 'add_asset') {
                $pdo->prepare('INSERT INTO room_assets (room_id, name, quantity, status) VALUES (?,?,?,?)')
                    ->execute([$id, $aname, $aqty, $ast]);
                flash('Đã thêm tài sản "' . $aname . '".');
            } else {
                $aid = (int)($_POST['asset_id'] ?? 0);
                $st = $pdo->prepare('SELECT id FROM room_assets WHERE id = ? AND room_id = ?');
                $st->execute([$aid, $id]);
                if ($st->fetch()) {
                    $pdo->prepare('UPDATE room_assets SET name=?, quantity=?, status=? WHERE id=?')
                        ->execute([$aname, $aqty, $ast, $aid]);
                    flash('Đã cập nhật tài sản.');
                }
            }
        }
    } elseif ($a === 'delete_asset') {
        $aid = (int)($_POST['asset_id'] ?? 0);
        $pdo->prepare('DELETE FROM room_assets WHERE id = ? AND room_id = ?')->execute([$aid, $id]);
        flash('Đã xoá tài sản.');
    }
    redirect('room_detail.php?id=' . $id);
}

$assets = $pdo->prepare('SELECT * FROM room_assets WHERE room_id = ? ORDER BY name');
$assets->execute([$id]);
$assets = $assets->fetchAll();

$active = getActiveContractByRoom($pdo, $id);
$st = $pdo->prepare("SELECT c.*, u.full_name AS tenant_name FROM contracts c
                     JOIN users u ON u.id = c.tenant_id
                     WHERE c.room_id = ? AND c.status = 'ended' ORDER BY c.ended_at DESC, c.id DESC");
$st->execute([$id]);
$hist = $st->fetchAll();

$st = $pdo->prepare("SELECT i.*, u.full_name AS tenant_name FROM invoices i
                     JOIN contracts c ON c.id = i.contract_id
                     JOIN users u ON u.id = c.tenant_id
                     WHERE c.room_id = ? ORDER BY i.year DESC, i.month DESC, i.id DESC");
$st->execute([$id]);
$invs = $st->fetchAll();

$pageTitle = 'Phòng ' . $room['name'];
require 'partials/header.php';
?>

<a class="text-sm text-indigo-600 hover:underline" href="rooms.php">← Danh sách phòng</a>

<div class="mt-4 grid gap-5 lg:grid-cols-3">
  <div class="card overflow-hidden">
    <?php if ($room['image'] !== ''): ?>
      <img src="<?= e($room['image']) ?>" alt="" class="h-48 w-full object-cover">
    <?php else: ?>
      <div class="grid h-48 place-items-center bg-slate-100 text-5xl text-slate-300">🏠</div>
    <?php endif; ?>
    <div class="flex flex-wrap items-center gap-2 p-4">
      <?= $room['status'] === 'rented'
        ? '<span class="badge bg-indigo-100 text-indigo-700">Đang cho thuê</span>'
        : '<span class="badge bg-emerald-100 text-emerald-700">Đang trống</span>' ?>
      <div class="ml-auto flex gap-2">
        <a class="btn-ghost btn-sm" href="room_form.php?id=<?= $id ?>">✏️ Sửa phòng</a>
        <a class="btn-ghost btn-sm" href="meters.php">💡 Chỉ số</a>
      </div>
    </div>
  </div>
  <div class="card p-5 lg:col-span-2">
    <h1 class="text-xl font-bold text-slate-800">Phòng <?= e($room['name']) ?></h1>
    <div class="mt-3 grid gap-3 sm:grid-cols-2">
      <div class="rounded-lg bg-slate-50 p-3"><div class="text-xs font-semibold text-slate-400">Địa chỉ</div><div class="text-sm font-medium text-slate-700"><?= e($room['address']) ?: '—' ?></div></div>
      <div class="rounded-lg bg-slate-50 p-3"><div class="text-xs font-semibold text-slate-400">Diện tích</div><div class="text-sm font-medium text-slate-700"><?= number_format((float)$room['area'], 2, ',', '') ?> m²</div></div>
      <div class="rounded-lg bg-slate-50 p-3"><div class="text-xs font-semibold text-slate-400">Ngày tạo</div><div class="text-sm font-medium text-slate-700"><?= d($room['created_at']) ?></div></div>
      <?php if ($active): ?>
        <div class="rounded-lg bg-indigo-50 p-3">
          <div class="text-xs font-semibold text-indigo-400">ĐANG THUÊ</div>
          <div class="text-sm font-bold text-indigo-700"><?= e($active['tenant_name']) ?></div>
          <div class="text-xs text-indigo-500"><?= d($active['start_date']) ?> → <?= d($active['end_date']) ?> · <?= vnd($active['rent']) ?>/tháng</div>
        </div>
      <?php else: ?>
        <div class="rounded-lg bg-emerald-50 p-3"><div class="text-xs font-semibold text-emerald-400">TRẠNG THÁI</div><div class="text-sm font-medium text-emerald-700">Phòng trống, sẵn sàng cho thuê.</div></div>
      <?php endif; ?>
    </div>
    <?php if ($active): ?>
      <div class="mt-4 flex flex-wrap gap-2">
        <a class="btn-primary btn-sm" href="contract_form.php?id=<?= (int)$active['id'] ?>&action=extend">⏩ Gia hạn hợp đồng</a>
        <a class="btn-ghost btn-sm" href="contracts.php">Xem hợp đồng</a>
        <a class="btn-ghost btn-sm" href="invoices.php">Xem hoá đơn</a>
      </div>
    <?php else: ?>
      <div class="mt-4"><a class="btn-primary btn-sm" href="contract_form.php">📝 Tạo hợp đồng thuê</a></div>
    <?php endif; ?>
  </div>
</div>

<div class="card mt-5 p-5" id="asset_form">
  <h2 class="font-bold text-slate-800">🛠️ Tài sản trong phòng (<?= count($assets) ?>)</h2>
  <form method="post" class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-5 lg:items-end">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="add_asset">
    <input type="hidden" name="asset_id" id="asset_id" value="">
    <div><label class="label">Tên tài sản</label><input name="name" id="asset_name" required class="input" placeholder="VD: Điều hoà 1HP"></div>
    <div><label class="label">Số lượng</label><input type="number" name="quantity" id="asset_qty" min="1" value="1" class="input"></div>
    <div><label class="label">Tình trạng</label><input name="status" id="asset_status" value="Đạt" class="input" placeholder="Đạt / Hỏng / Đang sửa"></div>
    <div class="flex gap-2">
      <button class="btn-primary" id="asset_submit">➕ Thêm</button>
      <button type="button" class="btn-ghost" onclick="resetAssetForm()">Huỷ</button>
    </div>
  </form>
  <div class="mt-4 overflow-x-auto">
    <table class="min-w-full">
      <thead><tr><th class="th">Tên tài sản</th><th class="th">Số lượng</th><th class="th">Tình trạng</th><th class="th"></th></tr></thead>
      <tbody>
        <?php if (!$assets): ?><tr><td class="td text-slate-400" colspan="4">Chưa có tài sản nào.</td></tr><?php endif; ?>
        <?php foreach ($assets as $a): ?>
          <tr class="hover:bg-slate-50">
            <td class="td font-medium"><?= e($a['name']) ?></td>
            <td class="td"><?= (int)$a['quantity'] ?></td>
            <td class="td"><span class="badge bg-slate-100 text-slate-600"><?= e($a['status']) ?></span></td>
            <td class="td whitespace-nowrap text-right">
              <button class="btn-ghost btn-sm" type="button"
                data-id="<?= (int)$a['id'] ?>" data-name="<?= e($a['name']) ?>" data-qty="<?= (int)$a['quantity'] ?>" data-status="<?= e($a['status']) ?>"
                onclick="editAsset(this)">Sửa</button>
              <form method="post" class="inline" onsubmit="return confirmSubmit('Xoá tài sản này?')">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete_asset">
                <input type="hidden" name="asset_id" value="<?= (int)$a['id'] ?>">
                <button class="btn-danger btn-sm">Xoá</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="mt-5 grid gap-5 lg:grid-cols-2">
  <div class="card p-5">
    <h2 class="font-bold text-slate-800">📝 Lịch sử hợp đồng đã kết thúc</h2>
    <div class="mt-3 space-y-2">
      <?php if (!$hist): ?><p class="text-sm text-slate-400">Chưa có hợp đồng nào kết thúc.</p><?php endif; ?>
      <?php foreach ($hist as $h): ?>
        <div class="flex flex-wrap items-center gap-2 rounded-lg border border-slate-200 p-3">
          <div>
            <div class="text-sm font-semibold text-slate-700"><?= e($h['contract_name']) ?></div>
            <div class="text-xs text-slate-400"><?= e($h['tenant_name']) ?> · <?= d($h['start_date']) ?> → <?= d($h['end_date']) ?> · Chốt ngày <?= d($h['ended_at']) ?></div>
          </div>
          <a class="btn-ghost btn-sm ml-auto" href="contract_form.php?id=<?= (int)$h['id'] ?>&action=extend">Gia hạn</a>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="card overflow-hidden">
    <div class="border-b border-slate-100 px-4 py-3 text-sm font-bold text-slate-700">🧾 Hoá đơn của phòng</div>
    <div class="overflow-x-auto">
      <table class="min-w-full">
        <thead><tr><th class="th">Hoá đơn</th><th class="th">Tháng</th><th class="th">Tổng</th><th class="th">TT</th><th class="th"></th></tr></thead>
        <tbody>
          <?php if (!$invs): ?><tr><td class="td text-slate-400" colspan="5">Chưa có hoá đơn.</td></tr><?php endif; ?>
          <?php foreach ($invs as $i): ?>
            <tr class="hover:bg-slate-50">
              <td class="td"><?= e($i['tenant_name']) ?></td>
              <td class="td"><?= (int)$i['month'] ?>/<?= (int)$i['year'] ?></td>
              <td class="td font-semibold"><?= vnd($i['total']) ?></td>
              <td class="td"><?= $i['paid'] ? '<span class="badge bg-emerald-100 text-emerald-700">Đã TT</span>' : '<span class="badge bg-amber-100 text-amber-700">Chưa TT</span>' ?></td>
              <td class="td text-right"><a class="btn-ghost btn-sm" href="invoice_print.php?id=<?= (int)$i['id'] ?>">In</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
function editAsset(btn) {
  document.getElementById('asset_name').value = btn.dataset.name;
  document.getElementById('asset_qty').value = btn.dataset.qty;
  document.getElementById('asset_status').value = btn.dataset.status;
  document.getElementById('asset_id').value = btn.dataset.id;
  document.querySelector('#asset_form [name=action]').value = 'update_asset';
  document.getElementById('asset_submit').textContent = '💾 Cập nhật';
  document.getElementById('asset_form').scrollIntoView({ behavior: 'smooth', block: 'center' });
  document.getElementById('asset_name').focus();
}
function resetAssetForm() {
  document.getElementById('asset_name').value = '';
  document.getElementById('asset_qty').value = '1';
  document.getElementById('asset_status').value = 'Đạt';
  document.getElementById('asset_id').value = '';
  document.querySelector('#asset_form [name=action]').value = 'add_asset';
  document.getElementById('asset_submit').textContent = '➕ Thêm';
}
</script>
<?php require 'partials/footer.php'; ?>