<?php
session_start();
include '../koneksi.php';

// Cek login dan role
if (!isset($_SESSION['username'])){
    header("location:../index.php");
    exit();
}

// Cek role admin
if ($_SESSION['role'] != 'admin' && $_SESSION['role'] != 'manajer') {
    header("location:../index.php");
    exit();
}

// Hitung data statistik dari database
$total_stok_query = mysqli_query($koneksi, "SELECT SUM(stok) as total_stok FROM produk");
$total_stok_result = mysqli_fetch_assoc($total_stok_query);
$total_stok = $total_stok_result['total_stok'] ?? 0;

$stok_menipis_query = mysqli_query($koneksi, "SELECT COUNT(*) as total FROM produk WHERE stok <= stok_min");
$stok_menipis_result = mysqli_fetch_assoc($stok_menipis_query);
$stok_menipis = $stok_menipis_result['total'] ?? 0;

// Hitung total user
$total_user_query = mysqli_query($koneksi, "SELECT COUNT(*) as total FROM users");
$total_user_result = mysqli_fetch_assoc($total_user_query);
$total_user = $total_user_result['total'] ?? 0;

// Hitung user berdasarkan role
$user_by_role = [];
$roles_query = mysqli_query($koneksi, "SELECT role, COUNT(*) as jumlah FROM users GROUP BY role");
while ($role_row = mysqli_fetch_assoc($roles_query)) {
    $user_by_role[$role_row['role']] = $role_row['jumlah'];
}

// Hitung stok kritis (stok = 0)
$stok_kosong_query = mysqli_query($koneksi, "SELECT COUNT(*) as total FROM produk WHERE stok = 0");
$stok_kosong_result = mysqli_fetch_assoc($stok_kosong_query);
$stok_kosong = $stok_kosong_result['total'] ?? 0;
?>

<!DOCTYPE html>
<html>
<head>
    <title>Dashboard Admin | Inventory Es Krim</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { 
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
        }
        .dashboard-card { 
            background: #fff; 
            padding: 30px; 
            border-radius: 15px; 
            box-shadow: 0 10px 20px rgba(0,0,0,0.1); 
            text-align: center;
            transition: all 0.3s ease;
            height: 100%;
            border: 1px solid #e1e5eb;
        }
        .dashboard-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 15px 30px rgba(0,0,0,0.15);
        }
        .navbar { 
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        .card-icon { 
            font-size: 3.5rem; 
            margin-bottom: 20px;
            display: inline-block;
            padding: 20px;
            border-radius: 50%;
            background: rgba(0,0,0,0.05);
        }
        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 8px 20px rgba(0,0,0,0.08);
            margin-bottom: 20px;
            text-align: center;
            height: 100%;
            border-top: 4px solid transparent;
            transition: all 0.3s ease;
        }
        .stat-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 12px 25px rgba(0,0,0,0.12);
        }
        .stat-card.total-stok {
            border-top-color: #4e73df;
        }
        .stat-card.stok-menipis {
            border-top-color: #f6c23e;
        }
        .stat-card.stok-kosong {
            border-top-color: #e74a3b;
        }
        .stat-card.total-user {
            border-top-color: #36b9cc;
        }
        .welcome-section {
            background: white;
            padding: 30px;
            border-radius: 15px;
            margin-bottom: 30px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .btn-dashboard {
            padding: 12px 25px;
            font-weight: 600;
            border-radius: 10px;
            border: none;
            transition: all 0.3s;
        }
        .btn-dashboard:hover {
            transform: scale(1.05);
        }
        .stat-icon {
            font-size: 2.5rem;
            margin-bottom: 15px;
            display: inline-block;
            padding: 15px;
            border-radius: 50%;
            background: rgba(0,0,0,0.05);
        }
        .stat-number {
            font-size: 2.2rem;
            font-weight: 700;
            margin: 10px 0;
        }
        .stat-label {
            font-size: 1rem;
            color: #6c757d;
            margin-bottom: 5px;
        }
        .stat-detail {
            font-size: 0.85rem;
            color: #858796;
        }
    </style>
</head>
<body>
    <!-- Navigation Bar -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand fw-bold" href="#">
                <i class="fas fa-ice-cream me-2"></i>INVENTORY ES KRIM
            </a>
            <div class="d-flex align-items-center">
                <div class="me-4 text-light">
                    <i class="fas fa-user-circle me-1"></i>
                    <span class="fw-bold"><?php echo $_SESSION['nama']; ?></span>
                    <small class="d-block"><?php echo ucfirst($_SESSION['role']); ?></small>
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
                    <h2 class="text-primary fw-bold">
                        <i class="fas fa-tachometer-alt me-2"></i>Dashboard Admin
                    </h2>
                    <p class="text-muted mb-0">
                        Selamat datang di sistem manajemen inventory es krim & frozen food
                    </p>
                </div>
                <div class="col-md-4 text-end">
                    <div class="badge bg-success fs-6 p-2">
                        <i class="fas fa-calendar-alt me-1"></i>
                        <?php echo date('d F Y'); ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Stats Row -->
        <div class="row mb-4">
            <!-- Total Stok -->
            <div class="col-md-3 mb-3">
                <div class="stat-card total-stok">
                    <div class="text-primary">
                        <i class="fas fa-boxes stat-icon"></i>
                    </div>
                    <div class="stat-number"><?php echo number_format($total_stok); ?></div>
                    <div class="stat-label">Total Stok</div>
                    <div class="stat-detail">
                        <i class="fas fa-cubes me-1"></i>Seluruh produk
                    </div>
                </div>
            </div>
            
            <!-- Stok Menipis -->
            <div class="col-md-3 mb-3">
                <div class="stat-card stok-menipis">
                    <div class="text-warning">
                        <i class="fas fa-exclamation-triangle stat-icon"></i>
                    </div>
                    <div class="stat-number"><?php echo $stok_menipis; ?></div>
                    <div class="stat-label">Stok Menipis</div>
                    <div class="stat-detail">
                        <i class="fas fa-bell text-danger me-1"></i>Perlu restock
                    </div>
                </div>
            </div>
            
            <!-- Stok Kosong -->
            <div class="col-md-3 mb-3">
                <div class="stat-card stok-kosong">
                    <div class="text-danger">
                        <i class="fas fa-times-circle stat-icon"></i>
                    </div>
                    <div class="stat-number"><?php echo $stok_kosong; ?></div>
                    <div class="stat-label">Stok Kosong</div>
                    <div class="stat-detail">
                        <i class="fas fa-ban text-danger me-1"></i>Restock segera
                    </div>
                </div>
            </div>
            
            <!-- Total User -->
            <div class="col-md-3 mb-3">
                <div class="stat-card total-user">
                    <div class="text-info">
                        <i class="fas fa-users stat-icon"></i>
                    </div>
                    <div class="stat-number"><?php echo $total_user; ?></div>
                    <div class="stat-label">Total User</div>
                    <div class="stat-detail">
                        <?php 
                        $role_info = [];
                        foreach ($user_by_role as $role => $jumlah) {
                            $role_info[] = "$jumlah " . ucfirst($role);
                        }
                        echo implode(', ', $role_info);
                        ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Dashboard Cards -->
        <div class="row">
            <!-- Kelola Produk -->
            <div class="col-md-4 mb-4">
                <div class="dashboard-card">
                    <div class="card-icon text-primary">
                        <i class="fas fa-ice-cream"></i>
                    </div>
                    <h4 class="fw-bold">Kelola Produk</h4>
                    <p class="text-muted">Tambah, edit, hapus data produk es krim dan frozen food</p>
                    <div class="mt-3">
                        <a href="ui/kelola_produk/daftarproduk.php" class="btn btn-primary btn-dashboard me-2">
                            <i class="fas fa-list me-1"></i> Daftar Produk
                        </a>
                    </div>
                </div>
            </div>
            
            <!-- Kelola Kategori -->
            <div class="col-md-4 mb-4">
                <div class="dashboard-card">
                    <div class="card-icon text-success">
                        <i class="fas fa-tags"></i>
                    </div>
                    <h4 class="fw-bold">Kelola Kategori</h4>
                    <p class="text-muted">Kelola kategori produk: cone, cup, stick, family pack, dll</p>
                    <div class="mt-3">
                        <a href="ui/kelola_kategori/daftarkategori.php" class="btn btn-success btn-dashboard me-2">
                            <i class="fas fa-layer-group me-1"></i> Daftar Kategori
                        </a>
                    </div>
                </div>
            </div>
            
            <!-- Kelola User -->
            <div class="col-md-4 mb-4">
                <div class="dashboard-card">
                    <div class="card-icon text-danger">
                        <i class="fas fa-users-cog"></i>
                    </div>
                    <h4 class="fw-bold">Kelola User</h4>
                    <p class="text-muted">Manajemen user admin, staff, manajer</p>
                    <div class="mt-3">
                        <a href="ui/kelola_user/daftaruser.php" class="btn btn-danger btn-dashboard me-2">
                            <i class="fas fa-user-friends me-1"></i> Daftar User
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Footer -->
        <footer class="mt-5 py-3 bg-light text-center rounded">
            <div class="container">
                <p class="mb-0 text-muted">
                    &copy; <?php echo date('Y'); ?> Inventory Es Krim - Sistem Manajemen Stok Frozen Food
                </p>
                <small class="text-muted">v1.0.0 | Last login: <?php echo date('H:i:s'); ?></small>
            </div>
        </footer>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto refresh setiap 5 menit
        setTimeout(function() {
            window.location.reload(1);
        }, 300000); // 5 menit
    </script>
</body>
</html>