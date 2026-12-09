<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/role_auth.php';
$user = require_role_user('peminjam');
$role = 'peminjam';
$pageTitle = 'Profil Saya';
$activePage = 'profil';
$profileStatement = $pdo->prepare('SELECT nama_lengkap, username, no_telp FROM users WHERE id_user = ?');
$profileStatement->execute([$user['id_user']]);
$profile = $profileStatement->fetch();
$errorMessage = '';
$successMessage = flash('success');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'profile') {
            $name = trim((string) ($_POST['nama_lengkap'] ?? ''));
            $phone = trim((string) ($_POST['no_telp'] ?? ''));
            if ($name === '' || mb_strlen($name) > 100) {
                throw new InvalidArgumentException('Nama wajib diisi dan maksimal 100 karakter.');
            }
            if (!is_valid_phone_number($phone)) {
                throw new InvalidArgumentException('Nomor telepon wajib 10 sampai 13 digit angka.');
            }
            $update = $pdo->prepare('UPDATE users SET nama_lengkap = ?, no_telp = ? WHERE id_user = ? AND role = \'peminjam\'');
            $update->execute([$name, $phone, $user['id_user']]);
            $_SESSION['user']['nama_lengkap'] = $name;
            flash('success', 'Informasi profil berhasil diperbarui.');
            redirect('profil.php');
        }

        if ($action === 'password') {
            $currentPassword = (string) ($_POST['current_password'] ?? '');
            $newPassword = (string) ($_POST['new_password'] ?? '');
            $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
            $passwordStatement = $pdo->prepare('SELECT password FROM users WHERE id_user = ? AND role = \'peminjam\'');
            $passwordStatement->execute([$user['id_user']]);
            $storedPassword = $passwordStatement->fetchColumn();
            if (!is_string($storedPassword) || !password_verify($currentPassword, $storedPassword)) {
                throw new InvalidArgumentException('Password saat ini tidak sesuai.');
            }
            if (strlen($newPassword) < 8 || strlen($newPassword) > 72 || $newPassword !== $confirmPassword) {
                throw new InvalidArgumentException('Password baru harus 8 sampai 72 byte dan sama dengan konfirmasi.');
            }
            $update = $pdo->prepare('UPDATE users SET password = ? WHERE id_user = ? AND role = \'peminjam\'');
            $update->execute([password_hash($newPassword, PASSWORD_DEFAULT), $user['id_user']]);
            session_regenerate_id(true);
            flash('success', 'Password berhasil diperbarui.');
            redirect('profil.php');
        }
        throw new InvalidArgumentException('Tindakan profil tidak valid.');
    } catch (InvalidArgumentException $exception) {
        $errorMessage = $exception->getMessage();
    } catch (PDOException $exception) {
        error_log('Peminjam gagal memperbarui profil ID ' . $user['id_user'] . ': ' . $exception->getMessage());
        $errorMessage = 'Profil tidak dapat diperbarui. Silakan coba kembali.';
    }
}

$profileStatement->execute([$user['id_user']]);
$profile = $profileStatement->fetch();
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/role_sidebar.php';
require_once __DIR__ . '/../includes/role_navbar.php';
?>
<main class="main-content">
    <div class="page-heading"><div><h1>Profil Saya</h1><nav class="breadcrumb">Informasi akun dan keamanan</nav></div></div>
    <?php if ($successMessage): ?><div class="alert alert-success"><?= e($successMessage) ?></div><?php endif; ?>
    <?php if ($errorMessage): ?><div class="alert alert-danger"><?= e($errorMessage) ?></div><?php endif; ?>
    <div class="row g-3">
        <section class="col-lg-6"><div class="card-panel"><h5>Informasi Profil</h5>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="profile">
                <div class="mb-3"><label class="form-label" for="profileName">Nama lengkap</label><input class="form-control" id="profileName" name="nama_lengkap" maxlength="100" required value="<?= e($profile['nama_lengkap']) ?>"></div>
                <div class="mb-3"><label class="form-label" for="profileUsername">Username</label><input class="form-control" id="profileUsername" readonly value="<?= e($profile['username']) ?>"></div>
                <div class="mb-3"><label class="form-label" for="profilePhone">Nomor telepon</label><input class="form-control" id="profilePhone" name="no_telp" type="tel" minlength="10" maxlength="13" pattern="[0-9]{10,13}" inputmode="numeric" autocomplete="tel" placeholder="Masukkan nomor telepon" required value="<?= e($profile['no_telp'] ?? '') ?>"></div>
                <button class="btn btn-primary">Simpan Profil</button>
            </form>
        </div></section>
        <section class="col-lg-6"><div class="card-panel"><h5>Ganti Password</h5>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="password">
                <div class="mb-3"><label class="form-label" for="currentPassword">Password saat ini</label><input class="form-control" id="currentPassword" name="current_password" type="password" autocomplete="current-password" required></div>
                <div class="mb-3"><label class="form-label" for="newPassword">Password baru</label><input class="form-control" id="newPassword" name="new_password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required></div>
                <div class="mb-3"><label class="form-label" for="confirmPassword">Konfirmasi password baru</label><input class="form-control" id="confirmPassword" name="confirm_password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required></div>
                <button class="btn btn-outline-primary">Ganti Password</button>
            </form>
        </div></section>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
