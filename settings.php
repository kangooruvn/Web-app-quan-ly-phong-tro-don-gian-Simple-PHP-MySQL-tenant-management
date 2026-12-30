<?php
require 'config.php';
require_admin();
$pdo = db();
$s = get_settings($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $eP = parse_money($_POST['electric_price'] ?? '0');
    $wLim = parse_num($_POST['water_limit'] ?? '0');
    $wP1 = parse_money($_POST['water_price1'] ?? '0');
    $wP2 = parse_money($_POST['water_price2'] ?? '0');
    if ($eP <= 0 || $wLim <= 0 || $wP1 <= 0 || $wP2 <= 0) {
        flash('Các đơn giá và giới hạn phải lớn hơn 0.', 'error');
    } else {
        $pdo->prepare('UPDATE meter_settings SET electric_price=?, water_limit=?, water_price1=?, water_price2=? WHERE id=1')
            ->execute([$eP, $wLim, $wP1, $wP2]);
        flash('Đã cập nhật đơn giá. Các hoá đơn mới sẽ dùng đơn giá này.');
        redirect('settings.php');
    }
}
$pageTitle = 'Cài đặt';
require 'partials/header.php';
$exW = calc_water_amount(8, (float)$s['water_limit'], (float)$s['water_price1'], (float)$s['water_price2']);
?>

<div class="grid gap-5 lg:grid-cols-2">
  <div class="card p-5">
    <h2 class="mb-1 font-bold text-slate-800">⚡ Quản lý điện</h2>
    <p class="mb-4 text-xs text-slate-400">Chỉ số điện tính đến 1 số thập phân · Tiền điện = đơn giá × tổng kWh tiêu thụ</p>
    <form method="post" class="space-y-4">
      <?= csrf_field() ?>
      <div><label class="label">Đơn giá điện (đ/kWh)</label>
        <input type="number" step="100" min="0" name="electric_price" required class="input" value="<?= e(money_fmt($s['electric_price'])) ?>"></div>
      <div><label class="label">Đơn giá nước bậc 1 – ≤ giới hạn khối đầu (đ/khối)</label>
        <input type="number" step="100" min="0" name="water_price1" required class="input" value="<?= e(money_fmt($s['water_price1'])) ?>"></div>
      <div><label class="label">Đơn giá nước bậc 2 – các khối tiếp theo (đ/khối)</label>
        <input type="number" step="100" min="0" name="water_price2" required class="input" value="<?= e(money_fmt($s['water_price2'])) ?>"></div>
      <div><label class="label">Giới hạn khối nước bậc 1 (mặc định 5 khối)</label>
        <input type="number" step="0.0001" min="0" name="water_limit" required class="input" value="<?= e((string)$s['water_limit']) ?>"></div>
      <div><button class="btn-primary">💾 Lưu cài đặt</button></div>
    </form>
  </div>

  <div class="card p-5">
    <h2 class="mb-1 font-bold text-slate-800">🧮 Công thức áp dụng</h2>
    <div class="mt-3 space-y-3 text-sm">
      <div class="rounded-lg bg-slate-50 p-3">
        <div class="font-semibold text-slate-700">Tiền điện</div>
        <div class="text-slate-500">= Đơn giá điện × Tổng số kWh tiêu thụ của tháng</div>
        <div class="mt-1 text-xs text-indigo-600">VD: <?= num1(10) ?> kWh × <?= vnd($s['electric_price']) ?> = <b><?= vnd(10 * $s['electric_price']) ?></b></div>
      </div>
      <div class="rounded-lg bg-slate-50 p-3">
        <div class="font-semibold text-slate-700">Tiền nước (bậc thang)</div>
        <div class="text-slate-500">= (<?= num4($s['water_limit']) ?> khối đầu × <?= vnd($s['water_price1']) ?>) + (khối vượt × <?= vnd($s['water_price2']) ?>)</div>
        <div class="mt-1 text-xs text-indigo-600">
          VD: 8 khối = (<?= num4(min(8, (float)$s['water_limit'])) ?> × <?= vnd($s['water_price1']) ?>) + (<?= num4(max(0, 8 - (float)$s['water_limit'])) ?> × <?= vnd($s['water_price2']) ?>) = <b><?= vnd($exW['amount']) ?></b>
        </div>
      </div>
      <div class="rounded-lg bg-amber-50 border border-amber-200 p-3 text-xs text-amber-700">
        ⚠️ Internet mặc định <b>80.000đ</b>/hoá đơn, khấu trừ khác mặc định <b>0đ</b> — có thể chỉnh trực tiếp trên từng hoá đơn.
      </div>
    </div>
  </div>
</div>
<?php require 'partials/footer.php'; ?>