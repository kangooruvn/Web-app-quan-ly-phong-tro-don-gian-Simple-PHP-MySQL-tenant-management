<?php
require 'config.php';
require_admin();
$pdo = db();
$id = (int)($_GET['id'] ?? 0);
$mode = 'create';
$c = null;
if ($id) {
    $c = getContract($pdo, $id);
    if (!$c) { flash('Không tìm thấy hợp đồng.', 'error'); redirect('contracts.php'); }
    $mode = ($_GET['action'] === 'extend') ? 'extend' : 'edit';
}

$tenants = $pdo->query("SELECT id, full_name FROM users WHERE role='tenant' AND active=1 ORDER BY full_name")->fetchAll();
$roomsFree = $pdo->query("SELECT r.* FROM rooms r
    WHERE NOT EXISTS (SELECT 1 FROM contracts c WHERE c.room_id = r.id AND c.status = 'active')
    ORDER BY r.name")->fetchAll();
$roomInfo = null; $tenantInfo = null;
if ($c) {
    $st = $pdo->prepare('SELECT name FROM rooms WHERE id=?'); $st->execute([$c['room_id']]);
    $roomInfo = $st->fetchColumn();
    $st = $pdo->prepare('SELECT full_name FROM users WHERE id=?'); $st->execute([$c['tenant_id']]);
    $tenantInfo = $st->fetchColumn();
}

$today = date('Y-m-d');
$yest = date('Y-m-d', strtotime('yesterday'));
$extBase = ($c && $c['end_date'] > $yest) ? $c['end_date'] : $yest;
$extStart = date('Y-m-d', strtotime($extBase . ' +1 day'));
$defTarget = date('Y-m-d', strtotime('+1 months - 1 day', strtotime($extBase)));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    if ($mode === 'create') {
        $roomId = (int)($_POST['room_id'] ?? 0);
        $tenantId = (int)($_POST['tenant_id'] ?? 0);
        $name = trim((string)($_POST['contract_name'] ?? ''));
        $start = (string)($_POST['start_date'] ?? '');
        $end = (string)($_POST['end_date'] ?? '');
        $rent = parse_money($_POST['rent'] ?? '0');
        $room = getRoom($pdo, $roomId);
        $tenant = getUser($pdo, $tenantId);
        if (!$room || !$tenant) {
            flash('Vui lòng chọn phòng và người thuê.', 'error');
        } elseif (!valid_date($start) || !valid_date($end)) {
            flash('Ngày bắt đầu / kết thúc không hợp lệ.', 'error');
        } elseif ($end < $start) {
            flash('Ngày kết thúc phải sau ngày bắt đầu.', 'error');
        } else {
            $ac = getActiveContractByRoom($pdo, $roomId);
            if ($ac) {
                flash('Phòng "' . $room['name'] . '" đang có hợp đồng hoạt động (đến ' . d($ac['end_date']) . ').', 'error');
            } else {
                if ($name === '') $name = 'Hợp đồng ' . $tenant['full_name'];
                $ins = $pdo->prepare("INSERT INTO contracts (contract_name, room_id, tenant_id, start_date, end_date, rent, status)
                                      VALUES (?,?,?,?,?,?, 'active')");
                $ins->execute([$name, $roomId, $tenantId, $start, $end, $rent]);
                sync_room_status($pdo, $roomId);
                flash('Đã tạo hợp đồng "' . $name . '" (' . d($start) . ' → ' . d($end) . ').');
                redirect('contracts.php');
            }
        }
    } elseif ($mode === 'edit') {
        if (!$c || $c['status'] !== 'active') {
            flash('Chỉ sửa được hợp đồng đang hoạt động.', 'error'); redirect('contracts.php');
        }
        $name = trim((string)($_POST['contract_name'] ?? ''));
        $tenantId = (int)($_POST['tenant_id'] ?? 0);
        $start = (string)($_POST['start_date'] ?? '');
        $end = (string)($_POST['end_date'] ?? '');
        $rent = parse_money($_POST['rent'] ?? '0');
        $tenant = getUser($pdo, $tenantId);
        if (!$tenant) {
            flash('Vui lòng chọn người thuê.', 'error');
        } elseif (!valid_date($start) || !valid_date($end) || $end < $start) {
            flash('Ngày không hợp lệ (kết thúc phải sau bắt đầu).', 'error');
        } else {
            if ($tenantId !== (int)$c['tenant_id']) {
                $st = $pdo->prepare('SELECT COUNT(*) FROM invoices WHERE contract_id=?');
                $st->execute([$id]);
                if ((int)$st->fetchColumn() > 0) {
                    flash('Hợp đồng đã có hoá đơn, không thể đổi người thuê.', 'error');
                }
            }
            if ($name === '') $name = 'Hợp đồng ' . $tenant['full_name'];
            $pdo->prepare('UPDATE contracts SET contract_name=?, tenant_id=?, start_date=?, end_date=?, rent=? WHERE id=?')
                ->execute([$name, $tenantId, $start, $end, $rent, $id]);
            sync_room_status($pdo, (int)$c['room_id']);
            flash('Đã cập nhật hợp đồng.');
            redirect('contracts.php');
        }
    } elseif ($mode === 'extend') {
        $months = (int)($_POST['months'] ?? 0);
        $newEnd = trim((string)($_POST['end_new'] ?? ''));
        $target = null;
        if ($newEnd !== '') {
            if (!valid_date($newEnd)) flash('Ngày kết thúc mới không hợp lệ.', 'error');
            else $target = $newEnd;
        } elseif ($months > 0) {
            $target = date('Y-m-d', strtotime('+' . min(36, max(1, $months)) . ' months - 1 day', strtotime($extBase)));
        } else {
            flash('Nhập số tháng gia hạn hoặc ngày kết thúc mới.', 'error');
        }
        if ($target !== null) {
            if ($target <= $c['end_date']) {
                flash('Ngày kết thúc mới phải sau ngày hiện tại (' . d($c['end_date']) . ').', 'error');
            } elseif ($target < $yest) {
                flash('Ngày kết thúc mới phải sau hôm nay.', 'error');
            } else {
                $pdo->prepare("UPDATE contracts SET end_date=?, status='active' WHERE id=?")->execute([$target, $id]);
                sync_room_status($pdo, (int)$c['room_id']);
                flash('Đã gia hạn: từ ' . d($extStart) . ' đến ' . d($target) . '.');
                redirect('contracts.php');
            }
        }
    }
    redirect('contracts.php');
}

$pageTitle = $mode === 'create' ? 'Tạo hợp đồng' : ($mode === 'extend' ? 'Gia hạn hợp đồng' : 'Sửa hợp đồng');
require 'partials/header.php';
?>

<div class="mx-auto max-w-2xl">
  <a class="text-sm text-indigo-600 hover:underline" href="contracts.php">← Danh sách hợp đồng</a>

  <?php if ($mode === 'extend' && $c): ?>
    <div class="card mt-3 overflow-hidden">
      <div class="border-b border-slate-100 bg-slate-50 px-4 py-3 text-xs text-slate-500">
        <?= e($roomInfo) ?> · <?= e($tenantInfo) ?> · Hiện: <b><?= d($c['start_date']) ?> → <?= d($c['end_date']) ?></b> · <?= vnd($c['rent']) ?>/tháng
      </div>
      <div class="p-5">
        <h1 class="mb-4 text-lg font-bold text-slate-800">⏩ Gia hạn hợp đồng theo tháng</h1>
        <form method="post" class="space-y-4">
          <?= csrf_field() ?>
          <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="label">Gia hạn thêm (số tháng, 1–36)</label>
              <input type="number" name="months" id="months" min="1" max="36" value="1" class="input"></div>
            <div><label class="label">Hoặc nhập ngày kết thúc mới</label>
              <input type="date" name="end_new" id="end_new" class="input"></div>
          </div>
          <div id="extPreview" class="rounded-lg bg-indigo-50 px-4 py-3 text-sm font-semibold text-indigo-700"></div>
          <div class="flex gap-2">
            <button class="btn-primary">⏩ Xác nhận gia hạn</button>
            <a class="btn-ghost" href="contracts.php">Huỷ</a>
          </div>
        </form>
      </div>
    </div>
    <script>
      const BASE = <?= json_encode($extBase) ?>, START = <?= json_encode($extStart) ?>;
      function fmtD(s) { const p = s.split('-'); return p[2] + '/' + p[1] + '/' + p[0]; }
      function extPreview() {
        const months = parseInt(document.getElementById('months').value || '0', 10);
        const ed = document.getElementById('end_new').value;
        let end = '';
        if (ed) end = ed;
        else if (months > 0) {
          const d = new Date(BASE + 'T00:00:00');
          d.setMonth(d.getMonth() + months); d.setDate(d.getDate() - 1);
          end = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        }
        document.getElementById('extPreview').textContent = end ? ('Kéo dài hợp đồng: từ ' + fmtD(START) + ' đến ' + fmtD(end)) : '—';
      }
      document.getElementById('months').addEventListener('input', extPreview);
      document.getElementById('end_new').addEventListener('input', extPreview);
      extPreview();
    </script>
  <?php else: ?>
    <div class="card mt-3 p-5">
      <h1 class="mb-4 text-lg font-bold text-slate-800"><?= $mode === 'create' ? '📝 Tạo hợp đồng thuê mới' : '✏️ Sửa hợp đồng' ?></h1>
      <?php if (count($tenants) === 0): ?>
        <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700 mb-4">Chưa có người thuê (Tenant) nào. Vui lòng tạo tại menu <b>Người dùng</b> trước.</div>
      <?php endif; ?>
      <form method="post" class="grid gap-4 sm:grid-cols-2">
        <?= csrf_field() ?>
        <?php if ($mode === 'create'): ?>
          <div><label class="label">Phòng trọ * <span class="font-normal text-slate-400">(chỉ phòng trống)</span></label>
            <select name="room_id" required class="input">
              <option value="">— Chọn phòng —</option>
              <?php foreach ($roomsFree as $r): ?>
                <option value="<?= (int)$r['id'] ?>"><?= e($r['name']) ?><?= $r['address'] !== '' ? ' – ' . e($r['address']) : '' ?></option>
              <?php endforeach; ?>
            </select></div>
        <?php else: ?>
          <div><label class="label">Phòng trọ</label><input class="input bg-slate-100" value="<?= e($roomInfo) ?>" readonly></div>
        <?php endif; ?>
        <div><label class="label">Người thuê (Tenant) *</label>
          <select name="tenant_id" id="tenant_sel" required class="input">
            <option value="">— Chọn người thuê —</option>
            <?php foreach ($tenants as $t): ?>
              <option value="<?= (int)$t['id'] ?>" data-name="<?= e($t['full_name']) ?>" <?= ($c && (int)$c['tenant_id'] === (int)$t['id']) ? 'selected' : '' ?>><?= e($t['full_name']) ?></option>
            <?php endforeach; ?>
          </select></div>
        <div class="sm:col-span-2"><label class="label">Tên hợp đồng <span class="font-normal text-slate-400">(bỏ trống = tự đặt theo tên người thuê)</span></label>
          <input name="contract_name" id="contract_name" class="input" value="<?= e($c['contract_name'] ?? '') ?>" placeholder="VD: Hợp đồng Nguyễn Văn A"></div>
        <div><label class="label">Bắt đầu thuê *</label>
          <input type="date" name="start_date" required class="input" value="<?= e($c['start_date'] ?? $today) ?>"></div>
        <div><label class="label">Kết thúc thuê *</label>
          <input type="date" name="end_date" required class="input" value="<?= e($c['end_date'] ?? date('Y-m-d', strtotime('+1 months - 1 day'))) ?>"></div>
        <div><label class="label">Tiền thuê / tháng (VNĐ)</label>
          <input name="rent" class="input" value="<?= $c ? e(money_fmt($c['rent'])) : '' ?>" placeholder="VD: 2000000"></div>
        <div class="flex gap-2 sm:col-span-2">
          <button class="btn-primary"><?= $mode === 'create' ? '➕ Tạo hợp đồng' : '💾 Lưu thay đổi' ?></button>
          <a class="btn-ghost" href="contracts.php">Huỷ</a>
        </div>
      </form>
    </div>
    <script>
      const sel = document.getElementById('tenant_sel');
      const nameEl = document.getElementById('contract_name');
      sel.addEventListener('change', function () {
        const o = sel.options[sel.selectedIndex];
        if (o && o.dataset.name && !nameEl.value.trim()) nameEl.value = 'Hợp đồng ' + o.dataset.name;
      });
    </script>
  <?php endif; ?>
</div>
<?php require 'partials/footer.php'; ?>