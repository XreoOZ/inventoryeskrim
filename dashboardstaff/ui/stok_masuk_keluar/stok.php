<?php
session_start();
include '../../../koneksi.php';

// Cek login dan role staff
if (!isset($_SESSION['username']) || $_SESSION['role'] != 'staff') {
    header("location:../../../index.php");
    exit();
}

// ============ BUAT TABEL TRANSAKSI JIKA BELUM ADA ============
$check_table = mysqli_query($koneksi, "SHOW TABLES LIKE 'transaksi'");
if (mysqli_num_rows($check_table) == 0) {
    // Buat tabel transaksi
    $create_table = "
    CREATE TABLE transaksi (
        id INT PRIMARY KEY AUTO_INCREMENT,
        produk_id INT NOT NULL,
        jenis ENUM('masuk', 'keluar', 'mutasi') NOT NULL,
        jumlah INT NOT NULL,
        harga DECIMAL(12,2) NOT NULL DEFAULT 0,
        total DECIMAL(12,2) NOT NULL DEFAULT 0,
        stok_sebelum INT NOT NULL,
        stok_setelah INT NOT NULL,
        keterangan TEXT,
        user_id INT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (produk_id) REFERENCES produk(id) ON DELETE CASCADE
    )";
    
    if (!mysqli_query($koneksi, $create_table)) {
        echo "<script>
            alert('Error creating transaction table: " . mysqli_error($koneksi) . "');
            window.history.back();
        </script>";
        exit();
    }
}

// Ambil semua produk dari database untuk dropdown
$produk_query = mysqli_query($koneksi, "
    SELECT id, sku, nama_produk, kategori, harga_beli, harga_jual, stok, satuan 
    FROM produk 
    WHERE status = 'aktif'
    ORDER BY nama_produk
");

// ============ PROSES STOK MASUK ============
if (isset($_POST['stok_masuk'])) {
    $produk_id = (int)$_POST['produk_id'];
    $jumlah = (int)$_POST['jumlah'];
    $harga_beli = (float)str_replace('.', '', $_POST['harga_beli']);
    $keterangan = mysqli_real_escape_string($koneksi, $_POST['keterangan']);
    $tanggal = date('Y-m-d H:i:s');
    $user_id = $_SESSION['user_id'] ?? 0;
    
    // Validasi data
    if ($produk_id <= 0 || $jumlah <= 0 || $harga_beli <= 0) {
        echo "<script>
            alert('Jumlah stok dan harga beli harus lebih dari 0!');
            window.history.back();
        </script>";
        exit();
    }
    
    // Ambil data produk
    $query_produk = mysqli_query($koneksi, "SELECT sku, nama_produk, kategori, stok FROM produk WHERE id = $produk_id");
    if (mysqli_num_rows($query_produk) == 0) {
        echo "<script>
            alert('Produk tidak ditemukan!');
            window.history.back();
        </script>";
        exit();
    }
    
    $produk_data = mysqli_fetch_assoc($query_produk);
    $sku = $produk_data['sku'];
    $nama_produk = $produk_data['nama_produk'];
    $kategori = $produk_data['kategori'];
    $stok_sebelum = $produk_data['stok'];
    $stok_setelah = $stok_sebelum + $jumlah;
    
    // Update stok di tabel produk
    $update_query = "UPDATE produk SET stok = $stok_setelah WHERE id = $produk_id";
    
    if (mysqli_query($koneksi, $update_query)) {
        // Hitung total
        $total = $harga_beli * $jumlah;
        
        // Catat transaksi di tabel transaksi
        $insert_transaksi = "INSERT INTO transaksi (produk_id, jenis, jumlah, harga, total, stok_sebelum, stok_setelah, keterangan, user_id, created_at) 
                            VALUES ($produk_id, 'masuk', $jumlah, $harga_beli, $total, $stok_sebelum, $stok_setelah, '$keterangan', $user_id, '$tanggal')";
        
        if (mysqli_query($koneksi, $insert_transaksi)) {
            echo "<script>
                alert('Stok masuk berhasil dicatat!\\nProduk: $nama_produk ($kategori)\\nJumlah: $jumlah\\nHarga Beli: Rp " . number_format($harga_beli, 0, ',', '.') . "\\nTotal: Rp " . number_format($total, 0, ',', '.') . "\\nStok sebelumnya: $stok_sebelum\\nStok sekarang: $stok_setelah');
                window.location='stok.php';
            </script>";
        } else {
            $error_msg = "Error: " . mysqli_error($koneksi);
            echo "<script>
                alert('Gagal mencatat transaksi: $error_msg');
                window.history.back();
            </script>";
        }
        exit();
    } else {
        $error_msg = "Error: " . mysqli_error($koneksi);
        echo "<script>
            alert('Gagal mencatat stok masuk: $error_msg');
            window.history.back();
        </script>";
        exit();
    }
}

// ============ PROSES STOK KELUAR ============
if (isset($_POST['stok_keluar'])) {
    $produk_id = (int)$_POST['produk_id_keluar'];
    $jumlah = (int)$_POST['jumlah_keluar'];
    $keterangan = mysqli_real_escape_string($koneksi, $_POST['keterangan_keluar']);
    $tanggal = date('Y-m-d H:i:s');
    $user_id = $_SESSION['user_id'] ?? 0;
    
    // Validasi data
    if ($produk_id <= 0 || $jumlah <= 0) {
        echo "<script>
            alert('Jumlah stok harus lebih dari 0!');
            window.history.back();
        </script>";
        exit();
    }
    
    // Ambil data produk
    $query_produk = mysqli_query($koneksi, "SELECT sku, nama_produk, kategori, harga_beli, harga_jual, stok FROM produk WHERE id = $produk_id");
    if (mysqli_num_rows($query_produk) == 0) {
        echo "<script>
            alert('Produk tidak ditemukan!');
            window.history.back();
        </script>";
        exit();
    }
    
    $produk_data = mysqli_fetch_assoc($query_produk);
    $sku = $produk_data['sku'];
    $nama_produk = $produk_data['nama_produk'];
    $kategori = $produk_data['kategori'];
    $harga_beli = $produk_data['harga_beli'];
    $harga_jual = $produk_data['harga_jual'];
    $stok_sebelum = $produk_data['stok'];
    
    // Validasi stok cukup
    if ($stok_sebelum < $jumlah) {
        echo "<script>
            alert('Stok tidak cukup!\\nStok tersedia: $stok_sebelum\\nStok yang diminta: $jumlah');
            window.history.back();
        </script>";
        exit();
    }
    
    $stok_setelah = $stok_sebelum - $jumlah;
    
    // Tentukan harga berdasarkan kategori
    if ($kategori == 'Bahan Jadi') {
        // Jika kategori BJ, gunakan harga jual (penjualan ke pelanggan)
        $harga_transaksi = $harga_jual;
        $jenis_transaksi = "Penjualan kepada pelanggan";
    } else {
        // Jika non-BJ, gunakan harga beli (pengeluaran untuk produksi)
        $harga_transaksi = $harga_beli;
        $jenis_transaksi = "Pengeluaran untuk produksi";
    }
    
    $total = $harga_transaksi * $jumlah;
    
    // Update stok di tabel produk
    $update_query = "UPDATE produk SET stok = $stok_setelah WHERE id = $produk_id";
    
    if (mysqli_query($koneksi, $update_query)) {
        // Catat transaksi di tabel transaksi
        $insert_transaksi = "INSERT INTO transaksi (produk_id, jenis, jumlah, harga, total, stok_sebelum, stok_setelah, keterangan, user_id, created_at) 
                            VALUES ($produk_id, 'keluar', $jumlah, $harga_transaksi, $total, $stok_sebelum, $stok_setelah, '$jenis_transaksi: $keterangan', $user_id, '$tanggal')";
        
        if (mysqli_query($koneksi, $insert_transaksi)) {
            $harga_format = number_format($harga_transaksi, 0, ',', '.');
            $total_format = number_format($total, 0, ',', '.');
            echo "<script>
                alert('Stok keluar berhasil dicatat!\\nProduk: $nama_produk ($kategori)\\nJumlah: $jumlah\\nHarga: Rp $harga_format\\nTotal: Rp $total_format\\nStok sebelumnya: $stok_sebelum\\nStok sekarang: $stok_setelah');
                window.location='stok.php';
            </script>";
        } else {
            $error_msg = "Error: " . mysqli_error($koneksi);
            echo "<script>
                alert('Gagal mencatat transaksi: $error_msg');
                window.history.back();
            </script>";
        }
        exit();
    } else {
        $error_msg = "Error: " . mysqli_error($koneksi);
        echo "<script>
            alert('Gagal mencatat stok keluar: $error_msg');
            window.history.back();
        </script>";
        exit();
    }
}

// ============ PROSES MUTASI STOK ============
if (isset($_POST['mutasi_stok'])) {
    $produk_id = (int)$_POST['produk_id_mutasi'];
    $stok_baru = (int)$_POST['stok_baru'];
    $alasan = mysqli_real_escape_string($koneksi, $_POST['alasan_mutasi']);
    $tanggal = date('Y-m-d H:i:s');
    $user_id = $_SESSION['user_id'] ?? 0;
    
    // Validasi data
    if ($produk_id <= 0) {
        echo "<script>
            alert('Produk tidak valid!');
            window.history.back();
        </script>";
        exit();
    }
    
    if ($stok_baru < 0) {
        echo "<script>
            alert('Stok tidak boleh negatif!');
            window.history.back();
        </script>";
        exit();
    }
    
    // Ambil data produk
    $query_produk = mysqli_query($koneksi, "SELECT sku, nama_produk, kategori, harga_beli, stok FROM produk WHERE id = $produk_id");
    if (mysqli_num_rows($query_produk) == 0) {
        echo "<script>
            alert('Produk tidak ditemukan!');
            window.history.back();
        </script>";
        exit();
    }
    
    $produk_data = mysqli_fetch_assoc($query_produk);
    $sku = $produk_data['sku'];
    $nama_produk = $produk_data['nama_produk'];
    $kategori = $produk_data['kategori'];
    $harga_beli = $produk_data['harga_beli'];
    $stok_sebelum = $produk_data['stok'];
    
    // Hitung selisih
    $selisih = $stok_baru - $stok_sebelum;
    $jumlah_abs = abs($selisih);
    
    // Tentukan jenis mutasi
    if ($selisih > 0) {
        $jenis_mutasi = 'Mutasi Masuk';
        $harga_transaksi = $harga_beli;
    } else {
        $jenis_mutasi = 'Mutasi Keluar';
        $harga_transaksi = $harga_beli; // Untuk mutasi keluar juga pakai harga beli
    }
    
    $total = $harga_transaksi * $jumlah_abs;
    
    // Update stok di tabel produk
    $update_query = "UPDATE produk SET stok = $stok_baru WHERE id = $produk_id";
    
    if (mysqli_query($koneksi, $update_query)) {
        // Catat transaksi di tabel transaksi
        $insert_transaksi = "INSERT INTO transaksi (produk_id, jenis, jumlah, harga, total, stok_sebelum, stok_setelah, keterangan, user_id, created_at) 
                            VALUES ($produk_id, 'mutasi', $jumlah_abs, $harga_transaksi, $total, $stok_sebelum, $stok_baru, '$jenis_mutasi: $alasan', $user_id, '$tanggal')";
        
        if (mysqli_query($koneksi, $insert_transaksi)) {
            $selisih_text = ($selisih >= 0) ? "+$selisih" : $selisih;
            echo "<script>
                alert('Mutasi stok berhasil!\\nProduk: $nama_produk ($kategori)\\nStok lama: $stok_sebelum\\nStok baru: $stok_baru\\nSelisih: $selisih_text\\nAlasan: $alasan');
                window.location='stok.php';
            </script>";
        } else {
            $error_msg = "Error: " . mysqli_error($koneksi);
            echo "<script>
                alert('Gagal mencatat transaksi mutasi: $error_msg');
                window.history.back();
            </script>";
        }
        exit();
    } else {
        $error_msg = "Error: " . mysqli_error($koneksi);
        echo "<script>
            alert('Gagal melakukan mutasi stok: $error_msg');
            window.history.back();
        </script>";
        exit();
    }
}

// ============ FUNGSI FORMAT RUPIAH ============
function formatRupiah($angka) {
    return 'Rp ' . number_format($angka, 0, ',', '.');
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Kelola Stok | Inventory Es Krim</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { 
            background: linear-gradient(135deg, #e3f2fd 0%, #f3e5f5 100%);
            min-height: 100vh;
        }
        .navbar { 
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        .card { 
            border-radius: 12px; 
            box-shadow: 0 5px 15px rgba(0,0,0,0.08); 
            border: none;
            margin-bottom: 20px;
        }
        .card-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 12px 12px 0 0 !important;
            padding: 15px 20px;
        }
        .form-section {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.05);
            border: 1px solid #e1e5eb;
        }
        .btn-action { 
            padding: 8px 16px; 
            font-size: 0.9rem; 
            border-radius: 8px;
        }
        .stok-info {
            background: #f8f9fa;
            padding: 10px;
            border-radius: 8px;
            border-left: 4px solid #007bff;
            margin-bottom: 15px;
        }
        .stok-info-warning {
            border-left-color: #ffc107;
            background: #fff8e6;
        }
        .stok-info-danger {
            border-left-color: #dc3545;
            background: #ffe6e6;
        }
        .tab-content {
            padding-top: 15px;
        }
        .nav-tabs .nav-link {
            border-radius: 8px 8px 0 0;
            font-weight: 500;
            padding: 10px 20px;
        }
        .nav-tabs .nav-link.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-color: #667eea;
        }
        .product-select {
            cursor: pointer;
        }
        .product-select:hover {
            background-color: #f8f9fa;
        }
        .stok-badge {
            font-size: 0.8rem;
            padding: 3px 8px;
            margin-left: 5px;
        }
        .category-badge-bj {
            background: #28a745;
            color: white;
        }
        .category-badge-non-bj {
            background: #6c757d;
            color: white;
        }
        .harga-info {
            font-size: 0.9rem;
            padding: 5px 10px;
            border-radius: 5px;
            margin-top: 5px;
        }
        .harga-beli-info {
            background: #e3f2fd;
            border-left: 4px solid #2196f3;
        }
        .harga-jual-info {
            background: #e8f5e9;
            border-left: 4px solid #4caf50;
        }
    </style>
</head>
<body>
    <!-- Navigation Bar -->
    <nav class="navbar navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand fw-bold" href="../../dashboardstaff.php">
                <i class="fas fa-ice-cream me-2"></i>INVENTORY ES KRIM - STAFF
            </a>
            <div class="d-flex align-items-center">
                <div class="me-4 text-light">
                    <i class="fas fa-user-circle me-1"></i>
                    <span class="fw-bold"><?php echo $_SESSION['nama']; ?></span>
                    <small class="d-block">Staff Gudang</small>
                </div>
                <a href="../../../logout.php" class="btn btn-outline-light btn-sm">
                    <i class="fas fa-sign-out-alt me-1"></i>Logout
                </a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h4 class="fw-bold text-success">
                    <i class="fas fa-exchange-alt me-2"></i>Kelola Stok Produk
                </h4>
                <p class="text-muted mb-0">Catat stok masuk, keluar, dan mutasi stok</p>
            </div>
            <div>
                <a href="../../dashboardstaff.php" class="btn btn-outline-secondary btn-sm">
                    <i class="fas fa-arrow-left me-1"></i>Kembali ke Dashboard
                </a>
            </div>
        </div>

        <!-- Peringatan Stok Menipis -->
        <?php 
        $query_stok_menipis = mysqli_query($koneksi, "
            SELECT COUNT(*) as jumlah 
            FROM produk 
            WHERE stok <= stok_min AND stok > 0
        ");
        $stok_menipis_data = mysqli_fetch_assoc($query_stok_menipis);
        $stok_menipis = $stok_menipis_data['jumlah'] ?? 0;
        
        if ($stok_menipis > 0): 
        ?>
        <div class="alert alert-warning">
            <h5><i class="fas fa-exclamation-triangle me-2"></i>Peringatan Stok Menipis</h5>
            <p class="mb-0">Ada <strong><?php echo $stok_menipis; ?> produk</strong> dengan stok yang menipis. Silakan lakukan restock.</p>
        </div>
        <?php endif; ?>

        <!-- Tab Navigation -->
        <ul class="nav nav-tabs" id="stokTab" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="masuk-tab" data-bs-toggle="tab" data-bs-target="#masuk" type="button" role="tab">
                    <i class="fas fa-arrow-down me-1"></i>Stok Masuk
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="keluar-tab" data-bs-toggle="tab" data-bs-target="#keluar" type="button" role="tab">
                    <i class="fas fa-arrow-up me-1"></i>Stok Keluar
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="mutasi-tab" data-bs-toggle="tab" data-bs-target="#mutasi" type="button" role="tab">
                    <i class="fas fa-sync-alt me-1"></i>Mutasi Stok
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="produk-tab" data-bs-toggle="tab" data-bs-target="#produk" type="button" role="tab">
                    <i class="fas fa-list me-1"></i>Daftar Produk
                </button>
            </li>
        </ul>

        <div class="tab-content" id="stokTabContent">
            <!-- Tab 1: Stok Masuk -->
            <div class="tab-pane fade show active" id="masuk" role="tabpanel">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-arrow-down me-2"></i>Input Stok Masuk</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Pilih Produk <span class="text-danger">*</span></label>
                                    <select class="form-select" name="produk_id" id="produk_select_masuk" required onchange="updateProductInfo('masuk')">
                                        <option value="">-- Pilih Produk --</option>
                                        <?php 
                                        mysqli_data_seek($produk_query, 0);
                                        while($row = mysqli_fetch_assoc($produk_query)): 
                                            $stok_class = ($row['stok'] <= 10) ? 'text-danger' : 'text-success';
                                            $category_badge = ($row['kategori'] == 'Bahan Jadi') ? 'category-badge-bj' : 'category-badge-non-bj';
                                        ?>
                                        <option value="<?php echo $row['id']; ?>" 
                                                data-stok="<?php echo $row['stok']; ?>" 
                                                data-satuan="<?php echo htmlspecialchars($row['satuan']); ?>"
                                                data-kategori="<?php echo htmlspecialchars($row['kategori']); ?>"
                                                data-harga-beli="<?php echo $row['harga_beli']; ?>"
                                                data-harga-jual="<?php echo $row['harga_jual']; ?>">
                                            <?php echo htmlspecialchars($row['nama_produk']); ?> 
                                            (SKU: <?php echo htmlspecialchars($row['sku']); ?>) 
                                            - <span class="badge <?php echo $category_badge; ?>"><?php echo htmlspecialchars($row['kategori']); ?></span>
                                            - Stok: <span class="<?php echo $stok_class; ?>"><?php echo $row['stok']; ?> <?php echo htmlspecialchars($row['satuan']); ?></span>
                                        </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Stok Saat Ini</label>
                                    <div class="form-control" id="stok_sekarang_masuk" style="background-color: #f8f9fa;">
                                        Pilih produk terlebih dahulu
                                    </div>
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">Jumlah Stok Masuk <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <input type="number" class="form-control" name="jumlah" id="jumlah_masuk" required min="1" value="1" oninput="updateStokAfter('masuk')">
                                        <span class="input-group-text" id="satuan_masuk">pcs</span>
                                    </div>
                                    <small class="text-muted">Masukkan jumlah stok yang masuk</small>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">Harga Beli <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <span class="input-group-text">Rp</span>
                                        <input type="text" class="form-control" name="harga_beli" id="harga_beli_masuk" required 
                                               placeholder="0" oninput="formatRupiahInput(this)">
                                    </div>
                                    <small class="text-muted">Harga beli per unit</small>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">Stok Setelah Penambahan</label>
                                    <div class="form-control" id="stok_setelah_masuk" style="background-color: #e7f7ed;">
                                        Pilih produk terlebih dahulu
                                    </div>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Keterangan / Catatan</label>
                                <textarea class="form-control" name="keterangan" rows="3" required
                                          placeholder="Contoh: Pembelian dari supplier ABC, retur dari pelanggan, etc."></textarea>
                                <small class="text-muted">Jelaskan dari mana stok masuk ini</small>
                            </div>
                            
                            <div class="alert alert-info">
                                <small>
                                    <i class="fas fa-info-circle me-1"></i>
                                    <strong>Semua SKU wajib memiliki harga beli saat stok masuk.</strong> Stok masuk akan langsung ditambahkan ke stok produk yang dipilih.
                                </small>
                            </div>
                            
                            <div class="d-grid gap-2">
                                <button type="submit" name="stok_masuk" class="btn btn-success btn-lg">
                                    <i class="fas fa-save me-1"></i>Simpan Stok Masuk
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Tab 2: Stok Keluar -->
            <div class="tab-pane fade" id="keluar" role="tabpanel">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-arrow-up me-2"></i>Input Stok Keluar</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Pilih Produk <span class="text-danger">*</span></label>
                                    <select class="form-select" name="produk_id_keluar" id="produk_select_keluar" required onchange="updateProductInfo('keluar')">
                                        <option value="">-- Pilih Produk --</option>
                                        <?php 
                                        mysqli_data_seek($produk_query, 0);
                                        while($row = mysqli_fetch_assoc($produk_query)): 
                                            $stok_class = ($row['stok'] <= 10) ? 'text-danger' : 'text-success';
                                            $category_badge = ($row['kategori'] == 'Bahan Jadi') ? 'category-badge-bj' : 'category-badge-non-bj';
                                        ?>
                                        <option value="<?php echo $row['id']; ?>" 
                                                data-stok="<?php echo $row['stok']; ?>" 
                                                data-satuan="<?php echo htmlspecialchars($row['satuan']); ?>"
                                                data-kategori="<?php echo htmlspecialchars($row['kategori']); ?>"
                                                data-harga-beli="<?php echo $row['harga_beli']; ?>"
                                                data-harga-jual="<?php echo $row['harga_jual']; ?>">
                                            <?php echo htmlspecialchars($row['nama_produk']); ?> 
                                            (SKU: <?php echo htmlspecialchars($row['sku']); ?>) 
                                            - <span class="badge <?php echo $category_badge; ?>"><?php echo htmlspecialchars($row['kategori']); ?></span>
                                            - Stok: <span class="<?php echo $stok_class; ?>"><?php echo $row['stok']; ?> <?php echo htmlspecialchars($row['satuan']); ?></span>
                                        </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Stok Saat Ini</label>
                                    <div class="form-control" id="stok_sekarang_keluar" style="background-color: #f8f9fa;">
                                        Pilih produk terlebih dahulu
                                    </div>
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Jumlah Stok Keluar <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <input type="number" class="form-control" name="jumlah_keluar" id="jumlah_keluar" required min="1" value="1" oninput="updateStokAfter('keluar')">
                                        <span class="input-group-text" id="satuan_keluar">pcs</span>
                                    </div>
                                    <small class="text-muted">Masukkan jumlah stok yang keluar</small>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Stok Setelah Pengurangan</label>
                                    <div class="form-control" id="stok_setelah_keluar" style="background-color: #ffe6e6;">
                                        Pilih produk terlebih dahulu
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Info Harga berdasarkan Kategori -->
                            <div class="row mb-3">
                                <div class="col-12">
                                    <div id="harga_info_keluar">
                                        <!-- Harga info akan diisi oleh JavaScript -->
                                    </div>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Keterangan / Catatan</label>
                                <textarea class="form-control" name="keterangan_keluar" rows="3" required
                                          placeholder="Contoh: Penjualan kepada pelanggan, rusak, expired, sample, etc."></textarea>
                                <small class="text-muted">Jelaskan untuk apa stok keluar ini</small>
                            </div>
                            
                            <div class="alert alert-warning">
                                <small>
                                    <i class="fas fa-info-circle me-1"></i>
                                    <strong>Sistem akan otomatis menentukan harga transaksi:</strong><br>
                                    • <strong>Kategori BJ (Bahan Jadi):</strong> Menggunakan harga jual (penjualan ke pelanggan)<br>
                                    • <strong>Kategori non-BJ:</strong> Menggunakan harga beli (pengeluaran untuk produksi)
                                </small>
                            </div>
                            
                            <div class="d-grid gap-2">
                                <button type="submit" name="stok_keluar" class="btn btn-danger btn-lg">
                                    <i class="fas fa-save me-1"></i>Simpan Stok Keluar
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Tab 3: Mutasi Stok -->
            <div class="tab-pane fade" id="mutasi" role="tabpanel">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-sync-alt me-2"></i>Mutasi / Penyesuaian Stok</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Pilih Produk <span class="text-danger">*</span></label>
                                    <select class="form-select" name="produk_id_mutasi" id="produk_select_mutasi" required onchange="updateProductInfo('mutasi')">
                                        <option value="">-- Pilih Produk --</option>
                                        <?php 
                                        mysqli_data_seek($produk_query, 0);
                                        while($row = mysqli_fetch_assoc($produk_query)): 
                                            $stok_class = ($row['stok'] <= 10) ? 'text-danger' : 'text-success';
                                            $category_badge = ($row['kategori'] == 'Bahan Jadi') ? 'category-badge-bj' : 'category-badge-non-bj';
                                        ?>
                                        <option value="<?php echo $row['id']; ?>" 
                                                data-stok="<?php echo $row['stok']; ?>" 
                                                data-satuan="<?php echo htmlspecialchars($row['satuan']); ?>"
                                                data-kategori="<?php echo htmlspecialchars($row['kategori']); ?>"
                                                data-harga-beli="<?php echo $row['harga_beli']; ?>">
                                            <?php echo htmlspecialchars($row['nama_produk']); ?> 
                                            (SKU: <?php echo htmlspecialchars($row['sku']); ?>) 
                                            - <span class="badge <?php echo $category_badge; ?>"><?php echo htmlspecialchars($row['kategori']); ?></span>
                                            - Stok: <span class="<?php echo $stok_class; ?>"><?php echo $row['stok']; ?> <?php echo htmlspecialchars($row['satuan']); ?></span>
                                        </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Stok Saat Ini</label>
                                    <div class="form-control" id="stok_sekarang_mutasi" style="background-color: #f8f9fa;">
                                        Pilih produk terlebih dahulu
                                    </div>
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Stok Baru <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <input type="number" class="form-control" name="stok_baru" id="stok_baru" required min="0" value="0" oninput="updateSelisihStok()">
                                        <span class="input-group-text" id="satuan_mutasi">pcs</span>
                                    </div>
                                    <small class="text-muted">Masukkan stok yang seharusnya ada</small>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Selisih Stok</label>
                                    <div class="form-control" id="selisih_stok" style="background-color: #fff8e6;">
                                        Pilih produk terlebih dahulu
                                    </div>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Alasan Penyesuaian <span class="text-danger">*</span></label>
                                <textarea class="form-control" name="alasan_mutasi" rows="3" required
                                          placeholder="Contoh: Koreksi fisik stok, produk rusak, perbedaan sistem, etc."></textarea>
                                <small class="text-muted">Jelaskan alasan penyesuaian stok</small>
                            </div>
                            
                            <div class="alert alert-warning">
                                <small>
                                    <i class="fas fa-exclamation-triangle me-1"></i>
                                    Mutasi stok akan mengubah stok langsung dan mencatat transaksi dengan harga beli. Gunakan hanya untuk koreksi.
                                </small>
                            </div>
                            
                            <div class="d-grid gap-2">
                                <button type="submit" name="mutasi_stok" class="btn btn-warning btn-lg">
                                    <i class="fas fa-sync-alt me-1"></i>Simpan Mutasi Stok
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Tab 4: Daftar Produk -->
            <div class="tab-pane fade" id="produk" role="tabpanel">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-list me-2"></i>Daftar Produk dengan Stok</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead class="table-light">
                                    <tr>
                                        <th>#</th>
                                        <th>SKU</th>
                                        <th>Nama Produk</th>
                                        <th>Kategori</th>
                                        <th>Harga Beli</th>
                                        <th>Harga Jual</th>
                                        <th>Stok</th>
                                        <th>Satuan</th>
                                        <th>Status Stok</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    mysqli_data_seek($produk_query, 0);
                                    $no = 1;
                                    while($row = mysqli_fetch_assoc($produk_query)): 
                                        // Tentukan status stok
                                        if ($row['stok'] == 0) {
                                            $status_class = 'danger';
                                            $status_text = 'Habis';
                                            $status_badge = 'danger';
                                        } elseif ($row['stok'] <= 10) {
                                            $status_class = 'warning';
                                            $status_text = 'Menipis';
                                            $status_badge = 'warning';
                                        } else {
                                            $status_class = 'success';
                                            $status_text = 'Aman';
                                            $status_badge = 'success';
                                        }
                                        
                                        // Tentukan kategori badge
                                        $category_badge = ($row['kategori'] == 'Bahan Jadi') ? 'success' : 'secondary';
                                    ?>
                                    <tr>
                                        <td><?php echo $no++; ?></td>
                                        <td><code><?php echo htmlspecialchars($row['sku']); ?></code></td>
                                        <td><?php echo htmlspecialchars($row['nama_produk']); ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo $category_badge; ?>"><?php echo htmlspecialchars($row['kategori']); ?></span>
                                        </td>
                                        <td><?php echo formatRupiah($row['harga_beli']); ?></td>
                                        <td>
                                            <?php if ($row['kategori'] == 'Bahan Jadi'): ?>
                                                <?php echo formatRupiah($row['harga_jual']); ?>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="fw-bold <?php echo ($row['stok'] <= 10) ? 'text-danger' : 'text-success'; ?>">
                                            <?php echo $row['stok']; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($row['satuan']); ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo $status_badge; ?>">
                                                <?php echo $status_text; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <button type="button" class="btn btn-sm btn-outline-primary"
                                                    onclick="selectProductForEntry(<?php echo $row['id']; ?>, '<?php echo addslashes($row['nama_produk']); ?>', <?php echo $row['stok']; ?>, '<?php echo addslashes($row['satuan']); ?>', '<?php echo $row['kategori']; ?>', <?php echo $row['harga_beli']; ?>, <?php echo $row['harga_jual']; ?>)">
                                                <i class="fas fa-edit me-1"></i> Input Stok
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <div class="mt-3 text-center">
                            <div class="btn-group">
                                <button type="button" class="btn btn-outline-success" onclick="switchToTab('masuk')">
                                    <i class="fas fa-arrow-down me-1"></i> Stok Masuk
                                </button>
                                <button type="button" class="btn btn-outline-danger" onclick="switchToTab('keluar')">
                                    <i class="fas fa-arrow-up me-1"></i> Stok Keluar
                                </button>
                                <button type="button" class="btn btn-outline-warning" onclick="switchToTab('mutasi')">
                                    <i class="fas fa-sync-alt me-1"></i> Mutasi Stok
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // ============ FUNGSI UTAMA ============
        
        // Fungsi untuk berpindah tab
        function switchToTab(tabName) {
            const tab = new bootstrap.Tab(document.getElementById(tabName + '-tab'));
            tab.show();
        }
        
        // Fungsi untuk memilih produk dari daftar
        function selectProductForEntry(productId, productName, currentStock, unit, kategori, hargaBeli, hargaJual) {
            // Set nilai di semua tab
            const tabs = ['masuk', 'keluar', 'mutasi'];
            tabs.forEach(tab => {
                document.getElementById('produk_select_' + tab).value = productId;
                updateProductInfo(tab);
            });
            
            // Pindah ke tab stok masuk
            switchToTab('masuk');
            
            // Focus ke input jumlah
            document.querySelector('#masuk input[name="jumlah"]').focus();
        }
        
        // Fungsi update info produk berdasarkan pilihan
        function updateProductInfo(tab) {
            const selectElement = document.getElementById('produk_select_' + tab);
            const selectedOption = selectElement.options[selectElement.selectedIndex];
            
            if (selectedOption.value) {
                const currentStock = selectedOption.getAttribute('data-stok');
                const unit = selectedOption.getAttribute('data-satuan');
                const kategori = selectedOption.getAttribute('data-kategori');
                const hargaBeli = selectedOption.getAttribute('data-harga-beli');
                const hargaJual = selectedOption.getAttribute('data-harga-jual');
                
                // Update stok sekarang
                const stokSekarang = document.getElementById('stok_sekarang_' + tab);
                stokSekarang.innerHTML = `<strong>${currentStock} ${unit}</strong>`;
                
                // Update satuan
                const satuanElement = document.getElementById('satuan_' + tab);
                if (satuanElement) {
                    satuanElement.textContent = unit;
                }
                
                // Update info khusus per tab
                if (tab === 'masuk') {
                    // Set harga beli default
                    document.getElementById('harga_beli_masuk').value = formatNumberToRupiahInput(hargaBeli);
                    updateStokAfter('masuk');
                } else if (tab === 'keluar') {
                    // Update info harga berdasarkan kategori
                    updateHargaInfoKeluar(kategori, hargaBeli, hargaJual);
                    updateStokAfter('keluar');
                } else if (tab === 'mutasi') {
                    // Set stok baru default ke stok sekarang
                    document.getElementById('stok_baru').value = currentStock;
                    updateSelisihStok();
                }
            }
        }
        
        // Fungsi update harga info untuk stok keluar
        function updateHargaInfoKeluar(kategori, hargaBeli, hargaJual) {
            const hargaInfoDiv = document.getElementById('harga_info_keluar');
            
            if (kategori === 'Bahan Jadi') {
                hargaInfoDiv.innerHTML = `
                    <div class="harga-info harga-jual-info">
                        <i class="fas fa-tags me-2"></i>
                        <strong>Kategori BJ - Akan menggunakan harga jual:</strong> Rp ${formatNumber(parseFloat(hargaJual))}
                        <br><small>Stok keluar untuk penjualan ke pelanggan</small>
                    </div>
                `;
            } else {
                hargaInfoDiv.innerHTML = `
                    <div class="harga-info harga-beli-info">
                        <i class="fas fa-industry me-2"></i>
                        <strong>Kategori non-BJ - Akan menggunakan harga beli:</strong> Rp ${formatNumber(parseFloat(hargaBeli))}
                        <br><small>Stok keluar untuk pengeluaran produksi</small>
                    </div>
                `;
            }
        }
        
        // Fungsi update stok setelah perubahan
        function updateStokAfter(tab) {
            const selectElement = document.getElementById('produk_select_' + tab);
            const selectedOption = selectElement.options[selectElement.selectedIndex];
            
            if (selectedOption.value) {
                const currentStock = parseInt(selectedOption.getAttribute('data-stok'));
                const unit = selectedOption.getAttribute('data-satuan');
                
                if (tab === 'masuk') {
                    const jumlah = document.getElementById('jumlah_masuk').value || 0;
                    const stokSetelah = currentStock + parseInt(jumlah);
                    const stokSetelahElement = document.getElementById('stok_setelah_masuk');
                    stokSetelahElement.innerHTML = `<strong class="text-success">${stokSetelah} ${unit}</strong>`;
                } else if (tab === 'keluar') {
                    const jumlah = document.getElementById('jumlah_keluar').value || 0;
                    const stokSetelah = currentStock - parseInt(jumlah);
                    const stokSetelahElement = document.getElementById('stok_setelah_keluar');
                    const colorClass = stokSetelah < 0 ? 'text-danger' : 'text-success';
                    stokSetelahElement.innerHTML = `<strong class="${colorClass}">${stokSetelah} ${unit}</strong>`;
                }
            }
        }
        
        // Fungsi update selisih stok untuk mutasi
        function updateSelisihStok() {
            const selectElement = document.getElementById('produk_select_mutasi');
            const selectedOption = selectElement.options[selectElement.selectedIndex];
            
            if (selectedOption.value) {
                const currentStock = parseInt(selectedOption.getAttribute('data-stok'));
                const unit = selectedOption.getAttribute('data-satuan');
                const stokBaru = document.getElementById('stok_baru').value || 0;
                const selisih = parseInt(stokBaru) - currentStock;
                const selisihElement = document.getElementById('selisih_stok');
                const colorClass = selisih > 0 ? 'text-success' : (selisih < 0 ? 'text-danger' : 'text-warning');
                const symbol = selisih > 0 ? '+' : '';
                selisihElement.innerHTML = `<strong class="${colorClass}">${symbol}${selisih} ${unit}</strong>`;
            }
        }
        
        // ============ FUNGSI FORMAT RUPIAH ============
        
        function formatNumber(num) {
            return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".");
        }
        
        function formatNumberToRupiahInput(num) {
            return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".");
        }
        
        function formatRupiahInput(input) {
            let value = input.value.replace(/\./g, '');
            if (!isNaN(value)) {
                input.value = formatNumber(parseInt(value));
            }
        }
        
        // ============ EVENT LISTENERS ============
        
        // Event listeners untuk dropdown produk
        ['masuk', 'keluar', 'mutasi'].forEach(tab => {
            document.getElementById('produk_select_' + tab).addEventListener('change', function() {
                updateProductInfo(tab);
            });
        });
        
        // Event listeners untuk input jumlah
        document.getElementById('jumlah_masuk').addEventListener('input', function() {
            updateStokAfter('masuk');
        });
        
        document.getElementById('jumlah_keluar').addEventListener('input', function() {
            updateStokAfter('keluar');
        });
        
        document.getElementById('stok_baru').addEventListener('input', function() {
            updateSelisihStok();
        });
        
        // Validasi form stok keluar
        document.querySelector('form[name="stok_keluar"]').addEventListener('submit', function(e) {
            const produkSelect = document.getElementById('produk_select_keluar');
            const selectedOption = produkSelect.options[produkSelect.selectedIndex];
            const jumlah = document.getElementById('jumlah_keluar').value;
            
            if (selectedOption.value && jumlah) {
                const currentStock = parseInt(selectedOption.getAttribute('data-stok'));
                const jumlahKeluar = parseInt(jumlah);
                
                if (currentStock < jumlahKeluar) {
                    e.preventDefault();
                    alert(`Stok tidak cukup!\nStok tersedia: ${currentStock}\nStok yang diminta: ${jumlahKeluar}`);
                    return false;
                }
            }
            return true;
        });
        
        // Auto-focus pada input ketika tab berubah
        document.addEventListener('shown.bs.tab', function(event) {
            const tabId = event.target.getAttribute('data-bs-target');
            setTimeout(() => {
                if (tabId === '#masuk') {
                    document.getElementById('jumlah_masuk').focus();
                } else if (tabId === '#keluar') {
                    document.getElementById('jumlah_keluar').focus();
                } else if (tabId === '#mutasi') {
                    document.getElementById('stok_baru').focus();
                }
            }, 300);
        });
        
        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            // Set default for harga_beli_masuk jika ada produk terpilih
            const produkMasukSelect = document.getElementById('produk_select_masuk');
            if (produkMasukSelect.value) {
                updateProductInfo('masuk');
            }
        });
    </script>
</body>
</html>