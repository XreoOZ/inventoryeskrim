-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Waktu pembuatan: 05 Des 2025 pada 19.08
-- Versi server: 10.4.32-MariaDB
-- Versi PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `inventory_eskrim`
--

-- --------------------------------------------------------

--
-- Struktur dari tabel `kategori`
--

CREATE TABLE `kategori` (
  `nama_kategori` varchar(50) NOT NULL,
  `deskripsi` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `kategori`
--

INSERT INTO `kategori` (`nama_kategori`, `deskripsi`) VALUES
('Bahan Baku', 'Bahan-bahan dasar\r\n'),
('Bahan Jadi', 'Bahan yang telah diproses\r\n'),
('Kemasan', 'Kemasan barang jadi'),
('test', 'test');

-- --------------------------------------------------------

--
-- Struktur dari tabel `produk`
--

CREATE TABLE `produk` (
  `id` int(11) NOT NULL,
  `sku` varchar(50) NOT NULL,
  `nama_produk` varchar(200) NOT NULL,
  `kategori` varchar(100) NOT NULL,
  `harga_beli` int(11) NOT NULL,
  `harga_jual` int(11) NOT NULL,
  `stok` int(11) DEFAULT 0,
  `stok_min` int(11) DEFAULT 10,
  `satuan` varchar(20) DEFAULT 'pcs',
  `status` enum('aktif','nonaktif','habis') DEFAULT 'aktif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `produk`
--

INSERT INTO `produk` (`id`, `sku`, `nama_produk`, `kategori`, `harga_beli`, `harga_jual`, `stok`, `stok_min`, `satuan`, `status`, `created_at`) VALUES
(14, 'BB_COKLAT', 'Cokelat Bubuk', 'Bahan Baku', 10000, 0, 30, 25, 'kg', 'aktif', '2025-12-02 07:03:19'),
(15, 'BB_VANILA', 'Krim Vanilla', 'Bahan Baku', 10000, 0, 20, 25, 'liter', 'aktif', '2025-12-02 07:03:57'),
(16, 'BB_STROBERI', 'Puree Stroberi', 'Bahan Baku', 10000, 0, 50, 25, 'liter', 'aktif', '2025-12-02 07:04:29'),
(17, 'BJ_COKLAT', 'Es Krim Coklat', 'Bahan Jadi', 5000, 10000, 200, 15, 'pcs', 'aktif', '2025-12-02 07:16:47'),
(18, 'BJ_VANILLA', 'Es Krim Vanilla', 'Bahan Jadi', 5000, 10000, 125, 15, 'pcs', 'aktif', '2025-12-02 07:25:39'),
(19, 'BJ_STROBERI', 'Es Krim Stroberi', 'Bahan Jadi', 5000, 10000, 229, 15, 'pcs', 'aktif', '2025-12-02 07:26:31'),
(20, 'KM-CONE', 'Cone Wafel', 'Kemasan', 500, 0, 70, 50, 'pcs', 'aktif', '2025-12-02 07:28:59'),
(21, 'KM-CUP', 'Cup Plastik', 'Kemasan', 500, 0, 70, 50, 'pcs', 'aktif', '2025-12-02 07:29:24'),
(22, 'KM-SPOON', 'Sendok', 'Kemasan', 100, 0, 100, 50, 'pcs', 'aktif', '2025-12-02 07:33:06');

-- --------------------------------------------------------

--
-- Struktur dari tabel `transaksi`
--

CREATE TABLE `transaksi` (
  `id` int(11) NOT NULL,
  `produk_id` int(11) NOT NULL,
  `jenis` enum('masuk','keluar','mutasi') NOT NULL,
  `jumlah` int(11) NOT NULL,
  `harga` decimal(12,2) DEFAULT 0.00,
  `total` decimal(12,2) DEFAULT 0.00,
  `stok_sebelum` int(11) NOT NULL,
  `stok_setelah` int(11) NOT NULL,
  `keterangan` text DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `transaksi`
--

INSERT INTO `transaksi` (`id`, `produk_id`, `jenis`, `jumlah`, `harga`, `total`, `stok_sebelum`, `stok_setelah`, `keterangan`, `user_id`, `created_at`) VALUES
(1, 14, 'masuk', 50, 10000.00, 500000.00, 0, 50, 'pembelian', 8, '2025-12-02 07:32:11'),
(2, 14, 'masuk', 50, 10000.00, 500000.00, 0, 50, 'Pembelian', 8, '2025-12-02 08:21:22'),
(3, 20, 'masuk', 50, 500.00, 25000.00, 0, 50, 'Pembelian', 8, '2025-12-02 08:21:35'),
(4, 21, 'masuk', 50, 500.00, 25000.00, 0, 50, 'Pembelian', 8, '2025-12-02 08:21:45'),
(5, 17, 'masuk', 30, 5000.00, 150000.00, 0, 30, 'Pembelian', 8, '2025-12-02 08:22:12'),
(6, 19, 'masuk', 30, 5000.00, 150000.00, 0, 30, 'Pembelian', 8, '2025-12-02 08:22:22'),
(7, 18, 'masuk', 30, 5000.00, 150000.00, 0, 30, 'Pembelian', 8, '2025-12-02 08:22:31'),
(8, 15, 'masuk', 50, 10000.00, 500000.00, 0, 50, 'Pembelian', 8, '2025-12-02 08:22:45'),
(9, 16, 'masuk', 50, 10000.00, 500000.00, 0, 50, 'Pembelian', 8, '2025-12-02 08:22:55'),
(10, 22, 'masuk', 50, 100.00, 5000.00, 0, 50, 'Pembelian', 8, '2025-12-02 08:23:02'),
(11, 22, 'masuk', 50, 100.00, 5000.00, 50, 100, 'Pembelian', 8, '2025-12-02 08:24:57'),
(12, 21, 'masuk', 50, 500.00, 25000.00, 50, 100, 'Pembelian', 8, '2025-12-02 08:25:14'),
(13, 20, 'masuk', 50, 500.00, 25000.00, 50, 100, 'Pembelian', 8, '2025-12-02 08:25:25'),
(14, 17, 'keluar', 30, 10000.00, 300000.00, 30, 0, 'Penjualan kepada pelanggan: penjualan', 8, '2025-12-02 08:25:55'),
(15, 19, 'masuk', 30, 5000.00, 150000.00, 30, 60, 'penjualan', 8, '2025-12-02 08:26:06'),
(16, 19, 'mutasi', 30, 5000.00, 150000.00, 60, 30, 'Mutasi Keluar: salah input', 8, '2025-12-02 08:26:33'),
(17, 19, 'keluar', 30, 10000.00, 300000.00, 30, 0, 'Penjualan kepada pelanggan: penjualan', 8, '2025-12-02 08:26:43'),
(18, 18, 'keluar', 30, 10000.00, 300000.00, 30, 0, 'Penjualan kepada pelanggan: penjualan', 8, '2025-12-02 08:26:56'),
(19, 17, 'masuk', 30, 5000.00, 150000.00, 15, 45, 'pembelian', 8, '2025-12-02 20:55:04'),
(20, 19, 'masuk', 30, 5000.00, 150000.00, 15, 45, 'pembelian', 8, '2025-12-02 20:55:14'),
(21, 18, 'masuk', 30, 5000.00, 150000.00, 15, 45, 'pembelian', 8, '2025-12-02 20:55:22'),
(22, 14, 'masuk', 30, 10000.00, 300000.00, 20, 50, 'pembelian', 8, '2025-12-02 20:55:38'),
(23, 17, 'keluar', 45, 10000.00, 450000.00, 45, 0, 'Penjualan kepada pelanggan: penjualan', 8, '2025-12-02 20:55:56'),
(24, 19, 'masuk', 12, 5000.00, 60000.00, 45, 57, 'penjualan', 8, '2025-12-02 20:56:06'),
(25, 19, 'masuk', 24, 5000.00, 120000.00, 57, 81, 'penjualan', 8, '2025-12-02 20:56:19'),
(26, 19, 'mutasi', 41, 5000.00, 205000.00, 81, 40, 'Mutasi Keluar: salah input', 8, '2025-12-02 20:56:35'),
(27, 19, 'keluar', 13, 10000.00, 130000.00, 40, 27, 'Penjualan kepada pelanggan: penjualan', 8, '2025-12-02 20:56:44'),
(28, 19, 'masuk', 2, 5000.00, 10000.00, 27, 29, 'penjualan', 8, '2025-12-02 20:56:53'),
(29, 18, 'keluar', 20, 10000.00, 200000.00, 45, 25, 'Penjualan kepada pelanggan: penjualan', 8, '2025-12-02 20:57:10'),
(30, 14, 'keluar', 20, 10000.00, 200000.00, 50, 30, 'Pengeluaran untuk produksi: Produksi', 8, '2025-12-02 20:57:39'),
(31, 20, 'keluar', 30, 500.00, 15000.00, 100, 70, 'Pengeluaran untuk produksi: Produksi', 8, '2025-12-02 20:57:53'),
(32, 21, 'masuk', 30, 500.00, 15000.00, 100, 130, 'Produksi', 8, '2025-12-02 20:58:02'),
(33, 21, 'mutasi', 30, 500.00, 15000.00, 130, 100, 'Mutasi Keluar: salah input', 8, '2025-12-02 20:58:17'),
(34, 21, 'keluar', 30, 500.00, 15000.00, 100, 70, 'Pengeluaran untuk produksi: Produksi', 8, '2025-12-02 20:58:28'),
(35, 15, 'keluar', 30, 10000.00, 300000.00, 50, 20, 'Pengeluaran untuk produksi: Produksi', 8, '2025-12-02 20:58:38'),
(36, 17, 'masuk', 10000, 5000.00, 50000000.00, 0, 10000, 'pembelian', 8, '2025-12-02 21:51:52'),
(37, 17, 'keluar', 10000, 10000.00, 100000000.00, 10000, 0, 'Penjualan kepada pelanggan: penjualan', 8, '2025-12-02 21:52:05'),
(38, 17, 'masuk', 200, 5000.00, 1000000.00, 0, 200, 'pembelian', 8, '2025-12-02 21:54:31'),
(39, 19, 'masuk', 200, 5000.00, 1000000.00, 29, 229, 'pembelian', 8, '2025-12-02 21:54:41'),
(40, 18, 'masuk', 100, 5000.00, 500000.00, 25, 125, 'pembelian', 8, '2025-12-02 21:54:51');

-- --------------------------------------------------------

--
-- Struktur dari tabel `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `nama` varchar(100) NOT NULL,
  `role` enum('admin','staff','manajer') DEFAULT 'staff',
  `kode_pegawai` varchar(20) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `users`
--

INSERT INTO `users` (`id`, `username`, `password`, `nama`, `role`, `kode_pegawai`, `created_at`) VALUES
(4, 'admin', '$2y$10$nVnGq08ZHJjogJpIqSos5elxMUD.0MPqaNX4SXsuN.kcBCiBMAMcu', 'Ghilman Yazid Abdullah', 'admin', 'ADM016', '2025-12-02 03:47:34'),
(5, 'test', '$2y$10$.EkH8xrcut1Uye6zX2gyy.BTbVCTQKw7tsPv47Y9W/XyYV57SSxlu', 'test', 'staff', 'STF031', '2025-12-02 04:06:52'),
(6, 'test2', '$2y$10$2xrLKNf8/ORqfL3Uh3NQHupHtXkcUVq9jwiw9e3bQJH8eP7KOF6Si', 'test3', 'staff', 'STF071', '2025-12-02 04:08:18'),
(7, 'test3', '$2y$10$gHPKmjmluY8m378YIoW.DuLlCKrfGP2qhJqpl8L/6lyzsvDNnOCsO', 'test2', 'staff', 'STF002', '2025-12-02 04:09:28'),
(8, 'staff', '$2y$10$zhglJwif1AV0VkPIkAxqE.osiUoluq1G3vymzltbX.EUw7fAPdW/.', 'staff', 'staff', 'STF021', '2025-12-02 12:41:02'),
(9, 'manajer', '$2y$10$DJfji.SMimBzdui842YwiOvVDC4YsHHljZ9ypKdegyD5Zy8tu/t/a', 'manajer', 'manajer', 'OWNER001', '2025-12-02 15:15:40');

--
-- Indexes for dumped tables
--

--
-- Indeks untuk tabel `kategori`
--
ALTER TABLE `kategori`
  ADD PRIMARY KEY (`nama_kategori`);

--
-- Indeks untuk tabel `produk`
--
ALTER TABLE `produk`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `sku` (`sku`);

--
-- Indeks untuk tabel `transaksi`
--
ALTER TABLE `transaksi`
  ADD PRIMARY KEY (`id`),
  ADD KEY `produk_id` (`produk_id`);

--
-- Indeks untuk tabel `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT untuk tabel yang dibuang
--

--
-- AUTO_INCREMENT untuk tabel `produk`
--
ALTER TABLE `produk`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=27;

--
-- AUTO_INCREMENT untuk tabel `transaksi`
--
ALTER TABLE `transaksi`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=41;

--
-- AUTO_INCREMENT untuk tabel `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- Ketidakleluasaan untuk tabel pelimpahan (Dumped Tables)
--

--
-- Ketidakleluasaan untuk tabel `transaksi`
--
ALTER TABLE `transaksi`
  ADD CONSTRAINT `transaksi_ibfk_1` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
