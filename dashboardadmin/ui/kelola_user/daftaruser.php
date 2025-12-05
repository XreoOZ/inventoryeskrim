<?php
session_start();
include '../../../koneksi.php';

// Cek login dan role - hanya admin yang bisa mengelola user
if (!isset($_SESSION['username']) || $_SESSION['role'] != 'admin') {
    header("location:../../../index.php");
    exit();
}

// Ambil semua user dari tabel users
$users_query = mysqli_query($koneksi, "SELECT * FROM users ORDER BY role, nama");

// Hitung jumlah user per role
$users_per_role = [];
$total_users_query = mysqli_query($koneksi, "SELECT role, COUNT(*) as jumlah FROM users GROUP BY role");
while ($row = mysqli_fetch_assoc($total_users_query)) {
    $users_per_role[$row['role']] = $row['jumlah'];
}

// Proses tambah user
if (isset($_POST['tambah_user'])) {
    $username = mysqli_real_escape_string($koneksi, $_POST['username']);
    $password = mysqli_real_escape_string($koneksi, $_POST['password']);
    $nama = mysqli_real_escape_string($koneksi, $_POST['nama']);
    $role = mysqli_real_escape_string($koneksi, $_POST['role']);
    $kode_pegawai = mysqli_real_escape_string($koneksi, $_POST['kode_pegawai']);
    
    // Validasi data
    if(empty($username) || empty($password) || empty($nama) || empty($role) || empty($kode_pegawai)) {
        echo "<script>
            alert('Semua field wajib diisi!');
            window.history.back();
        </script>";
        exit();
    }
    
    // Cek apakah username sudah ada
    $check_query = "SELECT username FROM users WHERE username = '$username'";
    $check_result = mysqli_query($koneksi, $check_query);
    
    if (mysqli_num_rows($check_result) > 0) {
        echo "<script>
            alert('Username \"$username\" sudah ada!');
            window.history.back();
        </script>";
        exit();
    }
    
    // Cek apakah kode pegawai sudah ada
    $check_kode = "SELECT kode_pegawai FROM users WHERE kode_pegawai = '$kode_pegawai'";
    $check_kode_result = mysqli_query($koneksi, $check_kode);
    
    if (mysqli_num_rows($check_kode_result) > 0) {
        echo "<script>
            alert('Kode Pegawai \"$kode_pegawai\" sudah digunakan!');
            window.history.back();
        </script>";
        exit();
    }
    
    // Enkripsi password
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
    
    // Tambahkan created_at dengan waktu saat ini
    $created_at = date('Y-m-d H:i:s');
    
    $insert_query = "INSERT INTO users (username, password, nama, role, kode_pegawai, created_at) 
                     VALUES ('$username', '$hashed_password', '$nama', '$role', '$kode_pegawai', '$created_at')";
    
    if (mysqli_query($koneksi, $insert_query)) {
        echo "<script>
            alert('User berhasil ditambahkan!');
            window.location='daftaruser.php';
        </script>";
        exit();
    } else {
        $error_msg = "Error: " . mysqli_error($koneksi);
        echo "<script>
            alert('Gagal menambahkan user: $error_msg');
            window.history.back();
        </script>";
        exit();
    }
}

// Proses edit user
if (isset($_POST['edit_user'])) {
    $id = (int)$_POST['id'];
    $username_lama = mysqli_real_escape_string($koneksi, $_POST['username_lama']);
    $username_baru = mysqli_real_escape_string($koneksi, $_POST['username_baru']);
    $password = mysqli_real_escape_string($koneksi, $_POST['password']);
    $nama = mysqli_real_escape_string($koneksi, $_POST['nama']);
    $role = mysqli_real_escape_string($koneksi, $_POST['role']);
    $kode_pegawai = mysqli_real_escape_string($koneksi, $_POST['kode_pegawai']);
    
    // Validasi data
    if(empty($username_baru) || empty($nama) || empty($role) || empty($kode_pegawai)) {
        echo "<script>
            alert('Semua field wajib diisi!');
            window.history.back();
        </script>";
        exit();
    }
    
    // Cek apakah username berubah dan apakah yang baru sudah ada
    if ($username_lama != $username_baru) {
        $check_query = "SELECT username FROM users WHERE username = '$username_baru'";
        $check_result = mysqli_query($koneksi, $check_query);
        
        if (mysqli_num_rows($check_result) > 0) {
            echo "<script>
                alert('Username \"$username_baru\" sudah ada!');
                window.history.back();
            </script>";
            exit();
        }
    }
    
    // Cek apakah kode pegawai berubah dan apakah yang baru sudah ada
    $current_kode_query = mysqli_query($koneksi, "SELECT kode_pegawai FROM users WHERE id = $id");
    $current_kode = mysqli_fetch_assoc($current_kode_query)['kode_pegawai'];
    
    if ($current_kode != $kode_pegawai) {
        $check_kode_query = "SELECT kode_pegawai FROM users WHERE kode_pegawai = '$kode_pegawai'";
        $check_kode_result = mysqli_query($koneksi, $check_kode_query);
        
        if (mysqli_num_rows($check_kode_result) > 0) {
            echo "<script>
                alert('Kode Pegawai \"$kode_pegawai\" sudah digunakan!');
                window.history.back();
            </script>";
            exit();
        }
    }
    
    // Update query
    if (!empty($password)) {
        // Jika password diisi, update password juga
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $update_query = "UPDATE users SET 
                        username = '$username_baru', 
                        password = '$hashed_password', 
                        nama = '$nama', 
                        role = '$role', 
                        kode_pegawai = '$kode_pegawai' 
                        WHERE id = $id";
    } else {
        // Jika password tidak diisi, jangan update password
        $update_query = "UPDATE users SET 
                        username = '$username_baru', 
                        nama = '$nama', 
                        role = '$role', 
                        kode_pegawai = '$kode_pegawai' 
                        WHERE id = $id";
    }
    
    if (mysqli_query($koneksi, $update_query)) {
        echo "<script>
            alert('User berhasil diupdate!');
            window.location='daftaruser.php';
        </script>";
        exit();
    } else {
        $error_msg = "Error: " . mysqli_error($koneksi);
        echo "<script>
            alert('Gagal mengupdate user: $error_msg');
            window.history.back();
        </script>";
        exit();
    }
}

// Proses hapus user
if (isset($_GET['hapus'])) {
    $id_hapus = (int)$_GET['hapus'];
    
    // Cek apakah user ada
    $check_query = mysqli_query($koneksi, "SELECT id, username, nama FROM users WHERE id = $id_hapus");
    if (mysqli_num_rows($check_query) == 0) {
        echo "<script>
            alert('User tidak ditemukan!');
            window.location='daftaruser.php';
        </script>";
        exit();
    }
    
    $user_data = mysqli_fetch_assoc($check_query);
    $username = $user_data['username'];
    $nama = $user_data['nama'];
    
    // Cek apakah user yang login mencoba menghapus dirinya sendiri
    if ($id_hapus == $_SESSION['user_id']) {
        echo "<script>
            alert('Tidak bisa menghapus akun sendiri!');
            window.history.back();
        </script>";
        exit();
    }
    
    // Cek jumlah admin tersisa (minimal harus ada 1 admin)
    if ($user_data['role'] == 'admin') {
        $count_admin_query = mysqli_query($koneksi, "SELECT COUNT(*) as total FROM users WHERE role = 'admin'");
        $count_admin_result = mysqli_fetch_assoc($count_admin_query);
        
        if ($count_admin_result['total'] <= 1) {
            echo "<script>
                alert('Tidak bisa menghapus user admin terakhir! Sistem memerlukan minimal 1 admin.');
                window.history.back();
            </script>";
            exit();
        }
    }
    
    $delete_query = "DELETE FROM users WHERE id = $id_hapus";
    if (mysqli_query($koneksi, $delete_query)) {
        echo "<script>
            alert('User \"$nama\" berhasil dihapus!');
            window.location='daftaruser.php';
        </script>";
        exit();
    } else {
        $error_msg = "Error: " . mysqli_error($koneksi);
        echo "<script>
            alert('Gagal menghapus user: $error_msg');
            window.history.back();
        </script>";
        exit();
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Kelola User | Inventory Es Krim</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: #f8f9fa; }
        .navbar { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
        .card { border-radius: 10px; box-shadow: 0 3px 10px rgba(0,0,0,0.08); border: none; }
        .card-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 10px 10px 0 0 !important;
        }
        .btn-action { padding: 5px 10px; font-size: 0.8rem; }
        .modal-header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; }
        .badge-admin { background: #e74a3b; color: white; }
        .badge-manajer { background: #f6c23e; color: black; }
        .badge-staff { background: #4e73df; color: white; }
        .password-toggle { cursor: pointer; }
    </style>
</head>
<body>
    <!-- Navigation Bar -->
    <nav class="navbar navbar-dark">
        <div class="container">
            <a class="navbar-brand" href="../../dashboardadmin.php">
                <i class="fas fa-ice-cream me-2"></i>INVENTORY ES KRIM
            </a>
            <div class="d-flex text-light">
                <span class="me-3"><?php echo $_SESSION['nama']; ?> (<?php echo $_SESSION['role']; ?>)</span>
                <a href="../../../logout.php" class="btn btn-outline-light btn-sm">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h4 class="fw-bold"><i class="fas fa-users me-2"></i>Kelola Pengguna Sistem</h4>
                <p class="text-muted mb-0">Kelola user untuk sistem inventory es krim</p>
            </div>
            <div>
                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#tambahModal">
                    <i class="fas fa-plus me-1"></i>Tambah User
                </button>
                <a href="../../dashboardadmin.php" class="btn btn-outline-secondary btn-sm">
                    <i class="fas fa-arrow-left me-1"></i>Kembali ke Dashboard
                </a>
            </div>
        </div>

        <!-- Alert Messages (untuk error dari GET atau tampilan saja) -->
        <?php 
        // Hanya tampilkan alert jika ada parameter error dari redirect
        if(isset($_GET['error'])): 
            $error_message = htmlspecialchars($_GET['error']);
        ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="fas fa-exclamation-triangle me-2"></i>
                <?php echo $error_message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if(isset($_GET['success'])): 
            $success_message = htmlspecialchars($_GET['success']);
        ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo $success_message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Tabel User -->
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-list me-2"></i>Daftar Pengguna</h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Username</th>
                                <th>Nama Lengkap</th>
                                <th>Role</th>
                                <th>Kode Pegawai</th>
                                <th>Tanggal Bergabung</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            // Reset pointer query
                            mysqli_data_seek($users_query, 0);
                            $no = 1;
                            while($row = mysqli_fetch_assoc($users_query)): 
                                $role = $row['role'];
                                $role_badge_class = "badge-" . strtolower($role);
                                $created_at = date('d/m/Y', strtotime($row['created_at']));
                                
                                // Tentukan status berdasarkan apakah user sedang login
                                $is_current_user = ($row['id'] == $_SESSION['user_id']);
                                $status = $is_current_user ? 'Anda' : 'Aktif';
                                $status_class = $is_current_user ? 'warning' : 'success';
                            ?>
                            <tr>
                                <td><?php echo $no++; ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($row['username']); ?></strong>
                                </td>
                                <td>
                                    <?php echo htmlspecialchars($row['nama']); ?>
                                </td>
                                <td>
                                    <span class="badge <?php echo $role_badge_class; ?>">
                                        <?php echo ucfirst($role); ?>
                                    </span>
                                </td>
                                <td>
                                    <code><?php echo htmlspecialchars($row['kode_pegawai']); ?></code>
                                </td>
                                <td>
                                    <small><?php echo $created_at; ?></small>
                                </td>
                                <td>
                                    <span class="badge bg-<?php echo $status_class; ?>">
                                        <?php echo $status; ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="btn-group">
                                        <!-- Tombol Edit -->
                                        <button type="button" class="btn btn-warning btn-action" 
                                                data-bs-toggle="modal" 
                                                data-bs-target="#editModal"
                                                onclick="setEditData(
                                                    <?php echo $row['id']; ?>,
                                                    '<?php echo htmlspecialchars(addslashes($row['username'])); ?>',
                                                    '<?php echo htmlspecialchars(addslashes($row['nama'])); ?>',
                                                    '<?php echo htmlspecialchars(addslashes($row['role'])); ?>',
                                                    '<?php echo htmlspecialchars(addslashes($row['kode_pegawai'])); ?>'
                                                )"
                                                title="Edit">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        
                                        <!-- Tombol Hapus -->
                                        <?php if (!$is_current_user): ?>
                                            <a href="daftaruser.php?hapus=<?php echo $row['id']; ?>" 
                                               class="btn btn-danger btn-action" 
                                               onclick="return confirm('Hapus user <?php echo htmlspecialchars($row['nama']); ?> (<?php echo htmlspecialchars($row['username']); ?>)?\\n\\nTindakan ini tidak dapat dibatalkan!')"
                                               title="Hapus">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        <?php else: ?>
                                            <button type="button" class="btn btn-danger btn-action" 
                                                    title="Tidak bisa menghapus akun sendiri" 
                                                    onclick="alert('Tidak bisa menghapus akun sendiri!')">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer text-muted">
                <div class="row">
                    <div class="col-md-6">
                        <small>
                            <i class="fas fa-info-circle me-1"></i>
                            Total: <strong><?php echo mysqli_num_rows($users_query); ?></strong> pengguna
                        </small>
                    </div>
                    <div class="col-md-6 text-end">
                        <small>
                            <?php 
                            $total_users = mysqli_num_rows($users_query);
                            $admin_count = $users_per_role['admin'] ?? 0;
                            $manajer_count = $users_per_role['manajer'] ?? 0;
                            $staff_count = $users_per_role['staff'] ?? 0;
                            ?>
                            <span class="badge badge-admin me-2">Admin: <?php echo $admin_count; ?></span>
                            <span class="badge badge-manajer me-2">Manajer: <?php echo $manajer_count; ?></span>
                            <span class="badge badge-staff">Staff: <?php echo $staff_count; ?></span>
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Tambah User -->
    <div class="modal fade" id="tambahModal" tabindex="-1" aria-labelledby="tambahModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="tambahModalLabel">
                        <i class="fas fa-user-plus me-2"></i>Tambah User Baru
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form method="POST" action="" id="formTambahUser">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Username <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="username" required 
                                       placeholder="contoh: john.doe">
                                <small class="text-muted">Username untuk login</small>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Password <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="password" class="form-control" name="password" id="password" required 
                                           placeholder="Minimal 6 karakter">
                                    <button type="button" class="btn btn-outline-secondary password-toggle" 
                                            onclick="togglePassword('password')">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="nama" required 
                                       placeholder="John Doe">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Kode Pegawai <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="kode_pegawai" required 
                                       placeholder="contoh: PG001">
                                <small class="text-muted">Kode unik untuk pegawai</small>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Role <span class="text-danger">*</span></label>
                            <select class="form-select" name="role" required>
                                <option value="">Pilih Role</option>
                                <option value="admin">Admin</option>
                                <option value="manajer">Manajer</option>
                                <option value="staff">Staff</option>
                            </select>
                            <small class="text-muted">
                                <strong>Admin:</strong> Full access<br>
                                <strong>Manajer:</strong> Lihat laporan & kelola produk<br>
                                <strong>Staff:</strong> Hanya melihat
                            </small>
                        </div>
                        
                        <div class="alert alert-info">
                            <small>
                                <strong><i class="fas fa-info-circle me-1"></i>Informasi:</strong><br>
                                • Password akan dienkripsi sebelum disimpan<br>
                                • Username dan Kode Pegawai harus unik<br>
                                • User dapat login setelah dibuat
                            </small>
                        </div>
                        
                        <div class="d-grid gap-2">
                            <button type="submit" name="tambah_user" class="btn btn-primary">
                                <i class="fas fa-save me-1"></i>Simpan User
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Edit User -->
    <div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editModalLabel">
                        <i class="fas fa-user-edit me-2"></i>Edit User
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form method="POST" action="" id="formEditUser">
                        <input type="hidden" name="id" id="edit_id">
                        <input type="hidden" name="username_lama" id="username_lama">
                        
                        <div class="mb-3">
                            <label class="form-label">Username <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="username_baru" id="edit_username" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Password (Kosongkan jika tidak ingin mengubah)</label>
                            <div class="input-group">
                                <input type="password" class="form-control" name="password" id="edit_password" 
                                       placeholder="Biarkan kosong jika tidak ingin mengubah">
                                <button type="button" class="btn btn-outline-secondary password-toggle" 
                                        onclick="togglePassword('edit_password')">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            <small class="text-muted">Isi hanya jika ingin mengubah password</small>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="nama" id="edit_nama" required>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Kode Pegawai <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="kode_pegawai" id="edit_kode_pegawai" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Role <span class="text-danger">*</span></label>
                                <select class="form-select" name="role" id="edit_role" required>
                                    <option value="admin">Admin</option>
                                    <option value="manajer">Manajer</option>
                                    <option value="staff">Staff</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="alert alert-warning">
                            <small>
                                <strong><i class="fas fa-exclamation-triangle me-1"></i>Perhatian:</strong><br>
                                • Ubah password hanya jika diperlukan<br>
                                • Pastikan kode pegawai tetap unik
                            </small>
                        </div>
                        
                        <div class="d-grid gap-2">
                            <button type="submit" name="edit_user" class="btn btn-primary">
                                <i class="fas fa-save me-1"></i>Update User
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-focus pada input username ketika modal tambah dibuka
        var tambahModal = document.getElementById('tambahModal');
        tambahModal.addEventListener('shown.bs.modal', function () {
            document.querySelector('#tambahModal input[name="username"]').focus();
        });
        
        // Auto-focus pada input username ketika modal edit dibuka
        var editModal = document.getElementById('editModal');
        editModal.addEventListener('shown.bs.modal', function () {
            document.querySelector('#editModal input[name="username_baru"]').focus();
        });
        
        // Tampilkan modal jika ada error dari URL parameter
        <?php if(isset($_GET['show_modal']) && $_GET['show_modal'] == 'tambah'): ?>
            document.addEventListener('DOMContentLoaded', function() {
                var modal = new bootstrap.Modal(document.getElementById('tambahModal'));
                modal.show();
            });
        <?php endif; ?>
        
        <?php if(isset($_GET['show_modal']) && $_GET['show_modal'] == 'edit'): ?>
            document.addEventListener('DOMContentLoaded', function() {
                var modal = new bootstrap.Modal(document.getElementById('editModal'));
                modal.show();
            });
        <?php endif; ?>
        
        // Fungsi untuk set data ke form edit
        function setEditData(id, username, nama, role, kode_pegawai) {
            document.getElementById('edit_id').value = id;
            document.getElementById('username_lama').value = username;
            
            // Decode HTML entities dan unescape quotes
            var decodedUsername = username.replace(/\\'/g, "'").replace(/\\"/g, '"');
            var decodedNama = nama.replace(/\\'/g, "'").replace(/\\"/g, '"');
            var decodedKode = kode_pegawai.replace(/\\'/g, "'").replace(/\\"/g, '"');
            
            document.getElementById('edit_username').value = decodedUsername;
            document.getElementById('edit_nama').value = decodedNama;
            document.getElementById('edit_role').value = role;
            document.getElementById('edit_kode_pegawai').value = decodedKode;
        }
        
        // Fungsi untuk toggle password visibility
        function togglePassword(inputId) {
            var input = document.getElementById(inputId);
            var button = input.parentNode.querySelector('.password-toggle');
            var icon = button.querySelector('i');
            
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        }
        
        // Validasi form tambah user
        document.getElementById('formTambahUser').addEventListener('submit', function(e) {
            var password = document.getElementById('password').value;
            
            if (password.length < 6) {
                e.preventDefault();
                alert('Password minimal 6 karakter!');
                document.getElementById('password').focus();
                return false;
            }
            
            return true;
        });
        
        // Validasi form edit user
        document.getElementById('formEditUser').addEventListener('submit', function(e) {
            var password = document.getElementById('edit_password').value;
            
            if (password.length > 0 && password.length < 6) {
                e.preventDefault();
                alert('Password minimal 6 karakter! (Kosongkan jika tidak ingin mengubah)');
                document.getElementById('edit_password').focus();
                return false;
            }
            
            return true;
        });
    </script>
</body>
</html>