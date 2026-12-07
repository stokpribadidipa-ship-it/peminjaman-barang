<?php
declare(strict_types=1);require_once __DIR__.'/../../includes/auth.php';require_once __DIR__.'/../../config/database.php';
$pageTitle='Barcode';$activePage='barcode';$search=trim((string)($_GET['q']??''));$scan=trim((string)($_GET['scan']??''));$kategori=(int)($_GET['kategori']??0);
$where=['1=1'];$params=[];if($scan!==''){$where[]='(b.barcode=? OR b.kode_barang=? OR (LEFT(?,CHAR_LENGTH(b.kode_barang))=b.kode_barang AND SUBSTRING(?,CHAR_LENGTH(b.kode_barang)+1) REGEXP \'^[0-9]{2,}$\'))';array_push($params,$scan,$scan,$scan,$scan);}elseif($search!==''){$where[]='(b.nama_barang LIKE ? OR b.kode_barang LIKE ? OR b.barcode LIKE ?)';$params[]="%$search%";$params[]="%$search%";$params[]="%$search%";}if($kategori>0){$where[]='b.id_kategori=?';$params[]=$kategori;}
$sql='SELECT b.*,k.nama_kategori FROM barang b JOIN kategori k ON k.id_kategori=b.id_kategori WHERE '.implode(' AND ',$where).' ORDER BY b.nama_barang';$stmt=$pdo->prepare($sql);$stmt->execute($params);$items=$stmt->fetchAll();$cats=$pdo->query('SELECT * FROM kategori ORDER BY nama_kategori')->fetchAll();
require_once __DIR__.'/../../includes/header.php';require_once __DIR__.'/../../includes/sidebar.php';require_once __DIR__.'/../../includes/navbar.php';
?>
<main class="main-content"><div class="page-heading"><div><h1>Barcode Inventaris</h1><nav class="breadcrumb">Inventaris / Barcode</nav></div></div>
<div class="card-panel mb-3">
<h5><i class="bi bi-upc-scan me-1"></i>Scan Barcode</h5>
<p class="text-muted small mb-3">Gunakan scanner USB (arahkan ke kolom lalu scan) atau kamera perangkat.</p>
<form id="scanForm" class="row g-2 align-items-end">
<div class="col-md-8"><label class="form-label small" for="scanInput">Kode hasil scan</label><input class="form-control" id="scanInput" placeholder="Scan barcode lalu tekan Enter" autocomplete="off"></div>
<div class="col-md-2 d-grid"><button class="btn btn-primary" type="submit"><i class="bi bi-search me-1"></i>Cari</button></div>
<div class="col-md-2 d-grid"><button class="btn btn-outline-primary" type="button" id="cameraToggle"><i class="bi bi-camera me-1"></i>Scan Kamera</button></div>
</form>
<div id="scanStatus" class="small mt-2" role="status"><?= $scan!=='' ? ($items ? 'Barcode ditemukan: '.e($items[0]['nama_barang']) : 'Tidak ditemukan barang dengan kode barcode tersebut.') : '' ?></div>
<div id="cameraScanner" class="scanner-camera d-none mt-3"><video id="scannerVideo" playsinline muted></video></div>
</div>
<form class="filter-bar row g-2 align-items-end"><div class="col-md-6"><label class="form-label small">Cari barang</label><input class="form-control" name="q" value="<?=e($search)?>" placeholder="Nama atau kode barang"></div><div class="col-md-4"><label class="form-label small">Kategori</label><select class="form-select" name="kategori"><option value="0">Semua kategori</option><?php foreach($cats as$c):?><option value="<?=$c['id_kategori']?>" <?=$kategori==$c['id_kategori']?'selected':''?>><?=e($c['nama_kategori'])?></option><?php endforeach;?></select></div><div class="col-md-2 d-grid"><button class="btn btn-outline-primary">Filter</button></div></form>
<div class="row g-3"><div class="col-lg-7"><div class="table-modern table-responsive"><table class="table align-middle"><thead><tr><th><input type="checkbox" id="selectAll"></th><th>Kode</th><th>Nama Barang</th><th>Stok / Label</th><th>Ukuran</th><th></th></tr></thead><tbody><?php foreach($items as$b):?><tr><td><input type="checkbox" class="item-check" value="<?=$b['id_barang']?>"></td><td><code><?=e($b['kode_barang'])?></code></td><td><?=e($b['nama_barang'])?></td><td><?=e($b['stok'])?> label</td><td><select class="form-select form-select-sm item-size"><option value="large">Besar 50 × 20 mm</option><option value="small">Kecil 30 × 10 mm</option></select></td><td><a class="btn btn-sm btn-outline-primary" href="preview.php?id=<?=$b['id_barang']?>">Preview</a></td></tr><?php endforeach;?></tbody></table></div></div>
<div class="col-lg-5"><div class="card-panel"><h5>Cetak Barcode</h5><p class="text-muted small">Pilih barang, pilih ukuran pada daftar, lalu cetak.</p><button class="btn btn-primary w-100 mb-2" id="printSelected"><i class="bi bi-printer me-1"></i>Cetak Barang Dipilih</button><a class="btn btn-outline-primary w-100" id="previewSelected" href="#">Preview Dipilih</a></div></div></div>
</main>
<script>
document.getElementById('selectAll').addEventListener('change',e=>document.querySelectorAll('.item-check').forEach(x=>x.checked=e.target.checked));
function selectedIds(){return [...document.querySelectorAll('.item-check:checked')].map(x=>x.value)}
function selectedMap(){const selected=[];document.querySelectorAll('tr').forEach(row=>{const check=row.querySelector('.item-check');const size=row.querySelector('.item-size');if(check&&check.checked&&size)selected.push(check.value+':'+size.value)});return selected.join(',')}
document.getElementById('previewSelected').addEventListener('click',e=>{e.preventDefault();const map=selectedMap();if(!map)return alert('Pilih minimal satu barang.');location.href='cetak.php?ids='+encodeURIComponent(selectedIds().join(','))+'&size=mixed&sizes='+encodeURIComponent(map);});
document.getElementById('printSelected').addEventListener('click',()=>{const map=selectedMap();if(!map)return alert('Pilih minimal satu barang.');window.open('cetak.php?ids='+encodeURIComponent(selectedIds().join(','))+'&size=mixed&sizes='+encodeURIComponent(map),'_blank','noopener');});
const scanInput=document.getElementById('scanInput');
document.getElementById('scanForm').addEventListener('submit',event=>{event.preventDefault();const value=scanInput.value.trim();if(value)location.href='index.php?scan='+encodeURIComponent(value)});
const cameraButton=document.getElementById('cameraToggle'),cameraWrap=document.getElementById('cameraScanner'),video=document.getElementById('scannerVideo'),scanStatus=document.getElementById('scanStatus');
let cameraStream=null,scanFrame=0,detector=null;
function stopCamera(){if(scanFrame)cancelAnimationFrame(scanFrame);scanFrame=0;if(cameraStream)cameraStream.getTracks().forEach(track=>track.stop());cameraStream=null;video.srcObject=null;cameraWrap.classList.add('d-none');cameraButton.innerHTML='<i class="bi bi-camera me-1"></i>Scan Kamera';}
async function scanFrameLoop(){if(!cameraStream)return;try{const results=await detector.detect(video);if(results.length){scanInput.value=results[0].rawValue;stopCamera();document.getElementById('scanForm').requestSubmit();return;}}catch(error){scanStatus.textContent='Pemindaian kamera gagal. Periksa izin kamera atau gunakan scanner USB.';stopCamera();return;}scanFrame=requestAnimationFrame(scanFrameLoop);}
cameraButton.addEventListener('click',async()=>{if(cameraStream){stopCamera();return;}if(!('BarcodeDetector'in window)){scanStatus.textContent='Pemindaian kamera tidak didukung browser ini. Gunakan scanner barcode USB.';return;}try{detector=new BarcodeDetector({formats:['code_128']});cameraStream=await navigator.mediaDevices.getUserMedia({video:{facingMode:{ideal:'environment'}},audio:false});video.srcObject=cameraStream;cameraWrap.classList.remove('d-none');cameraButton.innerHTML='<i class="bi bi-stop-circle me-1"></i>Hentikan Kamera';await video.play();scanFrame=requestAnimationFrame(scanFrameLoop);scanStatus.textContent='Arahkan barcode Code 128 ke kamera.';}catch(error){stopCamera();scanStatus.textContent='Kamera tidak dapat dibuka. Izinkan akses kamera atau gunakan scanner USB.';}});
window.addEventListener('pagehide',stopCamera);
</script>
<?php require_once __DIR__.'/../../includes/footer.php'; ?>
