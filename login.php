<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/database.php';

if (isset($_SESSION['admin'])) {
    redirect('/peminjaman_barang/admin/dashboard.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $user = $stmt->fetch();
    $valid = false;
    if ($user) {
        $hash = (string) $user['password'];
        if (str_starts_with($hash, '$2y$') || str_starts_with($hash, '$2b$') || str_starts_with($hash, '$argon')) {
            $valid = password_verify($password, $hash);
        } else {
            $valid = hash_equals($hash, $password);
        }
    }

    if (!$valid || ($user['role'] ?? '') !== 'admin' || ($user['status'] ?? '') !== 'aktif') {
        $error = 'Username atau password salah, atau akun tidak berhak masuk.';
    } else {
        session_regenerate_id(true);
        $_SESSION['admin'] = [
            'id_user' => (int) $user['id_user'],
            'nama_lengkap' => $user['nama_lengkap'],
            'username' => $user['username'],
            'role' => $user['role'],
        ];
        log_activity($pdo, (int) $user['id_user'], 'LOGIN', 'Admin berhasil masuk ke aplikasi.');
        redirect('/peminjaman_barang/admin/dashboard.php');
    }
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login Admin | Inventaris Barang</title>
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
        rel="stylesheet"
    >
    <link
        href="/peminjaman_barang/assets/css/style.css?v=<?= e((string) filemtime(__DIR__ . '/assets/css/style.css')) ?>"
        rel="stylesheet"
    >
</head>
<body class="login-page">
    <main class="login-shell">
        <section class="login-visual d-none d-lg-flex">
            <div class="login-brand">
                <i class="bi bi-boxes"></i>
                <span>Inventaris</span>
            </div>
            <div>
                <h1>Kelola aset dengan<br>lebih teratur.</h1>
                <p>
                    Pantau stok, peminjaman, pengembalian, dan identitas barcode
                    dalam satu dashboard.
                </p>
            </div>
        </section>

        <section class="login-form-wrap">
            <div class="login-form">
                <div class="login-mobile-brand d-lg-none">
                    <i class="bi bi-boxes"></i> Inventaris
                </div>
                <h2>Selamat datang</h2>
                <p class="text-muted mb-4">Masuk sebagai administrator</p>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= e($error) ?></div>
                <?php endif; ?>

                <form method="post" autocomplete="on">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                    <label class="form-label" for="username">Username</label>
                    <div class="input-group mb-3">
                        <span class="input-group-text">
                            <i class="bi bi-person"></i>
                        </span>
                        <input
                            class="form-control"
                            id="username"
                            name="username"
                            required
                            autofocus
                            value="<?= e($_POST['username'] ?? '') ?>"
                        >
                    </div>

                    <label class="form-label" for="password">Password</label>
                    <div class="input-group mb-4">
                        <span class="input-group-text">
                            <i class="bi bi-lock"></i>
                        </span>
                        <input
                            class="form-control"
                            type="password"
                            id="password"
                            name="password"
                            required
                        >
                    </div>

                    <button class="btn btn-primary w-100 py-2" type="submit">
                        Masuk <i class="bi bi-arrow-right ms-1"></i>
                    </button>
                </form>
            </div>
        </section>
    </main>
</body>
</html>
