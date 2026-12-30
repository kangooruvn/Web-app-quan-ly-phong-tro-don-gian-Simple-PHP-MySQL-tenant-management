<?php
require 'config.php';
require_admin();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    if (($_POST['action'] ?? '') === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        try {
            $st = $pdo->prepare("SELECT COUNT(*) FROM contracts WHERE room_id = ? AND status = 'active'");
            $st->execute([$id]);
            if ((int)$st->fetchColumn() > 0) {
                flash('Không thể xoá: phòng đang có hợp đồng thuê hoạt động.', 'error');
            } else {
                $st = $pdo->prepare('SELECT image FROM rooms WHERE id = ?');
                $st->execute([$id]);
                $img = (string)$st->fetchColumn();
                $pdo->prepare('DELETE FROM rooms WHERE id = ?')->execute([$id]);
                if ($img !== '') {
                    $p = basename($img);
                    if (is_file('uploads/' . $p)) @unlink('uploads/' . $p);
                }
                flash('Đã xoá phòng thành công.');
            }
        } catch (Exception $e) {
            flash('Lỗi khi xoá phòng: ' . $e->getMessage(), 'error');
        }
    }
    redirect('rooms.php');
}

$tab = ($_GET['tab'] ?? 'all');
if (!in_array($tab, ['all', 'empty', 'rented'], true)) $tab = 'all';

// Đếm số lượng phòng an toàn
$cnt = ['all' => 0, 'emp' => 0, 'ren' => 0];
try {
    $res = $pdo->query("SELECT COUNT(*) AS all_cnt, SUM(status='empty') AS emp, SUM(status='rented') AS ren FROM rooms")->fetch();
    if ($res) {
        $cnt['all'] = (int)($res['all_cnt'] ?? 0);
        $cnt['emp'] = (int)($res['emp'] ?? 0);
        $cnt['ren'] = (int)($res['ren'] ?? 0);
    }
} catch (Exception $e) {}

// Truy vấn danh sách phòng an toàn (tránh lỗi nếu bảng contracts chưa có)
$rooms = [];
try {
    $sql = "SELECT r.*,
           (SELECT u.full_name FROM contracts c JOIN users u ON u.id = c.tenant_id WHERE c.room_id = r.id AND c.status = 'active' LIMIT 1) AS tenant_name,
           (SELECT c.rent FROM contracts c WHERE c.room_id = r.id AND c.status = 'active' LIMIT 1) AS rent
           FROM rooms r";
    $params = [];
    if ($tab !== 'all') { $sql .= ' WHERE r.status = ?'; $params[] = $tab; }
    $sql .= ' ORDER BY r.name';
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rooms = $st->fetchAll() ?: [];
} catch (Exception $e) {
    // Fallback nếu câu lệnh phức tạp lỗi thì query bảng rooms đơn giản
    $sql = "SELECT * FROM rooms";
    $params = [];
    if ($tab !== 'all') { $sql .= ' WHERE status = ?'; $params[] = $tab; }
    $sql .= ' ORDER BY name';
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rooms = $st->fetchAll() ?: [];
}

$tabs = [
    ['all', 'Tất cả', $cnt['all']],
    ['empty', 'Đang trống', $cnt['emp']],
    ['rented', 'Đang cho thuê', $cnt['ren']],
];
$pageTitle = 'Phòng trọ';
require 'partials/header.php';
?>

<div class="mb-5 flex flex-wrap items-center justify-between gap-3">
  <div class="flex flex-wrap gap-2">
    <?php foreach ($tabs as $t): ?>
      <a href="rooms.php?tab=<?= $t[0] ?>" class="rounded-full px-4 py-1.5 text-sm font-semibold <?= $tab === $t[0] ? 'bg-indigo-600 text-white' : 'bg-white text-slate-600 border border-slate-300 hover:bg-slate-50' ?>"><?= $t[1] ?> (<?= $t[2] ?>)</a>
    <?php endforeach; ?>
  </div>
  <a class="btn-primary" href="room_form.php">＋ Thêm phòng</a>
</div>

<div class="card overflow-hidden">
  <div class="overflow-x-auto">
    <table class="min-w-full">
      <thead>
        <tr>
          <th class="th">Ảnh</th><th class="th">Tên phòng</th><th class="th">Địa chỉ</th>
          <th class="th">Diện tích</th><th class="th">Trạng thái</th><th class="th">Đang thuê</th>
          <th class="th">Tiền thuê</th><th class="th"></th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$rooms): ?>
          <tr><td class="td text-slate-400" colspan="8">Chưa có phòng nào. Hãy bấm “Thêm phòng”.</td></tr>
        <?php endif; ?>
        <?php foreach ($rooms as $r): ?>
          <tr class="hover:bg-slate-50">
            <td class="td">
              <?php if (!empty($r['image']) && is_file($r['image'])): ?>
                <img src="<?= e($r['image']) ?>" alt="" class="h-12 w-16 rounded-lg object-cover">
              <?php else: ?>
                <div class="grid h-12 w-16 place-items-center rounded-lg bg-slate-100 text-lg text-slate-300">🏠</div>
              <?php endif; ?>
            </td>
            <td class="td font-semibold text-slate-800"><?= e($r['name']) ?></td>
            <td class="td"><?= e($r['address']) ?: '—' ?></td>
            <td class="td"><?= number_format((float)($r['area'] ?? 0), 2, ',', '') ?> m²</td>
            <td class="td">
              <?= ($r['status'] ?? '') === 'rented'
                ? '<span class="badge bg-indigo-100 text-indigo-700">Đang cho thuê</span>'
                : '<span class="badge bg-emerald-100 text-emerald-700">Trống</span>' ?>
            </td>
            <td class="td"><?= isset($r['tenant_name']) && $r['tenant_name'] ? e($r['tenant_name']) : '<span class="text-slate-300">—</span>' ?></td>
            <td class="td"><?= isset($r['rent']) && $r['rent'] !== null ? vnd($r['rent']) : '—' ?></td>
            <td class="td whitespace-nowrap text-right">
              <a class="btn-ghost btn-sm" href="room_detail.php?id=<?= (int)$r['id'] ?>">Chi tiết</a>
              <a class="btn-ghost btn-sm" href="room_form.php?id=<?= (int)$r['id'] ?>">Sửa</a>
              <form method="post" class="inline" onsubmit="return confirmSubmit('Xoá phòng này?')">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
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