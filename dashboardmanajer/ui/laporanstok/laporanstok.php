<?php
session_start();
include '../../../koneksi.php';

// Cek login dan role manajer
if (!isset($_SESSION['username']) || $_SESSION['role'] != 'manajer') {
    header("location:../../../index.php");
    exit();
}

// ============ PARAMETER FILTER ============
$filter_kategori = isset($_GET['kategori']) ? $_GET['kategori'] : 'all';
$filter_status = isset($_GET['status']) ? $_GET['status'] : 'aktif';
$filter_stok = isset($_GET['stok']) ? $_GET['stok'] : 'all';
$search = isset($_GET['search']) ? mysqli_real_escape_string($koneksi, $_GET['search']) : '';

// Build WHERE clause untuk filter
$where_conditions = [];
$where_sql = "";

if ($filter_kategori != 'all') {
    $where_conditions[] = "p.kategori = '$filter_kategori'";
}

if ($filter_status != 'all') {
    $where_conditions[] = "p.status = '$filter_status'";
}

if ($filter_stok != 'all') {
    if ($filter_stok == 'kritis') {
        $where_conditions[] = "p.stok <= p.stok_min AND p.stok > 0";
    } elseif ($filter_stok == 'habis') {
        $where_conditions[] = "p.stok = 0";
    } elseif ($filter_stok == 'aman') {
        $where_conditions[] = "p.stok > p.stok_min";
    } elseif ($filter_stok == 'menipis') {
        $where_conditions[] = "p.stok <= p.stok_min * 2 AND p.stok > p.stok_min";
    }
}

if (!empty($search)) {
    $where_conditions[] = "(p.nama_produk LIKE '%$search%' OR p.sku LIKE '%$search%')";
}

if (!empty($where_conditions)) {
    $where_sql = "WHERE " . implode(" AND ", $where_conditions);
}

// ============ QUERY DATA PRODUK ============
$query_produk = mysqli_query($koneksi, "
    SELECT 
        p.*,
        COALESCE(SUM(CASE WHEN t.jenis = 'masuk' THEN t.jumlah ELSE 0 END), 0) as total_masuk,
        COALESCE(SUM(CASE WHEN t.jenis = 'keluar' THEN t.jumlah ELSE 0 END), 0) as total_keluar,
        COALESCE(SUM(CASE WHEN t.jenis = 'masuk' THEN t.total ELSE 0 END), 0) as nilai_masuk,
        COALESCE(SUM(CASE WHEN t.jenis = 'keluar' THEN t.total ELSE 0 END), 0) as nilai_keluar
    FROM produk p
    LEFT JOIN transaksi t ON p.id = t.produk_id
    $where_sql
    GROUP BY p.id
    ORDER BY p.stok ASC, p.nama_produk
");

// ============ QUERY STATISTIK STOK ============
$query_stats = mysqli_query($koneksi, "
    SELECT 
        COUNT(*) as total_produk,
        SUM(stok) as total_stok,
        SUM(CASE WHEN stok = 0 THEN 1 ELSE 0 END) as stok_habis,
        SUM(CASE WHEN stok <= stok_min AND stok > 0 THEN 1 ELSE 0 END) as stok_kritis,
        SUM(CASE WHEN stok > stok_min THEN 1 ELSE 0 END) as stok_aman,
        SUM(stok * harga_beli) as nilai_inventory,
        SUM(stok * harga_jual) as nilai_jual
    FROM produk
    WHERE status = 'aktif'
");

$stats = mysqli_fetch_assoc($query_stats);

// ============ QUERY UNTUK FILTER KATEGORI ============
$query_kategori = mysqli_query($koneksi, "
    SELECT DISTINCT kategori 
    FROM produk 
    WHERE kategori IS NOT NULL AND kategori != ''
    ORDER BY kategori
");

// ============ QUERY TRANSAKSI TERAKHIR ============
$query_transaksi_terakhir = mysqli_query($koneksi, "
    SELECT 
        t.*,
        p.nama_produk,
        p.sku,
        u.nama as nama_user
    FROM transaksi t
    JOIN produk p ON t.produk_id = p.id
    LEFT JOIN users u ON t.user_id = u.id
    ORDER BY t.created_at DESC
    LIMIT 10
");

// ============ FUNGSI FORMAT ============
function formatRupiah($angka) {
    if ($angka == 0 || $angka == null) return 'Rp 0';
    return 'Rp ' . number_format($angka, 0, ',', '.');
}

function formatRupiahExcel($angka) {
    if ($angka == 0 || $angka == null) return '0';
    return number_format($angka, 0, ',', '.');
}

function getStatusStok($stok, $stok_min) {
    if ($stok == 0) {
        return ['text' => 'Habis', 'class' => 'dark', 'icon' => 'fas fa-times-circle'];
    } elseif ($stok <= $stok_min) {
        return ['text' => 'Kritis', 'class' => 'danger', 'icon' => 'fas fa-exclamation-triangle'];
    } elseif ($stok <= $stok_min * 2) {
        return ['text' => 'Menipis', 'class' => 'warning', 'icon' => 'fas fa-exclamation-circle'];
    } else {
        return ['text' => 'Aman', 'class' => 'success', 'icon' => 'fas fa-check-circle'];
    }
}

function getStatusStokText($stok, $stok_min) {
    if ($stok == 0) return 'Habis';
    if ($stok <= $stok_min) return 'Kritis';
    if ($stok <= $stok_min * 2) return 'Menipis';
    return 'Aman';
}

function getProgressBarWidth($stok, $stok_min) {
    $target = $stok_min * 4; // Target ideal 4x stok minimum
    $percentage = min(100, ($stok / $target) * 100);
    return $percentage;
}

function getProgressBarClass($stok, $stok_min) {
    if ($stok == 0) return 'dark';
    if ($stok <= $stok_min) return 'danger';
    if ($stok <= $stok_min * 2) return 'warning';
    return 'success';
}

// Hitung total untuk footer
$total_nilai_inventory = 0;
$total_nilai_jual = 0;
$total_profit_potential = 0;
?>

<!DOCTYPE html>
<html>
<head>
    <title>Laporan Stok | Inventory Es Krim</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-datepicker@1.9.0/dist/css/bootstrap-datepicker.min.css">
    <style>
        body { 
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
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
        .stat-card {
            background: white;
            padding: 15px;
            border-radius: 10px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.06);
            margin-bottom: 15px;
            text-align: center;
            transition: all 0.3s;
        }
        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 15px rgba(0,0,0,0.1);
        }
        .stat-icon {
            font-size: 2rem;
            margin-bottom: 10px;
        }
        .filter-section {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.05);
        }
        .badge-stok {
            font-size: 0.75rem;
            padding: 4px 8px;
            border-radius: 20px;
        }
        .table-hover tbody tr:hover {
            background-color: rgba(0,123,255,0.05);
        }
        .progress-thin {
            height: 6px;
            border-radius: 3px;
        }
        .export-buttons {
            position: sticky;
            top: 20px;
            z-index: 100;
        }
        .summary-card {
            background: #f8f9fa;
            border-left: 4px solid #007bff;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .no-data {
            text-align: center;
            padding: 40px 20px;
            color: #6c757d;
        }
        .no-data i {
            font-size: 3rem;
            margin-bottom: 15px;
            opacity: 0.5;
        }
        .stock-indicator {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .stock-value {
            min-width: 40px;
            text-align: center;
            font-weight: bold;
        }
        .margin-badge {
            font-size: 0.7rem;
            padding: 2px 6px;
            border-radius: 10px;
        }
        .product-row {
            transition: all 0.2s;
        }
        .product-row:hover {
            background-color: #f8f9fa !important;
        }
        .small-chart {
            height: 20px;
            width: 100px;
            background: #e9ecef;
            border-radius: 10px;
            overflow: hidden;
            position: relative;
        }
        .small-chart-fill {
            height: 100%;
            border-radius: 10px;
        }
        .search-box {
            position: relative;
        }
        .search-icon {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #6c757d;
        }
        .search-input {
            padding-left: 40px;
        }
    </style>
</head>
<body>
    <!-- Navigation Bar -->
    <nav class="navbar navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand fw-bold" href="../../dashboardmanajer.php">
                <i class="fas fa-ice-cream me-2"></i>INVENTORY ES KRIM - MANAJER
            </a>
            <div class="d-flex align-items-center">
                <div class="me-4 text-light">
                    <i class="fas fa-user-circle me-1"></i>
                    <span class="fw-bold"><?php echo $_SESSION['nama']; ?></span>
                    <small class="d-block">Manajer</small>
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
                <h4 class="fw-bold text-primary">
                    <i class="fas fa-boxes me-2"></i>Laporan Stok Inventory
                </h4>
                <p class="text-muted mb-0">Monitor semua produk, stok, dan nilai inventory</p>
            </div>
            <div>
                <a href="../../dashboardmanajer.php" class="btn btn-outline-secondary btn-sm">
                    <i class="fas fa-arrow-left me-1"></i>Kembali ke Dashboard
                </a>
            </div>
        </div>

        <!-- Statistik Stok -->
        <div class="row mb-4">
            <!-- Total Produk -->
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon text-primary">
                        <i class="fas fa-cube"></i>
                    </div>
                    <h4 class="fw-bold"><?php echo number_format($stats['total_produk'] ?? 0, 0, ',', '.'); ?></h4>
                    <p class="text-muted mb-1">Total Produk</p>
                    <small class="text-primary">
                        <?php echo number_format($stats['total_stok'] ?? 0, 0, ',', '.'); ?> unit
                    </small>
                </div>
            </div>
            
            <!-- Stok Aman -->
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon text-success">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <h4 class="fw-bold"><?php echo $stats['stok_aman'] ?? 0; ?></h4>
                    <p class="text-muted mb-1">Stok Aman</p>
                    <small class="text-success">
                        <i class="fas fa-arrow-up me-1"></i>Di atas minimum
                    </small>
                </div>
            </div>
            
            <!-- Stok Kritis -->
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon text-danger">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                    <h4 class="fw-bold"><?php echo $stats['stok_kritis'] ?? 0; ?></h4>
                    <p class="text-muted mb-1">Stok Kritis</p>
                    <small class="text-danger">
                        <i class="fas fa-exclamation-circle me-1"></i>Perlu restock
                    </small>
                </div>
            </div>
            
            <!-- Nilai Inventory -->
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon text-warning">
                        <i class="fas fa-coins"></i>
                    </div>
                    <h5 class="fw-bold"><?php echo formatRupiah($stats['nilai_inventory'] ?? 0); ?></h5>
                    <p class="text-muted mb-1">Nilai Inventory</p>
                    <small class="text-warning">
                        Potensi: <?php echo formatRupiah($stats['nilai_jual'] ?? 0); ?>
                    </small>
                </div>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="filter-section">
            <form method="GET" action="" class="row g-3">
                <!-- Search -->
                <div class="col-md-4">
                    <label class="form-label">Cari Produk</label>
                    <div class="search-box">
                        <i class="fas fa-search search-icon"></i>
                        <input type="text" class="form-control search-input" name="search" 
                               value="<?php echo htmlspecialchars($search); ?>" 
                               placeholder="Nama produk atau SKU...">
                    </div>
                </div>
                
                <!-- Kategori -->
                <div class="col-md-2">
                    <label class="form-label">Kategori</label>
                    <select class="form-select" name="kategori">
                        <option value="all">Semua Kategori</option>
                        <?php 
                        mysqli_data_seek($query_kategori, 0); // Reset pointer
                        while($kategori = mysqli_fetch_assoc($query_kategori)): ?>
                        <option value="<?php echo htmlspecialchars($kategori['kategori']); ?>" 
                            <?php echo $filter_kategori == $kategori['kategori'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($kategori['kategori']); ?>
                        </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                
                <!-- Status Stok -->
                <div class="col-md-2">
                    <label class="form-label">Status Stok</label>
                    <select class="form-select" name="stok">
                        <option value="all" <?php echo $filter_stok == 'all' ? 'selected' : ''; ?>>Semua Status</option>
                        <option value="aman" <?php echo $filter_stok == 'aman' ? 'selected' : ''; ?>>Stok Aman</option>
                        <option value="menipis" <?php echo $filter_stok == 'menipis' ? 'selected' : ''; ?>>Stok Menipis</option>
                        <option value="kritis" <?php echo $filter_stok == 'kritis' ? 'selected' : ''; ?>>Stok Kritis</option>
                        <option value="habis" <?php echo $filter_stok == 'habis' ? 'selected' : ''; ?>>Stok Habis</option>
                    </select>
                </div>
                
                <!-- Status Produk -->
                <div class="col-md-2">
                    <label class="form-label">Status Produk</label>
                    <select class="form-select" name="status">
                        <option value="aktif" <?php echo $filter_status == 'aktif' ? 'selected' : ''; ?>>Aktif</option>
                        <option value="nonaktif" <?php echo $filter_status == 'nonaktif' ? 'selected' : ''; ?>>Nonaktif</option>
                        <option value="all" <?php echo $filter_status == 'all' ? 'selected' : ''; ?>>Semua</option>
                    </select>
                </div>
                
                <!-- Action Buttons -->
                <div class="col-md-2 d-flex align-items-end">
                    <div class="d-flex w-100 gap-2">
                        <button type="submit" class="btn btn-primary flex-grow-1">
                            <i class="fas fa-filter me-1"></i> Filter
                        </button>
                        <a href="laporan_stok.php" class="btn btn-outline-secondary">
                            <i class="fas fa-redo"></i>
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Summary Card -->
        <div class="summary-card">
            <div class="row">
                <div class="col-md-4">
                    <strong>Filter Aktif:</strong> 
                    <?php 
                    $filters = [];
                    if ($filter_kategori != 'all') $filters[] = "Kategori: $filter_kategori";
                    if ($filter_stok != 'all') $filters[] = "Stok: " . ucfirst($filter_stok);
                    if ($filter_status != 'all') $filters[] = "Status: " . ucfirst($filter_status);
                    if (!empty($search)) $filters[] = "Pencarian: '$search'";
                    
                    echo !empty($filters) ? implode(' • ', $filters) : 'Semua Produk';
                    ?>
                </div>
                <div class="col-md-4 text-center">
                    <strong>Nilai Inventory:</strong> 
                    <span class="fw-bold text-primary">
                        <?php echo formatRupiah($stats['nilai_inventory'] ?? 0); ?>
                    </span>
                </div>
                <div class="col-md-4 text-end">
                    <strong>Profit Potensial:</strong> 
                    <span class="fw-bold text-success">
                        <?php 
                        $profit_potential = ($stats['nilai_jual'] ?? 0) - ($stats['nilai_inventory'] ?? 0);
                        echo formatRupiah($profit_potential);
                        ?>
                    </span>
                </div>
            </div>
        </div>

        <!-- Tabel Laporan Stok -->
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">
                    <i class="fas fa-list me-2"></i>Daftar Produk
                    <small class="ms-2 text-white-50"><?php echo mysqli_num_rows($query_produk); ?> produk ditemukan</small>
                </h5>
            </div>
            <div class="card-body p-0">
                <?php if (mysqli_num_rows($query_produk) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0" id="tableStok">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Produk</th>
                                <th>Kategori</th>
                                <th>Stok</th>
                                <th>Status</th>
                                <th>Harga</th>
                                <th>Nilai</th>
                                <th>Margin</th>
                                <th>Movements</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $no = 1;
                            mysqli_data_seek($query_produk, 0); // Reset pointer untuk loop
                            while($row = mysqli_fetch_assoc($query_produk)): 
                                $status_stok = getStatusStok($row['stok'], $row['stok_min']);
                                $progress_width = getProgressBarWidth($row['stok'], $row['stok_min']);
                                $progress_class = getProgressBarClass($row['stok'], $row['stok_min']);
                                
                                $nilai_inventory = $row['stok'] * $row['harga_beli'];
                                $nilai_jual = $row['stok'] * $row['harga_jual'];
                                $profit_potential = $nilai_jual - $nilai_inventory;
                                $margin = ($row['harga_jual'] - $row['harga_beli']) / $row['harga_beli'] * 100;
                                
                                $total_nilai_inventory += $nilai_inventory;
                                $total_nilai_jual += $nilai_jual;
                                $total_profit_potential += $profit_potential;
                            ?>
                            <tr class="product-row">
                                <td><?php echo $no++; ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($row['nama_produk']); ?></strong><br>
                                    <small class="text-muted">
                                        SKU: <?php echo htmlspecialchars($row['sku']); ?> | 
                                        Satuan: <?php echo htmlspecialchars($row['satuan']); ?>
                                    </small>
                                </td>
                                <td>
                                    <span class="badge bg-info"><?php echo htmlspecialchars($row['kategori']); ?></span>
                                </td>
                                <td>
                                    <div class="stock-indicator">
                                        <div class="stock-value"><?php echo $row['stok']; ?></div>
                                        <div class="small-chart">
                                            <div class="small-chart-fill bg-<?php echo $progress_class; ?>" 
                                                 style="width: <?php echo $progress_width; ?>%"></div>
                                        </div>
                                        <small class="text-muted">Min: <?php echo $row['stok_min']; ?></small>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge bg-<?php echo $status_stok['class']; ?> badge-stok">
                                        <i class="<?php echo $status_stok['icon']; ?> me-1"></i>
                                        <?php echo $status_stok['text']; ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="text-end">
                                        <div class="text-success fw-bold"><?php echo formatRupiah($row['harga_jual']); ?></div>
                                        <small class="text-muted"><?php echo formatRupiah($row['harga_beli']); ?></small>
                                    </div>
                                </td>
                                <td>
                                    <div class="text-end">
                                        <div class="fw-bold"><?php echo formatRupiah($nilai_inventory); ?></div>
                                        <small class="text-success"><?php echo formatRupiah($nilai_jual); ?></small>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge bg-<?php echo $margin >= 30 ? 'success' : ($margin >= 20 ? 'warning' : 'danger'); ?> margin-badge">
                                        <?php echo number_format($margin, 1); ?>%
                                    </span>
                                </td>
                                <td>
                                    <small>
                                        <div class="text-success">+<?php echo $row['total_masuk']; ?> masuk</div>
                                        <div class="text-danger">-<?php echo $row['total_keluar']; ?> keluar</div>
                                    </small>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                        <tfoot class="table-light">
                            <tr>
                                <td colspan="5" class="text-end fw-bold">Total:</td>
                                <td></td>
                                <td class="fw-bold text-primary">
                                    <div><?php echo formatRupiah($total_nilai_inventory); ?></div>
                                    <small class="text-success"><?php echo formatRupiah($total_nilai_jual); ?></small>
                                </td>
                                <td>
                                    <span class="fw-bold"><?php echo $total_nilai_inventory > 0 ? number_format(($total_nilai_jual - $total_nilai_inventory) / $total_nilai_inventory * 100, 1) : '0.0'; ?>%</span>
                                </td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <?php else: ?>
                <div class="no-data">
                    <i class="fas fa-box-open"></i>
                    <h5>Tidak ada data produk</h5>
                    <p class="text-muted">Belum ada produk yang sesuai dengan filter ini</p>
                    <a href="laporan_stok.php" class="btn btn-outline-primary mt-2">
                        <i class="fas fa-redo me-1"></i> Reset Filter
                    </a>
                </div>
                <?php endif; ?>
            </div>
            <?php if (mysqli_num_rows($query_produk) > 0): ?>
            <div class="card-footer">
                <div class="row">
                    <div class="col-md-6">
                        <small class="text-muted">
                            <i class="fas fa-info-circle me-1"></i>
                            Menampilkan <?php echo mysqli_num_rows($query_produk); ?> produk
                        </small>
                    </div>
                    <div class="col-md-6 text-end">
                        <small class="text-muted">
                            <i class="fas fa-sync-alt me-1"></i>
                            Terakhir diperbarui: <?php echo date('H:i:s'); ?>
                        </small>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Transaksi Terakhir & Quick Actions -->
        <div class="row mb-4">
            <!-- Transaksi Terakhir -->
            <div class="col-md-12">
                <div class="card">
                    <div class="card-header">
                        <h6 class="mb-0"><i class="fas fa-history me-2"></i>Transaksi Stok Terakhir</h6>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Tanggal</th>
                                        <th>Produk</th>
                                        <th>Jenis</th>
                                        <th>Jumlah</th>
                                        <th>User</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (mysqli_num_rows($query_transaksi_terakhir) > 0): ?>
                                        <?php while($transaksi = mysqli_fetch_assoc($query_transaksi_terakhir)): ?>
                                        <tr>
                                            <td><small><?php echo date('d/m H:i', strtotime($transaksi['created_at'])); ?></small></td>
                                            <td><?php echo htmlspecialchars($transaksi['nama_produk']); ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo $transaksi['jenis'] == 'masuk' ? 'success' : 'danger'; ?>">
                                                    <?php echo $transaksi['jenis'] == 'masuk' ? 'Masuk' : 'Keluar'; ?>
                                                </span>
                                            </td>
                                            <td><?php echo $transaksi['jumlah']; ?></td>
                                            <td><small><?php echo htmlspecialchars($transaksi['nama_user'] ?? 'System'); ?></small></td>
                                        </tr>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="5" class="text-center text-muted py-3">
                                                Belum ada transaksi
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal for Product Detail -->
    <div class="modal fade" id="detailModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Detail Produk</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="detailContent">
                    <!-- Content will be loaded by AJAX -->
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap-datepicker@1.9.0/dist/js/bootstrap-datepicker.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap-datepicker@1.9.0/dist/locales/bootstrap-datepicker.id.min.js"></script>
    <script>
        // Print report
        function printReport() {
            const originalContent = document.body.innerHTML;
            
            // Buat konten khusus untuk print
            const printContent = `
                <html>
                <head>
                    <title>Laporan Stok - <?php echo date('d/m/Y'); ?></title>
                    <style>
                        @media print {
                            @page { margin: 0.5cm; }
                            body { font-family: Arial, sans-serif; font-size: 11pt; }
                            h1, h2, h3, h4, h5, h6 { margin-top: 10px; margin-bottom: 5px; }
                            table { width: 100%; border-collapse: collapse; margin-bottom: 15px; }
                            th { background-color: #f2f2f2; font-weight: bold; text-align: left; }
                            th, td { border: 1px solid #ddd; padding: 6px; font-size: 10pt; }
                            .text-end { text-align: right; }
                            .text-center { text-align: center; }
                            .fw-bold { font-weight: bold; }
                            .summary { margin-bottom: 20px; padding: 10px; background: #f8f9fa; border-left: 4px solid #007bff; }
                            .no-print { display: none; }
                        }
                    </style>
                </head>
                <body>
                    <div class="header">
                        <h2>Laporan Stok Inventory</h2>
                        <p><strong>Perusahaan:</strong> Inventory Es Krim</p>
                        <p><strong>Tanggal:</strong> <?php echo date('d F Y H:i:s'); ?></p>
                        <p><strong>Dibuat oleh:</strong> <?php echo $_SESSION['nama']; ?> (<?php echo $_SESSION['role']; ?>)</p>
                        
                        <div class="summary">
                            <p><strong>Filter Aktif:</strong> 
                                <?php 
                                $filters = [];
                                if ($filter_kategori != 'all') $filters[] = "Kategori: $filter_kategori";
                                if ($filter_stok != 'all') $filters[] = "Stok: " . ucfirst($filter_stok);
                                if ($filter_status != 'all') $filters[] = "Status: " . ucfirst($filter_status);
                                if (!empty($search)) $filters[] = "Pencarian: '$search'";
                                echo !empty($filters) ? implode(', ', $filters) : 'Semua Produk';
                                ?>
                            </p>
                            <p><strong>Statistik:</strong> 
                                Total Produk: <?php echo $stats['total_produk'] ?? 0; ?> | 
                                Stok Aman: <?php echo $stats['stok_aman'] ?? 0; ?> | 
                                Stok Kritis: <?php echo $stats['stok_kritis'] ?? 0; ?>
                            </p>
                        </div>
                    </div>
                    
                    <table>
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>SKU</th>
                                <th>Nama Produk</th>
                                <th>Kategori</th>
                                <th>Stok</th>
                                <th>Stok Min</th>
                                <th>Status Stok</th>
                                <th>Harga Beli</th>
                                <th>Harga Jual</th>
                                <th>Nilai Inv</th>
                                <th>Nilai Jual</th>
                                <th>Margin</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $no = 1;
                            $total_inv = 0;
                            $total_jual = 0;
                            mysqli_data_seek($query_produk, 0);
                            while($row = mysqli_fetch_assoc($query_produk)): 
                                $nilai_inv = $row['stok'] * $row['harga_beli'];
                                $nilai_jual = $row['stok'] * $row['harga_jual'];
                                $margin = ($row['harga_jual'] - $row['harga_beli']) / $row['harga_beli'] * 100;
                                $status = getStatusStokText($row['stok'], $row['stok_min']);
                                
                                $total_inv += $nilai_inv;
                                $total_jual += $nilai_jual;
                            ?>
                            <tr>
                                <td><?php echo $no++; ?></td>
                                <td><?php echo htmlspecialchars($row['sku']); ?></td>
                                <td><?php echo htmlspecialchars($row['nama_produk']); ?></td>
                                <td><?php echo htmlspecialchars($row['kategori']); ?></td>
                                <td class="text-end"><?php echo $row['stok']; ?></td>
                                <td class="text-end"><?php echo $row['stok_min']; ?></td>
                                <td><?php echo $status; ?></td>
                                <td class="text-end"><?php echo formatRupiahExcel($row['harga_beli']); ?></td>
                                <td class="text-end"><?php echo formatRupiahExcel($row['harga_jual']); ?></td>
                                <td class="text-end"><?php echo formatRupiahExcel($nilai_inv); ?></td>
                                <td class="text-end"><?php echo formatRupiahExcel($nilai_jual); ?></td>
                                <td class="text-end"><?php echo number_format($margin, 1); ?>%</td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                        <tfoot>
                            <tr style="background-color: #f8f9fa; font-weight: bold;">
                                <td colspan="9" class="text-end">TOTAL:</td>
                                <td class="text-end"><?php echo formatRupiahExcel($total_inv); ?></td>
                                <td class="text-end"><?php echo formatRupiahExcel($total_jual); ?></td>
                                <td class="text-end"><?php echo $total_inv > 0 ? number_format(($total_jual - $total_inv) / $total_inv * 100, 1) : '0.0'; ?>%</td>
                            </tr>
                        </tfoot>
                    </table>
                    
                    <p style="margin-top: 20px; font-size: 9pt; text-align: center;">
                        Dicetak pada: <?php echo date('d/m/Y H:i:s'); ?> | Halaman 1/1
                    </p>
                </body>
                </html>
            `;
            
            // Buat window print
            const printWindow = window.open('', '_blank', 'width=800,height=600');
            printWindow.document.write(printContent);
            printWindow.document.close();
            
            // Tunggu konten dimuat lalu print
            printWindow.onload = function() {
                printWindow.focus();
                setTimeout(() => {
                    printWindow.print();
                    printWindow.close();
                }, 250);
            };
        }

        // Initialize datepicker
        document.addEventListener('DOMContentLoaded', function() {
            if (typeof $ !== 'undefined' && $('input[type="date"]').length > 0) {
                $('input[type="date"]').datepicker({
                    format: 'yyyy-mm-dd',
                    language: 'id',
                    autoclose: true,
                    todayHighlight: true
                });
            }
        });
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Ctrl+P = print
            if (e.ctrlKey && e.key === 'p') {
                e.preventDefault();
                printReport();
            }
        });
    </script>
</body>
</html>