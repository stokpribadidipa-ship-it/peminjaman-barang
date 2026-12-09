<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';

$adminId = filter_var($_SESSION['admin']['id_user'] ?? null, FILTER_VALIDATE_INT);
$adminId = $adminId !== false && $adminId !== null && $adminId > 0 ? $adminId : 0;
$profileStatement = $pdo->prepare(
    "SELECT id_user, nama_lengkap, username, email, foto_profil, no_telp, status, created_at, password
     FROM users
     WHERE id_user = ? AND role = 'admin' AND status = 'aktif'
     LIMIT 1"
);
$profileStatement->execute([$adminId]);
$profile = $profileStatement->fetch();
if (!$profile) {
    unset($_SESSION['admin']);
    session_regenerate_id(true);
    redirect('/peminjaman_barang/login.php');
}

$_SESSION['admin']['id_user'] = (int) $profile['id_user'];
$_SESSION['admin']['nama_lengkap'] = $profile['nama_lengkap'];
$_SESSION['admin']['username'] = $profile['username'];
$_SESSION['admin']['role'] = 'admin';

$errorMessage = '';
$successMessage = flash('success');
$warningMessage = flash('warning');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'profile') {
            $name = trim((string) ($_POST['nama_lengkap'] ?? ''));
            $username = trim((string) ($_POST['username'] ?? ''));
            $email = trim((string) ($_POST['email'] ?? ''));
            $phone = trim((string) ($_POST['no_telp'] ?? ''));
            if ($name === '' || mb_strlen($name) > 100) {
                throw new InvalidArgumentException('Nama lengkap wajib diisi dan maksimal 100 karakter.');
            }
            if (!preg_match('/\A[a-zA-Z0-9._-]{3,50}\z/', $username)) {
                throw new InvalidArgumentException('Username harus 3–50 karakter dan hanya berisi huruf, angka, titik, garis bawah, atau tanda hubung.');
            }
            if ($email !== '' && (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
                throw new InvalidArgumentException('Alamat email tidak valid atau melebihi 254 karakter.');
            }
            if (!is_valid_phone_number($phone)) {
                throw new InvalidArgumentException('Nomor telepon wajib 10 sampai 13 digit angka.');
            }


            $duplicateStatement = $pdo->prepare(
                'SELECT COUNT(*) FROM users WHERE username = ? AND id_user <> ?'
            );
            $duplicateStatement->execute([$username, $adminId]);
            if ((int) $duplicateStatement->fetchColumn() > 0) {
                throw new InvalidArgumentException('Username sudah digunakan akun lain.');
            }

            $newImagePath = null;
            if (isset($_FILES['foto_profil'])) {
                $newImagePath = save_profile_image($_FILES['foto_profil']);
            }
            $oldImagePath = is_string($profile['foto_profil']) ? $profile['foto_profil'] : null;

            try {
                $pdo->beginTransaction();
                $updateStatement = $pdo->prepare(
                    "UPDATE users
                     SET nama_lengkap = ?, username = ?, email = ?, no_telp = ?, foto_profil = COALESCE(?, foto_profil)
                     WHERE id_user = ? AND role = 'admin' AND status = 'aktif'"
                );
                $updateStatement->execute([
                    $name,
                    $username,
                    $email !== '' ? $email : null,
                    $phone,
                    $newImagePath,
                    $adminId,
                ]);
                log_activity($pdo, $adminId, 'PROFIL DIPERBARUI', 'Administrator memperbarui informasi profil.');
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($newImagePath !== null) {
                    delete_profile_image($newImagePath);
                }
                throw $exception;
            }

            $_SESSION['admin']['nama_lengkap'] = $name;
            $_SESSION['admin']['username'] = $username;
            if ($newImagePath !== null && $oldImagePath !== $newImagePath && !delete_profile_image($oldImagePath)) {
                error_log('Foto profil lama Admin ID ' . $adminId . ' gagal dihapus setelah penggantian.');
                flash('warning', 'Profil tersimpan, tetapi foto lama tidak dapat dibersihkan dari penyimpanan.');
            }
            flash('success', 'Profil Admin berhasil diperbarui.');
            redirect('index.php');
        }

        if ($action === 'password') {
            $currentPassword = (string) ($_POST['current_password'] ?? '');
            $newPassword = (string) ($_POST['new_password'] ?? '');
            $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
            $pdo->beginTransaction();
            $passwordStatement = $pdo->prepare(
                "SELECT password FROM users
                 WHERE id_user = ? AND role = 'admin' AND status = 'aktif'
                 FOR UPDATE"
            );
            $passwordStatement->execute([$adminId]);
            $storedPassword = $passwordStatement->fetchColumn();
            if (!is_string($storedPassword) || !password_verify($currentPassword, $storedPassword)) {
                throw new InvalidArgumentException('Password lama tidak sesuai.');
            }
            if (strlen($newPassword) < 8 || strlen($newPassword) > 72 || $newPassword !== $confirmPassword) {
                throw new InvalidArgumentException('Password baru harus 8–72 byte dan sama dengan konfirmasi.');
            }
            $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
            if (!is_string($passwordHash)) {
                throw new RuntimeException('Password baru gagal diamankan.');
            }
            $updateStatement = $pdo->prepare(
                "UPDATE users SET password = ? WHERE id_user = ? AND role = 'admin' AND status = 'aktif'"
            );
            $updateStatement->execute([$passwordHash, $adminId]);
            log_activity($pdo, $adminId, 'PASSWORD DIPERBARUI', 'Administrator mengganti password akun.');
            $pdo->commit();
            session_regenerate_id(true);
            flash('success', 'Password Admin berhasil diperbarui.');
            redirect('index.php');
        }

        throw new InvalidArgumentException('Tindakan profil tidak valid.');
    } catch (InvalidArgumentException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $errorMessage = $exception->getMessage();
    } catch (RuntimeException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Admin gagal memperbarui profil ID ' . $adminId . ': ' . $exception->getMessage());
        $errorInfo = $exception instanceof PDOException ? $exception->errorInfo : null;
        $errorMessage = is_array($errorInfo) && ($errorInfo[0] ?? null) === '23000'
            ? 'Username tersebut sudah digunakan akun lain.'
            : 'Profil tidak dapat diperbarui. Silakan coba kembali.';
    }

    $profileStatement->execute([$adminId]);
    $profile = $profileStatement->fetch();
}

$profileImageUrl = profile_image_url(is_string($profile['foto_profil']) ? $profile['foto_profil'] : null);
$pageTitle = 'Profil Admin';
$activePage = 'profil';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
?>
<main class="main-content">
    <div class="page-heading"><div><h1>Profil Admin</h1><nav class="breadcrumb">Informasi akun dan keamanan Administrator</nav></div></div>
    <?php if ($successMessage): ?><div class="alert alert-success"><?= e($successMessage) ?></div><?php endif; ?>
    <?php if ($warningMessage): ?><div class="alert alert-warning"><?= e($warningMessage) ?></div><?php endif; ?>
    <?php if ($errorMessage): ?><div class="alert alert-danger"><?= e($errorMessage) ?></div><?php endif; ?>
    <div class="row g-3">
        <section class="col-lg-5">
            <div class="card-panel h-100">
                <h5>Informasi Akun</h5>
                <div class="d-flex align-items-center gap-3 mb-4">
                    <?php if ($profileImageUrl !== null): ?>
                        <img id="profilePreview" src="<?= e($profileImageUrl) ?>" alt="Foto profil Admin" class="rounded-circle object-fit-cover" width="92" height="92">
                    <?php else: ?>
                        <div id="profilePlaceholder" class="rounded-circle bg-light text-primary d-flex align-items-center justify-content-center" style="width:92px;height:92px;font-size:2.5rem"><i class="bi bi-person-circle"></i></div>
                        <img id="profilePreview" class="rounded-circle object-fit-cover d-none" alt="Preview foto profil" width="92" height="92">
                    <?php endif; ?>
                    <div><h2 class="h5 mb-1"><?= e($profile['nama_lengkap']) ?></h2><span class="badge text-bg-primary">Administrator</span></div>
                </div>
                <dl class="row mb-0">
                    <dt class="col-sm-5">Username</dt><dd class="col-sm-7"><?= e($profile['username']) ?></dd>
                    <dt class="col-sm-5">Email</dt><dd class="col-sm-7"><?= e($profile['email'] ?: '-') ?></dd>
                    <dt class="col-sm-5">Telepon</dt><dd class="col-sm-7"><?= e($profile['no_telp'] ?: '-') ?></dd>
                    <dt class="col-sm-5">Status akun</dt><dd class="col-sm-7"><?= e(ucfirst($profile['status'])) ?></dd>
                    <dt class="col-sm-5">Dibuat</dt><dd class="col-sm-7"><?= e(date('d/m/Y H:i', strtotime($profile['created_at']))) ?></dd>
                </dl>
            </div>
        </section>
        <section class="col-lg-7">
            <div class="card-panel mb-3">
                <h5>Edit Profil</h5>
                <form method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="profile">
                    <div class="mb-3"><label class="form-label" for="profileName">Nama lengkap</label><input class="form-control" id="profileName" name="nama_lengkap" maxlength="100" required value="<?= e($profile['nama_lengkap']) ?>"></div>
                    <div class="mb-3"><label class="form-label" for="profileUsername">Username</label><input class="form-control" id="profileUsername" name="username" minlength="3" maxlength="50" pattern="[A-Za-z0-9._-]+" required value="<?= e($profile['username']) ?>"></div>
                    <div class="mb-3"><label class="form-label" for="profileEmail">Email</label><input class="form-control" id="profileEmail" name="email" type="email" maxlength="254" value="<?= e($profile['email'] ?? '') ?>"></div>
                    <div class="mb-3"><label class="form-label" for="profilePhone">Nomor telepon</label><input class="form-control" id="profilePhone" name="no_telp" type="tel" minlength="10" maxlength="13" pattern="[0-9]{10,13}" inputmode="numeric" autocomplete="tel" placeholder="Masukkan nomor telepon" required value="<?= e($profile['no_telp'] ?? '') ?>"></div>
                    <div class="mb-3"><label class="form-label" for="profilePhoto">Foto profil (JPG, JPEG, PNG, WEBP; maks. 2 MB)</label><input class="form-control" id="profilePhoto" name="foto_profil" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"></div>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-save me-1"></i>Simpan Profil</button>
                </form>
            </div>
            <div class="card-panel">
                <h5>Ganti Password</h5>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="password">
                    <div class="mb-3"><label class="form-label" for="currentPassword">Password lama</label><input class="form-control" id="currentPassword" name="current_password" type="password" autocomplete="current-password" required></div>
                    <div class="mb-3"><label class="form-label" for="newPassword">Password baru</label><input class="form-control" id="newPassword" name="new_password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required></div>
                    <div class="mb-3"><label class="form-label" for="confirmPassword">Konfirmasi password baru</label><input class="form-control" id="confirmPassword" name="confirm_password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required></div>
                    <button class="btn btn-outline-primary" type="submit">Ganti Password</button>
                </form>
            </div>
        </section>
    </div>
</main>
<script>
const profilePhotoInput = document.getElementById('profilePhoto');
const profilePreview = document.getElementById('profilePreview');
const profilePlaceholder = document.getElementById('profilePlaceholder');
profilePhotoInput.addEventListener('change', () => {
    const file = profilePhotoInput.files && profilePhotoInput.files[0];
    if (!file) return;
    profilePreview.src = URL.createObjectURL(file);
    profilePreview.classList.remove('d-none');
    if (profilePlaceholder) profilePlaceholder.classList.add('d-none');
});
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
