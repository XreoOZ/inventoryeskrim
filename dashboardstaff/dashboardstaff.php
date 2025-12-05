<?php
session_start();
include '../koneksi.php';

// Cek login dan role staff
if (!isset($_SESSION['username']) || $_SESSION['role'] != 'staff') {
    header("location:../index.php");
    exit();
}

// ============ AMBIL DATA REAL DARI DATABASE ============

// 1. Total Stok semua produk
$query_total_stok = mysqli_query($koneksi, "SELECT SUM(stok) as total_stok FROM produk");
$total_stok_data = mysqli_fetch_assoc($query_total_stok);
$total_stok = $total_stok_data['total_stok'] ?? 0;

// 2. Stok menipis (stok <= stok_minimal)
$query_stok_menipis = mysqli_query($koneksi, "
    SELECT COUNT(*) as jumlah 
    FROM produk 
    WHERE stok <= stok_min AND stok > 0
");
$stok_menipis_data = mysqli_fetch_assoc($query_stok_menipis);
$stok_menipis = $stok_menipis_data['jumlah'] ?? 0;

// 3. Stok habis (stok = 0)
$query_stok_habis = mysqli_query($koneksi, "
    SELECT COUNT(*) as jumlah 
    FROM produk 
    WHERE stok = 0
");
$stok_habis_data = mysqli_fetch_assoc($query_stok_habis);
$stok_habis = $stok_habis_data['jumlah'] ?? 0;

// 4. Total produk berbeda
$query_total_produk = mysqli_query($koneksi, "SELECT COUNT(*) as jumlah FROM produk");
$total_produk_data = mysqli_fetch_assoc($query_total_produk);
$total_produk = $total_produk_data['jumlah'] ?? 0;

// 5. Nilai total inventory (stok * harga_beli)
$query_nilai_inventory = mysqli_query($koneksi, "
    SELECT SUM(stok * harga_beli) as total_nilai 
    FROM produk 
");
$nilai_inventory_data = mysqli_fetch_assoc($query_nilai_inventory);
$total_nilai = $nilai_inventory_data['total_nilai'] ?? 0;

// 6. Kategori yang berbeda
$query_kategori = mysqli_query($koneksi, "SELECT COUNT(DISTINCT kategori) as jumlah FROM produk");
$kategori_data = mysqli_fetch_assoc($query_kategori);
$total_kategori = $kategori_data['jumlah'] ?? 0;

// 7. Produk dengan stok menipis (detail untuk peringatan)
$query_detail_menipis = mysqli_query($koneksi, "
    SELECT nama_produk, stok, stok_min, satuan 
    FROM produk 
    WHERE stok <= stok_min AND stok > 0 
    ORDER BY stok ASC 
    LIMIT 5
");

// 8. Produk dengan stok habis (detail)
$query_detail_habis = mysqli_query($koneksi, "
    SELECT nama_produk, satuan 
    FROM produk 
    WHERE stok = 0 
    ORDER BY nama_produk 
    LIMIT 5
");

// 9. Kategori dengan produk terbanyak (ganti transaksi)
$query_kategori_populer = mysqli_query($koneksi, "
    SELECT kategori, COUNT(*) as jumlah_produk, SUM(stok) as total_stok
    FROM produk 
    GROUP BY kategori 
    ORDER BY jumlah_produk DESC 
    LIMIT 3
");

// 10. Produk dengan stok terbanyak
$query_stok_terbanyak = mysqli_query($koneksi, "
    SELECT nama_produk, stok, satuan 
    FROM produk 
    ORDER BY stok DESC 
    LIMIT 3
");

// Format angka
function formatRupiah($angka) {
    return 'Rp ' . number_format($angka, 0, ',', '.');
}

function formatAngka($angka) {
    return number_format($angka, 0, ',', '.');
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Dashboard Staff | Inventory Es Krim</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { 
            background: linear-gradient(135deg, #e3f2fd 0%, #f3e5f5 100%);
            min-height: 100vh;
        }
        .dashboard-card { 
            background: #fff; 
            padding: 25px; 
            border-radius: 12px; 
            box-shadow: 0 5px 15px rgba(0,0,0,0.08); 
            text-align: center;
            transition: all 0.3s ease;
            height: 100%;
            border: 1px solid #e1e5eb;
        }
        .dashboard-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0,0,0,0.12);
        }
        .navbar { 
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        .card-icon { 
            font-size: 2.8rem; 
            margin-bottom: 15px;
            display: inline-block;
            padding: 15px;
            border-radius: 50%;
            background: rgba(0,0,0,0.03);
        }
        .stat-card {
            background: white;
            padding: 18px;
            border-radius: 10px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.06);
            margin-bottom: 15px;
            height: 100%;
        }
        .welcome-section {
            background: white;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .btn-dashboard {
            padding: 10px 20px;
            font-weight: 500;
            border-radius: 8px;
            border: none;
            transition: all 0.3s;
            margin: 5px;
        }
        .btn-dashboard:hover {
            transform: scale(1.05);
        }
        .alert-card {
            border-left: 5px solid #dc3545;
            background: #fff5f5;
        }
        .expiring-card {
            border-left: 5px solid #ffc107;
            background: #fffcf5;
        }
        #live-clock {
            font-family: 'Courier New', monospace;
            font-weight: bold;
            background: rgba(255,255,255,0.2);
            padding: 5px 12px;
            border-radius: 6px;
            border: 1px solid rgba(255,255,255,0.3);
            font-size: 0.9rem;
        }
        .badge-stats {
            font-size: 0.85rem;
            padding: 3px 8px;
            margin-left: 5px;
        }
        .mini-stat {
            font-size: 1.8rem;
            font-weight: bold;
            margin-bottom: 5px;
        }
        .info-box {
            background: #f8f9fa;
            padding: 10px;
            border-radius: 8px;
            margin-bottom: 10px;
            border-left: 4px solid #6c757d;
        }
        .info-box-primary {
            border-left-color: #007bff;
            background: #e7f3ff;
        }
        .info-box-success {
            border-left-color: #28a745;
            background: #e7f7ed;
        }
        .info-box-warning {
            border-left-color: #ffc107;
            background: #fff8e6;
        }
    </style>
</head>
<body>
    <!-- Navigation Bar -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand fw-bold" href="#">
                <i class="fas fa-ice-cream me-2"></i>INVENTORY ES KRIM - STAFF
            </a>
            <div class="d-flex align-items-center">
                <!-- JAM REAL-TIME DISINI -->
                <div id="live-clock" class="text-light me-3">
                    <i class="fas fa-clock me-1"></i>
                    <span id="live-time"><?php echo date('H:i:s'); ?></span>
                </div>
                
                <div class="me-4 text-light">
                    <i class="fas fa-user-circle me-1"></i>
                    <span class="fw-bold"><?php echo $_SESSION['nama']; ?></span>
                    <small class="d-block">Staff Gudang</small>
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
            <div class="row">
                <div class="col-md-8">
                    <h2 class="text-success fw-bold">
                        <i class="fas fa-tachometer-alt me-2"></i>Dashboard Staff Gudang
                    </h2>
                    <p class="text-muted mb-0">
                        Selamat bekerja! Kelola stok es krim & frozen food dengan baik
                    </p>
                </div>
                <div class="col-md-4 text-end">
                    <div class="badge bg-primary fs-6 p-2" id="live-date">
                        <i class="fas fa-calendar-alt me-1"></i>
                        <?php echo date('d F Y'); ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Stats Row - Dashboard Ringkas -->
        <div class="row mb-4">
            <!-- Total Stok -->
            <div class="col-md-3">
                <div class="stat-card text-center">
                    <div class="text-primary mb-2">
                        <i class="fas fa-box fa-2x"></i>
                    </div>
                    <h4 class="fw-bold"><?php echo formatAngka($total_stok); ?></h4>
                    <p class="text-muted mb-1">Total Stok</p>
                    <small class="text-primary">
                        <?php echo $total_produk; ?> produk
                        <span class="badge bg-primary badge-stats"><?php echo $total_kategori; ?> kategori</span>
                    </small>
                </div>
            </div>
            
            <!-- Stok Menipis -->
            <div class="col-md-3">
                <div class="stat-card text-center <?php echo ($stok_menipis > 0) ? 'alert-card' : ''; ?>">
                    <div class="<?php echo ($stok_menipis > 0) ? 'text-danger' : 'text-warning'; ?> mb-2">
                        <i class="fas fa-exclamation-circle fa-2x"></i>
                    </div>
                    <h4 class="fw-bold"><?php echo $stok_menipis; ?></h4>
                    <p class="text-muted mb-1">Stok Menipis</p>
                    <small class="<?php echo ($stok_menipis > 0) ? 'text-danger' : 'text-muted'; ?>">
                        <i class="fas fa-bell"></i> 
                        <?php echo ($stok_menipis > 0) ? 'Perlu restock' : 'Aman'; ?>
                    </small>
                </div>
            </div>
            
            <!-- Stok Habis -->
            <div class="col-md-3">
                <div class="stat-card text-center <?php echo ($stok_habis > 0) ? 'expiring-card' : ''; ?>">
                    <div class="<?php echo ($stok_habis > 0) ? 'text-warning' : 'text-success'; ?> mb-2">
                        <i class="fas fa-times-circle fa-2x"></i>
                    </div>
                    <h4 class="fw-bold"><?php echo $stok_habis; ?></h4>
                    <p class="text-muted mb-1">Stok Habis</p>
                    <small class="<?php echo ($stok_habis > 0) ? 'text-warning' : 'text-success'; ?>">
                        <?php echo ($stok_habis > 0) ? '<i class="fas fa-bell"></i> Stok kosong' : '<i class="fas fa-check"></i> Semua tersedia'; ?>
                    </small>
                </div>
            </div>
            
            <!-- Nilai Inventory -->
            <div class="col-md-3">
                <div class="stat-card text-center">
                    <div class="text-success mb-2">
                        <i class="fas fa-money-bill-wave fa-2x"></i>
                    </div>
                    <h5 class="fw-bold"><?php echo formatRupiah($total_nilai); ?></h5>
                    <p class="text-muted mb-1">Nilai Inventory</p>
                    <small class="text-success">
                        Rata: <?php echo ($total_produk > 0) ? formatRupiah($total_nilai / $total_produk) : 'Rp 0'; ?>
                    </small>
                </div>
            </div>
        </div>

        <!-- Info Box -->
        <div class="row mb-4">
            <div class="col-md-4">
                <div class="info-box info-box-primary">
                    <h6><i class="fas fa-tags me-2"></i>Kategori dengan Produk Terbanyak</h6>
                    <?php 
                    mysqli_data_seek($query_kategori_populer, 0);
                    if (mysqli_num_rows($query_kategori_populer) > 0): 
                        while($row = mysqli_fetch_assoc($query_kategori_populer)): 
                    ?>
                        <div class="d-flex justify-content-between">
                            <span><?php echo htmlspecialchars($row['kategori']); ?></span>
                            <span class="badge bg-primary"><?php echo $row['jumlah_produk']; ?> produk</span>
                        </div>
                    <?php 
                        endwhile; 
                    else: 
                    ?>
                        <p class="mb-0">Tidak ada data kategori</p>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="col-md-4">
                <div class="info-box info-box-success">
                    <h6><i class="fas fa-boxes me-2"></i>Produk dengan Stok Terbanyak</h6>
                    <?php 
                    if (mysqli_num_rows($query_stok_terbanyak) > 0): 
                        while($row = mysqli_fetch_assoc($query_stok_terbanyak)): 
                    ?>
                        <div class="d-flex justify-content-between">
                            <span><?php echo htmlspecialchars($row['nama_produk']); ?></span>
                            <span class="badge bg-success"><?php echo $row['stok']; ?> <?php echo htmlspecialchars($row['satuan']); ?></span>
                        </div>
                    <?php 
                        endwhile; 
                    else: 
                    ?>
                        <p class="mb-0">Tidak ada data produk</p>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="col-md-4">
                <div class="info-box info-box-warning">
                    <h6><i class="fas fa-chart-pie me-2"></i>Statistik Singkat</h6>
                    <div class="d-flex justify-content-between">
                        <span>Stok Rata-rata per Produk:</span>
                        <span class="badge bg-warning"><?php echo ($total_produk > 0) ? formatAngka($total_stok / $total_produk) : '0'; ?></span>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span>Persentase Stok Aman:</span>
                        <span class="badge bg-success"><?php echo ($total_produk > 0) ? round((($total_produk - $stok_menipis - $stok_habis) / $total_produk) * 100, 1) : '0'; ?>%</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Peringatan Stok -->
        <div class="row mb-4">
            <!-- Stok Menipis -->
            <div class="col-md-6">
                <div class="alert <?php echo ($stok_menipis > 0) ? 'alert-danger' : 'alert-success'; ?>">
                    <h5>
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <?php echo ($stok_menipis > 0) ? 'Peringatan Stok Menipis' : 'Status Stok Aman'; ?>
                    </h5>
                    <?php if ($stok_menipis > 0): ?>
                        <ul class="mb-0">
                            <?php 
                            mysqli_data_seek($query_detail_menipis, 0);
                            while($row = mysqli_fetch_assoc($query_detail_menipis)): 
                            ?>
                                <li>
                                    <?php echo htmlspecialchars($row['nama_produk']); ?> - 
                                    <?php echo $row['stok']; ?> <?php echo htmlspecialchars($row['satuan']); ?> tersisa 
                                    <small class="text-danger">(min: <?php echo $row['stok_min']; ?>)</small>
                                </li>
                            <?php endwhile; ?>
                        </ul>
                    <?php else: ?>
                        <p class="mb-0">Tidak ada stok yang menipis saat ini.</p>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Stok Habis -->
            <div class="col-md-6">
                <div class="alert <?php echo ($stok_habis > 0) ? 'alert-warning' : 'alert-info'; ?>">
                    <h5>
                        <i class="fas fa-times-circle me-2"></i>
                        <?php echo ($stok_habis > 0) ? 'Produk Stok Habis' : 'Semua Stok Tersedia'; ?>
                    </h5>
                    <?php if ($stok_habis > 0): ?>
                        <ul class="mb-0">
                            <?php 
                            mysqli_data_seek($query_detail_habis, 0);
                            while($row = mysqli_fetch_assoc($query_detail_habis)): 
                            ?>
                                <li>
                                    <?php echo htmlspecialchars($row['nama_produk']); ?> 
                                    <span class="badge bg-warning">HABIS</span>
                                </li>
                            <?php endwhile; ?>
                            <?php if ($stok_habis > 5): ?>
                                <li class="text-muted">... dan <?php echo ($stok_habis - 5); ?> produk lainnya</li>
                            <?php endif; ?>
                        </ul>
                    <?php else: ?>
                        <p class="mb-0">Semua produk memiliki stok yang tersedia.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Ringkasan Kategori -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header bg-light">
                        <h5 class="mb-0"><i class="fas fa-tags me-2"></i>Ringkasan per Kategori</h5>
                    </div>
                    <div class="card-body">
                        <?php 
                        // Query ulang untuk ringkasan kategori
                        $query_summary_kategori = mysqli_query($koneksi, "
                            SELECT kategori, COUNT(*) as jumlah_produk, SUM(stok) as total_stok
                            FROM produk 
                            GROUP BY kategori 
                            ORDER BY total_stok DESC
                        ");
                        
                        if (mysqli_num_rows($query_summary_kategori) > 0): 
                        ?>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead>
                                    <tr>
                                        <th>Kategori</th>
                                        <th>Jumlah Produk</th>
                                        <th>Total Stok</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    while($row = mysqli_fetch_assoc($query_summary_kategori)): 
                                        // Query untuk cek stok menipis di kategori ini
                                        $kategori_name = $row['kategori'];
                                        $query_menipis_kategori = mysqli_query($koneksi, "
                                            SELECT COUNT(*) as menipis 
                                            FROM produk 
                                            WHERE kategori = '$kategori_name' 
                                            AND stok <= stok_min AND stok > 0
                                        ");
                                        $menipis_data = mysqli_fetch_assoc($query_menipis_kategori);
                                        $jumlah_menipis = $menipis_data['menipis'] ?? 0;
                                        
                                        $status_class = ($jumlah_menipis > 0) ? 'warning' : 'success';
                                        $status_text = ($jumlah_menipis > 0) ? "$jumlah_menipis menipis" : 'Aman';
                                    ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($row['kategori']); ?></strong>
                                        </td>
                                        <td>
                                            <span class="badge bg-info"><?php echo $row['jumlah_produk']; ?> produk</span>
                                        </td>
                                        <td>
                                            <?php echo formatAngka($row['total_stok']); ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-<?php echo $status_class; ?>">
                                                <?php echo $status_text; ?>
                                            </span>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php else: ?>
                        <p class="text-center text-muted">Belum ada data kategori.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Menu Utama Staff -->
        <div class="row">
            <!-- Stok Masuk/Keluar -->
            <div class="col-md-4 mb-4">
                <div class="dashboard-card">
                    <div class="card-icon text-success">
                        <i class="fas fa-arrow-down"></i>
                    </div>
                    <h5 class="fw-bold">Stok Masuk/Keluar</h5>
                    <p class="text-muted small">Catat barang baru dari pembelian dari supplier dan penjualan kepada pelanggan</p>
                    <div class="mt-2">
                        <a href="ui/stok_masuk_keluar/stok.php" class="btn btn-success btn-dashboard">
                            <i class="fas fa-plus-circle me-1"></i> Input Stok Masuk dan Keluar
                        </a>
                    </div>
                </div>
            </div>

            <!-- Histori Transaksi -->
            <div class="col-md-4 mb-4">
                <div class="dashboard-card">
                    <div class="card-icon text-info">
                        <i class="fas fa-history"></i>
                    </div>
                    <h5 class="fw-bold">Riwayat Transaksi</h5>
                    <p class="text-muted small">Lihat riwayat stok masuk & keluar</p>
                    <div class="mt-2">
                        <a href="ui/histori_transaksi/riwayat.php" class="btn btn-info btn-dashboard">
                            <i class="fas fa-list me-1"></i> Lihat Riwayat
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer class="mt-4 py-3 bg-light text-center">
        <div class="container">
            <p class="mb-0 text-muted">
                &copy; <span id="current-year"><?php echo date('Y'); ?></span> Staff Area - Inventory Es Krim
            </p>
            <small class="text-muted">
                Shift: 08:00-16:00 | 
                Login: <span id="login-time"><?php echo date('H:i:s'); ?></span> | 
                Durasi: <span id="session-duration">00:00:00</span>
            </small>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // FUNGSI REAL-TIME
        function updateRealTime() {
            const now = new Date();
            
            // Format waktu: HH:MM:SS
            const hours = now.getHours().toString().padStart(2, '0');
            const minutes = now.getMinutes().toString().padStart(2, '0');
            const seconds = now.getSeconds().toString().padStart(2, '0');
            const timeString = `${hours}:${minutes}:${seconds}`;
            
            // Format tanggal: Day, DD Month YYYY
            const days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
            const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 
                          'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
            
            const dayName = days[now.getDay()];
            const date = now.getDate();
            const monthName = months[now.getMonth()];
            const year = now.getFullYear();
            const dateString = `${dayName}, ${date} ${monthName} ${year}`;
            
            // Update elemen HTML
            document.getElementById('live-time').textContent = timeString;
            document.getElementById('live-date').innerHTML = `<i class="fas fa-calendar-alt me-1"></i>${dateString}`;
            document.getElementById('current-year').textContent = year;
            
            // Hitung durasi session
            updateSessionDuration(now);
        }
        
        function updateSessionDuration(currentTime) {
            const loginTime = document.getElementById('login-time').textContent;
            const [loginH, loginM, loginS] = loginTime.split(':').map(Number);
            
            const loginDate = new Date();
            loginDate.setHours(loginH, loginM, loginS);
            
            const diffSeconds = Math.floor((currentTime - loginDate) / 1000);
            const hours = Math.floor(diffSeconds / 3600).toString().padStart(2, '0');
            const minutes = Math.floor((diffSeconds % 3600) / 60).toString().padStart(2, '0');
            const seconds = (diffSeconds % 60).toString().padStart(2, '0');
            
            document.getElementById('session-duration').textContent = `${hours}:${minutes}:${seconds}`;
        }
        
        // Update setiap detik
        setInterval(updateRealTime, 1000);
        updateRealTime(); // Jalankan pertama kali
        
        // Alert untuk stok menipis (opsional)
        <?php if ($stok_menipis > 0): ?>
        document.addEventListener('DOMContentLoaded', function() {
            setTimeout(function() {
                alert("Peringatan: Ada <?php echo $stok_menipis; ?> produk dengan stok menipis yang perlu direstock!");
            }, 1000);
        });
        <?php endif; ?>
    </script>
</body>
</html>