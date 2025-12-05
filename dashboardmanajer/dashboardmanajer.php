<?php
session_start();
include '../koneksi.php';

// Cek login dan role manajer
if (!isset($_SESSION['username']) || $_SESSION['role'] != 'manajer') {
    header("location:../index.php");
    exit();
}

// ============ QUERY DATA REAL ============

// 1. TOTAL STOK SEMUA PRODUK
$query_total_stok = mysqli_query($koneksi, "
    SELECT 
        SUM(stok) as total_stok,
        COUNT(*) as total_produk
    FROM produk 
    WHERE status = 'aktif'
");
$total_stok_data = mysqli_fetch_assoc($query_total_stok);

// 2. STOK KRITIS (stok <= stok_min)
$query_stok_kritis = mysqli_query($koneksi, "
    SELECT 
        COUNT(*) as total_kritis
    FROM produk 
    WHERE status = 'aktif' 
    AND stok <= stok_min
");
$stok_kritis_data = mysqli_fetch_assoc($query_stok_kritis);

// 3. PENJUALAN BULAN INI (transaksi keluar)
$query_penjualan_bulan = mysqli_query($koneksi, "
    SELECT 
        SUM(total) as total_penjualan,
        SUM(jumlah) as total_item_terjual
    FROM transaksi 
    WHERE jenis = 'keluar' 
    AND MONTH(created_at) = MONTH(CURRENT_DATE())
    AND YEAR(created_at) = YEAR(CURRENT_DATE())
");
$penjualan_bulan = mysqli_fetch_assoc($query_penjualan_bulan);

// 4. PROFIT BULAN INI
$query_profit = mysqli_query($koneksi, "
    SELECT 
        SUM(t.total - (p.harga_beli * t.jumlah)) as total_profit
    FROM transaksi t
    JOIN produk p ON t.produk_id = p.id
    WHERE t.jenis = 'keluar' 
    AND MONTH(t.created_at) = MONTH(CURRENT_DATE())
    AND YEAR(t.created_at) = YEAR(CURRENT_DATE())
");
$profit_data = mysqli_fetch_assoc($query_profit);

// 5. MARGIN PROFIT
$margin_profit = 0;
if ($penjualan_bulan['total_penjualan'] > 0) {
    $margin_profit = ($profit_data['total_profit'] / $penjualan_bulan['total_penjualan']) * 100;
}

// 6. DATA 7 HARI TERAKHIR UNTUK GRAFIK
$query_7hari = mysqli_query($koneksi, "
    SELECT 
        DATE(created_at) as tanggal,
        SUM(CASE WHEN jenis = 'keluar' THEN total ELSE 0 END) as penjualan,
        SUM(CASE WHEN jenis = 'keluar' THEN jumlah ELSE 0 END) as item_terjual,
        COUNT(*) as total_transaksi
    FROM transaksi
    WHERE created_at >= DATE_SUB(CURRENT_DATE(), INTERVAL 7 DAY)
    GROUP BY DATE(created_at)
    ORDER BY tanggal
");

$labels = [];
$penjualan_data = [];
$transaksi_data = [];

while($row = mysqli_fetch_assoc($query_7hari)) {
    $labels[] = date('D', strtotime($row['tanggal']));
    $penjualan_data[] = $row['penjualan'];
    $transaksi_data[] = $row['total_transaksi'];
}

// 7. PRODUK STOK KRITIS DETAIL
$query_produk_kritis = mysqli_query($koneksi, "
    SELECT 
        nama_produk,
        stok,
        stok_min,
        satuan,
        CASE 
            WHEN stok = 0 THEN 'Habis'
            WHEN stok <= stok_min * 0.5 THEN 'Kritis'
            WHEN stok <= stok_min THEN 'Menipis'
            ELSE 'Aman'
        END as status_stok
    FROM produk 
    WHERE status = 'aktif' 
    AND stok <= stok_min
    ORDER BY stok ASC
    LIMIT 5
");

// 8. NILAI INVENTORY TOTAL (stok * harga_beli)
$query_nilai_inventory = mysqli_query($koneksi, "
    SELECT 
        SUM(stok * harga_beli) as nilai_inventory,
        SUM(stok * harga_jual) as nilai_jual
    FROM produk 
    WHERE status = 'aktif'
");
$nilai_inventory = mysqli_fetch_assoc($query_nilai_inventory);

// 9. TRANSAKSI HARI INI
$query_hari_ini = mysqli_query($koneksi, "
    SELECT 
        COUNT(*) as transaksi_hari_ini,
        SUM(CASE WHEN jenis = 'keluar' THEN total ELSE 0 END) as penjualan_hari_ini,
        SUM(CASE WHEN jenis = 'masuk' THEN total ELSE 0 END) as pembelian_hari_ini
    FROM transaksi 
    WHERE DATE(created_at) = CURDATE()
");
$hari_ini = mysqli_fetch_assoc($query_hari_ini);

// 10. PRODUK TERLARIS BULAN INI
$query_terlaris = mysqli_query($koneksi, "
    SELECT 
        p.nama_produk,
        SUM(t.jumlah) as total_terjual,
        SUM(t.total) as total_penjualan
    FROM transaksi t
    JOIN produk p ON t.produk_id = p.id
    WHERE t.jenis = 'keluar' 
    AND MONTH(t.created_at) = MONTH(CURRENT_DATE())
    AND YEAR(t.created_at) = YEAR(CURRENT_DATE())
    GROUP BY t.produk_id
    ORDER BY total_terjual DESC
    LIMIT 3
");

// ============ FUNGSI FORMAT ============
function formatRupiah($angka) {
    if ($angka == 0 || $angka == null) return 'Rp 0';
    return 'Rp ' . number_format($angka, 0, ',', '.');
}

function formatPersen($angka) {
    return number_format($angka, 1) . '%';
}

// Hitung rata-rata harian dari 7 hari terakhir
$rata_rata_harian = 0;
if (count($penjualan_data) > 0) {
    $rata_rata_harian = array_sum($penjualan_data) / count($penjualan_data);
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Dashboard Manajer | Inventory Es Krim</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/chart.js@4.3.0/dist/chart.min.css">
    <style>
        body { 
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            min-height: 100vh;
        }
        .dashboard-card { 
            background: #fff; 
            padding: 25px; 
            border-radius: 12px; 
            box-shadow: 0 6px 15px rgba(0,0,0,0.08); 
            height: 100%;
            border: 1px solid #dee2e6;
        }
        .navbar { 
            background: linear-gradient(135deg, #6a11cb 0%, #2575fc 100%);
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .card-icon { 
            font-size: 2.8rem; 
            margin-bottom: 15px;
            display: inline-block;
            padding: 15px;
            border-radius: 50%;
            background: rgba(0,0,0,0.05);
        }
        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.06);
            margin-bottom: 15px;
            border-left: 4px solid;
        }
        .welcome-section {
            background: linear-gradient(135deg, #fff 0%, #f8f9fa 100%);
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            border: 1px solid #e9ecef;
        }
        .btn-dashboard {
            padding: 10px 20px;
            font-weight: 500;
            border-radius: 8px;
            border: none;
            transition: all 0.3s;
        }
        .btn-dashboard:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 10px rgba(0,0,0,0.1);
        }
        .chart-container {
            height: 250px;
            margin-top: 15px;
        }
        .table-sm th {
            font-weight: 600;
            font-size: 0.85rem;
        }
        .table-sm td {
            font-size: 0.85rem;
        }
        .progress-thin {
            height: 6px;
            margin-top: 5px;
        }
        .alert-manager {
            border-left: 4px solid;
            background: #fff;
        }
        #live-date-badge {
            background: linear-gradient(135deg, #fd7e14 0%, #ff922b 100%);
            font-weight: 600;
        }
        .status-badge {
            font-size: 0.7rem;
            padding: 3px 8px;
            border-radius: 10px;
        }
    </style>
</head>
<body>
    <!-- Navigation Bar -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand fw-bold" href="#">
                <i class="fas fa-crown me-2"></i>MANAJER - INVENTORY ES KRIM
            </a>
            <div class="d-flex align-items-center">
                <div class="me-4 text-light">
                    <i class="fas fa-user-tie me-1"></i>
                    <span class="fw-bold"><?php echo $_SESSION['nama']; ?></span>
                    <small class="d-block">Manajer/Pemilik</small>
                </div>
                <a href="../logout.php" class="btn btn-outline-light btn-sm">
                    <i class="fas fa-sign-out-alt me-1"></i>Logout
                </a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <!-- Welcome Section -->
        <div class="welcome-section">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h2 class="text-gradient fw-bold" style="background: linear-gradient(135deg, #6a11cb 0%, #2575fc 100%); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">
                        <i class="fas fa-chart-line me-2"></i>Dashboard Manajer
                    </h2>
                    <p class="text-muted mb-0">
                        Monitoring & analisis performa inventory es krim & frozen food
                    </p>
                </div>
                <div class="col-md-4 text-end">
                    <div id="live-date-badge" class="badge fs-6 p-2 text-white">
                        <i class="fas fa-calendar-day me-1"></i>
                        <span id="live-date-text">
                            <?php 
                                setlocale(LC_TIME, 'id_ID.UTF-8');
                                echo strftime('%A, %d %B %Y'); 
                            ?>
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Dashboard Ringkasan - Stats -->
        <div class="row mb-4">
            <!-- Total Stok -->
            <div class="col-md-3">
                <div class="stat-card" style="border-left-color: #4e73df;">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h5 class="text-muted mb-1">Total Stok</h5>
                            <h3 class="fw-bold"><?php echo number_format($total_stok_data['total_stok'] ?? 0, 0, ',', '.'); ?></h3>
                            <small class="text-primary">
                                <i class="fas fa-box me-1"></i><?php echo $total_stok_data['total_produk'] ?? 0; ?> produk aktif
                            </small>
                        </div>
                        <div class="text-primary" style="font-size: 2.5rem;">
                            <i class="fas fa-boxes-stacked"></i>
                        </div>
                    </div>
                    <div class="progress progress-thin mt-2">
                        <div class="progress-bar bg-primary" style="width: <?php echo min(100, ($total_stok_data['total_stok'] ?? 0) / 1000 * 100); ?>%"></div>
                    </div>
                </div>
            </div>
            
            <!-- Stok Kritis -->
            <div class="col-md-3">
                <div class="stat-card" style="border-left-color: #e74a3b;">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h5 class="text-muted mb-1">Stok Kritis</h5>
                            <h3 class="fw-bold"><?php echo $stok_kritis_data['total_kritis'] ?? 0; ?></h3>
                            <small class="text-danger">
                                <i class="fas fa-exclamation-circle me-1"></i>Perlu perhatian
                            </small>
                        </div>
                        <div class="text-danger" style="font-size: 2.5rem;">
                            <i class="fas fa-triangle-exclamation"></i>
                        </div>
                    </div>
                    <div class="progress progress-thin mt-2">
                        <div class="progress-bar bg-danger" style="width: <?php echo min(100, ($stok_kritis_data['total_kritis'] ?? 0) / ($total_stok_data['total_produk'] ?? 1) * 100); ?>%"></div>
                    </div>
                </div>
            </div>
            
            <!-- Penjualan Bulan Ini -->
            <div class="col-md-3">
                <div class="stat-card" style="border-left-color: #1cc88a;">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h5 class="text-muted mb-1">Penjualan Bulan Ini</h5>
                            <h3 class="fw-bold"><?php echo formatRupiah($penjualan_bulan['total_penjualan'] ?? 0); ?></h3>
                            <small class="text-success">
                                <i class="fas fa-chart-line me-1"></i><?php echo $penjualan_bulan['total_item_terjual'] ?? 0; ?> item terjual
                            </small>
                        </div>
                        <div class="text-success" style="font-size: 2.5rem;">
                            <i class="fas fa-money-bill-wave"></i>
                        </div>
                    </div>
                    <div class="progress progress-thin mt-2">
                        <div class="progress-bar bg-success" style="width: <?php echo min(100, ($penjualan_bulan['total_penjualan'] ?? 0) / 10000000 * 100); ?>%"></div>
                    </div>
                </div>
            </div>
            
            <!-- Profit Bulan Ini -->
            <div class="col-md-3">
                <div class="stat-card" style="border-left-color: #f6c23e;">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h5 class="text-muted mb-1">Profit Bulan Ini</h5>
                            <h3 class="fw-bold"><?php echo formatRupiah($profit_data['total_profit'] ?? 0); ?></h3>
                            <small class="text-warning">
                                <i class="fas fa-percentage me-1"></i>Margin <?php echo formatPersen($margin_profit); ?>
                            </small>
                        </div>
                        <div class="text-warning" style="font-size: 2.5rem;">
                            <i class="fas fa-chart-pie"></i>
                        </div>
                    </div>
                    <div class="progress progress-thin mt-2">
                        <div class="progress-bar bg-warning" style="width: <?php echo min(100, $margin_profit); ?>%"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Grafik dan Data -->
        <div class="row mb-4">
            <!-- Grafik Transaksi -->
            <div class="col-md-8">
                <div class="dashboard-card">
                    <h5 class="fw-bold mb-3">
                        <i class="fas fa-chart-bar me-2"></i>Grafik Penjualan 7 Hari Terakhir
                    </h5>
                    <div class="chart-container">
                        <canvas id="transactionChart"></canvas>
                    </div>
                    <div class="row mt-3">
                        <div class="col-4 text-center">
                            <small class="text-muted">Rata-rata Harian</small>
                            <h6 class="fw-bold"><?php echo formatRupiah($rata_rata_harian); ?></h6>
                        </div>
                        <div class="col-4 text-center">
                            <small class="text-muted">Total Transaksi</small>
                            <h6 class="fw-bold"><?php echo array_sum($transaksi_data); ?></h6>
                        </div>
                        <div class="col-4 text-center">
                            <small class="text-muted">Nilai Inventory</small>
                            <h6 class="fw-bold"><?php echo formatRupiah($nilai_inventory['nilai_inventory'] ?? 0); ?></h6>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Stok Kritis -->
            <div class="col-md-4">
                <div class="dashboard-card">
                    <h5 class="fw-bold mb-3">
                        <i class="fas fa-exclamation-triangle me-2 text-danger"></i>Stok Kritis
                    </h5>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover">
                            <thead>
                                <tr>
                                    <th>Produk</th>
                                    <th>Stok</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if(mysqli_num_rows($query_produk_kritis) > 0): ?>
                                    <?php while($produk = mysqli_fetch_assoc($query_produk_kritis)): ?>
                                    <tr>
                                        <td title="<?php echo htmlspecialchars($produk['nama_produk']); ?>">
                                            <?php echo strlen($produk['nama_produk']) > 15 ? substr($produk['nama_produk'], 0, 15) . '...' : $produk['nama_produk']; ?>
                                        </td>
                                        <td><?php echo $produk['stok']; ?> <?php echo $produk['satuan']; ?></td>
                                        <td>
                                            <?php 
                                            $badge_class = 'secondary';
                                            if ($produk['status_stok'] == 'Kritis') $badge_class = 'danger';
                                            elseif ($produk['status_stok'] == 'Menipis') $badge_class = 'warning';
                                            elseif ($produk['status_stok'] == 'Habis') $badge_class = 'dark';
                                            ?>
                                            <span class="badge bg-<?php echo $badge_class; ?> status-badge"><?php echo $produk['status_stok']; ?></span>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="3" class="text-center text-muted py-3">
                                            <i class="fas fa-check-circle me-1"></i> Tidak ada stok kritis
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Menu Utama Manajer -->
        <div class="row mb-4">
            <!-- Laporan Penjualan -->
            <div class="col-md-4 mb-3">
                <div class="dashboard-card">
                    <div class="card-icon text-success">
                        <i class="fas fa-file-invoice-dollar"></i>
                    </div>
                    <h5 class="fw-bold">Laporan Penjualan</h5>
                    <p class="text-muted small">Analisis penjualan harian, mingguan, bulanan</p>
                    <div class="mt-3">
                        <a href="ui/laporan/laporan.php" class="btn btn-success btn-dashboard mb-2 w-100">
                            <i class="fas fa-calendar-day me-1"></i> Harian dan Bulanan
                        </a>
                    </div>
                </div>
            </div>
            
            <!-- Laporan Stok -->
            <div class="col-md-4 mb-3">
                <div class="dashboard-card">
                    <div class="card-icon text-primary">
                        <i class="fas fa-clipboard-list"></i>
                    </div>
                    <h5 class="fw-bold">Laporan Stok</h5>
                    <p class="text-muted small">Lengkap dengan stok opname & nilai inventory</p>
                    <div class="mt-3">
                        <a href="ui/laporanstok/laporanstok.php" class="btn btn-primary btn-dashboard mb-2 w-100">
                            <i class="fas fa-boxes me-1"></i> Detail Stok
                        </a>
                    </div>
                </div>
            </div>
        
        <!-- Informasi Tambahan -->
        <div class="row mb-4">
            <div class="col-md-6">
                <div class="dashboard-card">
                    <h5 class="fw-bold mb-3">
                        <i class="fas fa-info-circle me-2 text-info"></i>Informasi Hari Ini
                    </h5>
                    <div class="row">
                        <div class="col-6">
                            <div class="text-center p-3 border rounded">
                                <h6 class="text-muted">Transaksi</h6>
                                <h3 class="fw-bold text-primary"><?php echo $hari_ini['transaksi_hari_ini'] ?? 0; ?></h3>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="text-center p-3 border rounded">
                                <h6 class="text-muted">Penjualan</h6>
                                <h5 class="fw-bold text-success"><?php echo formatRupiah($hari_ini['penjualan_hari_ini'] ?? 0); ?></h5>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6">
                <div class="dashboard-card">
                    <h5 class="fw-bold mb-3">
                        <i class="fas fa-trophy me-2 text-warning"></i>Produk Terlaris Bulan Ini
                    </h5>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <tbody>
                                <?php if(mysqli_num_rows($query_terlaris) > 0): ?>
                                    <?php while($terlaris = mysqli_fetch_assoc($query_terlaris)): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($terlaris['nama_produk']); ?></td>
                                        <td class="text-end fw-bold"><?php echo $terlaris['total_terjual']; ?> unit</td>
                                        <td class="text-end text-success"><?php echo formatRupiah($terlaris['total_penjualan']); ?></td>
                                    </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="3" class="text-center text-muted py-3">
                                            Belum ada data penjualan bulan ini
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

    <!-- Footer -->
    <footer class="mt-4 py-3 bg-light text-center border-top">
        <div class="container">
            <p class="mb-0 text-muted">
                &copy; <?php echo date('Y'); ?> Dashboard Manajer - Inventory Es Krim
            </p>
            <small class="text-muted">
                <i class="fas fa-shield-alt me-1"></i>Akses Terbatas - Data Sensitif | 
                Terakhir diakses: <span id="last-access"><?php echo date('H:i:s'); ?></span>
            </small>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.3.0/dist/chart.umd.min.js"></script>
    
    <script>
        // Tanggal Real-time
        function updateRealTimeDate() {
            const now = new Date();
            const days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
            const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
            
            const dayName = days[now.getDay()];
            const date = now.getDate();
            const monthName = months[now.getMonth()];
            const year = now.getFullYear();
            
            document.getElementById('live-date-text').textContent = `${dayName}, ${date} ${monthName} ${year}`;
            document.getElementById('last-access').textContent = now.toLocaleTimeString('id-ID');
        }
        setInterval(updateRealTimeDate, 60000);
        updateRealTimeDate();

        // Grafik Transaksi dengan Data Real
        const ctx = document.getElementById('transactionChart').getContext('2d');
        const transactionChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode($labels); ?>,
                datasets: [{
                    label: 'Penjualan (Rp)',
                    data: <?php echo json_encode($penjualan_data); ?>,
                    borderColor: '#4e73df',
                    backgroundColor: 'rgba(78, 115, 223, 0.1)',
                    borderWidth: 2,
                    fill: true,
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                let label = 'Penjualan: ';
                                if (context.parsed.y !== null) {
                                    label += 'Rp ' + context.parsed.y.toLocaleString('id-ID');
                                }
                                return label;
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                if (value >= 1000000) {
                                    return 'Rp' + (value/1000000).toFixed(1) + 'M';
                                } else if (value >= 1000) {
                                    return 'Rp' + (value/1000).toFixed(0) + 'K';
                                }
                                return 'Rp' + value;
                            }
                        }
                    }
                }
            }
        });
    </script>
</body>
</html>