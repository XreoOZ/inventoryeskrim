<?php
session_start();
include "koneksi.php";

if (isset($_POST['login'])) {
    $username = mysqli_real_escape_string($koneksi, $_POST['username']);
    $password = $_POST['password'];
    
    $query = mysqli_query($koneksi, "SELECT * FROM users WHERE username='$username'");
    
    if(mysqli_num_rows($query) > 0) {
        $user = mysqli_fetch_assoc($query);
        
        // Debug: tampilkan data user
        // echo "<pre>"; print_r($user); echo "</pre>";
        
        if(password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['nama'] = $user['nama'];
            
            // Debug: cek session
            // echo "Role: " . $_SESSION['role'];
            
            // Redirect berdasarkan role
            if ($user['role'] == 'admin') {
                header("Location: dashboardadmin/dashboardadmin.php");
                exit;
            } 
            elseif ($user['role'] == 'staff') {
                header("Location: dashboardstaff/dashboardstaff.php");
                exit;
            } 
            elseif ($user['role'] == 'manajer') {
                header("Location: dashboardmanajer/dashboardmanajer.php");
                exit;
            }
            else {
                // Default fallback
                header("Location: dashboard.php");
                exit;
            }
        } else {
            echo "<script>alert('Password salah!');window.location='index.php';</script>";
        }
    } else {
        echo "<script>alert('Username tidak ditemukan!');window.location='index.php';</script>";
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Login</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
</head>
<body>
<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-md-4">
            <h3 class="text-center">Login Inventory Es Krim</h3>
            <form method="POST">
                <input type="text" name="username" class="form-control mb-3" placeholder="Username" required>
                <input type="password" name="password" class="form-control mb-3" placeholder="Password" required>
                <button name="login" class="btn btn-primary w-100">Login</button>
                <p class="mt-3">Belum punya akun? <a href="register.php">Register</a></p>
            </form>
        </div>
    </div>
</div>
</body>
</html>