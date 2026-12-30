<?php
require 'config.php';
require_admin();
$pdo = db();
$id = (int)($_GET['id'] ?? 0);
$room = $id ? getRoom($pdo, $id) : null;
if ($id && !$room) { flash('Không tìm thấy phòng.', 'error'); redirect('rooms.php'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $name = trim((string)($_POST['name'] ?? ''));
    if ($name === '') {
        flash('Vui lòng nhập tên phòng.', 'error');
    } else {
        $address = trim((string)($_POST['address'] ?? ''));
        $area = parse_num($_POST['area'] ?? '0');
        $img = $room ? $room['image'] : '';
        if (!empty($_FILES['image']['name']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $f = $_FILES['image'];
            if ($f['error'] !== UPLOAD_ERR_OK) {
                flash('Lỗi khi tải ảnh lên.', 'error');
            } else {
                $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
                    flash('Ảnh chỉ chấp nhận: jpg, jpeg, png, webp, gif.', 'error');
                } else {
                    if (!is_dir('uploads')) @mkdir('uploads', 0775, true);
                    $new = 'uploads/room_' . ($id ?: 'new') . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                    if (move_uploaded_file($f['tmp_name'], $new)) {
                        if ($img !== '') { $p = basename($img); if (is_file('uploads/' . $p)) @unlink('uploads/' . $p); }
                        $img = $new;
                    } else {
                        flash('Không lưu được ảnh.', 'error');
                    }
                }
            }
        }
        if (isset($_POST['remove_image']) && $img !== '') {
            $p = basename($img);
            if (is_file('uploads/' . $p)) @unlink('uploads/' . $p);
            $img = '';
        }
        if ($id) {
            $pdo->prepare('UPDATE rooms SET name=?, address=?, area=?, image=? WHERE id=?')
                ->execute([$name, $address, $area, $img, $id]);
            flash('Đã cập nhật phòng "' . $name . '".');
            redirect('room_detail.php?id=' . $id);
        } else {
            $ins = $pdo->prepare("INSERT INTO rooms (name, address, area, image, status) VALUES (?,?,?,?, 'empty')");
            $ins->execute([$name, $address, $area, $img]);
            flash('Đã thêm phòng "' . $name . '".');
            redirect('room_detail.php?id=' . (int)$pdo->lastInsertId());
        }
    }
}
$pageTitle = $room ? 'Sửa phòng' : 'Thêm phòng';
require 'partials/header.php';
?>

<div class="mx-auto max-w-2xl">
  <a class="text-sm text-indigo-600 hover:underline" href="rooms.php">← Danh sách phòng</a>
  <div class="card mt-3 p-5">
    <h1 class="mb-4 text-lg font-bold text-slate-800"><?= $room ? '✏️ Sửa phòng: ' . e($room['name']) : '🏢 Thêm phòng trọ mới' ?></h1>
    <form method="post" enctype="multipart/form-data" class="grid gap-4 sm:grid-cols-2">
      <?= csrf_field() ?>
      <div><label class="label">Tên phòng *</label>
        <input name="name" required class="input" value="<?= e($room['name'] ?? '') ?>" placeholder="VD: Phòng A1"></div>
      <div><label class="label">Diện tích (m²)</label>
        <input type="number" step="0.01" min="0" name="area" class="input" value="<?= e($room['area'] ?? '') ?>" placeholder="VD: 25"></div>
      <div class="sm:col-span-2"><label class="label">Địa chỉ</label>
        <input name="address" class="input" value="<?= e($room['address'] ?? '') ?>" placeholder="VD: 123 Nguyễn Văn A, Quận 1"></div>
      <div class="sm:col-span-2">
        <label class="label">Ảnh phòng trọ</label>
        <?php if ($room && $room['image'] !== ''): ?>
          <img src="<?= e($room['image']) ?>" alt="" class="mb-2 h-32 w-44 rounded-lg border border-slate-200 object-cover">
        <?php endif; ?>
        <input type="file" name="image" accept="image/*" class="block w-full text-sm text-slate-500 file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-50 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-indigo-700 hover:file:bg-indigo-100">
        <?php if ($room): ?>
          <label class="mt-2 flex items-center gap-2 text-sm text-slate-600">
            <input type="checkbox" name="remove_image" value="1" class="h-4 w-4 rounded border-slate-300 text-indigo-600"> Xỏá ảnh hiện tại
          </label>
        <?php endif; ?>
      </div>
      <div class="flex gap-2 sm:col-span-2">
        <button class="btn-primary"><?= $room ? '💾 Lưu thay đổi' : '➕ Thêm phòng' ?></button>
        <a class="btn-ghost" href="rooms.php">Huỷ</a>
      </div>
    </form>
  </div>
</div>
<?php require 'partials/footer.php'; ?>