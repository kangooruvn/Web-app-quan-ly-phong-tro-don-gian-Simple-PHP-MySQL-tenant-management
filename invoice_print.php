<?php
require 'config.php';
require_login();
$pdo = db();
$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare("SELECT i.*, c.contract_name, c.tenant_id, c.start_date, c.end_date,
                            r.name AS room_name, r.address AS room_address,
                            u.full_name AS tenant_name, u.phone AS tenant_phone, u.id_number AS tenant_idnum
                     FROM invoices i
                     JOIN contracts c ON c.id = i.contract_id
                     JOIN rooms r ON r.id = c.room_id
                     JOIN users u ON u.id = c.tenant_id
                     WHERE i.id = ?");
$st->execute([$id]);
$inv = $st->fetch();
if (!$inv) { flash('Không tìm thấy hoá đơn.', 'error'); redirect('invoices.php'); }
if (!is_admin() && (int)$inv['tenant_id'] !== (int)$_SESSION['u']['id']) redirect('dashboard.php');
$w = calc_water_amount($inv['water_usage'], 5, 16000, 27000);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($inv['invoice_name']) ?></title>
<script src="https://cdn.tailwindcss.com"></script>
<style>@media print { .no-print { display:none !important; } body { background:#fff; padding:0; } .sheet { border:none !important; box-shadow:none !important; border-radius:0 !important; } }</style>
</head>
<body class="bg-slate-100 p-4 lg:p-8">
<div class="no-print mb-4 flex gap-2">
  <button onclick="window.print()" class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">🖨 In hoá đơn</button>
  <a href="invoices.php" class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">← Quay lại</a>
</div>

<div class="sheet mx-auto max-w-3xl rounded-xl border border-slate-200 bg-white p-8 shadow-sm">
  <div class="flex flex-wrap items-start justify-between gap-3 border-b-2 border-slate-800 pb-4">
    <div>
      <div class="text-xl font-bold text-slate-900"><?= e(APP_NAME) ?></div>
      <div class="text-xs text-slate-500">Phần mềm quản lý phòng trọ cho thuê</div>
    </div>
    <div class="text-right">
      <div class="text-2xl font-bold tracking-wide text-slate-900">HOÁ ĐƠN</div>
      <div class="text-xs text-slate-500">Số: #<?= (int)$inv['id'] ?> · Lập ngày: <?= date('d/m/Y') ?></div>
    </div>
  </div>

  <h2 class="mt-4 text-lg font-bold text-slate-800"><?= e($inv['invoice_name']) ?></h2>

  <div class="mt-4 grid gap-2 text-sm sm:grid-cols-2">
    <div><span class="text-slate-400">Phòng trọ:</span> <b><?= e($inv['room_name']) ?></b> – <?= e($inv['room_address']) ?></div>
    <div><span class="text-slate-400">Hợp đồng:</span> <b><?= e($inv['contract_name']) ?></b> (<?= d($inv['start_date']) ?> → <?= d($inv['end_date']) ?>)</div>
    <div><span class="text-slate-400">Người thuê:</span> <b><?= e($inv['tenant_name']) ?></b> · SĐT: <?= e($inv['tenant_phone']) ?: '—' ?></div>
    <div><span class="text-slate-400">CCCD/CMND:</span> <?= e($inv['tenant_idnum']) ?: '—' ?> · <span class="text-slate-400">Kỳ hoá đơn:</span> <b>tháng <?= (int)$inv['month'] ?>/<?= (int)$inv['year'] ?></b></div>
  </div>

  <table class="mt-5 w-full border-collapse text-sm">
    <thead>
      <tr class="bg-slate-100 text-left">
        <th class="border border-slate-300 px-3 py-2">Nội dung</th>
        <th class="border border-slate-300 px-3 py-2 text-center">Chi tiết</th>
        <th class="border border-slate-300 px-3 py-2 text-right">Thành tiền</th>
      </tr>
    </thead>
    <tbody>
      <tr><td class="border border-slate-300 px-3 py-2">Tiền thuê tháng</td><td class="border border-slate-300 px-3 py-2 text-center">Kỳ tháng <?= (int)$inv['month'] ?>/<?= (int)$inv['year'] ?></td><td class="border border-slate-300 px-3 py-2 text-right"><?= vnd($inv['rent']) ?></td></tr>
      <tr><td class="border border-slate-300 px-3 py-2">Tiền điện</td><td class="border border-slate-300 px-3 py-2 text-center"><?= num1($inv['electric_usage']) ?> kWh × <?= vnd($inv['electric_price']) ?></td><td class="border border-slate-300 px-3 py-2 text-right"><?= vnd($inv['electric_amount']) ?></td></tr>
      <tr><td class="border border-slate-300 px-3 py-2">Tiền nước</td><td class="border border-slate-300 px-3 py-2 text-center"><?= num4($inv['water_usage']) ?> khối (bậc thang)</td><td class="border border-slate-300 px-3 py-2 text-right"><?= vnd($inv['water_amount']) ?></td></tr>
      <tr><td class="border border-slate-300 px-3 py-2">Tiền Internet</td><td class="border border-slate-300 px-3 py-2 text-center">Phí cố định</td><td class="border border-slate-300 px-3 py-2 text-right"><?= vnd($inv['internet']) ?></td></tr>
      <tr><td class="border border-slate-300 px-3 py-2">Khấu trừ khác</td><td class="border border-slate-300 px-3 py-2 text-center">Phát sinh</td><td class="border border-slate-300 px-3 py-2 text-right"><?= vnd($inv['other_fee']) ?></td></tr>
      <tr class="bg-indigo-50">
        <td class="border border-slate-300 px-3 py-2.5 text-base font-bold">TỔNG THU</td>
        <td class="border border-slate-300 px-3 py-2.5"></td>
        <td class="border border-slate-300 px-3 py-2.5 text-right text-base font-bold text-indigo-700"><?= vnd($inv['total']) ?></td>
      </tr>
    </tbody>
  </table>

  <div class="mt-4">
    <?= $inv['paid']
      ? '<span class="inline-block rounded-full bg-emerald-100 px-4 py-1.5 text-sm font-bold text-emerald-700">✔ ĐÃ THANH TOÁN</span>'
      : '<span class="inline-block rounded-full bg-amber-100 px-4 py-1.5 text-sm font-bold text-amber-700">⏳ CHƯA THANH TOÁN</span>' ?>
  </div>

  <div class="mt-10 grid grid-cols-2 gap-8 text-center text-sm">
    <div><div class="mb-16 text-slate-500">Người thu tiền (Ký, ghi rõ họ tên)</div><div class="text-xs text-slate-400"><?= e($_SESSION['u']['name']) ?></div></div>
    <div><div class="mb-16 text-slate-500">Người thanh toán</div><div class="text-xs text-slate-400"><?= e($inv['tenant_name']) ?></div></div>
  </div>
</div>
</body>
</html>