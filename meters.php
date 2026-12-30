<?php
require 'config.php';
require_admin();
$pdo = db();

list($m, $y) = prev_month();
if (isset($_GET['m'], $_GET['y'])) {
    $m2 = (int)$_GET['m']; $y2 = (int)$_GET['y'];
    if ($m2 >= 1 && $m2 <= 12 && $y2 >= 2000 && $y2 <= 2100) { $m = $m2; $y = $y2; }
}
$s = get_settings($pdo);

// Lấy danh sách phòng
$rooms = $pdo->query('SELECT id, name FROM rooms ORDER BY name')->fetchAll();

// Lấy dữ liệu đã có của tháng hiện tại
$map = [];
try {
    $st = $pdo->prepare('SELECT * FROM meters WHERE month=? AND year=?');
    $st->execute([$m, $y]);
    foreach ($st->fetchAll() as $row) $map[$row['room_id'] . '_' . $row['type']] = $row;
} catch (Exception $e) {}

// Lấy dữ liệu tháng trước để gợi ý
list($pm, $py) = prev_month($m, $y);
$prevMap = [];
try {
    $st = $pdo->prepare('SELECT * FROM meters WHERE month=? AND year=?');
    $st->execute([$pm, $py]);
    foreach ($st->fetchAll() as $row) $prevMap[$row['room_id'] . '_' . $row['type']] = $row;
} catch (Exception $e) {}

// XỬ LÝ LƯU DỮ LIỆU
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $err = [];
    $success_count = 0;

    foreach ($rooms as $r) {
        $rid = $r['id'];
        foreach ([['electric', 'e'], ['water', 'w']] as $pair) {
            $type = $pair[0]; $p = $pair[1];
            
            // Lấy giá trị từ form
            $pv_raw = $_POST[$p . '_prev'][$rid] ?? '';
            $cv_raw = $_POST[$p . '_curr'][$rid] ?? '';
            
            if ($pv_raw === '' && $cv_raw === '') continue;

            $pn = parse_num($pv_raw); 
            $cn = parse_num($cv_raw);
            
            if ($cn < $pn) {
                $err[] = "Phòng {$r['name']} ({$type}): Chỉ số mới ($cn) không được nhỏ hơn chỉ số cũ ($pn)";
                continue;
            }
            
            $dp = ($type === 'electric') ? 1 : 4; 
            $usage = round($cn - $pn, $dp);

            try {
                // Bước 1: Kiểm tra xem đã có bản ghi chưa
                $check = $pdo->prepare("SELECT id FROM meters WHERE room_id = ? AND type = ? AND month = ? AND year = ?");
                $check->execute([$rid, $type, $m, $y]);
                $existing = $check->fetch();

                if ($existing) {
                    // Bước 2: Nếu có rồi thì Update
                    $up = $pdo->prepare("UPDATE meters SET prev_reading = ?, curr_reading = ?, `usage` = ? WHERE id = ?");
                    $up->execute([$pn, $cn, $usage, $existing['id']]);
                } else {
                    // Bước 3: Nếu chưa có thì Insert
                    $ins = $pdo->prepare("INSERT INTO meters (room_id, type, month, year, prev_reading, curr_reading, `usage`) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    $ins->execute([$rid, $type, $m, $y, $pn, $cn, $usage]);
                }
                $success_count++;
            } catch (Exception $e) {
                $err[] = "Lỗi tại phòng {$r['name']} ({$type}): " . $e->getMessage();
            }
        }
    }

    if ($err) {
        flash(implode('<br>', $err), 'error');
    } else {
        flash("Đã lưu thành công $success_count chỉ số cho tháng $m/$y.");
    }
    redirect("meters.php?m=$m&y=$y");
}

$years = range((int)date('Y') - 2, (int)date('Y') + 1);
$pageTitle = 'Chỉ số điện – nước';
require 'partials/header.php';
?>

<div class="mb-5 flex flex-wrap items-center justify-between gap-3">
  <div>
    <h1 class="text-xl font-bold text-slate-800">💡 Chỉ số điện – nước tháng <?= $m ?>/<?= $y ?></h1>
    <p class="text-sm text-slate-500">Nhập số cũ/mới. Điện lấy 1 số thập phân, Nước lấy 4 số thập phân.</p>
  </div>
  <div class="flex gap-2">
    <a class="btn-ghost btn-sm" href="settings.php">⚙️ Đổi đơn giá</a>
  </div>
</div>

<form method="get" class="mb-4 flex items-center gap-2">
  <span class="text-xs font-semibold text-slate-500">Xem tháng:</span>
  <select name="m" class="input-x w-24" onchange="this.form.submit()">
    <?php for ($mm = 1; $mm <= 12; $mm++): ?><option value="<?= $mm ?>" <?= $m === $mm ? 'selected' : '' ?>>Tháng <?= $mm ?></option><?php endfor; ?>
  </select>
  <select name="y" class="input-x w-24" onchange="this.form.submit()">
    <?php foreach ($years as $yy): ?><option value="<?= $yy ?>" <?= $y === $yy ? 'selected' : '' ?>><?= $yy ?></option><?php endforeach; ?>
  </select>
</form>

<form method="post" class="card overflow-hidden">
  <?= csrf_field() ?>
  <div class="overflow-x-auto">
    <table class="min-w-full">
      <thead>
        <tr>
          <th class="th">Phòng</th>
          <th class="th bg-amber-50">⚡ Chỉ cũ (Điện)</th><th class="th bg-amber-50">⚡ Chỉ mới (Điện)</th><th class="th bg-amber-50">Tiêu thụ</th>
          <th class="th bg-blue-50">💧 Chỉ cũ (Nước)</th><th class="th bg-blue-50">💧 Chỉ mới (Nước)</th><th class="th bg-blue-50">Tiêu thụ</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rooms as $r): 
            $rid = $r['id'];
            $er = $map[$rid . '_electric'] ?? null;
            $wr = $map[$rid . '_water'] ?? null;
            
            // Lấy chỉ số mới của tháng trước làm chỉ số cũ của tháng này
            $pe = $prevMap[$rid . '_electric']['curr_reading'] ?? '';
            $pw = $prevMap[$rid . '_water']['curr_reading'] ?? '';
            
            $ep = $er ? $er['prev_reading'] : $pe;
            $ec = $er ? $er['curr_reading'] : '';
            $wp = $wr ? $wr['prev_reading'] : $pw;
            $wc = $wr ? $wr['curr_reading'] : '';
            
            $eU = ($ep !== '' && $ec !== '') ? (float)$ec - (float)$ep : 0;
            $wU = ($wp !== '' && $wc !== '') ? (float)$wc - (float)$wp : 0;
        ?>
          <tr class="hover:bg-slate-50 border-t border-slate-100">
            <td class="td font-bold"><?= e($r['name']) ?></td>
            <!-- ĐIỆN -->
            <td class="td"><input type="number" step="0.1" name="e_prev[<?= $rid ?>]" value="<?= e((string)$ep) ?>" class="input-x w-24" oninput="recalc(<?= $rid ?>)"></td>
            <td class="td"><input type="number" step="0.1" name="e_curr[<?= $rid ?>]" value="<?= e((string)$ec) ?>" class="input-x w-24" oninput="recalc(<?= $rid ?>)"></td>
            <td class="td text-indigo-600 font-bold text-xs"><span id="e_u_<?= $rid ?>"><?= num1($eU) ?></span></td>
            <!-- NƯỚC -->
            <td class="td"><input type="number" step="0.0001" name="w_prev[<?= $rid ?>]" value="<?= e((string)$wp) ?>" class="input-x w-28" oninput="recalc(<?= $rid ?>)"></td>
            <td class="td"><input type="number" step="0.0001" name="w_curr[<?= $rid ?>]" value="<?= e((string)$wc) ?>" class="input-x w-28" oninput="recalc(<?= $rid ?>)"></td>
            <td class="td text-indigo-600 font-bold text-xs"><span id="w_u_<?= $rid ?>"><?= num4($wU) ?></span></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="bg-slate-50 p-4 text-right">
    <button class="btn-primary">💾 Lưu tất cả chỉ số tháng <?= $m ?>/<?= $y ?></button>
  </div>
</form>

<script>
function recalc(rid) {
    const ep = parseFloat(document.getElementsByName('e_prev['+rid+']')[0].value) || 0;
    const ec = parseFloat(document.getElementsByName('e_curr['+rid+']')[0].value) || 0;
    document.getElementById('e_u_'+rid).innerText = Math.max(0, ec - ep).toFixed(1).replace('.', ',');
    
    const wp = parseFloat(document.getElementsByName('w_prev['+rid+']')[0].value) || 0;
    const wc = parseFloat(document.getElementsByName('w_curr['+rid+']')[0].value) || 0;
    document.getElementById('w_u_'+rid).innerText = Math.max(0, wc - wp).toFixed(4).replace('.', ',');
}
</script>
<?php require 'partials/footer.php'; ?>