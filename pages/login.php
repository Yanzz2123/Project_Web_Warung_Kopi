<?php
# Memuat bootstrap aplikasi (koneksi database, session, helper CSRF/XSS, dan model)
require_once __DIR__.'/../classes/bootstrap.php';

# Jika admin sudah login, langsung arahkan ke dashboard kasir agar tidak perlu login ulang
if(admin_logged_in()) redirect('admin.php');

# Variabel untuk menyimpan pesan error login dan nilai input username agar tetap terisi jika gagal
$error=''; $username='';

# Menangani pengiriman formulir login via metode POST
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  # Memverifikasi token CSRF agar form login tidak bisa disalahgunakan dari situs lain
  verify_csrf();
  # Mengambil input username dan password dari form
  $username=trim((string)($_POST['username']??''));
  $password=(string)($_POST['password']??'');
  # Memeriksa kecocokan username dan password terhadap database melalui AdminModel
  $admin=$admins->authenticate($username,$password);
  if(!$admin) throw new RuntimeException('Username atau kata sandi salah.');
  # Meregenerasi ID session setelah login berhasil untuk mencegah serangan session fixation
  session_regenerate_id(true);
  # Menyimpan identitas admin ke session agar dikenali di halaman admin.php dan admin-detail.php
  $_SESSION['admin_id']=(int)$admin['id_admin'];
  $_SESSION['admin_name']=$admin['nama_lengkap'];
  $_SESSION['admin_username']=$admin['username'];
  # Mengarahkan ke halaman utama panel kasir
  redirect('admin.php');
 }catch(Throwable $e){
  # Menyimpan pesan kesalahan untuk ditampilkan di kotak alert halaman login
  $error=$e->getMessage();
 }
}
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Masuk Panel Kasir | Warung Kopi Mang Galing</title><link rel="stylesheet" href="../assets/css/style.css?v=2"></head><body>
<main class="auth-wrap">
  <section class="auth-card">
    <div class="eyebrow">Panel Kasir</div>
    <h1 class="headline-lg" style="margin:6px 0 6px">Masuk ke Dashboard</h1>
    <p class="muted" style="margin-bottom:20px">Silakan masuk untuk mengelola pesanan masuk, verifikasi pembayaran, dan menu warung.</p>
    <?php # Menampilkan pesan error jika login gagal ?>
    <?php if($error):?><div class="alert error"><?=e($error)?></div><?php endif;?>
    <?php # Menampilkan notifikasi jika admin baru saja keluar (logout) ?>
    <?php if(isset($_GET['logout'])):?><div class="alert">Anda telah keluar dari panel kasir.</div><?php endif;?>
    <form method="post">
      <?php # Menyisipkan token CSRF tersembunyi ke dalam form POST ?>
      <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
      <label class="label" for="username">Username</label>
      <input class="input" id="username" name="username" maxlength="50" required autofocus autocomplete="username" value="<?=e($username)?>" placeholder="Masukkan username">
      <label class="label" for="password">Kata sandi</label>
      <input class="input" id="password" type="password" name="password" required autocomplete="current-password" placeholder="Masukkan kata sandi">
      <button class="btn" style="width:100%;margin-top:4px" type="submit">Masuk ke Panel Kasir</button>
    </form>
    <div style="margin-top:18px;padding-top:14px;border-top:1px solid var(--outline-variant);text-align:center">
      <a class="muted" style="font-size:13px;font-weight:500" href="../index.php">← Kembali ke menu pelanggan</a>
    </div>
  </section>
</main>
</body></html>
