<?php
session_start();
include '../../../koneksi.php';

// Cek login dan role manajer
if (!isset($_SESSION['username']) || $_SESSION['role'] != 'manajer') {
    header("location:../../../index.php");
    exit();
}

// ============ PARAMETER FILTER ============
$filter_periode = isset($_GET['periode']) ? $_GET['periode'] : 'harian';
$filter_tanggal = isset($_GET['tanggal']) ? $_GET['tanggal'] : date('Y-m-d');
$filter_bulan = isset($_GET['bulan']) ? $_GET['bulan'] : date('Y-m');
$filter_kategori = isset($_GET['kategori']) ? $_GET['kategori'] : 'all';

// Tentukan periode berdasarkan filter
if ($filter_periode == 'harian') {
    $periode_condition = "DATE(t.created_at) = '$filter_tanggal'";
    $periode_text = date('d F Y', strtotime($filter_tanggal));
} else {
    $periode_condition = "DATE_FORMAT(t.created_at, '%Y-%m') = '$filter_bulan'";
    $periode_text = date('F Y', strtotime($filter_bulan . '-01'));
}

// ============ PERHITUNGAN LABA RUGI YANG BENAR ============
// Rumus: Laba = (Total Penjualan) - (HPP)
// HPP = (Stock Awal * Harga Beli) + (Pembelian * Harga Beli) - (Stock Akhir * Harga Beli)

// 1. HITUNG TOTAL PENJUALAN (Transaksi Keluar)
$where_penjualan = ["t.jenis = 'keluar'", $periode_condition];
if ($filter_kategori != 'all') {
    $where_penjualan[] = "p.kategori = '$filter_kategori'";
}
$where_sql_penjualan = "WHERE " . implode(" AND ", $where_penjualan);

$query_penjualan = mysqli_query($koneksi, "
    SELECT 
        SUM(t.total) as total_penjualan,
        SUM(t.jumlah) as total_unit_terjual,
        SUM(t.jumlah * p.harga_beli) as total_hpp_penjualan,
        COUNT(DISTINCT t.produk_id) as jumlah_produk_terjual
    FROM transaksi t
    JOIN produk p ON t.produk_id = p.id
    $where_sql_penjualan
");

$penjualan = mysqli_fetch_assoc($query_penjualan);

// 2. HITUNG TOTAL PEMBELIAN (Transaksi Masuk)
$where_pembelian = ["t.jenis = 'masuk'", $periode_condition];
if ($filter_kategori != 'all') {
    $where_pembelian[] = "p.kategori = '$filter_kategori'";
}
$where_sql_pembelian = "WHERE " . implode(" AND ", $where_pembelian);

$query_pembelian = mysqli_query($koneksi, "
    SELECT 
        SUM(t.total) as total_pembelian,
        SUM(t.jumlah) as total_unit_dibeli,
        SUM(t.jumlah * p.harga_beli) as total_nilai_pembelian
    FROM transaksi t
    JOIN produk p ON t.produk_id = p.id
    $where_sql_pembelian
");

$pembelian = mysqli_fetch_assoc($query_pembelian);

// 3. TENTUKAN TANGGAL AWAL DAN AKHIR PERIODE
if ($filter_periode == 'harian') {
    $tanggal_awal = $filter_tanggal;
    $tanggal_akhir = $filter_tanggal;
} else {
    $tanggal_awal = date('Y-m-01', strtotime($filter_bulan . '-01'));
    $tanggal_akhir = date('Y-m-t', strtotime($filter_bulan . '-01'));
}

// 4. HITUNG STOCK AWAL (SEBELUM PERIODE)
$tanggal_sebelum = date('Y-m-d', strtotime($tanggal_awal . ' -1 day'));

// Query untuk mendapatkan nilai stock awal per produk
$query_stock_awal = mysqli_query($koneksi, "
    SELECT 
        p.id,
        p.nama_produk,
        p.harga_beli,
        p.stok as stock_sekarang,
        COALESCE(
            (
                SELECT t2.stok_setelah 
                FROM transaksi t2 
                WHERE t2.produk_id = p.id 
                AND DATE(t2.created_at) <= '$tanggal_sebelum'
                ORDER BY t2.created_at DESC 
                LIMIT 1
            ),
            p.stok
        ) as stock_awal
    FROM produk p
    WHERE p.status = 'aktif'
    " . ($filter_kategori != 'all' ? " AND p.kategori = '$filter_kategori'" : "") . "
");

$total_hpp_stock_awal = 0;
$stock_awal_per_produk = [];
while($row = mysqli_fetch_assoc($query_stock_awal)) {
    $nilai_stock_awal = $row['stock_awal'] * $row['harga_beli'];
    $total_hpp_stock_awal += $nilai_stock_awal;
    $stock_awal_per_produk[$row['id']] = [
        'stock_awal' => $row['stock_awal'],
        'harga_beli' => $row['harga_beli'],
        'nilai_stock_awal' => $nilai_stock_awal
    ];
}

// 5. HITUNG STOCK AKHIR (SETELAH PERIODE)
$query_stock_akhir = mysqli_query($koneksi, "
    SELECT 
        p.id,
        p.nama_produk,
        p.harga_beli,
        p.stok as stock_akhir
    FROM produk p
    WHERE p.status = 'aktif'
    " . ($filter_kategori != 'all' ? " AND p.kategori = '$filter_kategori'" : "") . "
");

$total_hpp_stock_akhir = 0;
$stock_akhir_per_produk = [];
while($row = mysqli_fetch_assoc($query_stock_akhir)) {
    $nilai_stock_akhir = $row['stock_akhir'] * $row['harga_beli'];
    $total_hpp_stock_akhir += $nilai_stock_akhir;
    $stock_akhir_per_produk[$row['id']] = [
        'stock_akhir' => $row['stock_akhir'],
        'harga_beli' => $row['harga_beli'],
        'nilai_stock_akhir' => $nilai_stock_akhir
    ];
}

// 6. HITUNG LABA RUGI KESELURUHAN
$total_penjualan = $penjualan['total_penjualan'] ?? 0;
$total_pembelian = $pembelian['total_pembelian'] ?? 0;
$total_nilai_pembelian = $pembelian['total_nilai_pembelian'] ?? 0;

// HPP = Stock Awal + Pembelian - Stock Akhir
$total_hpp = $total_hpp_stock_awal + $total_nilai_pembelian - $total_hpp_stock_akhir;
$laba_kotor = $total_penjualan - $total_hpp;
$margin = ($total_penjualan > 0) ? ($laba_kotor / $total_penjualan * 100) : 0;

// 7. HITUNG DETAIL PER PRODUK
if ($filter_periode == 'harian') {
    // Detail harian per produk
    $query_detail = mysqli_query($koneksi, "
        SELECT 
            p.id,
            p.sku,
            p.nama_produk,
            p.kategori,
            p.harga_beli,
            p.harga_jual,
            -- Penjualan
            COALESCE(SUM(CASE WHEN t.jenis = 'keluar' THEN t.jumlah ELSE 0 END), 0) as terjual,
            COALESCE(SUM(CASE WHEN t.jenis = 'keluar' THEN t.total ELSE 0 END), 0) as penjualan,
            -- Pembelian
            COALESCE(SUM(CASE WHEN t.jenis = 'masuk' THEN t.jumlah ELSE 0 END), 0) as dibeli,
            COALESCE(SUM(CASE WHEN t.jenis = 'masuk' THEN t.total ELSE 0 END), 0) as pembelian
        FROM produk p
        LEFT JOIN transaksi t ON p.id = t.produk_id AND DATE(t.created_at) = '$filter_tanggal'
        WHERE p.status = 'aktif'
        " . ($filter_kategori != 'all' ? " AND p.kategori = '$filter_kategori'" : "") . "
        GROUP BY p.id
        HAVING terjual > 0 OR dibeli > 0
        ORDER BY penjualan DESC
    ");
} else {
    // Detail bulanan per produk
    $query_detail = mysqli_query($koneksi, "
        SELECT 
            p.id,
            p.sku,
            p.nama_produk,
            p.kategori,
            p.harga_beli,
            p.harga_jual,
            -- Penjualan
            COALESCE(SUM(CASE WHEN t.jenis = 'keluar' AND DATE_FORMAT(t.created_at, '%Y-%m') = '$filter_bulan' THEN t.jumlah ELSE 0 END), 0) as terjual,
            COALESCE(SUM(CASE WHEN t.jenis = 'keluar' AND DATE_FORMAT(t.created_at, '%Y-%m') = '$filter_bulan' THEN t.total ELSE 0 END), 0) as penjualan,
            -- Pembelian
            COALESCE(SUM(CASE WHEN t.jenis = 'masuk' AND DATE_FORMAT(t.created_at, '%Y-%m') = '$filter_bulan' THEN t.jumlah ELSE 0 END), 0) as dibeli,
            COALESCE(SUM(CASE WHEN t.jenis = 'masuk' AND DATE_FORMAT(t.created_at, '%Y-%m') = '$filter_bulan' THEN t.total ELSE 0 END), 0) as pembelian
        FROM produk p
        LEFT JOIN transaksi t ON p.id = t.produk_id
        WHERE p.status = 'aktif'
        " . ($filter_kategori != 'all' ? " AND p.kategori = '$filter_kategori'" : "") . "
        GROUP BY p.id
        HAVING terjual > 0 OR dibeli > 0
        ORDER BY penjualan DESC
    ");
}

// 8. HITUNG PER PRODUK DENGAN BENAR
$detail_produk = [];
$total_penjualan_detail = 0;
$total_pembelian_detail = 0;
$total_hpp_detail = 0;
$total_laba_detail = 0;

if (mysqli_num_rows($query_detail) > 0) {
    mysqli_data_seek($query_detail, 0);
    while($row = mysqli_fetch_assoc($query_detail)) {
        $produk_id = $row['id'];
        
        // Ambil stock awal dan akhir untuk produk ini
        $stock_awal = $stock_awal_per_produk[$produk_id]['stock_awal'] ?? 0;
        $harga_beli = $row['harga_beli'];
        $nilai_stock_awal = $stock_awal * $harga_beli;
        
        $stock_akhir = $stock_akhir_per_produk[$produk_id]['stock_akhir'] ?? 0;
        $nilai_stock_akhir = $stock_akhir * $harga_beli;
        
        // Hitung nilai pembelian (jumlah yang dibeli * harga beli)
        $nilai_pembelian = $row['dibeli'] * $harga_beli;
        
        // Hitung HPP untuk produk ini
        $hpp_produk = $nilai_stock_awal + $nilai_pembelian - $nilai_stock_akhir;
        
        // Hitung laba untuk produk ini
        $laba_produk = $row['penjualan'] - $hpp_produk;
        
        // Hitung margin
        $margin_produk = ($row['penjualan'] > 0) ? ($laba_produk / $row['penjualan'] * 100) : 0;
        
        // Simpan data
        $detail_produk[] = [
            'id' => $row['id'],
            'sku' => $row['sku'],
            'nama_produk' => $row['nama_produk'],
            'kategori' => $row['kategori'],
            'harga_beli' => $harga_beli,
            'harga_jual' => $row['harga_jual'],
            'terjual' => $row['terjual'],
            'penjualan' => $row['penjualan'],
            'dibeli' => $row['dibeli'],
            'pembelian' => $row['pembelian'],
            'stock_awal' => $stock_awal,
            'nilai_stock_awal' => $nilai_stock_awal,
            'stock_akhir' => $stock_akhir,
            'nilai_stock_akhir' => $nilai_stock_akhir,
            'nilai_pembelian' => $nilai_pembelian,
            'hpp_produk' => $hpp_produk,
            'laba_produk' => $laba_produk,
            'margin_produk' => $margin_produk
        ];
        
        // Akumulasi total
        $total_penjualan_detail += $row['penjualan'];
        $total_pembelian_detail += $row['pembelian'];
        $total_hpp_detail += $hpp_produk;
        $total_laba_detail += $laba_produk;
    }
}

// ============ QUERY UNTUK FILTER KATEGORI ============
$query_kategori = mysqli_query($koneksi, "
    SELECT DISTINCT kategori 
    FROM produk 
    WHERE kategori IS NOT NULL AND kategori != ''
    ORDER BY kategori
");

// ============ FUNGSI FORMAT ============
function formatRupiah($angka) {
    if ($angka == 0 || $angka == null) return 'Rp 0';
    return 'Rp ' . number_format($angka, 0, ',', '.');
}

function formatPersen($angka) {
    if ($angka == 0 || $angka == null) return '0%';
    return number_format($angka, 1) . '%';
}

function getLabaClass($laba) {
    if ($laba > 0) return 'success';
    if ($laba < 0) return 'danger';
    return 'warning';
}

function getLabaIcon($laba) {
    if ($laba > 0) return 'fas fa-arrow-up';
    if ($laba < 0) return 'fas fa-arrow-down';
    return 'fas fa-minus';
}

// Hitung total margin detail
$total_margin_detail = ($total_penjualan_detail > 0) ? ($total_laba_detail / $total_penjualan_detail * 100) : 0;
?>

<!DOCTYPE html>
<html>
<head>
    <title>Laporan Laba Rugi (FIX) | Inventory</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: #f8f9fa; min-height: 100vh; }
        .navbar { background: linear-gradient(135deg, #6a11cb 0%, #2575fc 100%); }
        .card { border-radius: 12px; box-shadow: 0 5px 15px rgba(0,0,0,0.08); }
        .card-header { 
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); 
            color: white;
            border-radius: 12px 12px 0 0 !important;
        }
        .stat-card {
            background: white;
            padding: 15px;
            border-radius: 10px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.06);
            margin-bottom: 15px;
            border-left: 4px solid;
        }
        .filter-section {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
        .profit-badge {
            font-size: 0.75rem;
            padding: 4px 8px;
            border-radius: 20px;
        }
        .table-hover tbody tr:hover { background-color: rgba(0,123,255,0.05); }
        .laba-row { transition: all 0.2s; }
        .laba-row:hover { background-color: #f8f9fa !important; }
        .summary-box {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            border-left: 4px solid #007bff;
            margin-bottom: 20px;
        }
        .formula-box {
            background: #e8f4fd;
            padding: 10px;
            border-radius: 8px;
            border: 1px solid #b8daff;
            margin: 10px 0;
        }
        .negative-profit { 
            color: #dc3545 !important; 
            font-weight: bold;
        }
        .positive-profit { 
            color: #198754 !important; 
            font-weight: bold;
        }
    </style>
</head>
<body>
    <!-- Navigation Bar -->
    <nav class="navbar navbar-dark mb-4">
        <div class="container-fluid">
            <a class="navbar-brand fw-bold" href="../../dashboardmanajer.php">
                <i class="fas fa-chart-line me-2"></i>LAPORAN LABA RUGI (PERHITUNGAN FIX)
            </a>
            <div class="d-flex align-items-center text-light">
                <i class="fas fa-user-tie me-1"></i>
                <?php echo $_SESSION['nama']; ?>
            </div>
        </div>
    </nav>

    <div class="container">
        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h4 class="fw-bold text-primary">
                    <i class="fas fa-calculator me-2"></i>Laporan Laba Rugi
                </h4>
                <p class="text-muted mb-0">Periode: <?php echo $periode_text; ?></p>
            </div>
            <div>
                <a href="../../dashboardmanajer.php" class="btn btn-outline-secondary btn-sm">
                    <i class="fas fa-arrow-left me-1"></i>Kembali
                </a>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="filter-section">
            <form method="GET" action="" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Periode Laporan</label>
                    <select class="form-select" name="periode" id="periodeSelect">
                        <option value="harian" <?php echo $filter_periode == 'harian' ? 'selected' : ''; ?>>Harian</option>
                        <option value="bulanan" <?php echo $filter_periode == 'bulanan' ? 'selected' : ''; ?>>Bulanan</option>
                    </select>
                </div>
                
                <div class="col-md-3">
                    <label class="form-label" id="labelTanggal"><?php echo $filter_periode == 'harian' ? 'Tanggal' : 'Bulan'; ?></label>
                    <?php if ($filter_periode == 'harian'): ?>
                    <input type="date" class="form-control" name="tanggal" value="<?php echo $filter_tanggal; ?>">
                    <?php else: ?>
                    <input type="month" class="form-control" name="bulan" value="<?php echo $filter_bulan; ?>">
                    <?php endif; ?>
                </div>
                
                <div class="col-md-3">
                    <label class="form-label">Kategori Produk</label>
                    <select class="form-select" name="kategori">
                        <option value="all">Semua Kategori</option>
                        <?php while($kategori = mysqli_fetch_assoc($query_kategori)): ?>
                        <option value="<?php echo htmlspecialchars($kategori['kategori']); ?>" 
                            <?php echo $filter_kategori == $kategori['kategori'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($kategori['kategori']); ?>
                        </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                
                <div class="col-md-3 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-filter me-1"></i> Tampilkan
                    </button>
                </div>
            </form>
        </div>

        <!-- Rumus Perhitungan -->
        <div class="formula-box">
            <h6><i class="fas fa-info-circle me-2 text-info"></i>Rumus Perhitungan Laba Rugi</h6>
            <p class="mb-1"><strong>Laba/Rugi = Total Penjualan - Harga Pokok Penjualan (HPP)</strong></p>
            <p class="mb-0"><strong>HPP = (Stock Awal × Harga Beli) + (Pembelian × Harga Beli) - (Stock Akhir × Harga Beli)</strong></p>
            <small class="text-muted">*Jika hasil negatif berarti RUGI, jika positif berarti PROFIT</small>
        </div>

        <!-- Statistik Utama -->
        <div class="row mb-4">
            <!-- Total Penjualan -->
            <div class="col-md-3">
                <div class="stat-card" style="border-left-color: #4e73df;">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-1">Total Penjualan</h6>
                            <h4 class="fw-bold"><?php echo formatRupiah($total_penjualan); ?></h4>
                            <small class="text-primary">
                                <?php echo number_format($penjualan['total_unit_terjual'] ?? 0, 0, ',', '.'); ?> unit
                            </small>
                        </div>
                        <div class="text-primary">
                            <i class="fas fa-money-bill-wave fa-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Total Pembelian -->
            <div class="col-md-3">
                <div class="stat-card" style="border-left-color: #e74a3b;">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-1">Total Pembelian</h6>
                            <h4 class="fw-bold"><?php echo formatRupiah($total_pembelian); ?></h4>
                            <small class="text-danger">
                                <?php echo number_format($pembelian['total_unit_dibeli'] ?? 0, 0, ',', '.'); ?> unit
                            </small>
                        </div>
                        <div class="text-danger">
                            <i class="fas fa-shopping-cart fa-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- HPP -->
            <div class="col-md-3">
                <div class="stat-card" style="border-left-color: #f6c23e;">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-1">Harga Pokok Penjualan</h6>
                            <h4 class="fw-bold"><?php echo formatRupiah($total_hpp); ?></h4>
                            <small class="text-warning">
                                Stock Awal: <?php echo formatRupiah($total_hpp_stock_awal); ?>
                            </small>
                        </div>
                        <div class="text-warning">
                            <i class="fas fa-box fa-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Laba Kotor -->
            <div class="col-md-3">
                <div class="stat-card" style="border-left-color: #1cc88a;">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-1">Laba/Rugi Kotor</h6>
                            <h4 class="fw-bold <?php echo $laba_kotor >= 0 ? 'positive-profit' : 'negative-profit'; ?>">
                                <?php 
                                if ($laba_kotor >= 0) {
                                    echo formatRupiah($laba_kotor);
                                } else {
                                    echo 'Rp ' . number_format($laba_kotor, 0, ',', '.');
                                }
                                ?>
                            </h4>
                            <small class="text-<?php echo $margin >= 0 ? 'success' : 'danger'; ?>">
                                Margin: <?php echo formatPersen($margin); ?>
                            </small>
                        </div>
                        <div class="text-<?php echo $laba_kotor >= 0 ? 'success' : 'danger'; ?>">
                            <i class="fas <?php echo $laba_kotor >= 0 ? 'fa-chart-line' : 'fa-chart-line-down'; ?> fa-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Detail Stock -->
        <div class="row mb-4">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h6 class="mb-0"><i class="fas fa-boxes me-2"></i>Informasi Stock</h6>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-6">
                                <p class="mb-1"><strong>Nilai Stock Awal:</strong></p>
                                <h5 class="text-primary"><?php echo formatRupiah($total_hpp_stock_awal); ?></h5>
                            </div>
                            <div class="col-6">
                                <p class="mb-1"><strong>Nilai Stock Akhir:</strong></p>
                                <h5 class="text-info"><?php echo formatRupiah($total_hpp_stock_akhir); ?></h5>
                            </div>
                        </div>
                        <hr>
                        <p class="mb-0 text-muted">
                            <small>
                                <i class="fas fa-info-circle me-1"></i>
                                Perubahan Stock: 
                                <span class="<?php echo ($total_hpp_stock_akhir - $total_hpp_stock_awal) >= 0 ? 'text-success' : 'text-danger'; ?>">
                                    <?php echo formatRupiah($total_hpp_stock_akhir - $total_hpp_stock_awal); ?>
                                </span>
                            </small>
                        </p>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h6 class="mb-0"><i class="fas fa-chart-bar me-2"></i>Ringkasan Laba Rugi</h6>
                    </div>
                    <div class="card-body">
                        <table class="table table-sm mb-0">
                            <tr>
                                <td>Total Penjualan:</td>
                                <td class="text-end fw-bold"><?php echo formatRupiah($total_penjualan); ?></td>
                            </tr>
                            <tr>
                                <td>Total Pembelian:</td>
                                <td class="text-end fw-bold"><?php echo formatRupiah($total_pembelian); ?></td>
                            </tr>
                            <tr>
                                <td>HPP:</td>
                                <td class="text-end fw-bold"><?php echo formatRupiah($total_hpp); ?></td>
                            </tr>
                            <tr class="<?php echo $laba_kotor >= 0 ? 'table-success' : 'table-danger'; ?>">
                                <td><strong>LABA/RUGI KOTOR:</strong></td>
                                <td class="text-end fw-bold">
                                    <?php 
                                    if ($laba_kotor >= 0) {
                                        echo formatRupiah($laba_kotor);
                                    } else {
                                        echo 'Rp ' . number_format($laba_kotor, 0, ',', '.');
                                    }
                                    ?>
                                </td>
                            </tr>
                            <tr>
                                <td>Margin:</td>
                                <td class="text-end fw-bold text-<?php echo $margin >= 0 ? 'success' : 'danger'; ?>">
                                    <?php echo formatPersen($margin); ?>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Detail Produk -->
        <div class="card">
            <div class="card-header">
                <h6 class="mb-0"><i class="fas fa-list me-2"></i>Detail Per Produk</h6>
            </div>
            <div class="card-body">
                <?php if (count($detail_produk) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Produk</th>
                                <th>Kategori</th>
                                <th>Harga Beli</th>
                                <th>Harga Jual</th>
                                <th>Terjual</th>
                                <th>Penjualan</th>
                                <th>Dibeli</th>
                                <th>Pembelian</th>
                                <th>HPP</th>
                                <th>Laba/Rugi</th>
                                <th>Margin</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $no = 1;
                            foreach ($detail_produk as $produk): 
                                $is_profit = $produk['laba_produk'] >= 0;
                            ?>
                            <tr class="laba-row">
                                <td><?php echo $no++; ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($produk['nama_produk']); ?></strong><br>
                                    <small class="text-muted">SKU: <?php echo htmlspecialchars($produk['sku']); ?></small>
                                </td>
                                <td>
                                    <span class="badge bg-info"><?php echo htmlspecialchars($produk['kategori']); ?></span>
                                </td>
                                <td><?php echo formatRupiah($produk['harga_beli']); ?></td>
                                <td class="text-success fw-bold"><?php echo formatRupiah($produk['harga_jual']); ?></td>
                                <td class="fw-bold"><?php echo number_format($produk['terjual'], 0, ',', '.'); ?></td>
                                <td class="fw-bold"><?php echo formatRupiah($produk['penjualan']); ?></td>
                                <td><?php echo number_format($produk['dibeli'], 0, ',', '.'); ?></td>
                                <td><?php echo formatRupiah($produk['pembelian']); ?></td>
                                <td><?php echo formatRupiah($produk['hpp_produk']); ?></td>
                                <td>
                                    <span class="profit-indicator <?php echo $is_profit ? 'positive-profit' : 'negative-profit'; ?>">
                                        <i class="<?php echo $is_profit ? 'fas fa-arrow-up' : 'fas fa-arrow-down'; ?> me-1"></i>
                                        <?php 
                                        if ($produk['laba_produk'] >= 0) {
                                            echo formatRupiah($produk['laba_produk']);
                                        } else {
                                            echo 'Rp ' . number_format($produk['laba_produk'], 0, ',', '.');
                                        }
                                        ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge bg-<?php echo $produk['margin_produk'] >= 20 ? 'success' : ($produk['margin_produk'] >= 10 ? 'warning' : 'danger'); ?> profit-badge">
                                        <?php echo formatPersen($produk['margin_produk']); ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot class="table-light">
                            <tr>
                                <td colspan="6" class="text-end fw-bold">TOTAL:</td>
                                <td class="fw-bold"><?php echo formatRupiah($total_penjualan_detail); ?></td>
                                <td></td>
                                <td class="fw-bold"><?php echo formatRupiah($total_pembelian_detail); ?></td>
                                <td class="fw-bold"><?php echo formatRupiah($total_hpp_detail); ?></td>
                                <td class="fw-bold <?php echo $total_laba_detail >= 0 ? 'positive-profit' : 'negative-profit'; ?>">
                                    <?php 
                                    if ($total_laba_detail >= 0) {
                                        echo formatRupiah($total_laba_detail);
                                    } else {
                                        echo 'Rp ' . number_format($total_laba_detail, 0, ',', '.');
                                    }
                                    ?>
                                </td>
                                <td>
                                    <span class="badge bg-<?php echo $total_margin_detail >= 20 ? 'success' : ($total_margin_detail >= 10 ? 'warning' : 'danger'); ?> profit-badge">
                                        <?php echo formatPersen($total_margin_detail); ?>
                                    </span>
                                </td>
                            </tr>
                            <!-- VERIFIKASI KESESUAIAN -->
                            <tr class="table-info">
                                <td colspan="6" class="text-end fw-bold">VERIFIKASI:</td>
                                <td colspan="6" class="small">
                                    <?php 
                                    $selisih_laba = abs($laba_kotor - $total_laba_detail);
                                    $selisih_penjualan = abs($total_penjualan - $total_penjualan_detail);
                                    $status = ($selisih_laba < 0.01 && $selisih_penjualan < 0.01) ? 'SESUAI' : 'TIDAK SESUAI';
                                    $color = ($selisih_laba < 0.01 && $selisih_penjualan < 0.01) ? 'text-success' : 'text-danger';
                                    ?>
                                    <span class="<?php echo $color; ?>">
                                        <i class="fas fa-<?php echo $selisih_laba < 0.01 ? 'check-circle' : 'times-circle'; ?>"></i>
                                        <?php echo $status; ?> - 
                                        Selisih Laba: Rp <?php echo number_format($selisih_laba, 0, ',', '.'); ?> | 
                                        Selisih Penjualan: Rp <?php echo number_format($selisih_penjualan, 0, ',', '.'); ?>
                                    </span>
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <?php else: ?>
                <div class="text-center py-4">
                    <i class="fas fa-chart-line fa-3x text-muted mb-3"></i>
                    <h5>Tidak ada transaksi</h5>
                    <p class="text-muted">Belum ada transaksi pada periode ini</p>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Export Section -->
        <div class="card mt-4">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="mb-0"><i class="fas fa-download me-2"></i>Export Laporan</h6>
                    </div>
                    <div>
                        <a href="ekspor.php?export=excel&periode=<?php echo $filter_periode; ?>&tanggal=<?php echo $filter_tanggal; ?>&bulan=<?php echo $filter_bulan; ?>&kategori=<?php echo $filter_kategori; ?>" 
                           class="btn btn-success btn-sm me-2">
                            <i class="fas fa-file-excel me-1"></i> Excel
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Toggle input tanggal/bulan
        document.getElementById('periodeSelect').addEventListener('change', function() {
            const label = document.getElementById('labelTanggal');
            const container = document.querySelector('[name="tanggal"]')?.parentElement || 
                            document.querySelector('[name="bulan"]')?.parentElement;
            
            if (this.value === 'harian') {
                label.textContent = 'Tanggal';
                container.innerHTML = '<input type="date" class="form-control" name="tanggal" value="<?php echo date("Y-m-d"); ?>">';
            } else {
                label.textContent = 'Bulan';
                container.innerHTML = '<input type="month" class="form-control" name="bulan" value="<?php echo date("Y-m"); ?>">';
            }
        });
        
        // Alert jika ada masalah perhitungan
        window.addEventListener('load', function() {
            const laba = <?php echo $laba_kotor; ?>;
            const margin = <?php echo $margin; ?>;
            
            if (laba < 0) {
                console.warn('⚠️ PERINGATAN: RUGI terdeteksi! Total Rugi: Rp ' + Math.abs(laba).toLocaleString('id-ID'));
            }
            
            if (margin < 0) {
                console.warn('⚠️ PERINGATAN: Margin negatif terdeteksi! Margin: ' + margin.toFixed(1) + '%');
            }
        });
    </script>
</body>
</html>