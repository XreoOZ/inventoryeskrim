<?php
session_start();
include '../../../koneksi.php';

// Cek login dan role staff
if (!isset($_SESSION['username']) || $_SESSION['role'] != 'staff') {
    header("location:../../../index.php");
    exit();
}

// ============ PARAMETER FILTER ============
$filter_jenis = isset($_GET['jenis']) ? $_GET['jenis'] : 'all';
$filter_tanggal = isset($_GET['tanggal']) ? $_GET['tanggal'] : '';
$filter_produk = isset($_GET['produk_id']) ? (int)$_GET['produk_id'] : 0;
$filter_bulan = isset($_GET['bulan']) ? $_GET['bulan'] : '';

// Build WHERE clause untuk filter TRANSAKSI UTAMA (dengan JOIN)
$where_conditions = [];
$where_sql = "";

if ($filter_jenis != 'all' && in_array($filter_jenis, ['masuk', 'keluar', 'mutasi'])) {
    $where_conditions[] = "t.jenis = '$filter_jenis'";
}

if (!empty($filter_tanggal)) {
    $where_conditions[] = "DATE(t.created_at) = '$filter_tanggal'";
}

if ($filter_produk > 0) {
    $where_conditions[] = "t.produk_id = $filter_produk";
}

if (!empty($filter_bulan)) {
    $where_conditions[] = "DATE_FORMAT(t.created_at, '%Y-%m') = '$filter_bulan'";
}

if (!empty($where_conditions)) {
    $where_sql = "WHERE " . implode(" AND ", $where_conditions);
}

// ============ QUERY DATA TRANSAKSI ============
$query_transaksi = mysqli_query($koneksi, "
    SELECT 
        t.*,
        p.sku,
        p.nama_produk,
        p.kategori,
        p.satuan,
        u.nama as nama_user
    FROM transaksi t
    LEFT JOIN produk p ON t.produk_id = p.id
    LEFT JOIN users u ON t.user_id = u.id
    $where_sql
    ORDER BY t.created_at DESC
    LIMIT 100
");

// ============ QUERY STATISTIK HARI INI ============
// Build WHERE untuk statistik hari ini - tanpa alias karena query langsung ke transaksi
$where_today_array = [];

// Tambahkan filter jenis jika ada
if ($filter_jenis != 'all' && in_array($filter_jenis, ['masuk', 'keluar', 'mutasi'])) {
    $where_today_array[] = "jenis = '$filter_jenis'";
}

// Tambahkan filter tanggal jika ada
if (!empty($filter_tanggal)) {
    $where_today_array[] = "DATE(created_at) = '$filter_tanggal'";
} else {
    // Default: hari ini jika tidak ada filter tanggal
    $where_today_array[] = "DATE(created_at) = CURDATE()";
}

// Tambahkan filter produk jika ada
if ($filter_produk > 0) {
    $where_today_array[] = "produk_id = $filter_produk";
}

// Tambahkan filter bulan jika ada
if (!empty($filter_bulan)) {
    $where_today_array[] = "DATE_FORMAT(created_at, '%Y-%m') = '$filter_bulan'";
}

// Gabungkan kondisi WHERE
$where_today_sql = "";
if (!empty($where_today_array)) {
    $where_today_sql = "WHERE " . implode(" AND ", $where_today_array);
}

$query_total = mysqli_query($koneksi, "
    SELECT 
        COUNT(*) as total_transaksi,
        SUM(CASE WHEN jenis = 'masuk' THEN jumlah ELSE 0 END) as total_masuk,
        SUM(CASE WHEN jenis = 'keluar' THEN jumlah ELSE 0 END) as total_keluar,
        SUM(CASE WHEN jenis = 'masuk' THEN total ELSE 0 END) as total_nilai_masuk,
        SUM(CASE WHEN jenis = 'keluar' THEN total ELSE 0 END) as total_nilai_keluar
    FROM transaksi
    $where_today_sql
");

$statistik = mysqli_fetch_assoc($query_total);

// ============ QUERY UNTUK FILTER PRODUK ============
$query_produk = mysqli_query($koneksi, "
    SELECT id, sku, nama_produk 
    FROM produk 
    WHERE status = 'aktif'
    ORDER BY nama_produk
");

// ============ QUERY UNTUK NILAI MASUK/KELUAR ============
// Build WHERE untuk nilai masuk/keluar
$where_nilai_array = [];

if ($filter_jenis != 'all' && in_array($filter_jenis, ['masuk', 'keluar', 'mutasi'])) {
    $where_nilai_array[] = "jenis = '$filter_jenis'";
}

if (!empty($filter_tanggal)) {
    $where_nilai_array[] = "DATE(created_at) = '$filter_tanggal'";
}

if ($filter_produk > 0) {
    $where_nilai_array[] = "produk_id = $filter_produk";
}

if (!empty($filter_bulan)) {
    $where_nilai_array[] = "DATE_FORMAT(created_at, '%Y-%m') = '$filter_bulan'";
}

$where_nilai_sql = "";
if (!empty($where_nilai_array)) {
    $where_nilai_sql = "WHERE " . implode(" AND ", $where_nilai_array);
}

// Query nilai masuk dengan filter
$query_nilai_masuk_sql = "SELECT SUM(total) as total FROM transaksi WHERE jenis = 'masuk'";
if (!empty($where_nilai_sql)) {
    // Remove 'WHERE ' dari $where_nilai_sql dan tambahkan dengan AND
    $additional_conditions = substr($where_nilai_sql, 6); // Hapus "WHERE "
    $query_nilai_masuk_sql .= " AND " . $additional_conditions;
}
$query_nilai_masuk = mysqli_query($koneksi, $query_nilai_masuk_sql);

// Query nilai keluar dengan filter
$query_nilai_keluar_sql = "SELECT SUM(total) as total FROM transaksi WHERE jenis = 'keluar'";
if (!empty($where_nilai_sql)) {
    $additional_conditions = substr($where_nilai_sql, 6);
    $query_nilai_keluar_sql .= " AND " . $additional_conditions;
}
$query_nilai_keluar = mysqli_query($koneksi, $query_nilai_keluar_sql);

$nilai_masuk = mysqli_fetch_assoc($query_nilai_masuk);
$nilai_keluar = mysqli_fetch_assoc($query_nilai_keluar);

// ============ FUNGSI FORMAT ============
function formatRupiah($angka) {
    return 'Rp ' . number_format($angka, 0, ',', '.');
}

function formatTanggal($datetime) {
    return date('d/m/Y H:i', strtotime($datetime));
}

function getJenisBadge($jenis) {
    switch($jenis) {
        case 'masuk': return 'success';
        case 'keluar': return 'danger';
        case 'mutasi': return 'warning';
        default: return 'secondary';
    }
}

function getJenisText($jenis) {
    switch($jenis) {
        case 'masuk': return 'Stok Masuk';
        case 'keluar': return 'Stok Keluar';
        case 'mutasi': return 'Mutasi Stok';
        default: return $jenis;
    }
}

// ============ HITUNG TOTAL KESELURUHAN ============
$total_nilai_all = 0;
$total_transaksi_all = 0;
$total_masuk_all = 0;
$total_keluar_all = 0;
?>

<!DOCTYPE html>
<html>
<head>
    <title>Riwayat Transaksi | Inventory Es Krim</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-datepicker@1.9.0/dist/css/bootstrap-datepicker.min.css">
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
        .badge-transaksi {
            font-size: 0.75rem;
            padding: 4px 8px;
            border-radius: 20px;
        }
        .table-hover tbody tr:hover {
            background-color: rgba(0,123,255,0.05);
        }
        .stok-change {
            font-family: 'Courier New', monospace;
            font-weight: bold;
        }
        .stok-masuk { color: #28a745; }
        .stok-keluar { color: #dc3545; }
        .stok-mutasi { color: #ffc107; }
        .pagination .page-link {
            border-radius: 8px;
            margin: 0 3px;
        }
        .export-buttons {
            position: sticky;
            top: 20px;
            z-index: 100;
        }
        .highlight-row {
            animation: highlight 2s ease-out;
        }
        @keyframes highlight {
            0% { background-color: #fff3cd; }
            100% { background-color: transparent; }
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
                <h4 class="fw-bold text-primary">
                    <i class="fas fa-history me-2"></i>Riwayat Transaksi Stok
                </h4>
                <p class="text-muted mb-0">Monitor semua aktivitas stok masuk, keluar, dan mutasi</p>
            </div>
            <div>
                <a href="../../dashboardstaff.php" class="btn btn-outline-secondary btn-sm">
                    <i class="fas fa-arrow-left me-1"></i>Kembali ke Dashboard
                </a>
            </div>
        </div>

        <!-- Statistik Hari Ini -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon text-primary">
                        <i class="fas fa-exchange-alt"></i>
                    </div>
                    <h4 class="fw-bold"><?php echo $statistik['total_transaksi'] ?? 0; ?></h4>
                    <p class="text-muted mb-1">Transaksi Hari Ini</p>
                    <small class="text-primary">
                        <?php 
                        if (!empty($filter_tanggal)) {
                            echo date('d M Y', strtotime($filter_tanggal));
                        } else {
                            echo date('d M Y');
                        }
                        ?>
                    </small>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon text-success">
                        <i class="fas fa-arrow-down"></i>
                    </div>
                    <h4 class="fw-bold"><?php echo $statistik['total_masuk'] ?? 0; ?></h4>
                    <p class="text-muted mb-1">Stok Masuk</p>
                    <small class="text-success">
                        Rp <?php echo number_format($statistik['total_nilai_masuk'] ?? 0, 0, ',', '.'); ?>
                    </small>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon text-danger">
                        <i class="fas fa-arrow-up"></i>
                    </div>
                    <h4 class="fw-bold"><?php echo $statistik['total_keluar'] ?? 0; ?></h4>
                    <p class="text-muted mb-1">Stok Keluar</p>
                    <small class="text-danger">
                        Rp <?php echo number_format($statistik['total_nilai_keluar'] ?? 0, 0, ',', '.'); ?>
                    </small>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon text-info">
                        <i class="fas fa-chart-line"></i>
                    </div>
                    <h5 class="fw-bold">
                        <?php 
                        $selisih = ($statistik['total_masuk'] ?? 0) - ($statistik['total_keluar'] ?? 0);
                        echo $selisih >= 0 ? '+' . $selisih : $selisih;
                        ?>
                    </h5>
                    <p class="text-muted mb-1">Net Stok</p>
                    <small class="<?php echo $selisih >= 0 ? 'text-success' : 'text-danger'; ?>">
                        <?php echo $selisih >= 0 ? 'Positif' : 'Negatif'; ?>
                    </small>
                </div>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="filter-section">
            <form method="GET" action="" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Jenis Transaksi</label>
                    <select class="form-select" name="jenis">
                        <option value="all" <?php echo $filter_jenis == 'all' ? 'selected' : ''; ?>>Semua Jenis</option>
                        <option value="masuk" <?php echo $filter_jenis == 'masuk' ? 'selected' : ''; ?>>Stok Masuk</option>
                        <option value="keluar" <?php echo $filter_jenis == 'keluar' ? 'selected' : ''; ?>>Stok Keluar</option>
                        <option value="mutasi" <?php echo $filter_jenis == 'mutasi' ? 'selected' : ''; ?>>Mutasi Stok</option>
                    </select>
                </div>
                
                <div class="col-md-3">
                    <label class="form-label">Tanggal</label>
                    <input type="date" class="form-control" name="tanggal" value="<?php echo $filter_tanggal; ?>">
                </div>
                
                <div class="col-md-3">
                    <label class="form-label">Bulan</label>
                    <input type="month" class="form-control" name="bulan" value="<?php echo $filter_bulan; ?>">
                </div>
                
                <div class="col-md-3">
                    <label class="form-label">Produk</label>
                    <select class="form-select" name="produk_id">
                        <option value="0">Semua Produk</option>
                        <?php 
                        mysqli_data_seek($query_produk, 0);
                        while($row = mysqli_fetch_assoc($query_produk)): 
                        ?>
                        <option value="<?php echo $row['id']; ?>" <?php echo $filter_produk == $row['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($row['nama_produk']); ?> (<?php echo htmlspecialchars($row['sku']); ?>)
                        </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                
                <div class="col-12 mt-3">
                    <div class="d-flex justify-content-between">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-filter me-1"></i> Filter Data
                        </button>
                        <a href="riwayat.php" class="btn btn-outline-secondary">
                            <i class="fas fa-redo me-1"></i> Reset Filter
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Summary Card -->
        <div class="summary-card">
            <div class="row">
                <div class="col-md-4">
                    <strong>Periode:</strong> 
                    <?php 
                    if (!empty($filter_tanggal)) {
                        echo date('d F Y', strtotime($filter_tanggal));
                    } elseif (!empty($filter_bulan)) {
                        echo date('F Y', strtotime($filter_bulan . '-01'));
                    } else {
                        echo 'Semua Waktu';
                    }
                    ?>
                </div>
                <div class="col-md-4">
                    <strong>Jenis:</strong> 
                    <?php 
                    if ($filter_jenis == 'all') echo 'Semua Transaksi';
                    else echo ucfirst($filter_jenis);
                    ?>
                </div>
                <div class="col-md-4 text-end">
                    <?php if ($filter_produk > 0): 
                        $produk_info = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT nama_produk FROM produk WHERE id = $filter_produk"));
                    ?>
                    <strong>Produk:</strong> <?php echo htmlspecialchars($produk_info['nama_produk'] ?? ''); ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Tabel Riwayat Transaksi -->
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-list me-2"></i>Daftar Transaksi</h5>
                <div class="export-buttons">
                </div>
            </div>
            <div class="card-body p-0">
                <?php if (mysqli_num_rows($query_transaksi) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0" id="tableTransaksi">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Tanggal</th>
                                <th>Produk</th>
                                <th>Jenis</th>
                                <th>Jumlah</th>
                                <th>Harga</th>
                                <th>Total</th>
                                <th>Stok</th>
                                <th>Keterangan</th>
                                <th>User</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $no = 1;
                            $total_nilai = 0;
                            $total_transaksi = 0;
                            
                            while($row = mysqli_fetch_assoc($query_transaksi)): 
                                $total_nilai += $row['total'];
                                $total_transaksi++;
                                
                                if ($row['jenis'] == 'masuk') {
                                    $total_masuk_all += $row['jumlah'];
                                } elseif ($row['jenis'] == 'keluar') {
                                    $total_keluar_all += $row['jumlah'];
                                }
                                
                                $jenis_badge = getJenisBadge($row['jenis']);
                                $stok_change_class = 'stok-' . $row['jenis'];
                                $stok_change_symbol = $row['jenis'] == 'masuk' ? '+' : ($row['jenis'] == 'keluar' ? '-' : '±');
                            ?>
                            <tr class="<?php echo isset($_GET['highlight']) && $_GET['highlight'] == $row['id'] ? 'highlight-row' : ''; ?>">
                                <td><?php echo $no++; ?></td>
                                <td>
                                    <small><?php echo formatTanggal($row['created_at']); ?></small>
                                </td>
                                <td>
                                    <strong><?php echo htmlspecialchars($row['nama_produk']); ?></strong><br>
                                    <small class="text-muted">
                                        SKU: <?php echo htmlspecialchars($row['sku']); ?> | 
                                        Kategori: <?php echo htmlspecialchars($row['kategori']); ?>
                                    </small>
                                </td>
                                <td>
                                    <span class="badge bg-<?php echo $jenis_badge; ?> badge-transaksi">
                                        <?php echo getJenisText($row['jenis']); ?>
                                    </span>
                                </td>
                                <td class="fw-bold">
                                    <?php echo $row['jumlah']; ?> <?php echo htmlspecialchars($row['satuan']); ?>
                                </td>
                                <td>
                                    <?php echo formatRupiah($row['harga']); ?><br>
                                    <small class="text-muted">per <?php echo htmlspecialchars($row['satuan']); ?></small>
                                </td>
                                <td class="fw-bold">
                                    <?php echo formatRupiah($row['total']); ?>
                                </td>
                                <td>
                                    <div class="stok-change <?php echo $stok_change_class; ?>">
                                        <?php echo $stok_change_symbol . $row['jumlah']; ?>
                                    </div>
                                    <small class="text-muted">
                                        <?php echo $row['stok_sebelum']; ?> → <?php echo $row['stok_setelah']; ?>
                                    </small>
                                </td>
                                <td>
                                    <small><?php echo htmlspecialchars($row['keterangan']); ?></small>
                                </td>
                                <td>
                                    <small><?php echo htmlspecialchars($row['nama_user'] ?? 'System'); ?></small>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                        <tfoot class="table-light">
                            <tr>
                                <td colspan="4" class="text-end fw-bold">Total:</td>
                                <td class="fw-bold">
                                    <?php echo $total_masuk_all + $total_keluar_all; ?> unit
                                </td>
                                <td></td>
                                <td class="fw-bold text-primary">
                                    <?php echo formatRupiah($total_nilai); ?>
                                </td>
                                <td>
                                    <span class="text-success">+<?php echo $total_masuk_all; ?></span> / 
                                    <span class="text-danger">-<?php echo $total_keluar_all; ?></span>
                                </td>
                                <td colspan="2">
                                    <small class="text-muted"><?php echo $total_transaksi; ?> transaksi</small>
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <?php else: ?>
                <div class="no-data">
                    <i class="fas fa-database"></i>
                    <h5>Tidak ada data transaksi</h5>
                    <p class="text-muted">Belum ada transaksi stok yang tercatat dengan filter ini</p>
                    <a href="riwayat.php" class="btn btn-outline-primary mt-2">
                        <i class="fas fa-redo me-1"></i> Reset Filter
                    </a>
                </div>
                <?php endif; ?>
            </div>
            <?php if (mysqli_num_rows($query_transaksi) > 0): ?>
            <div class="card-footer">
                <div class="row">
                    <div class="col-md-6">
                        <small class="text-muted">
                            <i class="fas fa-info-circle me-1"></i>
                            Menampilkan <?php echo mysqli_num_rows($query_transaksi); ?> transaksi terbaru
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

        <!-- Chart Summary -->
        <?php if (mysqli_num_rows($query_transaksi) > 0): ?>
        <div class="row mb-4">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h6 class="mb-0"><i class="fas fa-chart-bar me-2"></i>Ringkasan Transaksi</h6>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="d-flex justify-content-between mb-2">
                                    <span>Stok Masuk:</span>
                                    <span class="fw-bold text-success"><?php echo $total_masuk_all; ?> unit</span>
                                </div>
                                <div class="d-flex justify-content-between mb-2">
                                    <span>Stok Keluar:</span>
                                    <span class="fw-bold text-danger"><?php echo $total_keluar_all; ?> unit</span>
                                </div>
                                <div class="d-flex justify-content-between mb-2">
                                    <span>Total Transaksi:</span>
                                    <span class="fw-bold text-primary"><?php echo $total_transaksi; ?></span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="d-flex justify-content-between mb-2">
                                    <span>Nilai Masuk:</span>
                                    <span class="fw-bold text-success">
                                        <?php echo formatRupiah($nilai_masuk['total'] ?? 0); ?>
                                    </span>
                                </div>
                                <div class="d-flex justify-content-between mb-2">
                                    <span>Nilai Keluar:</span>
                                    <span class="fw-bold text-danger">
                                        <?php echo formatRupiah($nilai_keluar['total'] ?? 0); ?>
                                    </span>
                                </div>
                                <div class="d-flex justify-content-between mb-2">
                                    <span>Nilai Total:</span>
                                    <span class="fw-bold text-primary"><?php echo formatRupiah($total_nilai); ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h6 class="mb-0"><i class="fas fa-info-circle me-2"></i>Informasi Sistem</h6>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-info">
                            <small>
                                <strong><i class="fas fa-lightbulb me-1"></i>Tips:</strong><br>
                                1. Filter tanggal untuk melihat transaksi harian<br>
                                2. Filter bulan untuk analisis bulanan<br>
                                3. Pilih produk tertentu untuk tracking item spesifik<br>
                                4. Gunakan export untuk backup data
                            </small>
                        </div>
                        <div class="alert alert-warning">
                            <small>
                                <strong><i class="fas fa-exclamation-triangle me-1"></i>Catatan:</strong><br>
                                • Data transaksi tersimpan permanen<br>
                                • Mutasi stok menggunakan harga beli<br>
                                • BJ keluar = harga jual, non-BJ = harga beli
                            </small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap-datepicker@1.9.0/dist/js/bootstrap-datepicker.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap-datepicker@1.9.0/dist/locales/bootstrap-datepicker.id.min.js"></script>
    <script>
        // Fungsi refresh halaman
        function refreshPage() {
            window.location.reload();
        }
        
        // Fungsi export ke CSV
        function exportToCSV() {
            const table = document.getElementById('tableTransaksi');
            const csv = [];
            
            // Header
            let header = [];
            for (let i = 0; i < table.rows[0].cells.length; i++) {
                header.push(table.rows[0].cells[i].innerText);
            }
            csv.push(header.join(','));
            
            // Data rows
            for (let i = 1; i < table.rows.length; i++) {
                let row = [];
                for (let j = 0; j < table.rows[i].cells.length; j++) {
                    row.push(table.rows[i].cells[j].innerText.replace(/,/g, ' '));
                }
                csv.push(row.join(','));
            }
            
            // Download CSV
            const csvContent = csv.join('\n');
            const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            const url = URL.createObjectURL(blob);
            
            link.setAttribute('href', url);
            link.setAttribute('download', 'riwayat_transaksi_' + new Date().toISOString().slice(0,10) + '.csv');
            link.style.visibility = 'hidden';
            
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            
            alert('Data berhasil diexport ke CSV!');
        }
        
        // Initialize datepicker
        document.addEventListener('DOMContentLoaded', function() {
            // Datepicker untuk input tanggal
            if (typeof $ !== 'undefined') {
                $('input[type="date"]').datepicker({
                    format: 'yyyy-mm-dd',
                    language: 'id',
                    autoclose: true,
                    todayHighlight: true
                });
                
                // Datepicker untuk input bulan
                $('input[type="month"]').datepicker({
                    format: 'yyyy-mm',
                    language: 'id',
                    autoclose: true,
                    startView: 1,
                    minViewMode: 1
                });
            }
            
            // Highlight row jika ada parameter highlight
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.has('highlight')) {
                setTimeout(() => {
                    const highlightedRow = document.querySelector('.highlight-row');
                    if (highlightedRow) {
                        highlightedRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }
                }, 500);
            }
        });
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Ctrl+R = refresh
            if (e.ctrlKey && e.key === 'r') {
                e.preventDefault();
                refreshPage();
            }
        });
    </script>
</body>
</html>