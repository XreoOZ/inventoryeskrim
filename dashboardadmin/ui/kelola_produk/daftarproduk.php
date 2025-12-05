<?php
session_start();
include '../../../koneksi.php';

// Cek login dan role
if (!isset($_SESSION['username']) || ($_SESSION['role'] != 'admin' && $_SESSION['role'] != 'manajer')) {
    header("location:../../../index.php");
    exit();
}

// Ambil semua kategori dari tabel kategori
$kategori_query = mysqli_query($koneksi, "SELECT nama_kategori FROM kategori ORDER BY nama_kategori");
$kategori_list = [];
while ($row = mysqli_fetch_assoc($kategori_query)) {
    $kategori_list[] = $row['nama_kategori'];
}

// Query data produk dengan filter jika ada
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';
$where_clause = "";

if ($filter == 'bahan_baku') {
    $where_clause = "WHERE p.kategori = 'Bahan Baku'";
} elseif ($filter == 'bahan_jadi') {
    $where_clause = "WHERE p.kategori = 'Bahan Jadi'";
} elseif ($filter == 'kemasan') {
    $where_clause = "WHERE p.kategori = 'Kemasan'";
} elseif ($filter == 'topping') {
    $where_clause = "WHERE p.kategori = 'Topping'";
}

// Query untuk data produk
$query = mysqli_query($koneksi, "
    SELECT p.* 
    FROM produk p
    $where_clause
    ORDER BY 
        CASE p.kategori 
            WHEN 'Bahan Baku' THEN 1
            WHEN 'Topping' THEN 2
            WHEN 'Kemasan' THEN 3
            WHEN 'Bahan Jadi' THEN 4
            ELSE 5
        END,
        p.nama_produk
");

// Hitung total per KATEGORI dari database
$category_counts = [];
foreach ($kategori_list as $kategori) {
    $count_query = mysqli_query($koneksi, "SELECT COUNT(*) as total FROM produk WHERE kategori = '$kategori'");
    $result = mysqli_fetch_assoc($count_query);
    $category_counts[$kategori] = $result['total'];
}

// Hitung total semua produk
$total_all = array_sum($category_counts);

// Hitung stok kritis (stok <= stok_min)
$stok_kritis = mysqli_query($koneksi, "SELECT COUNT(*) as total FROM produk WHERE stok <= stok_min");
$total_stok_kritis = mysqli_fetch_assoc($stok_kritis)['total'];

// Hitung nilai total inventory (stok * harga_beli)
$nilai_inventory = mysqli_query($koneksi, "
    SELECT SUM(stok * harga_beli) as total_nilai 
    FROM produk 
");
$total_nilai = mysqli_fetch_assoc($nilai_inventory)['total_nilai'] ?? 0;

// ============ PROSES TAMBAH PRODUK ============
if (isset($_POST['tambah_produk'])) {
    $sku = mysqli_real_escape_string($koneksi, $_POST['sku']);
    $nama_produk = mysqli_real_escape_string($koneksi, $_POST['nama_produk']);
    $kategori = mysqli_real_escape_string($koneksi, $_POST['kategori']);
    $harga_beli = (int)str_replace('.', '', $_POST['harga_beli']);
    $harga_jual = (int)str_replace('.', '', $_POST['harga_jual']);
    $stok = (int)$_POST['stok'];
    $stok_min = (int)$_POST['stok_min'];
    $satuan = mysqli_real_escape_string($koneksi, $_POST['satuan']);
    
    // Validasi data
    if(empty($sku) || empty($nama_produk) || empty($kategori) || $harga_beli <= 0) {
        echo "<script>
            alert('Data tidak lengkap! Semua field wajib diisi dan harga beli harus lebih dari 0.');
            window.history.back();
        </script>";
        exit();
    }
    
    // Jika bukan Bahan Jadi, harga jual = 0
    if($kategori != 'Bahan Jadi') {
        $harga_jual = 0;
    }
    
    // Validasi khusus untuk Bahan Jadi
    if($kategori == 'Bahan Jadi') {
        if($harga_jual <= 0) {
            echo "<script>
                alert('Harga jual harus diisi untuk Bahan Jadi!');
                window.history.back();
            </script>";
            exit();
        }
        
        if($harga_jual <= $harga_beli) {
            echo "<script>
                alert('Harga jual harus lebih besar dari harga beli untuk Bahan Jadi!');
                window.history.back();
            </script>";
            exit();
        }
    }
    
    // Cek apakah SKU sudah ada sebelum insert
    $check_query = "SELECT sku FROM produk WHERE sku = '$sku'";
    $check_result = mysqli_query($koneksi, $check_query);
    
    if(mysqli_num_rows($check_result) > 0) {
        echo "<script>
            alert('SKU \"$sku\" sudah terdaftar dalam sistem! Silakan gunakan SKU yang berbeda.');
            window.history.back();
        </script>";
        exit();
    } else {
        $insert_query = "INSERT INTO produk (sku, nama_produk, kategori, harga_beli, harga_jual, stok, stok_min, satuan) 
                  VALUES ('$sku', '$nama_produk', '$kategori', $harga_beli, $harga_jual, $stok, $stok_min, '$satuan')";
        
        if(mysqli_query($koneksi, $insert_query)) {
            echo "<script>
                alert('Produk berhasil ditambahkan!');
                window.location='daftarproduk.php';
            </script>";
            exit();
        } else {
            $error_msg = "Error: " . mysqli_error($koneksi);
            echo "<script>
                alert('Gagal menambahkan produk: $error_msg');
                window.history.back();
            </script>";
            exit();
        }
    }
}

// ============ PROSES EDIT PRODUK ============
if (isset($_POST['edit_produk'])) {
    $sku_lama = mysqli_real_escape_string($koneksi, $_POST['sku_lama']);
    $nama_produk = mysqli_real_escape_string($koneksi, $_POST['nama_produk']);
    $kategori = mysqli_real_escape_string($koneksi, $_POST['kategori']);
    $harga_beli = (int)$_POST['harga_beli'];
    $harga_jual = (int)$_POST['harga_jual'];
    $stok = (int)$_POST['stok'];
    $stok_min = (int)$_POST['stok_min'];
    $satuan = mysqli_real_escape_string($koneksi, $_POST['satuan']);
    
    // Validasi data
    if(empty($sku_lama) || empty($nama_produk) || empty($kategori) || $harga_beli <= 0) {
        echo "<script>
            alert('Data tidak lengkap! Harga beli harus diisi.');
            window.history.back();
        </script>";
        exit();
    }
    
    // Jika bukan Bahan Jadi, harga jual = 0
    if($kategori != 'Bahan Jadi') {
        $harga_jual = 0;
    }
    
    // Validasi khusus untuk Bahan Jadi
    if($kategori == 'Bahan Jadi') {
        if($harga_jual <= 0) {
            echo "<script>
                alert('Harga jual harus diisi untuk Bahan Jadi!');
                window.history.back();
            </script>";
            exit();
        }
        
        if($harga_jual <= $harga_beli) {
            echo "<script>
                alert('Harga jual harus lebih besar dari harga beli untuk Bahan Jadi!');
                window.history.back();
            </script>";
            exit();
        }
    }
    
    // Cek apakah produk dengan SKU tersebut ada
    $check_query = "SELECT sku FROM produk WHERE sku = '$sku_lama'";
    $check_result = mysqli_query($koneksi, $check_query);
    
    if(mysqli_num_rows($check_result) == 0) {
        echo "<script>
            alert('Produk tidak ditemukan!');
            window.location='daftarproduk.php';
        </script>";
        exit();
    }
    
    // Cek apakah ada perubahan nama produk dan apakah sudah ada
    $current_query = "SELECT nama_produk FROM produk WHERE sku = '$sku_lama'";
    $current_result = mysqli_query($koneksi, $current_query);
    $current_data = mysqli_fetch_assoc($current_result);
    
    if($current_data['nama_produk'] != $nama_produk) {
        $check_name_query = "SELECT nama_produk FROM produk WHERE nama_produk = '$nama_produk' AND sku != '$sku_lama'";
        $check_name_result = mysqli_query($koneksi, $check_name_query);
        
        if(mysqli_num_rows($check_name_result) > 0) {
            echo "<script>
                alert('Nama produk \"$nama_produk\" sudah digunakan oleh produk lain!');
                window.history.back();
            </script>";
            exit();
        }
    }
    
    // Update data produk
    $update_query = "UPDATE produk SET 
              nama_produk = '$nama_produk',
              kategori = '$kategori',
              harga_beli = $harga_beli,
              harga_jual = $harga_jual,
              stok = $stok,
              stok_min = $stok_min,
              satuan = '$satuan'
              WHERE sku = '$sku_lama'";
    
    if(mysqli_query($koneksi, $update_query)) {
        echo "<script>
            alert('Produk berhasil diperbarui!');
            window.location='daftarproduk.php';
        </script>";
        exit();
    } else {
        $error_msg = "Error: " . mysqli_error($koneksi);
        echo "<script>
            alert('Gagal memperbarui produk: $error_msg');
            window.history.back();
        </script>";
        exit();
    }
}

// ============ PROSES HAPUS PRODUK ============
if (isset($_GET['hapus'])) {
    $sku = mysqli_real_escape_string($koneksi, $_GET['hapus']);
    
    // Cek apakah produk ada
    $check_query = "SELECT sku, nama_produk, stok FROM produk WHERE sku = '$sku'";
    $check_result = mysqli_query($koneksi, $check_query);
    
    if (mysqli_num_rows($check_result) == 0) {
        echo "<script>
            alert('Produk tidak ditemukan!');
            window.location='daftarproduk.php';
        </script>";
        exit();
    }
    
    $produk = mysqli_fetch_assoc($check_result);
    $nama_produk = $produk['nama_produk'];
    $stok = $produk['stok'];
    
    // Cek apakah produk masih memiliki stok
    if ($stok > 0) {
        echo "<script>
            alert('Tidak bisa menghapus produk \"$nama_produk\" karena masih memiliki stok ($stok unit)!\\n\\nStok harus 0 sebelum menghapus produk.');
            window.history.back();
        </script>";
        exit();
    }
    
    $delete_query = "DELETE FROM produk WHERE sku = '$sku'";
    
    if (mysqli_query($koneksi, $delete_query)) {
        echo "<script>
            alert('Produk \"$nama_produk\" berhasil dihapus!');
            window.location='daftarproduk.php';
        </script>";
        exit();
    } else {
        $error_msg = "Error: " . mysqli_error($koneksi);
        echo "<script>
            alert('Gagal menghapus produk: $error_msg');
            window.history.back();
        </script>";
        exit();
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Daftar Produk | Inventory Es Krim</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: #f8f9fa; }
        .navbar { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
        .card { border-radius: 10px; box-shadow: 0 3px 10px rgba(0,0,0,0.08); border: none; }
        .badge-kategori { padding: 5px 10px; font-size: 0.8rem; }
        .badge-bahan-baku { background: #4e73df; color: white; }
        .badge-bahan-jadi { background: #1cc88a; color: white; }
        .badge-kemasan { background: #f6c23e; color: black; }
        .badge-topping { background: #e74a3b; color: white; }
        .stock-kritis { color: #e74a3b; font-weight: bold; }
        .stock-aman { color: #1cc88a; }
        .btn-action { padding: 5px 10px; font-size: 0.8rem; }
        .stat-card { transition: transform 0.3s; }
        .stat-card:hover { transform: translateY(-5px); }
        .modal-header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; }
        .duplicate-error {
            border: 2px solid #dc3545;
            animation: shake 0.5s ease-in-out;
        }
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            10%, 30%, 50%, 70%, 90% { transform: translateX(-5px); }
            20%, 40%, 60%, 80% { transform: translateX(5px); }
        }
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
                <h4 class="fw-bold"><i class="fas fa-list me-2"></i>Daftar Produk Es Krim</h4>
                <p class="text-muted mb-0">Kategori: 
                    <?php 
                    echo implode(', ', $kategori_list);
                    ?>
                </p>
            </div>
            <div>
                <!-- Tombol Tambah Produk dengan Modal -->
                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#tambahModal">
                    <i class="fas fa-plus me-1"></i>Tambah Produk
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

        <!-- Summary Cards dengan REAL DATA -->
        <div class="row mb-4">
            <?php 
            // Warna untuk setiap kategori
            $category_colors = [
                'Bahan Baku' => 'primary',
                'Topping' => 'danger',
                'Kemasan' => 'warning',
                'Bahan Jadi' => 'success'
            ];
            
            // Icon untuk setiap kategori
            $category_icons = [
                'Bahan Baku' => 'fa-flask',
                'Topping' => 'fa-star',
                'Kemasan' => 'fa-box',
                'Bahan Jadi' => 'fa-ice-cream'
            ];
            
            $counter = 0;
            foreach ($kategori_list as $kategori): 
                if ($counter >= 4) break; // Maksimal 4 card
                $color = $category_colors[$kategori] ?? 'secondary';
                $icon = $category_icons[$kategori] ?? 'fa-cube';
                $count = $category_counts[$kategori] ?? 0;
                
                // Hitung total stok untuk kategori ini
                $stok_query = mysqli_query($koneksi, "SELECT SUM(stok) as total FROM produk WHERE kategori = '$kategori'");
                $stok_result = mysqli_fetch_assoc($stok_query);
                $total_stok = $stok_result['total'] ?? 0;
            ?>
            <div class="col-md-3">
                <div class="card stat-card">
                    <div class="card-body text-center">
                        <div class="text-<?php echo $color; ?> mb-2">
                            <i class="fas <?php echo $icon; ?> fa-2x"></i>
                        </div>
                        <h4 class="fw-bold"><?php echo $count; ?></h4>
                        <h6 class="text-muted"><?php echo $kategori; ?></h6>
                        <small class="text-<?php echo $color; ?>">
                            <?php 
                            if ($kategori == 'Bahan Baku' || $kategori == 'Topping') {
                                echo number_format($total_stok, 2) . ' total stok';
                            } else {
                                echo number_format($total_stok) . ' pcs';
                            }
                            ?>
                        </small>
                    </div>
                </div>
            </div>
            <?php 
                $counter++;
            endforeach; 
            ?>
        </div>

        <!-- Filter Kategori -->
        <div class="row mb-3">
            <div class="col-12">
                <div class="btn-group">
                    <a href="?filter=all" class="btn btn-outline-secondary btn-sm">
                        Semua (<?php echo $total_all; ?>)
                    </a>
                    <?php foreach ($kategori_list as $kategori): ?>
                    <a href="?filter=<?php echo strtolower(str_replace(' ', '_', $kategori)); ?>" 
                       class="btn btn-outline-<?php echo $category_colors[$kategori] ?? 'secondary'; ?> btn-sm">
                        <?php echo $kategori; ?> (<?php echo $category_counts[$kategori] ?? 0; ?>)
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Tabel Produk -->
        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Produk</th>
                                <th>Kategori</th>
                                <th>Stok</th>
                                <th>Harga</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            mysqli_data_seek($query, 0); // Reset pointer query
                            $no = 1;
                            while($row = mysqli_fetch_assoc($query)): 
                                // Tentukan class kategori
                                $kategori = $row['kategori'] ?? 'Lainnya';
                                $kategori_class = 'badge-' . strtolower(str_replace(' ', '-', $kategori));
                                
                                // Warna untuk badge berdasarkan kategori
                                $badge_color = $category_colors[$kategori] ?? 'secondary';
                                
                                // Tentukan status stok
                                $stok_min = $row['stok_min'] ?? 5;
                                if($row['stok'] <= $stok_min) {
                                    $stock_class = 'stock-kritis';
                                    $stock_icon = 'fa-exclamation-triangle';
                                } else {
                                    $stock_class = 'stock-aman';
                                    $stock_icon = 'fa-check-circle';
                                }
                                
                                $sku = $row['sku'] ?? '-';
                                $nama_produk = $row['nama_produk'] ?? '';
                                $harga_beli = $row['harga_beli'] ?? 0;
                                $harga_jual = $row['harga_jual'] ?? 0;
                                $stok = $row['stok'] ?? 0;
                                $satuan = $row['satuan'] ?? 'pcs';
                            ?>
                            <tr>
                                <td><?php echo $no++; ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($nama_produk); ?></strong><br>
                                    <small class="text-muted">SKU: <?php echo htmlspecialchars($sku); ?></small>
                                </td>
                                <td>
                                    <span class="badge bg-<?php echo $badge_color; ?>">
                                        <?php echo htmlspecialchars($kategori); ?>
                                    </span><br>
                                    <small class="text-muted"><?php echo htmlspecialchars($satuan); ?></small>
                                </td>
                                <td class="<?php echo $stock_class; ?>">
                                    <i class="fas <?php echo $stock_icon; ?> me-1"></i>
                                    <?php echo $stok; ?> <?php echo htmlspecialchars($satuan); ?><br>
                                    <small class="text-muted">Min: <?php echo $stok_min; ?></small>
                                </td>
                                <td>
                                    <?php if($harga_jual > 0): ?>
                                        <small class="text-muted">Beli: Rp <?php echo number_format($harga_beli, 0, ',', '.'); ?></small><br>
                                        <strong class="text-success">Jual: Rp <?php echo number_format($harga_jual, 0, ',', '.'); ?></strong>
                                    <?php else: ?>
                                        <strong>Rp <?php echo number_format($harga_beli, 0, ',', '.'); ?></strong>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-success">Aktif</span>
                                </td>
                                <td>
                                    <div class="btn-group">
                                        <!-- Tombol Edit dengan Modal -->
                                        <button type="button" class="btn btn-warning btn-action" 
                                                data-bs-toggle="modal" 
                                                data-bs-target="#editModal"
                                                onclick="setEditData(
                                                    '<?php echo htmlspecialchars($sku); ?>',
                                                    '<?php echo htmlspecialchars(addslashes($nama_produk)); ?>',
                                                    '<?php echo htmlspecialchars(addslashes($kategori)); ?>',
                                                    '<?php echo $harga_beli; ?>',
                                                    '<?php echo $harga_jual; ?>',
                                                    '<?php echo $stok; ?>',
                                                    '<?php echo $stok_min; ?>',
                                                    '<?php echo htmlspecialchars(addslashes($satuan)); ?>'
                                                )"
                                                title="Edit">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        
                                        <!-- Tombol Hapus -->
                                        <?php if ($stok == 0): ?>
                                            <a href="daftarproduk.php?hapus=<?php echo urlencode($sku); ?>" 
                                               class="btn btn-danger btn-action" 
                                               onclick="return confirm('Hapus produk <?php echo htmlspecialchars($nama_produk); ?>? Tindakan ini tidak dapat dibatalkan!')"
                                               title="Hapus">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        <?php else: ?>
                                            <button type="button" class="btn btn-danger btn-action" 
                                                    title="Tidak bisa dihapus (stok masih ada)" 
                                                    onclick="alert('Produk tidak bisa dihapus karena masih memiliki stok <?php echo $stok; ?> <?php echo htmlspecialchars($satuan); ?> Stok harus 0 untuk menghapus produk.')">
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
                            Total: <strong><?php echo mysqli_num_rows($query); ?></strong> produk | 
                            Nilai Inventory: <strong>Rp <?php echo number_format($total_nilai, 0, ',', '.'); ?></strong>
                        </small>
                    </div>
                    <div class="col-md-6 text-end">
                        <small>
                            <?php foreach ($kategori_list as $kategori): ?>
                            <span class="badge bg-<?php echo $category_colors[$kategori] ?? 'secondary'; ?> me-2">
                                <?php echo $kategori; ?>: <?php echo $category_counts[$kategori] ?? 0; ?>
                            </span>
                            <?php endforeach; ?>
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Produk -->
    <div class="modal fade" id="tambahModal" tabindex="-1" aria-labelledby="tambahModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="tambahModalLabel">
                        <i class="fas fa-plus-circle me-2"></i>Tambah Produk Baru
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form method="POST" action="" id="formTambahProduk">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">SKU <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="sku" id="sku" required placeholder="BB-SUSU-SEGAR">
                                <small class="text-muted">Kode unik produk</small>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Nama Produk <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="nama_produk" required placeholder="Susu Segar">
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-12 mb-3">
                                <label class="form-label">Kategori <span class="text-danger">*</span></label>
                                <select class="form-select" name="kategori" required onchange="toggleHargaJual(this)">
                                    <option value="">Pilih Kategori</option>
                                    <?php foreach ($kategori_list as $kategori): ?>
                                        <option value="<?php echo htmlspecialchars($kategori); ?>">
                                            <?php echo htmlspecialchars($kategori); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="text-muted">Pilih salah satu kategori</small>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Harga Beli <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text">Rp</span>
                                    <input type="number" class="form-control" name="harga_beli" required min="0" step="100">
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Harga Jual</label>
                                <div class="input-group">
                                    <span class="input-group-text">Rp</span>
                                    <input type="number" class="form-control" name="harga_jual" id="harga_jual" min="0" step="100" placeholder="0">
                                </div>
                                <small class="text-muted" id="harga_jual_info">Hanya untuk kategori Bahan Jadi</small>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Stok Awal</label>
                                <input type="number" class="form-control" name="stok" value="0" min="0">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Stok Minimal</label>
                                <input type="number" class="form-control" name="stok_min" value="5" min="1">
                                <small class="text-muted">Peringatan saat stok mencapai ini</small>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Satuan</label>
                                <select class="form-select" name="satuan">
                                    <option value="pcs">Pcs</option>
                                    <option value="kg">Kg</option>
                                    <option value="liter">Liter</option>
                                    <option value="botol">Botol</option>
                                    <option value="roll">Roll</option>
                                    <option value="pack">Pack</option>
                                </select>
                            </div>
                        </div>
                        
                        <!-- Info berdasarkan kategori -->
                        <div class="alert alert-info">
                            <small>
                                <strong><i class="fas fa-info-circle me-1"></i>Informasi:</strong><br>
                                <?php 
                                // Generate info dinamis berdasarkan kategori yang ada
                                foreach ($kategori_list as $kategori) {
                                    if ($kategori == 'Bahan Jadi') {
                                        echo "• <strong>$kategori</strong>: Punya harga beli & jual (contoh: es krim cone)<br>";
                                    } else {
                                        echo "• <strong>$kategori</strong>: Hanya punya harga beli<br>";
                                    }
                                }
                                ?>
                            </small>
                        </div>
                        
                        <div class="d-grid gap-2">
                            <button type="submit" name="tambah_produk" class="btn btn-primary">
                                <i class="fas fa-save me-1"></i>Simpan Produk
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Edit Produk -->
    <div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editModalLabel">
                        <i class="fas fa-edit me-2"></i>Edit Produk
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form method="POST" action="" id="formEditProduk">
                        <input type="hidden" name="sku_lama" id="sku_lama">
                        
                        <div class="mb-3">
                            <label class="form-label">SKU</label>
                            <input type="text" class="form-control" id="sku" disabled>
                            <small class="text-muted">SKU tidak dapat diubah</small>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Nama Produk <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="nama_produk" id="nama_produk" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Kategori <span class="text-danger">*</span></label>
                            <select class="form-select" name="kategori" id="kategori" required onchange="toggleHargaJualEdit(this)">
                                <option value="">Pilih Kategori</option>
                                <?php foreach ($kategori_list as $kategori): ?>
                                    <option value="<?php echo htmlspecialchars($kategori); ?>">
                                        <?php echo htmlspecialchars($kategori); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Harga Beli <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text">Rp</span>
                                    <input type="number" class="form-control" name="harga_beli" id="harga_beli" required min="0" step="100">
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Harga Jual</label>
                                <div class="input-group">
                                    <span class="input-group-text">Rp</span>
                                    <input type="number" class="form-control" name="harga_jual" id="harga_jual" min="0" step="100">
                                </div>
                                <small class="text-muted" id="harga_jual_info_edit">Hanya untuk kategori Bahan Jadi</small>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Stok</label>
                                <input type="number" class="form-control" name="stok" id="stok" min="0">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Stok Minimal</label>
                                <input type="number" class="form-control" name="stok_min" id="stok_min" min="1">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Satuan</label>
                                <select class="form-select" name="satuan" id="satuan">
                                    <option value="pcs">Pcs</option>
                                    <option value="kg">Kg</option>
                                    <option value="liter">Liter</option>
                                    <option value="botol">Botol</option>
                                    <option value="roll">Roll</option>
                                    <option value="pack">Pack</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="d-grid gap-2">
                            <button type="submit" name="edit_produk" class="btn btn-primary">
                                <i class="fas fa-save me-1"></i>Update Produk
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Fungsi untuk toggle harga jual di modal tambah
        function toggleHargaJual(select) {
            var hargaJualInput = document.getElementById('harga_jual');
            var hargaJualInfo = document.getElementById('harga_jual_info');
            
            if(select.value === 'Bahan Jadi') {
                hargaJualInput.required = true;
                hargaJualInput.disabled = false;
                hargaJualInfo.textContent = 'Wajib diisi untuk Bahan Jadi';
                hargaJualInfo.className = 'text-danger';
            } else {
                hargaJualInput.required = false;
                hargaJualInput.disabled = true;
                hargaJualInput.value = '';
                hargaJualInfo.textContent = 'Hanya untuk kategori Bahan Jadi';
                hargaJualInfo.className = 'text-muted';
            }
        }
        
        // Fungsi untuk toggle harga jual di modal edit
        function toggleHargaJualEdit(select) {
            var hargaJualInput = document.getElementById('harga_jual');
            var hargaJualInfo = document.getElementById('harga_jual_info_edit');
            
            if(select.value === 'Bahan Jadi') {
                hargaJualInput.required = true;
                hargaJualInput.disabled = false;
                hargaJualInfo.textContent = 'Wajib diisi untuk Bahan Jadi';
                hargaJualInfo.className = 'text-danger';
            } else {
                hargaJualInput.required = false;
                hargaJualInput.disabled = true;
                hargaJualInput.value = '';
                hargaJualInfo.textContent = 'Hanya untuk kategori Bahan Jadi';
                hargaJualInfo.className = 'text-muted';
            }
        }
        
        // Fungsi untuk set data ke form edit
        function setEditData(sku, nama_produk, kategori, harga_beli, harga_jual, stok, stok_min, satuan) {
            document.getElementById('sku_lama').value = sku;
            document.getElementById('sku').value = sku;
            // Decode HTML entities dan unescape quotes
            var decodedNamaProduk = nama_produk.replace(/\\'/g, "'").replace(/\\"/g, '"');
            document.getElementById('nama_produk').value = decodedNamaProduk;
            
            var decodedKategori = kategori.replace(/\\'/g, "'").replace(/\\"/g, '"');
            document.getElementById('kategori').value = decodedKategori;
            
            document.getElementById('harga_beli').value = harga_beli;
            document.getElementById('harga_jual').value = harga_jual;
            document.getElementById('stok').value = stok;
            document.getElementById('stok_min').value = stok_min;
            
            var decodedSatuan = satuan.replace(/\\'/g, "'").replace(/\\"/g, '"');
            document.getElementById('satuan').value = decodedSatuan;
            
            // Trigger toggle harga jual berdasarkan kategori
            toggleHargaJualEdit(document.getElementById('kategori'));
        }
        
        // Auto-focus pada input SKU ketika modal tambah dibuka
        var tambahModal = document.getElementById('tambahModal');
        tambahModal.addEventListener('shown.bs.modal', function () {
            document.querySelector('#tambahModal input[name="sku"]').focus();
        });
        
        // Auto-focus pada input nama produk ketika modal edit dibuka
        var editModal = document.getElementById('editModal');
        editModal.addEventListener('shown.bs.modal', function () {
            document.querySelector('#editModal input[name="nama_produk"]').focus();
        });
        
        // Validasi form tambah
        document.getElementById('formTambahProduk').addEventListener('submit', function(e) {
            var kategori = document.querySelector('#tambahModal select[name="kategori"]').value;
            var hargaBeli = parseInt(document.querySelector('#tambahModal input[name="harga_beli"]').value) || 0;
            var hargaJual = parseInt(document.querySelector('#tambahModal input[name="harga_jual"]').value) || 0;
            
            if(kategori === 'Bahan Jadi') {
                if(hargaJual <= hargaBeli) {
                    e.preventDefault();
                    alert('Harga jual harus lebih besar dari harga beli untuk Bahan Jadi!');
                    document.querySelector('#tambahModal input[name="harga_jual"]').focus();
                    return false;
                }
                if(hargaJual === 0 || isNaN(hargaJual)) {
                    e.preventDefault();
                    alert('Harga jual harus diisi untuk Bahan Jadi!');
                    document.querySelector('#tambahModal input[name="harga_jual"]').focus();
                    return false;
                }
            }
            
            return true;
        });
        
        // Validasi form edit
        document.getElementById('formEditProduk').addEventListener('submit', function(e) {
            var kategori = document.getElementById('kategori').value;
            var hargaBeli = parseInt(document.getElementById('harga_beli').value) || 0;
            var hargaJual = parseInt(document.getElementById('harga_jual').value) || 0;
            
            if(kategori === 'Bahan Jadi') {
                if(hargaJual <= hargaBeli) {
                    e.preventDefault();
                    alert('Harga jual harus lebih besar dari harga beli untuk Bahan Jadi!');
                    document.getElementById('harga_jual').focus();
                    return false;
                }
                if(hargaJual === 0 || isNaN(hargaJual)) {
                    e.preventDefault();
                    alert('Harga jual harus diisi untuk Bahan Jadi!');
                    document.getElementById('harga_jual').focus();
                    return false;
                }
            }
            return true;
        });
    </script>
</body>
</html>