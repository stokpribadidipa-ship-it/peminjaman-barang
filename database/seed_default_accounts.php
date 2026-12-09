<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('Not found.');
}

require_once __DIR__ . '/../config/database.php';

$accounts = [
    [
        'name' => 'Peminjam Pengujian',
        'username' => 'peminjam',
        'role' => 'peminjam',
        'password_environment' => 'SEED_PEMINJAM_PASSWORD',
        'phone_environment' => 'SEED_PEMINJAM_PHONE',
    ],
    [
        'name' => 'Petugas Pengujian',
        'username' => 'petugas',
        'role' => 'petugas',
        'password_environment' => 'SEED_PETUGAS_PASSWORD',
        'phone_environment' => 'SEED_PETUGAS_PHONE',
    ],
];

try {
    $existingStatement = $pdo->prepare(
        'SELECT id_user, role, status FROM users WHERE username = ? LIMIT 1'
    );
    $insertStatement = $pdo->prepare(
        'INSERT INTO users (nama_lengkap, username, password, role, no_telp, status)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $pending = [];

    foreach ($accounts as $account) {
        $existingStatement->execute([$account['username']]);
        $existing = $existingStatement->fetch();
        if ($existing) {
            printf(
                "SKIP %s: username sudah tersedia (role=%s, status=%s); tidak ada data yang diubah.\n",
                $account['username'],
                $existing['role'],
                $existing['status']
            );
            continue;
        }

        $password = getenv($account['password_environment']);
        if (!is_string($password) || $password === '') {
            throw new RuntimeException(
                'Set environment variable ' . $account['password_environment']
                    . ' untuk akun yang belum tersedia.'
            );
        }
        $phone = getenv($account['phone_environment']);
        if (!is_string($phone) || !preg_match('/\A[0-9]{10,13}\z/', $phone)) {
            throw new RuntimeException(
                'Set environment variable ' . $account['phone_environment']
                    . ' ke nomor telepon 10 sampai 13 digit angka.'
            );
        }
        $pending[] = [$account, $password, $phone];
    }

    $pdo->beginTransaction();
    foreach ($pending as [$account, $password, $phone]) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        if (!is_string($hash)) {
            throw new RuntimeException('Password akun gagal di-hash.');
        }

        try {
            $insertStatement->execute([
                $account['name'],
                $account['username'],
                $hash,
                $account['role'],
                $phone,
                'aktif',
            ]);
            printf("CREATED %s: role=%s, status=aktif.\n", $account['username'], $account['role']);
        } catch (PDOException $exception) {
            $sqlState = is_array($exception->errorInfo)
                ? ($exception->errorInfo[0] ?? null)
                : null;
            if ($sqlState !== '23000') {
                throw $exception;
            }

            $existingStatement->execute([$account['username']]);
            $existing = $existingStatement->fetch();
            if (!$existing) {
                throw $exception;
            }
            printf(
                "SKIP %s: username sudah tersedia (role=%s, status=%s); tidak ada data yang diubah.\n",
                $account['username'],
                $existing['role'],
                $existing['status']
            );
        }
    }
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fwrite(STDERR, 'Seeder gagal: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
