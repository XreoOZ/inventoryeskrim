<?php
include "koneksi.php";

if (isset($_POST['register'])) {
    $username = trim($_POST['username']);
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $nama = trim($_POST['nama']);
    $role = $_POST['role'];
    $kode_pegawai = trim($_POST['kode_pegawai']);

    // Cek username sudah ada
    $cek_user = mysqli_query($koneksi, "SELECT * FROM users WHERE username='$username'");
    if (mysqli_num_rows($cek_user) > 0) {
        echo "<script>alert('Username sudah terpakai');window.location='register.php';</script>";
        exit;
    }

    // Untuk Manajer/Pemilik: kode pegawai harus kosong (hanya satu owner)
    if ($role == 'manajer') {
        $kode_pegawai = 'OWNER001'; // Default kode untuk pemilik
    }

    // Cek kode pegawai untuk staff/admin jika diisi
    if ($role != 'manajer' && !empty($kode_pegawai)) {
        $cek_kode = mysqli_query($koneksi, "SELECT * FROM users WHERE kode_pegawai='$kode_pegawai'");
        if (mysqli_num_rows($cek_kode) > 0) {
            echo "<script>alert('Kode pegawai sudah terdaftar');window.location='register.php';</script>";
            exit;
        }
    }

    // Insert ke database
    mysqli_query($koneksi, "INSERT INTO users(username, password, nama, role, kode_pegawai) 
                            VALUES('$username', '$password', '$nama', '$role', '$kode_pegawai')");
    
    echo "<script>alert('Registrasi berhasil');window.location='index.php';</script>";
    exit;
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Register - Inventory Es Krim</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <style>
        body {
            background-color: #f8f9fa;
            background-image: url('https://images.unsplash.com/photo-1579966297435-33d01f1f44c8?auto=format&fit=crop&w=1600');
            background-size: cover;
            background-position: center;
            min-height: 100vh;
        }
        .card {
            background-color: rgba(255, 255, 255, 0.95);
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
        }
        .form-control {
            border-radius: 8px;
            padding: 12px 15px;
        }
        .btn-register {
            background: linear-gradient(135deg, #6a11cb 0%, #2575fc 100%);
            border: none;
            padding: 12px;
            font-weight: 600;
            border-radius: 8px;
        }
        .role-badge {
            font-size: 0.8em;
            padding: 4px 10px;
            border-radius: 20px;
        }
        .role-admin { background-color: #dc3545; color: white; }
        .role-staff { background-color: #0d6efd; color: white; }
        .role-manajer { background-color: #198754; color: white; }
    </style>
</head>
<body>
<div class="container d-flex justify-content-center align-items-center min-vh-100">
    <div class="card p-4 col-md-5">
        <div class="text-center mb-4">
            <h3 class="fw-bold text-primary">🏭 Register Sistem Inventory</h3>
            <p class="text-muted">Es Krim & Frozen Food</p>
        </div>
        
        <form method="POST">
            <!-- Data Akun -->
            <div class="mb-3">
                <label class="form-label">Username *</label>
                <input type="text" name="username" class="form-control" placeholder="masukkan username" required>
            </div>
            
            <div class="mb-3">
                <label class="form-label">Password *</label>
                <input type="password" name="password" class="form-control" placeholder="min. 6 karakter" required minlength="6">
            </div>
            
            <div class="mb-3">
                <label class="form-label">Nama Lengkap *</label>
                <input type="text" name="nama" class="form-control" placeholder="nama karyawan" required>
            </div>
            
            <!-- Role Selection -->
            <div class="mb-3">
                <label class="form-label">Jabatan *</label>
                <select name="role" class="form-select" required>
                    <option value="">-- Pilih Jabatan --</option>
                    <option value="admin">Admin Sistem</option>
                    <option value="staff">Staff Gudang</option>
                    <option value="manajer">Manajer/Pemilik</option>
                </select>
                <div class="mt-2">
                    <small class="text-muted">
                        <span class="role-badge role-admin">Admin</span> - Full access sistem
                        <span class="role-badge role-staff">Staff</span> - Kelola stok & pembelian
                        <span class="role-badge role-manajer">Manajer</span> - Monitoring & laporan
                    </small>
                </div>
            </div>
            
            <!-- Kode Pegawai -->
            <div class="mb-4">
                <label class="form-label">Kode Pegawai</label>
                <input type="text" name="kode_pegawai" class="form-control" placeholder="contoh: STF001, ADM001">
                <small class="text-muted">Opsional untuk Staff & Admin. Manajer otomatis: OWNER001</small>
            </div>
            
            <!-- Info -->
            <div class="alert alert-info">
                <small>
                    <strong>Informasi:</strong><br>
                    • Registrasi hanya untuk karyawan toko<br>
                    • Manajer/Pemilik hanya boleh satu akun<br>
                    • Hubungi admin untuk reset password
                </small>
            </div>
            
            <button name="register" class="btn btn-register text-white w-100 mb-3">
                📋 Daftar Sekarang
            </button>
            
            <div class="text-center">
                <small>Sudah punya akun? <a href="index.php" class="text-decoration-none">Login disini</a></small>
            </div>
        </form>
    </div>
</div>

<script>
// Auto-generate kode pegawai berdasarkan role
document.querySelector('select[name="role"]').addEventListener('change', function() {
    const role = this.value;
    const kodeInput = document.querySelector('input[name="kode_pegawai"]');
    
    if (role === 'manajer') {
        kodeInput.value = 'OWNER001';
        kodeInput.readOnly = true;
    } else if (role === 'admin') {
        kodeInput.value = 'ADM' + Math.floor(Math.random() * 100).toString().padStart(3, '0');
        kodeInput.readOnly = false;
    } else if (role === 'staff') {
        kodeInput.value = 'STF' + Math.floor(Math.random() * 100).toString().padStart(3, '0');
        kodeInput.readOnly = false;
    } else {
        kodeInput.value = '';
        kodeInput.readOnly = false;
    }
});
</script>

</body>
</html>