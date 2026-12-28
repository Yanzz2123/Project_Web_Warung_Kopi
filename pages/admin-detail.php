<?php
# Memuat bootstrap aplikasi dan memastikan hanya admin yang sudah login yang dapat mengakses halaman ini
require_once __DIR__.'/../classes/bootstrap.php';
require_admin();

# Mengambil ID pesanan dari query string (?id=...) dan mengonversinya menjadi integer
$id=(int)($_GET['id']??0);

# Mencari data utama pesanan beserta informasi pembayarannya di database
$o=$orders->findById($id);

# Jika pesanan tidak ditemukan, kirim status HTTP 404 dan hentikan eksekusi
if(!$o){http_response_code(404);exit('Pesanan tidak ditemukan.');}

# Mengambil rincian item menu yang dipesan pada pesanan tersebut
$details=$orders->details($id);
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Detail Pesanan | Warung Kopi Mang Galing</title><link rel="stylesheet" href="../assets/css/style.css?v=2"></head><body>
<main class="container">
  <div class="hero">
    <a class="btn secondary sm" href="admin.php" style="margin-bottom:14px">← Kembali ke dashboard</a>
    <div class="eyebrow">Rincian transaksi</div>
    <?php # Menampilkan nomor antrean pesanan dengan aman menggunakan helper e() ?>
    <h1>Detail pesanan <span class="mono" style="font-size:inherit"><?=e($o['nomor_antrian'])?></span></h1>
  </div>
  <section class="panel">
    <div class="two-col">
      <div>
        <p><b>Pelanggan:</b> <?=e($o['nama_pelanggan'])?></p>
        <p><b>Nomor meja:</b> <span class="mono"><?=e($o['nomor_meja'])?></span></p>
        <p><b>Tanggal:</b> <span class="tabular"><?=e($o['created_at'])?></span></p>
      </div>
      <div>
        <p><b>Metode bayar:</b> <?=e($o['metode_bayar']??'-')?></p>
        <?php # Menampilkan badge status pembayaran (hijau jika 'terverifikasi') ?>
        <p><b>Status pembayaran:</b> <span class="status <?=($o['status_bayar']??'')==='terverifikasi'?'paid':''?>"><?=e(ucfirst((string)($o['status_bayar']??'-')))?></span></p>
        <?php # Menampilkan badge status pesanan (hijau jika sudah bukan 'menunggu_bayar') ?>
        <p><b>Status pesanan:</b> <span class="status <?=$o['status_pesanan']!=='menunggu_bayar'?'paid':''?>"><?=e(ucfirst(str_replace('_',' ',$o['status_pesanan'])))?></span></p>
        <?php if(($o['metode_bayar']??'')==='Tunai'&&$o['uang_bayar']!==null):?>
        <p><b>Uang tunai diterima:</b> <span class="tabular"><?=rupiah($o['uang_bayar'])?></span></p>
        <p><b>Uang kembalian:</b> <span class="tabular" style="color:var(--success);font-weight:600"><?=rupiah($o['uang_kembalian']??0)?></span></p>
        <?php endif;?>
      </div>
    </div>
    <div style="border-top:1px solid var(--outline-variant);margin:16px 0;padding-top:12px">
      <h2 class="headline-sm" style="margin-bottom:10px">Item pesanan</h2>
      <?php # Melakukan perulangan untuk setiap item menu yang dipesan beserta jumlah dan subtotalnya ?>
      <?php foreach($details as $d):?>
      <div class="row" style="padding:8px 0;border-bottom:1px solid var(--surface-container-high)">
        <span><?=e($d['nama_menu'])?> <span class="muted tabular">× <?=e($d['jumlah'])?></span></span>
        <b class="tabular"><?=rupiah($d['subtotal'])?></b>
      </div>
      <?php endforeach;?>
      <?php if(!empty($o['catatan'])):?>
      <div class="muted" style="margin-top:12px;font-size:13px"><b>Catatan:</b> <?=e($o['catatan'])?></div>
      <?php endif;?>
    </div>
    <div class="row" style="padding-top:8px">
      <span>Total</span>
      <?php # Menampilkan total harga pesanan dalam format Rupiah ?>
      <b class="price tabular" style="font-size:18px"><?=rupiah($o['total_harga'])?></b>
    </div>
  </section>
</main>
</body></html>
