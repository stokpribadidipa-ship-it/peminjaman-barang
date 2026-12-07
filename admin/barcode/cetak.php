<?php
declare(strict_types=1);require_once __DIR__.'/../../includes/auth.php';require_once __DIR__.'/../../config/database.php';
$ids=array_values(array_unique(array_filter(array_map('intval',explode(',',(string)($_GET['ids']??''))),static fn(int $id): bool => $id > 0)));$size=(string)($_GET['size']??'large');if(!in_array($size,['large','small','mixed'],true))$size='large';if(!$ids)redirect('index.php');
$sizeMap=[];foreach(explode(',',(string)($_GET['sizes']??'')) as $entry){$parts=explode(':',$entry,2);if(count($parts)==2&&in_array($parts[1],['large','small'],true))$sizeMap[(int)$parts[0]]=$parts[1];}
$placeholders=implode(',',array_fill(0,count($ids),'?'));$stmt=$pdo->prepare("SELECT b.*,k.nama_kategori FROM barang b JOIN kategori k ON k.id_kategori=b.id_kategori WHERE b.id_barang IN ($placeholders) ORDER BY b.nama_barang");$stmt->execute($ids);$items=$stmt->fetchAll();
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Cetak Barcode</title><link rel="stylesheet" href="/peminjaman_barang/assets/css/barcode.css?v=<?=htmlspecialchars((string)filemtime(__DIR__.'/../../assets/css/barcode.css'),ENT_QUOTES,'UTF-8')?>"></head><body>
<div class="print-toolbar"><strong>Pengaturan cetak:</strong> kertas sesuai ukuran label, skala 100%, margin 0. Jumlah label mengikuti stok barang.</div>
<div class="print-controls"><button onclick="window.print()">Cetak Sekarang</button></div>
<div class="print-sheet">
<?php foreach($items as$b):$labelSize=$size==='mixed'?($sizeMap[(int)$b['id_barang']]??'large'):($size==='small'?'small':'large');for($serial=1;$serial<=(int)$b['stok'];$serial++):$unitCode=$b['kode_barang'].str_pad((string)$serial,2,'0',STR_PAD_LEFT);?>
<div class="barcode-label label-<?=$labelSize?>"><div class="barcode-name"><?=htmlspecialchars($b['nama_barang'],ENT_QUOTES,'UTF-8')?></div><canvas class="barcode-canvas" data-value="<?=htmlspecialchars($unitCode,ENT_QUOTES,'UTF-8')?>"></canvas><div class="barcode-code"><?=htmlspecialchars($unitCode,ENT_QUOTES,'UTF-8')?></div></div>
<?php endfor;endforeach;?>
</div>
<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script><script>document.querySelectorAll('.barcode-canvas').forEach(canvas=>{const isSmall=canvas.closest('.barcode-label').classList.contains('label-small');JsBarcode(canvas,canvas.dataset.value,{format:'CODE128',width:isSmall?1:2,height:isSmall?18:38,displayValue:false,margin:0});});</script>
</body></html>
