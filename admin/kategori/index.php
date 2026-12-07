<?php
declare(strict_types=1);require_once __DIR__.'/../../includes/auth.php';require_once __DIR__.'/../../config/database.php';
$pageTitle='Kategori';$activePage='kategori';$search=trim((string)($_GET['q']??''));
$sql='SELECT k.*,COUNT(b.id_barang) jumlah_barang FROM kategori k LEFT JOIN barang b ON b.id_kategori=k.id_kategori';
$params=[];if($search!==''){$sql.=' WHERE k.nama_kategori LIKE ?';$params[]="%$search%";}
$sql.=' GROUP BY k.id_kategori,k.nama_kategori,k.deskripsi ORDER BY k.nama_kategori';$stmt=$pdo->prepare($sql);$stmt->execute($params);$items=$stmt->fetchAll();
$success=flash('success');
require_once __DIR__.'/../../includes/header.php';require_once __DIR__.'/../../includes/sidebar.php';require_once __DIR__.'/../../includes/navbar.php';
?>
<main class="main-content"><div class="page-heading"><div><h1>Kategori</h1><nav class="breadcrumb">Inventaris / Kategori</nav></div><a class="btn btn-primary" href="tambah.php"><i class="bi bi-plus-lg me-1"></i>Tambah Kategori</a></div>
<?php if($success):?><div class="alert alert-success"><?=e($success)?></div><?php endif;?>
<form class="filter-bar row g-2"><div class="col-md-9"><input class="form-control" name="q" value="<?=e($search)?>" placeholder="Cari nama kategori"></div><div class="col-md-3 d-grid"><button class="btn btn-outline-primary">Cari</button></div></form>
<div class="table-modern table-responsive"><table class="table align-middle"><thead><tr><th>Nama Kategori</th><th>Deskripsi</th><th>Jumlah Barang</th><th class="text-end">Aksi</th></tr></thead><tbody><?php foreach($items as$c):?><tr><td><strong><?=e($c['nama_kategori'])?></strong></td><td><?=e($c['deskripsi']??'-')?></td><td><?=e($c['jumlah_barang'])?></td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="edit.php?id=<?=$c['id_kategori']?>"><i class="bi bi-pencil"></i></a> <a class="btn btn-sm btn-outline-danger" href="hapus.php?id=<?=$c['id_kategori']?>"><i class="bi bi-trash"></i></a></td></tr><?php endforeach;if(!$items):?><tr><td colspan="4" class="text-center text-muted py-4">Tidak ada kategori.</td></tr><?php endif;?></tbody></table></div></main>
<?php require_once __DIR__.'/../../includes/footer.php'; ?>
