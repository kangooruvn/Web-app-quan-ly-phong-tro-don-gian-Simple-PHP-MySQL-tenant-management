<?php
$pageTitle = 'Tổng quan';
require 'config.php';
require_login();
$pdo = db();

// Khởi tạo các biến mặc định
$rc = ['total' => 0, 'emp' => 0, 'ren' => 0];
$tenants = 0;
$m = (int)date('n'); $y = (int)date('Y');
$sum = ['cnt' => 0, 'paid_sum' => 0, 'due_sum' => 0];
$recent = [];
$ct = null;
$invs = [];
$last = null;

// Dữ liệu cho biểu đồ 6 tháng gần nhất
$chartLabels = [];
$chartPaid = [];
$chartDue = [];

try {
    if (is_admin()) {
        $chkRooms = $pdo->query("SHOW TABLES LIKE 'rooms'")->fetch();
        if ($chkRooms) {
            $rc = $pdo->query("SELECT COUNT(*) AS total, SUM(status='empty') AS emp, SUM(status='rented') AS ren FROM rooms")->fetch() ?: $rc;
        }
        
        $chkUsers = $pdo->query("SHOW TABLES LIKE 'users'")->fetch();
        if ($chkUsers) {
            $tenants = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='tenant' AND active=1")->fetchColumn();
        }
        
        list($m, $y) = prev_month();
        
        $chkInv = $pdo->query("SHOW TABLES LIKE 'invoices'")->fetch();
        if ($chkInv) {
            $st = $pdo->prepare("SELECT COUNT(*) AS cnt,
                            COALESCE(SUM(paid=1),0) AS paid_cnt,
                            COALESCE(SUM(CASE WHEN paid=1 THEN total ELSE 0 END),0) AS paid_sum,
                            COALESCE(SUM(CASE WHEN paid=0 THEN total ELSE 0 END),0) AS due_sum
                            FROM invoices WHERE month=? AND year=?");
            $st->execute([$m, $y]);
            $sum = $st->fetch() ?: $sum;
            
            $recent = $pdo->query("SELECT i.*, r.name AS room_name, u.full_name AS tenant_name
                                   FROM invoices i
                                   JOIN contracts c ON c.id = i.contract_id
                                   JOIN rooms r ON r.id = c.room_id
                                   JOIN users u ON u.id = c.tenant_id
                                   ORDER BY i.year DESC, i.month DESC, i.id DESC LIMIT 6")->fetchAll() ?: [];

            // Lấy dữ liệu 6 tháng gần nhất cho biểu đồ doanh thu
            for ($i = 5; $i >= 0; $i--) {
                $time = strtotime("-$i months");
                $tm = (int)date('n', $time);
                $ty = (int)date('Y', $time);
                $chartLabels[] = "Tháng $tm/$ty";

                $stChart = $pdo->prepare("SELECT 
                    COALESCE(SUM(CASE WHEN paid=1 THEN total ELSE 0 END),0) AS paid,
                    COALESCE(SUM(CASE WHEN paid=0 THEN total ELSE 0 END),0) AS due
                    FROM invoices WHERE month = ? AND year = ?");
                $stChart->execute([$tm, $ty]);
                $rowChart = $stChart->fetch();
                $chartPaid[] = (float)($rowChart['paid'] ?? 0);
                $chartDue[] = (float)($rowChart['due'] ?? 0);
            }
        }
    } else {
        $uid = (int)$_SESSION['u']['id'];
        $chkCont = $pdo->query("SHOW TABLES LIKE 'contracts'")->fetch();
        if ($chkCont) {
            $st = $pdo->prepare("SELECT c.*, r.name AS room_name, r.address, r.image
                                 FROM contracts c JOIN rooms r ON r.id = c.room_id
                                 WHERE c.tenant_id = ? AND c.status = 'active' LIMIT 1");
            $st->execute([$uid]);
            $ct = $st->fetch() ?: null;
        }
        $chkInv = $pdo->query("SHOW TABLES LIKE 'invoices'")->fetch();
        if ($chkInv) {
            $st = $pdo->prepare("SELECT i.* FROM invoices i JOIN contracts c ON c.id = i.contract_id
                                 WHERE c.tenant_id = ? ORDER BY i.year DESC, i.month DESC, i.id DESC");
            $st->execute([$uid]);
            $invs = $st->fetchAll() ?: [];
            $last = $invs[0] ?? null;
        }
    }
} catch (Exception $e) {
    $dbError = $e->getMessage();
}

require 'partials/header.php';
?>

<!-- Nhúng Chart.js từ CDN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<?php if (isset($dbError)): ?>
  <div class="rounded-xl border border-rose-200 bg-rose-50 p-6 text-rose-700 mb-4">
    <h3 class="font-bold text-lg">⚠️ Cảnh báo cấu trúc Cơ sở dữ liệu</h3>
    <p class="text-sm mt-1">Lỗi: <b><?= htmlspecialchars($dbError) ?></b></p>
  </div>
<?php endif; ?>

<?php if (is_admin()): ?>
  <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold text-slate-800">Xin chào, <?= e($_SESSION['u']['name']) ?> 👋</h1>
      <p class="text-sm text-slate-500">Tháng quản lý hoá đơn: <b>tháng <?= $m ?>/<?= $y ?></b> (tháng liền trước tháng hiện tại)</p>
    </div>
    <div class="flex gap-2">
      <a class="btn-primary" href="room_form.php">＋ Phòng mới</a>
      <a class="btn-ghost" href="contract_form.php">＋ Hợp đồng</a>
    </div>
  </div>

  <!-- Các thẻ thống kê nhanh -->
  <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
    <?php
    $cards = [
        ['🏢', 'Tổng phòng', (int)($rc['total'] ?? 0)],
        ['🟢', 'Đang trống', (int)($rc['emp'] ?? 0)],
        ['🔵', 'Đang cho thuê', (int)($rc['ren'] ?? 0)],
        ['👥', 'Người thuê', $tenants],
        ['✅', 'Đã thu tháng ' . $m . '/' . $y, vnd($sum['paid_sum'] ?? 0)],
        ['⏳', 'Còn phải thu', vnd($sum['due_sum'] ?? 0)],
    ];
    foreach ($cards as $c): ?>
      <div class="card p-4">
        <div class="text-xs font-semibold text-slate-500"><?= $c[0] ?> <?= $c[1] ?></div>
        <div class="mt-1 text-lg font-bold text-slate-800"><?= $c[2] ?></div>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- PHẦN BIỂU ĐỒ TRỰC QUAN -->
  <div class="mt-5 grid gap-5 lg:grid-cols-3">
    <!-- Biểu đồ doanh thu 6 tháng (Cột) -->
    <div class="card p-4 lg:col-span-2">
      <div class="flex items-center justify-between border-b border-slate-100 pb-3 mb-3">
        <h2 class="text-sm font-bold text-slate-700">📊 Biểu đồ doanh thu 6 tháng gần nhất</h2>
        <span class="text-xs text-slate-400">Đơn vị: VNĐ</span>
      </div>
      <div class="relative h-72 w-full">
        <canvas id="revenueChart"></canvas>
      </div>
    </div>

    <!-- Biểu đồ trạng thái phòng (Tròn / Doughnut) -->
    <div class="card p-4">
      <div class="border-b border-slate-100 pb-3 mb-3">
        <h2 class="text-sm font-bold text-slate-700">🏢 Tỷ lệ phòng trọ</h2>
      </div>
      <div class="relative h-72 w-full flex items-center justify-center">
        <canvas id="roomChart"></canvas>
      </div>
    </div>
  </div>

  <!-- Bảng hoá đơn gần đây & Thao tác nhanh -->
  <div class="mt-5 grid gap-5 lg:grid-cols-3">
    <div class="card overflow-hidden lg:col-span-2">
      <div class="border-b border-slate-100 px-4 py-3 text-sm font-bold text-slate-700">Hoá đơn gần đây</div>
      <div class="overflow-x-auto">
        <table class="min-w-full">
          <thead><tr><th class="th">Hoá đơn</th><th class="th">Phòng – Người thuê</th><th class="th">Tháng</th><th class="th">Tổng</th><th class="th">Trạng thái</th><th class="th"></th></tr></thead>
          <tbody>
            <?php if (!$recent): ?><tr><td class="td text-slate-400" colspan="6">Chưa có hoá đơn nào.</td></tr><?php endif; ?>
            <?php foreach ($recent as $i): ?>
              <tr class="hover:bg-slate-50">
                <td class="td font-medium"><?= e($i['invoice_name']) ?></td>
                <td class="td"><?= e($i['room_name']) ?> – <?= e($i['tenant_name']) ?></td>
                <td class="td"><?= (int)$i['month'] ?>/<?= (int)$i['year'] ?></td>
                <td class="td font-semibold"><?= vnd($i['total']) ?></td>
                <td class="td"><?= $i['paid'] ? '<span class="badge bg-emerald-100 text-emerald-700">Đã thanh toán</span>' : '<span class="badge bg-amber-100 text-amber-700">Chưa thanh toán</span>' ?></td>
                <td class="td text-right"><a class="btn-ghost btn-sm" href="invoice_print.php?id=<?= (int)$i['id'] ?>">In</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <div class="card p-4">
      <div class="mb-3 text-sm font-bold text-slate-700">Thao tác nhanh</div>
      <div class="space-y-2">
        <a class="block rounded-lg bg-indigo-50 px-3 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-100" href="invoice_form.php">🧾 Tạo hoá đơn tháng <?= $m ?>/<?= $y ?></a>
        <a class="block rounded-lg bg-emerald-50 px-3 py-2 text-sm font-medium text-emerald-700 hover:bg-emerald-100" href="meters.php">💡 Nhập chỉ số điện – nước</a>
        <a class="block rounded-lg bg-sky-50 px-3 py-2 text-sm font-medium text-sky-700 hover:bg-sky-100" href="users.php">👥 Quản lý người thuê</a>
        <a class="block rounded-lg bg-amber-50 px-3 py-2 text-sm font-medium text-amber-700 hover:bg-amber-100" href="settings.php">⚙️ Đơn giá điện – nước</a>
      </div>
    </div>
  </div>

  <!-- SCRIPTS VẼ BIỂU ĐỒ -->
  <script>
    // 1. Biểu đồ cột Doanh thu
    const ctxRev = document.getElementById('revenueChart').getContext('2d');
    new Chart(ctxRev, {
      type: 'bar',
      data: {
        labels: <?= json_encode($chartLabels) ?>,
        datasets: [
          {
            label: 'Đã thanh toán',
            data: <?= json_encode($chartPaid) ?>,
            backgroundColor: '#10b981', // Emerald
            borderRadius: 6
          },
          {
            label: 'Còn nợ (Chưa TT)',
            data: <?= json_encode($chartDue) ?>,
            backgroundColor: '#f59e0b', // Amber
            borderRadius: 6
          }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { position: 'bottom' }
        },
        scales: {
          x: { grid: { display: false } },
          y: { beginAtZero: true }
        }
      }
    });

    // 2. Biểu đồ tròn Trạng thái phòng
    const ctxRoom = document.getElementById('roomChart').getContext('2d');
    new Chart(ctxRoom, {
      type: 'doughnut',
      data: {
        labels: ['Đang cho thuê', 'Phòng trống'],
        datasets: [{
          data: [<?= (int)($rc['ren'] ?? 0) ?>, <?= (int)($rc['emp'] ?? 0) ?>],
          backgroundColor: ['#6366f1', '#10b981'], // Indigo, Emerald
          borderWidth: 2
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { position: 'bottom' }
        }
      }
    });
  </script>

<?php else: ?>
  <!-- Giao diện cho Tenant (Người thuê) -->
  <h1 class="mb-4 text-xl font-bold text-slate-800">Xin chào, <?= e($_SESSION['u']['name']) ?> 👋</h1>
  <div class="grid gap-4 md:grid-cols-3">
    <div class="card p-5">
      <div class="text-xs font-semibold text-slate-500">🏠 PHÒNG CỦA TÔI</div>
      <?php if ($ct): ?>
        <div class="mt-2 text-lg font-bold text-slate-800"><?= e($ct['room_name']) ?></div>
        <div class="mt-1 text-sm text-slate-500"><?= e($ct['address']) ?></div>
        <div class="mt-2 text-sm text-slate-600">Hợp đồng: <b><?= d($ct['start_date']) ?> → <?= d($ct['end_date']) ?></b></div>
        <div class="mt-1 text-sm text-slate-600">Tiền thuê: <b class="text-indigo-600"><?= vnd($ct['rent']) ?></b>/tháng</div>
      <?php else: ?>
        <p class="mt-2 text-sm text-slate-500">Hiện chưa có hợp đồng đang hoạt động. Vui lòng liên hệ chủ trọ.</p>
      <?php endif; ?>
    </div>
    <div class="card p-5">
      <div class="text-xs font-semibold text-slate-500">🧾 HOÁ ĐƠN GẦN NHẤT</div>
      <?php if ($last): ?>
        <div class="mt-2 text-base font-bold text-slate-800"><?= e($last['invoice_name']) ?></div>
        <div class="mt-2 text-lg font-bold text-indigo-600"><?= vnd($last['total']) ?></div>
        <div class="mt-2"><?= $last['paid'] ? '<span class="badge bg-emerald-100 text-emerald-700">Đã thanh toán</span>' : '<span class="badge bg-amber-100 text-amber-700">Chưa thanh toán</span>' ?></div>
        <div class="mt-3"><a class="btn-ghost btn-sm" href="invoice_print.php?id=<?= (int)$last['id'] ?>">🖨 Xem / In hoá đơn</a></div>
      <?php else: ?>
        <p class="mt-2 text-sm text-slate-500">Chưa có hoá đơn nào.</p>
      <?php endif; ?>
    </div>
    <div class="card p-5">
      <div class="text-xs font-semibold text-slate-500">📚 TẤT CẢ HOÁ ĐƠN</div>
      <div class="mt-2 text-3xl font-bold text-slate-800"><?= count($invs) ?></div>
      <div class="mt-3"><a class="btn-primary btn-sm" href="invoices.php">Xem tất cả →</a></div>
    </div>
  </div>
<?php endif; ?>
<?php require 'partials/footer.php'; ?>