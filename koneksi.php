<?php
$koneksi = mysqli_connect("localhost", "root", "", "inventory_eskrim");

if (!$koneksi) {
    die("Koneksi gagal: " . mysqli_connect_error());
}
?>