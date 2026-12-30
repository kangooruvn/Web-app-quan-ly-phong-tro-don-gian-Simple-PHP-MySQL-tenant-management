<?php
require 'config.php';
require_admin();
$pdo = db();
list($m, $y) = prev_month();

$editId = (int)($_GET['id'] ?? 0);
$inv = null;
if ($editId) {
    $st = $pdo->prepare('SELECT * FROM invoices WHERE id=?');
    $st->execute([$editId]);
    $inv = $st->fetch();
    if (!$inv) { flash('Không tìm thấy hoá đơn.', 'error'); redirect('invoices.php'); }
    if ((int)$inv['month'] !== (int)$m || (int)$inv['year'] !== (int)$y) {
        flash('Chỉ được sửa hoá đơn của tháng liền trước (tháng ' . $m . '/' . $y . ').', 'error');
        redirect('invoices.php');
    }
}

list($first, $last) = month_range($m, $y);
$st = $pdo->prepare("SELECT c.id, c.contract_name, c.start_date, c.end_date, c.rent, c.room_id, c.tenant_id,
                            r.name AS room_name, u.full_name AS tenant_name
                     FROM contracts c
                     JOIN rooms r ON r.id = c.room_id
                     JOIN users u ON u.id = c.tenant_id
                     WHERE c.start_date <= ? AND c.end_date >= ?
                     ORDER BY r.name, c.id");
$st->execute([$last, $first]);
$contracts = $st->fetchAll();

$s = get_settings($pdo);

$cid = $editId ? (int)$inv['contract_id'] : (int)($_GET['cid'] ?? 0);
$contract = null;
foreach ($contracts as $cc) { if ((int)$cc['id'] === (int)$cid) { $contract = $cc; break; } }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $cid = (int)($_POST['contract_id'] ?? 0);
    $contract = null;
    foreach ($contracts as $cc) { if ((int)$cc['id'] === (int)$cid) { $contract = $cc; break; } }
    if (!$contract) {
        flash('Vui lòng chọn hợp đồng.', 'error');
    } else {
        $name = trim((string)($_POST['invoice_name'] ?? ''));
        $rent = parse_money($_POST['rent'] ?? '0');
        $eU = parse_num($_POST['electric_usage'] ?? '0');
        $eP = parse_money($_POST['electric_price'] ?? '0');
        $wU = parse_num($_POST['water_usage'] ?? '0');
        $net = parse_money($_POST['internet'] ?? '0');
        $oth = parse_money($_POST['other_fee'] ?? '0');
        $paid = isset($_POST['paid']) ? 1 : 0;

        $eA = round($eU * $eP);
        $w = calc_water_amount($wU, (float)$s['water_limit'], (float)$s['water_price1'], (float)$s['water_price2']);
        $total = round($rent + $eA + $w['amount'] + $net + $oth);

        if ($name === '') $name = 'Hoá đơn tháng ' . $m . '/' . $y . ' – ' . $contract['room_name'] . ' – ' . $contract['tenant_name'];

        $st = $pdo->prepare('SELECT id, invoice_name FROM invoices WHERE contract_id=? AND month=? AND year=?' . ($editId ? ' AND id<>?' : ''));
        $st->execute($editId ? [$cid, $m, $y, $editId] : [$cid, $m, $y]);
        $dup = $st->fetch();
        if ($dup) {
            flash('Hợp đồng này đã có hoá đơn tháng ' . $m . '/' . $y . ' ("' . $dup['invoice_name'] . '").', 'error');
        } else {
            if ($editId) {
                $pdo->prepare("UPDATE invoices SET invoice_name=?, rent=?, electric_usage=?, electric_price=?, electric_amount=?,
                                 water_usage=?, water_amount=?, internet=?, other_fee=?, total=?, paid=? WHERE id=?")
                    ->execute([$name, $rent, $eU, $eP, $eA, $wU, $w['amount'], $net, $oth, $total, $paid, $editId]);
                flash('Đã cập nhật hoá đơn.');
            } else {
                $pdo->prepare("INSERT INTO invoices (contract_id, month, year, invoice_name, rent, electric_usage, electric_price, electric_amount,
                                 water_usage, water_amount, internet, other_fee, total, paid)
                                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
                    ->execute([$cid, $m, $y, $name, $rent, $eU, $eP, $eA, $wU, $w['amount'], $net, $oth, $total, $paid]);
                flash('Đã tạo hoá đơn tháng ' . $m . '/' . $y . '.');
            }
            redirect('invoices.php');
        }
    }
}

/* Giá trị mặc định */
if ($inv) {
    $v = $inv;
    $nameVal = $inv['invoice_name'];
} elseif ($contract) {
    $eUv = meter_usage($pdo, (int)$contract['room_id'], 'electric', $m, $y);
    $wUv = meter_usage($pdo, (int)$contract['room_id'], 'water', $m, $y);
    $v = [
        'invoice_name' => 'Hoá đơn tháng ' . $m . '/' . $y . ' – ' . $contract['room_name'] . ' – ' . $contract['tenant_name'],
        'rent' => $contract['rent'],
        'electric_usage' => $eUv,
        'electric_price' => $s['electric_price'],
        'electric_amount' => round($eUv * (float)$s['electric_price']),
        'water_usage' => $wUv,
        'water_amount' => calc_water_amount($wUv, (float)$s['water_limit'], (float)$s['water_price1'], (float)$s['water_price2'])['amount'],
        'internet' => 80000,
        'other_fee' => 0,
        'paid' => 0,
    ];
    $v['total'] = round($v['rent'] + $v['electric_amount'] + $v['water_amount'] + $v['internet'] + $v['other_fee']);
    $nameVal = $v['invoice_name'];
} else {
    $v = ['invoice_name' => '', 'rent' => 0, 'electric_usage' => 0, 'electric_price' => $s['electric_price'],
          'electric_amount' => 0, 'water_usage' => 0, 'water_amount' => 0, 'internet' => 80000, 'other_fee' => 0, 'paid' => 0, 'total' => 80000];
    $nameVal = 'Hoá đơn tháng ' . $m . '/' . $y;
}
$pageTitle = $editId ? 'Sửa hoá đơn' : 'Tạo hoá đơn';
require 'partials/header.php';
?>

<div class="mx-auto max-w-3xl">
  <a class="text-sm text-indigo-600 hover:underline" href="invoices.php">← Danh sách hoá đơn</a>
  <div class="card mt-3 p-5">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
      <h1 class="text-lg font-bold text-slate-800"><?= $editId ? '✏️ Sửa hoá đơn' : '🧾 Tạo hoá đơn' ?> – <span class="text-indigo-600">tháng <?= $m ?>/<?= $y ?></span></h1>
      <span class="badge bg-indigo-100 text-indigo-700">Chỉ thao tác được tháng liền trước</span>
    </div>
    <form method="post" class="space-y-4">
      <?= csrf_field() ?>
      <div class="grid gap-4 sm:grid-cols-2">
        <div><label class="label">Hợp đồng thuê * <span class="font-normal text-slate-400">(phòng đang thuê trong tháng này)</span></label>
          <select name="contract_id" required class="input" <?= $editId ? 'disabled' : '' ?>>
            <option value="">— Chọn hợp đồng —</option>
            <?php foreach ($contracts as $cc): ?>
              <option value="<?= (int)$cc['id'] ?>" <?= (int)$cc['id'] === (int)$cid ? 'selected' : '' ?>>
                <?= e($cc['room_name']) ?> – <?= e($cc['tenant_name']) ?> (<?= d($cc['start_date']) ?> → <?= d($cc['end_date']) ?>)
              </option>
            <?php endforeach; ?>
          </select></div>
        <div><label class="label">Tên hoá đơn</label>
          <input name="invoice_name" class="input" value="<?= e($nameVal) ?>" placeholder="Hoá đơn tháng <?= $m ?>/<?= $y ?>"></div>
      </div>

      <div class="grid gap-4 sm:grid-cols-3">
        <div><label class="label">Tiền thuê tháng (VNĐ)</label>
          <input name="rent" class="input" value="<?= e(money_fmt($v['rent'])) ?>"></div>
        <div><label class="label">Internet (VNĐ) <span class="font-normal text-slate-400">(mặc định 80.000)</span></label>
          <input name="internet" class="input" value="<?= e(money_fmt($v['internet'])) ?>"></div>
        <div><label class="label">Khấu trừ khác (VNĐ) <span class="font-normal text-slate-400">(mặc định 0)</span></label>
          <input name="other_fee" class="input" value="<?= e(money_fmt($v['other_fee'])) ?>"></div>
      </div>

      <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
        <div class="mb-3 text-xs font-bold uppercase tracking-wide text-slate-500">⚡ Điện — tiền điện = đơn giá × số kWh (chỉ số 1 số thập phân)</div>
        <div class="grid gap-4 sm:grid-cols-4">
          <div><label class="label">Chỉ số tiêu thụ (kWh)</label>
            <input type="number" step="0.1" min="0" name="electric_usage" id="electric_usage" class="input" value="<?= e((string)$v['electric_usage']) ?>"></div>
          <div><label class="label">Đơn giá (đ/kWh)</label>
            <input type="number" step="100" min="0" name="electric_price" id="electric_price" class="input" value="<?= e(money_fmt($v['electric_price'])) ?>"></div>
          <div class="sm:col-span-2"><label class="label">Thành tiền điện (VNĐ)</label>
            <input type="text" readonly name="electric_amount" id="electric_amount" class="input bg-white font-semibold text-indigo-700" value="<?= e(money_fmt($v['electric_amount'])) ?>"></div>
        </div>
      </div>

      <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
        <div class="mb-3 text-xs font-bold uppercase tracking-wide text-slate-500">💧 Nước — bậc thang (chỉ số 4 số thập phân)</div>
        <div class="mb-3 grid gap-4 sm:grid-cols-3">
          <div><label class="label">Chỉ số tiêu thụ (khối)</label>
            <input type="number" step="0.0001" min="0" name="water_usage" id="water_usage" class="input" value="<?= e((string)$v['water_usage']) ?>"></div>
          <div class="sm:col-span-2"><label class="label">Thành tiền nước (VNĐ)</label>
            <input type="text" readonly name="water_amount" id="water_amount" class="input bg-white font-semibold text-indigo-700" value="<?= e(money_fmt($v['water_amount'])) ?>"></div>
        </div>
        <p class="text-xs text-slate-500">Công thức: <?= e(num4($s['water_limit'])); ?> khối đầu × <?= vnd($s['water_price1']) ?> + phần vượt × <?= vnd($s['water_price2']) ?> · Chi tiết: <span id="water_break">—</span></p>
      </div>

      <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border-2 border-indigo-200 bg-indigo-50 p-4">
        <div>
          <div class="text-xs font-bold uppercase tracking-wide text-indigo-400">Tổng thu</div>
          <div class="text-2xl font-bold text-indigo-700" id="total_label"><?= vnd($v['total']) ?></div>
        </div>
        <label class="flex items-center gap-2 text-sm font-semibold text-slate-700">
          <input type="checkbox" name="paid" value="1" <?= $v['paid'] ? 'checked' : '' ?> class="h-5 w-5 rounded border-slate-300 text-indigo-600">
          Đã thanh toán
        </label>
        <input type="hidden" name="total" id="total" value="<?= e(money_fmt($v['total'])) ?>">
      </div>

      <div class="flex gap-2">
        <button class="btn-primary">💾 Lưu hoá đơn</button>
        <a class="btn-ghost" href="invoices.php">Huỷ</a>
      </div>
    </form>
  </div>
</div>

<script>
const LIM = <?= (float)$s['water_limit'] ?>, P1 = <?= (float)$s['water_price1'] ?>, P2 = <?= (float)$s['water_price2'] ?>;
function pMoney(v) { v = String(v || '').trim().replace(/\s/g, '').replace(/\./g, ''); if (v.indexOf(',') > -1) v = v.replace(',', '.'); return parseFloat(v) || 0; }
function pVal(v) { v = String(v || '').trim(); if (v.indexOf(',') > -1) v = v.replace(',', '.'); return parseFloat(v) || 0; }
function fmt(v) { return Math.round(v || 0).toLocaleString('vi-VN'); }
function n4(v) { return (v || 0).toFixed(4).replace('.', ','); }
function recalc() {
  const eU = pVal(document.getElementById('electric_usage').value);
  const eP = pMoney(document.getElementById('electric_price').value);
  const wU = pVal(document.getElementById('water_usage').value);
  const rent = pMoney(document.getElementById('rent').value);
  const net = pMoney(document.getElementById('internet').value);
  const oth = pMoney(document.getElementById('other_fee').value);
  const eA = eU * eP;
  const base = Math.min(wU, LIM), wA = base * P1 + (wU - base) * P2;
  const total = rent + eA + wA + net + oth;
  document.getElementById('electric_amount').value = fmt(eA);
  document.getElementById('water_amount').value = fmt(wA);
  document.getElementById('total').value = fmt(total);
  document.getElementById('total_label').textContent = fmt(total) + ' ₫';
  document.getElementById('water_break').textContent = wU > 0 ? (n4(base) + ' khối × ' + fmt(P1) + 'đ + ' + n4(wU - base) + ' khối × ' + fmt(P2) + 'đ') : '—';
}
['electric_usage', 'electric_price', 'water_usage', 'rent', 'internet', 'other_fee'].forEach(function (id) {
  document.getElementById(id).addEventListener('input', recalc);
});
recalc();
</script>
<?php require 'partials/footer.php'; ?>