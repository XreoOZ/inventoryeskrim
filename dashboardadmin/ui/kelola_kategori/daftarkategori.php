<?php
session_start();
include '../../../koneksi.php';

// Cek login dan role
if (!isset($_SESSION['username']) || ($_SESSION['role'] != 'admin' && $_SESSION['role'] != 'manajer')) {
    header("location:../../../index.php");
    exit();
}

// Ambil semua kategori dari tabel kategori
$kategori_query = mysqli_query($koneksi, "SELECT * FROM kategori ORDER BY nama_kategori");

// Hitung jumlah produk per kategori
$produk_per_kategori = [];
$total_produk_query = mysqli_query($koneksi, "SELECT kategori, COUNT(*) as jumlah FROM produk GROUP BY kategori");
while ($row = mysqli_fetch_assoc($total_produk_query)) {
    $produk_per_kategori[$row['kategori']] = $row['jumlah'];
}

// Proses tambah kategori
if (isset($_POST['tambah_kategori'])) {
    $nama_kategori = mysqli_real_escape_string($koneksi, $_POST['nama_kategori']);
    $deskripsi = mysqli_real_escape_string($koneksi, $_POST['deskripsi']);
    
    // Validasi data
    if(empty($nama_kategori)) {
        echo "<script>
            alert('Nama kategori harus diisi!');
            window.history.back();
        </script>";
        exit();
    }
    
    // Cek apakah kategori sudah ada
    $check_query = "SELECT nama_kategori FROM kategori WHERE nama_kategori = '$nama_kategori'";
    $check_result = mysqli_query($koneksi, $check_query);
    
    if (mysqli_num_rows($check_result) > 0) {
        echo "<script>
            alert('Kategori \"$nama_kategori\" sudah ada!');
            window.history.back();
        </script>";
        exit();
    } else {
        $insert_query = "INSERT INTO kategori (nama_kategori, deskripsi) VALUES ('$nama_kategori', '$deskripsi')";
        if (mysqli_query($koneksi, $insert_query)) {
            echo "<script>
                alert('Kategori berhasil ditambahkan!');
                window.location='daftarkategori.php';
            </script>";
            exit();
        } else {
            $error_msg = "Error: " . mysqli_error($koneksi);
            echo "<script>
                alert('Gagal menambahkan kategori: $error_msg');
                window.history.back();
            </script>";
            exit();
        }
    }
}

// Proses edit kategori
if (isset($_POST['edit_kategori'])) {
    $nama_kategori_lama = mysqli_real_escape_string($koneksi, $_POST['nama_kategori_lama']);
    $nama_kategori_baru = mysqli_real_escape_string($koneksi, $_POST['nama_kategori_baru']);
    $deskripsi = mysqli_real_escape_string($koneksi, $_POST['deskripsi']);
    
    // Validasi data
    if(empty($nama_kategori_baru)) {
        echo "<script>
            alert('Nama kategori harus diisi!');
            window.history.back();
        </script>";
        exit();
    }
    
    // Jika nama kategori berubah, cek apakah yang baru sudah ada
    if ($nama_kategori_lama != $nama_kategori_baru) {
        $check_query = "SELECT nama_kategori FROM kategori WHERE nama_kategori = '$nama_kategori_baru'";
        $check_result = mysqli_query($koneksi, $check_query);
        
        if (mysqli_num_rows($check_result) > 0) {
            echo "<script>
                alert('Kategori \"$nama_kategori_baru\" sudah ada!');
                window.history.back();
            </script>";
            exit();
        } else {
            // Update kategori di tabel kategori
            $update_kategori_query = "UPDATE kategori SET nama_kategori = '$nama_kategori_baru', deskripsi = '$deskripsi' WHERE nama_kategori = '$nama_kategori_lama'";
            
            // Update kategori di tabel produk
            $update_produk_query = "UPDATE produk SET kategori = '$nama_kategori_baru' WHERE kategori = '$nama_kategori_lama'";
            
            if (mysqli_query($koneksi, $update_kategori_query) && mysqli_query($koneksi, $update_produk_query)) {
                echo "<script>
                    alert('Kategori berhasil diupdate!');
                    window.location='daftarkategori.php';
                </script>";
                exit();
            } else {
                $error_msg = "Error: " . mysqli_error($koneksi);
                echo "<script>
                    alert('Gagal mengupdate kategori: $error_msg');
                    window.history.back();
                </script>";
                exit();
            }
        }
    } else {
        // Hanya update deskripsi
        $update_query = "UPDATE kategori SET deskripsi = '$deskripsi' WHERE nama_kategori = '$nama_kategori_lama'";
        if (mysqli_query($koneksi, $update_query)) {
            echo "<script>
                alert('Deskripsi kategori berhasil diupdate!');
                window.location='daftarkategori.php';
            </script>";
            exit();
        } else {
            $error_msg = "Error: " . mysqli_error($koneksi);
            echo "<script>
                alert('Gagal mengupdate deskripsi kategori: $error_msg');
                window.history.back();
            </script>";
            exit();
        }
    }
}

// Proses hapus kategori
if (isset($_GET['hapus'])) {
    $kategori_hapus = mysqli_real_escape_string($koneksi, $_GET['hapus']);
    
    // Cek apakah kategori ada
    $check_query = mysqli_query($koneksi, "SELECT nama_kategori FROM kategori WHERE nama_kategori = '$kategori_hapus'");
    if (mysqli_num_rows($check_query) == 0) {
        echo "<script>
            alert('Kategori tidak ditemukan!');
            window.location='daftarkategori.php';
        </script>";
        exit();
    }
    
    // Cek apakah kategori digunakan oleh produk
    $check_usage = mysqli_query($koneksi, "SELECT COUNT(*) as total FROM produk WHERE kategori = '$kategori_hapus'");
    $usage_result = mysqli_fetch_assoc($check_usage);
    
    if ($usage_result['total'] > 0) {
        echo "<script>
            alert('Tidak bisa menghapus kategori \"$kategori_hapus\" karena masih digunakan oleh " . $usage_result['total'] . " produk!');
            window.history.back();
        </script>";
        exit();
    } else {
        $delete_query = "DELETE FROM kategori WHERE nama_kategori = '$kategori_hapus'";
        if (mysqli_query($koneksi, $delete_query)) {
            echo "<script>
                alert('Kategori berhasil dihapus!');
                window.location='daftarkategori.php';
            </script>";
            exit();
        } else {
            $error_msg = "Error: " . mysqli_error($koneksi);
            echo "<script>
                alert('Gagal menghapus kategori: $error_msg');
                window.history.back();
            </script>";
            exit();
        }
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Kelola Kategori | Inventory Es Krim</title>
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
                <span class="me-3"><?php echo $_SESSION['nama']; ?></span>
                <a href="../../../logout.php" class="btn btn-outline-light btn-sm">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h4 class="fw-bold"><i class="fas fa-tags me-2"></i>Kelola Kategori Produk</h4>
                <p class="text-muted mb-0">Kelola kategori untuk produk es krim</p>
            </div>
            <div>
                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#tambahModal">
                    <i class="fas fa-plus me-1"></i>Tambah Kategori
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

        <!-- Tabel Kategori -->
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-list me-2"></i>Daftar Kategori</h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Nama Kategori</th>
                                <th>Deskripsi</th>
                                <th>Jumlah Produk</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            // Reset pointer query
                            mysqli_data_seek($kategori_query, 0);
                            $no = 1;
                            while($row = mysqli_fetch_assoc($kategori_query)): 
                                $nama_kategori = $row['nama_kategori'];
                                $jumlah_produk = $produk_per_kategori[$nama_kategori] ?? 0;
                                $status = ($jumlah_produk > 0) ? 'Terpakai' : 'Kosong';
                                $status_class = ($jumlah_produk > 0) ? 'success' : 'warning';
                            ?>
                            <tr>
                                <td><?php echo $no++; ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($nama_kategori); ?></strong>
                                </td>
                                <td>
                                    <?php echo $row['deskripsi'] ? htmlspecialchars($row['deskripsi']) : '<span class="text-muted">-</span>'; ?>
                                </td>
                                <td>
                                    <span class="badge bg-<?php echo ($jumlah_produk > 0) ? 'primary' : 'secondary'; ?>">
                                        <?php echo $jumlah_produk; ?> produk
                                    </span>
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
                                                onclick="setEditData('<?php echo htmlspecialchars($nama_kategori); ?>', '<?php echo htmlspecialchars(addslashes($row['deskripsi'])); ?>')"
                                                title="Edit">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        
                                        <!-- Tombol Hapus -->
                                        <?php if ($jumlah_produk == 0): ?>
                                            <a href="daftarkategori.php?hapus=<?php echo urlencode($nama_kategori); ?>" 
                                               class="btn btn-danger btn-action" 
                                               onclick="return confirm('Hapus kategori <?php echo htmlspecialchars($nama_kategori); ?>?')"
                                               title="Hapus">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        <?php else: ?>
                                            <button type="button" class="btn btn-danger btn-action" title="Tidak bisa dihapus" disabled>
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
                            Total: <strong><?php echo mysqli_num_rows($kategori_query); ?></strong> kategori | 
                            Produk: <strong><?php echo array_sum($produk_per_kategori); ?></strong> item
                        </small>
                    </div>
                    <div class="col-md-6 text-end">
                        <small>
                            <?php 
                            $kategori_terpakai = count($produk_per_kategori);
                            $total_kategori = mysqli_num_rows($kategori_query);
                            $kategori_tidak_terpakai = $total_kategori - $kategori_terpakai;
                            ?>
                            <span class="badge bg-success me-2">Terpakai: <?php echo $kategori_terpakai; ?></span>
                            <span class="badge bg-warning">Kosong: <?php echo $kategori_tidak_terpakai; ?></span>
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Kategori -->
    <div class="modal fade" id="tambahModal" tabindex="-1" aria-labelledby="tambahModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="tambahModalLabel">
                        <i class="fas fa-plus-circle me-2"></i>Tambah Kategori Baru
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form method="POST" action="">
                        <div class="mb-3">
                            <label class="form-label">Nama Kategori <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="nama_kategori" required 
                                   placeholder="Contoh: Bahan Baku, Topping, etc.">
                            <small class="text-muted">Nama harus unik dan tidak boleh sama dengan yang sudah ada</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Deskripsi</label>
                            <textarea class="form-control" name="deskripsi" rows="3" 
                                      placeholder="Deskripsi singkat tentang kategori ini"></textarea>
                        </div>
                        <div class="d-grid gap-2">
                            <button type="submit" name="tambah_kategori" class="btn btn-primary">
                                <i class="fas fa-save me-1"></i>Simpan Kategori
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Edit Kategori -->
    <div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editModalLabel">
                        <i class="fas fa-edit me-2"></i>Edit Kategori
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form method="POST" action="" id="formEditKategori">
                        <input type="hidden" name="nama_kategori_lama" id="nama_kategori_lama">
                        <div class="mb-3">
                            <label class="form-label">Nama Kategori <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="nama_kategori_baru" id="nama_kategori_baru" required 
                                   placeholder="Contoh: Bahan Baku, Topping, etc.">
                            <small class="text-muted">Ubah nama kategori jika diperlukan</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Deskripsi</label>
                            <textarea class="form-control" name="deskripsi" id="deskripsi" rows="3" 
                                      placeholder="Deskripsi singkat tentang kategori ini"></textarea>
                        </div>
                        <div class="d-grid gap-2">
                            <button type="submit" name="edit_kategori" class="btn btn-primary">
                                <i class="fas fa-save me-1"></i>Update Kategori
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-focus pada input nama kategori ketika modal tambah dibuka
        var tambahModal = document.getElementById('tambahModal');
        tambahModal.addEventListener('shown.bs.modal', function () {
            document.querySelector('#tambahModal input[name="nama_kategori"]').focus();
        });
        
        // Auto-focus pada input nama kategori ketika modal edit dibuka
        var editModal = document.getElementById('editModal');
        editModal.addEventListener('shown.bs.modal', function () {
            document.querySelector('#editModal input[name="nama_kategori_baru"]').focus();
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
        function setEditData(nama_kategori, deskripsi) {
            document.getElementById('nama_kategori_lama').value = nama_kategori;
            document.getElementById('nama_kategori_baru').value = nama_kategori;
            // Decode HTML entities dan unescape quotes
            var decodedDeskripsi = deskripsi.replace(/\\'/g, "'").replace(/\\"/g, '"');
            document.getElementById('deskripsi').value = decodedDeskripsi;
        }
        
        // Validasi form edit
        document.getElementById('formEditKategori').addEventListener('submit', function(e) {
            var namaLama = document.getElementById('nama_kategori_lama').value;
            var namaBaru = document.getElementById('nama_kategori_baru').value;
            
            if (namaLama !== namaBaru) {
                if (!confirm('Mengubah nama kategori akan mengupdate semua produk yang menggunakan kategori ini. Lanjutkan?')) {
                    e.preventDefault();
                    return false;
                }
            }
            return true;
        });
    </script>
</body>
</html>