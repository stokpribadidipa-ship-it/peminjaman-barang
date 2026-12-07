<?php
declare(strict_types=1);require_once __DIR__.'/../../includes/auth.php';require_once __DIR__.'/../../config/database.php';
$id=(int)($_GET['id']??0);$stmt=$pdo->prepare('SELECT * FROM kategori WHERE id_kategori=?');$stmt->execute([$id]);$c=$stmt->fetch();if(!$c)redirect('index.php');$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){verify_csrf();try{$stmt=$pdo->prepare('DELETE FROM kategori WHERE id_kategori=?');$stmt->execute([$id]);log_activity($pdo,(int)$_SESSION['admin']['id_user'],'HAPUS KATEGORI',"Menghapus kategori {$c['nama_kategori']}.");flash('success','Kategori berhasil dihapus.');redirect('index.php');}catch(PDOException $e){$error='Kategori tidak dapat dihapus karena masih digunakan oleh barang.';}}
$pageTitle='Hapus Kategori';$activePage='kategori';require_once __DIR__.'/../../includes/header.php';require_once __DIR__.'/../../includes/sidebar.php';require_once __DIR__.'/../../includes/navbar.php';
?>
<main class="main-content"><div class="page-heading"><div><h1>Hapus Kategori</h1></div><a class="btn btn-outline-secondary" href="index.php">Kembali</a></div><div class="card-panel"><div class="alert alert-warning">Hapus kategori <strong><?=e($c['nama_kategori'])?></strong>?</div><?php if($error):?><div class="alert alert-danger"><?=e($error)?></div><?php endif;?> <form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><button class="btn btn-danger">Ya, Hapus</button> <a class="btn btn-outline-secondary" href="index.php">Batal</a></form></div></main>
<?php require_once __DIR__.'/../../includes/footer.php'; ?>
