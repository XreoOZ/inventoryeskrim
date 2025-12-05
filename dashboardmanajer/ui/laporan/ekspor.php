<?php
session_start();
include '../../../koneksi.php';

// Cek login dan role manajer
if (!isset($_SESSION['username']) || $_SESSION['role'] != 'manajer') {
    header("location:../../../index.php");
    exit();
}

// ============ PARAMETER FILTER ============
$export_type = isset($_GET['export']) ? $_GET['export'] : 'excel';
$filter_periode = isset($_GET['periode']) ? $_GET['periode'] : 'harian';
$filter_tanggal = isset($_GET['tanggal']) ? $_GET['tanggal'] : date('Y-m-d');
$filter_bulan = isset($_GET['bulan']) ? $_GET['bulan'] : date('Y-m');
$filter_kategori = isset($_GET['kategori']) ? $_GET['kategori'] : 'all';

// Tentukan periode berdasarkan filter
if ($filter_periode == 'harian') {
    $periode_condition = "DATE(t.created_at) = '$filter_tanggal'";
    $periode_text = date('d F Y', strtotime($filter_tanggal));
    $tanggal_awal = $filter_tanggal;
    $tanggal_akhir = $filter_tanggal;
} else {
    $periode_condition = "DATE_FORMAT(t.created_at, '%Y-%m') = '$filter_bulan'";
    $periode_text = date('F Y', strtotime($filter_bulan . '-01'));
    $tanggal_awal = date('Y-m-01', strtotime($filter_bulan . '-01'));
    $tanggal_akhir = date('Y-m-t', strtotime($filter_bulan . '-01'));
}

// ============ PERHITUNGAN LABA RUGI YANG BENAR (SESUAI LAPORAN.PHP) ============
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

// 3. HITUNG STOCK AWAL (SEBELUM PERIODE)
$tanggal_sebelum = date('Y-m-d', strtotime($tanggal_awal . ' -1 day'));

// Query untuk mendapatkan nilai stock awal
$query_stock_awal = mysqli_query($koneksi, "
    SELECT 
        SUM(
            COALESCE(
                (
                    SELECT t2.stok_setelah * p.harga_beli
                    FROM transaksi t2 
                    WHERE t2.produk_id = p.id 
                    AND DATE(t2.created_at) <= '$tanggal_sebelum'
                    ORDER BY t2.created_at DESC 
                    LIMIT 1
                ),
                p.stok * p.harga_beli
            )
        ) as total_hpp_stock_awal
    FROM produk p
    WHERE p.status = 'aktif'
    " . ($filter_kategori != 'all' ? " AND p.kategori = '$filter_kategori'" : "")
);

$stock_awal = mysqli_fetch_assoc($query_stock_awal);
$total_hpp_stock_awal = $stock_awal['total_hpp_stock_awal'] ?? 0;

// 4. HITUNG STOCK AKHIR (SETELAH PERIODE)
$query_stock_akhir = mysqli_query($koneksi, "
    SELECT 
        SUM(p.stok * p.harga_beli) as total_hpp_stock_akhir
    FROM produk p
    WHERE p.status = 'aktif'
    " . ($filter_kategori != 'all' ? " AND p.kategori = '$filter_kategori'" : "")
);

$stock_akhir = mysqli_fetch_assoc($query_stock_akhir);
$total_hpp_stock_akhir = $stock_akhir['total_hpp_stock_akhir'] ?? 0;

// 5. HITUNG LABA RUGI KESELURUHAN
$total_penjualan = $penjualan['total_penjualan'] ?? 0;
$total_pembelian = $pembelian['total_pembelian'] ?? 0;
$total_nilai_pembelian = $pembelian['total_nilai_pembelian'] ?? 0;

// HPP = Stock Awal + Pembelian - Stock Akhir
$total_hpp = $total_hpp_stock_awal + $total_nilai_pembelian - $total_hpp_stock_akhir;
$laba_kotor = $total_penjualan - $total_hpp;
$margin = ($total_penjualan > 0) ? ($laba_kotor / $total_penjualan * 100) : 0;

// 6. HITUNG DETAIL PER PRODUK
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
            p.stok as stock_sekarang,
            -- Stock awal
            COALESCE(
                (
                    SELECT t2.stok_setelah
                    FROM transaksi t2 
                    WHERE t2.produk_id = p.id 
                    AND DATE(t2.created_at) < '$filter_tanggal'
                    ORDER BY t2.created_at DESC 
                    LIMIT 1
                ),
                p.stok
            ) as stock_awal,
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
        HAVING terjual > 0 OR dibeli > 0 OR stock_awal > 0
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
            p.stok as stock_sekarang,
            -- Stock awal (sebelum bulan)
            COALESCE(
                (
                    SELECT t2.stok_setelah
                    FROM transaksi t2 
                    WHERE t2.produk_id = p.id 
                    AND DATE(t2.created_at) < '$tanggal_awal'
                    ORDER BY t2.created_at DESC 
                    LIMIT 1
                ),
                p.stok
            ) as stock_awal,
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
        HAVING terjual > 0 OR dibeli > 0 OR stock_awal > 0
        ORDER BY penjualan DESC
    ");
}

// Fungsi format untuk ekspor
function formatRupiahExport($angka) {
    if ($angka == 0 || $angka == null) return 'Rp 0';
    return 'Rp ' . number_format($angka, 0, ',', '.');
}

function formatRupiahNumber($angka) {
    if ($angka == 0 || $angka == null) return '0';
    return number_format($angka, 0, ',', '.');
}

function formatPersenExport($angka) {
    if ($angka == 0 || $angka == null) return '0%';
    return number_format($angka, 1) . '%';
}

// ============ EKSPOR EXCEL (XLSX menggunakan PHPExcel/PhpSpreadsheet) ============
if ($export_type == 'excel') {
    // Cek apakah PhpSpreadsheet tersedia
    $usePhpSpreadsheet = false;
    $phpspreadsheetPath = '../../../vendor/autoload.php';
    
    if (file_exists($phpspreadsheetPath)) {
        try {
            require_once $phpspreadsheetPath;
            
            // Cek class exists
            if (class_exists('PhpOffice\PhpSpreadsheet\Spreadsheet')) {
                $usePhpSpreadsheet = true;
            }
        } catch (Exception $e) {
            $usePhpSpreadsheet = false;
        }
    }
    
    if ($usePhpSpreadsheet) {
        try {
            // Gunakan PhpSpreadsheet untuk format XLSX
            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            
            // Set judul
            $sheet->setCellValue('A1', 'LAPORAN LABA RUGI - INVENTORY ES KRIM');
            $sheet->mergeCells('A1:L1');
            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16);
            $sheet->getStyle('A1')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            
            // Info periode
            $sheet->setCellValue('A2', 'Periode:');
            $sheet->setCellValue('B2', $periode_text);
            $sheet->setCellValue('A3', 'Jenis Laporan:');
            $sheet->setCellValue('B3', $filter_periode == 'harian' ? 'Harian' : 'Bulanan');
            $sheet->setCellValue('A4', 'Kategori:');
            $sheet->setCellValue('B4', $filter_kategori == 'all' ? 'Semua Kategori' : $filter_kategori);
            $sheet->setCellValue('A5', 'Tanggal Ekspor:');
            $sheet->setCellValue('B5', date('d F Y H:i:s'));
            $sheet->setCellValue('A6', 'User:');
            $sheet->setCellValue('B6', $_SESSION['nama']);
            
            // Rumus Perhitungan
            $sheet->setCellValue('A8', 'RUMUS PERHITUNGAN:');
            $sheet->setCellValue('A9', 'Laba/Rugi = Total Penjualan - Harga Pokok Penjualan (HPP)');
            $sheet->setCellValue('A10', 'HPP = (Stock Awal × Harga Beli) + (Pembelian × Harga Beli) - (Stock Akhir × Harga Beli)');
            $sheet->getStyle('A9:A10')->getFont()->setItalic(true);
            
            // Statistik Utama
            $sheet->setCellValue('A12', 'STATISTIK UTAMA');
            $sheet->mergeCells('A12:L12');
            $sheet->getStyle('A12')->getFont()->setBold(true)->setSize(12);
            $sheet->getStyle('A12')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FFE8F4FD');
            
            $row = 13;
            $sheet->setCellValue('A' . $row, 'Total Penjualan:');
            $sheet->setCellValue('B' . $row, $total_penjualan);
            $sheet->getStyle('B' . $row)->getNumberFormat()->setFormatCode('#,##0');
            
            $row++;
            $sheet->setCellValue('A' . $row, 'Total Pembelian:');
            $sheet->setCellValue('B' . $row, $total_pembelian);
            $sheet->getStyle('B' . $row)->getNumberFormat()->setFormatCode('#,##0');
            
            $row++;
            $sheet->setCellValue('A' . $row, 'Nilai Stock Awal:');
            $sheet->setCellValue('B' . $row, $total_hpp_stock_awal);
            $sheet->getStyle('B' . $row)->getNumberFormat()->setFormatCode('#,##0');
            
            $row++;
            $sheet->setCellValue('A' . $row, 'Nilai Stock Akhir:');
            $sheet->setCellValue('B' . $row, $total_hpp_stock_akhir);
            $sheet->getStyle('B' . $row)->getNumberFormat()->setFormatCode('#,##0');
            
            $row++;
            $sheet->setCellValue('A' . $row, 'Harga Pokok Penjualan (HPP):');
            $sheet->setCellValue('B' . $row, $total_hpp);
            $sheet->getStyle('B' . $row)->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle('A' . $row . ':B' . $row)->getFont()->setBold(true);
            
            $row++;
            $sheet->setCellValue('A' . $row, 'LABA/RUGI KOTOR:');
            $sheet->setCellValue('B' . $row, $laba_kotor);
            $sheet->getStyle('B' . $row)->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle('A' . $row . ':B' . $row)->getFont()->setBold(true);
            
            // Set warna berdasarkan laba/rugi
            if ($laba_kotor >= 0) {
                $sheet->getStyle('B' . $row)->getFont()->getColor()->setARGB('FF198754'); // Hijau
            } else {
                $sheet->getStyle('B' . $row)->getFont()->getColor()->setARGB('FFDC3545'); // Merah
            }
            
            $row++;
            $sheet->setCellValue('A' . $row, 'Margin:');
            $sheet->setCellValue('B' . $row, $margin / 100); // Format sebagai desimal
            $sheet->getStyle('B' . $row)->getNumberFormat()->setFormatCode('0.00%');
            
            if ($margin >= 0) {
                $sheet->getStyle('B' . $row)->getFont()->getColor()->setARGB('FF198754'); // Hijau
            } else {
                $sheet->getStyle('B' . $row)->getFont()->getColor()->setARGB('FFDC3545'); // Merah
            }
            
            // Detail Produk
            $row += 2;
            $sheet->setCellValue('A' . $row, 'DETAIL PER PRODUK');
            $sheet->mergeCells('A' . $row . ':L' . $row);
            $sheet->getStyle('A' . $row)->getFont()->setBold(true)->setSize(12);
            $sheet->getStyle('A' . $row)->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FFF8F9FA');
            
            $row++;
            
            // Header tabel
            $headers = ['No', 'Produk', 'SKU', 'Kategori', 'Harga Beli', 'Harga Jual', 'Stock Awal', 'Terjual', 'Dibeli', 'Stock Akhir', 'Penjualan', 'HPP', 'Laba/Rugi', 'Margin'];
            $col = 'A';
            foreach ($headers as $header) {
                $sheet->setCellValue($col . $row, $header);
                $sheet->getStyle($col . $row)->getFont()->setBold(true);
                $sheet->getStyle($col . $row)->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FFE9ECEF');
                $col++;
            }
            
            // Data produk
            $row++;
            $start_data_row = $row;
            $no = 1;
            $total_penjualan_all = 0;
            $total_hpp_all = 0;
            $total_laba_all = 0;
            
            mysqli_data_seek($query_detail, 0);
            while($data = mysqli_fetch_assoc($query_detail)) {
                $produk_id = $data['id'];
                
                // Hitung HPP per produk
                $nilai_stock_awal = $data['stock_awal'] * $data['harga_beli'];
                $nilai_pembelian = $data['dibeli'] * $data['harga_beli'];
                $nilai_stock_akhir = $data['stock_sekarang'] * $data['harga_beli'];
                
                $hpp_produk = $nilai_stock_awal + $nilai_pembelian - $nilai_stock_akhir;
                $laba_produk = $data['penjualan'] - $hpp_produk;
                $margin_produk = ($data['penjualan'] > 0) ? ($laba_produk / $data['penjualan'] * 100) : 0;
                
                // Tulis data ke Excel
                $sheet->setCellValue('A' . $row, $no);
                $sheet->setCellValue('B' . $row, $data['nama_produk']);
                $sheet->setCellValue('C' . $row, $data['sku']);
                $sheet->setCellValue('D' . $row, $data['kategori']);
                $sheet->setCellValue('E' . $row, $data['harga_beli']);
                $sheet->setCellValue('F' . $row, $data['harga_jual']);
                $sheet->setCellValue('G' . $row, $data['stock_awal']);
                $sheet->setCellValue('H' . $row, $data['terjual']);
                $sheet->setCellValue('I' . $row, $data['dibeli']);
                $sheet->setCellValue('J' . $row, $data['stock_sekarang']);
                $sheet->setCellValue('K' . $row, $data['penjualan']);
                $sheet->setCellValue('L' . $row, $hpp_produk);
                $sheet->setCellValue('M' . $row, $laba_produk);
                $sheet->setCellValue('N' . $row, $margin_produk / 100); // Format sebagai desimal
                
                // Format angka
                $sheet->getStyle('E' . $row . ':F' . $row)->getNumberFormat()->setFormatCode('#,##0');
                $sheet->getStyle('K' . $row . ':M' . $row)->getNumberFormat()->setFormatCode('#,##0');
                $sheet->getStyle('N' . $row)->getNumberFormat()->setFormatCode('0.00%');
                
                // Warna laba/rugi
                if ($laba_produk >= 0) {
                    $sheet->getStyle('M' . $row)->getFont()->getColor()->setARGB('FF198754'); // Hijau
                } else {
                    $sheet->getStyle('M' . $row)->getFont()->getColor()->setARGB('FFDC3545'); // Merah
                }
                
                // Warna margin
                if ($margin_produk >= 20) {
                    $sheet->getStyle('N' . $row)->getFont()->getColor()->setARGB('FF198754'); // Hijau
                } elseif ($margin_produk >= 10) {
                    $sheet->getStyle('N' . $row)->getFont()->getColor()->setARGB('FFFFC107'); // Kuning
                } else {
                    $sheet->getStyle('N' . $row)->getFont()->getColor()->setARGB('FFDC3545'); // Merah
                }
                
                $total_penjualan_all += $data['penjualan'];
                $total_hpp_all += $hpp_produk;
                $total_laba_all += $laba_produk;
                
                $row++;
                $no++;
            }
            
            // Total
            $sheet->setCellValue('J' . $row, 'TOTAL:');
            $sheet->getStyle('J' . $row)->getFont()->setBold(true);
            
            $sheet->setCellValue('K' . $row, $total_penjualan_all);
            $sheet->setCellValue('L' . $row, $total_hpp_all);
            $sheet->setCellValue('M' . $row, $total_laba_all);
            
            $total_margin_all = ($total_penjualan_all > 0) ? ($total_laba_all / $total_penjualan_all * 100) : 0;
            $sheet->setCellValue('N' . $row, $total_margin_all / 100);
            
            // Format total
            $sheet->getStyle('K' . $row . ':M' . $row)->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle('N' . $row)->getNumberFormat()->setFormatCode('0.00%');
            $sheet->getStyle('J' . $row . ':N' . $row)->getFont()->setBold(true);
            
            // Warna total laba/rugi
            if ($total_laba_all >= 0) {
                $sheet->getStyle('M' . $row)->getFont()->getColor()->setARGB('FF198754'); // Hijau
            } else {
                $sheet->getStyle('M' . $row)->getFont()->getColor()->setARGB('FFDC3545'); // Merah
            }
            
            // Auto size columns
            foreach(range('A','N') as $columnID) {
                $sheet->getColumnDimension($columnID)->setAutoSize(true);
            }
            
            // Add borders to data
            $last_row = $row;
            $sheet->getStyle('A' . $start_data_row . ':N' . $last_row)->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
            
            // Footer info
            $row += 2;
            $sheet->setCellValue('A' . $row, 'Catatan:');
            $sheet->getStyle('A' . $row)->getFont()->setBold(true);
            
            $row++;
            $sheet->setCellValue('A' . $row, '1. Dokumen ini dihasilkan otomatis oleh Sistem Inventory Es Krim');
            $row++;
            $sheet->setCellValue('A' . $row, '2. Perhitungan laba/rugi menggunakan rumus akuntansi yang valid');
            $row++;
            $sheet->setCellValue('A' . $row, '3. Nilai negatif pada kolom Laba/Rugi menunjukkan kerugian');
            
            // Set header untuk download
            $filename = 'Laporan_Laba_Rugi_' . date('Ymd_His') . '.xlsx';
            
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename="' . $filename . '"');
            header('Cache-Control: max-age=0');
            
            $writer = \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($spreadsheet, 'Xlsx');
            $writer->save('php://output');
            exit();
            
        } catch (Exception $e) {
            $usePhpSpreadsheet = false;
            // Fallback ke HTML Excel
        }
    }
    
    // FALLBACK: Format HTML untuk Excel (XLS) jika PhpSpreadsheet tidak tersedia
    $filename = 'Laporan_Laba_Rugi_' . date('Ymd_His') . '.xls';
    
    header("Content-Type: application/vnd.ms-excel");
    header("Content-Disposition: attachment; filename=\"$filename\"");
    header("Cache-Control: max-age=0");
    
    // Buffer output
    ob_start();
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <style>
            body { font-family: Arial, sans-serif; font-size: 11px; }
            .header { background-color: #4e73df; color: white; padding: 10px; text-align: center; }
            .title { font-size: 16px; font-weight: bold; }
            .subtitle { font-size: 12px; }
            .period-info { background-color: #f8f9fa; padding: 8px; margin: 10px 0; border-left: 4px solid #007bff; }
            table { width: 100%; border-collapse: collapse; margin: 10px 0; }
            th { background-color: #f2f2f2; border: 1px solid #ddd; padding: 8px; text-align: left; font-weight: bold; }
            td { border: 1px solid #ddd; padding: 6px; }
            .total-row { font-weight: bold; background-color: #e9ecef; }
            .profit-positive { color: #198754; }
            .profit-negative { color: #dc3545; }
            .summary-box { border: 1px solid #ddd; padding: 10px; margin: 10px 0; background-color: #f8f9fa; }
            .formula-box { background-color: #e8f4fd; padding: 8px; margin: 10px 0; border: 1px solid #b8daff; }
            .text-right { text-align: right; }
            .text-center { text-align: center; }
            .text-bold { font-weight: bold; }
        </style>
    </head>
    <body>
        <div class="header">
            <div class="title">LAPORAN LABA RUGI - INVENTORY ES KRIM</div>
            <div class="subtitle">Perhitungan Akuntansi yang Valid</div>
        </div>
        
        <div class="period-info">
            <strong>Periode:</strong> <?php echo $periode_text; ?> | 
            <strong>Jenis Laporan:</strong> <?php echo $filter_periode == 'harian' ? 'Harian' : 'Bulanan'; ?> | 
            <strong>Kategori:</strong> <?php echo $filter_kategori == 'all' ? 'Semua Kategori' : $filter_kategori; ?>
        </div>
        
        <div class="formula-box">
            <strong>RUMUS PERHITUNGAN:</strong><br>
            <strong>Laba/Rugi = Total Penjualan - Harga Pokok Penjualan (HPP)</strong><br>
            <strong>HPP = (Stock Awal × Harga Beli) + (Pembelian × Harga Beli) - (Stock Akhir × Harga Beli)</strong>
        </div>
        
        <div class="summary-box">
            <strong>STATISTIK UTAMA:</strong><br><br>
            <table style="width: 100%; border: none;">
                <tr>
                    <td width="25%">Total Penjualan:</td>
                    <td width="25%" class="text-right text-bold"><?php echo formatRupiahExport($total_penjualan); ?></td>
                    <td width="25%">Nilai Stock Awal:</td>
                    <td width="25%" class="text-right"><?php echo formatRupiahExport($total_hpp_stock_awal); ?></td>
                </tr>
                <tr>
                    <td>Total Pembelian:</td>
                    <td class="text-right"><?php echo formatRupiahExport($total_pembelian); ?></td>
                    <td>Nilai Stock Akhir:</td>
                    <td class="text-right"><?php echo formatRupiahExport($total_hpp_stock_akhir); ?></td>
                </tr>
                <tr>
                    <td>Harga Pokok Penjualan (HPP):</td>
                    <td class="text-right text-bold"><?php echo formatRupiahExport($total_hpp); ?></td>
                    <td colspan="2"></td>
                </tr>
                <tr>
                    <td><strong>LABA/RUGI KOTOR:</strong></td>
                    <td class="text-right text-bold <?php echo $laba_kotor >= 0 ? 'profit-positive' : 'profit-negative'; ?>">
                        <?php 
                        if ($laba_kotor >= 0) {
                            echo formatRupiahExport($laba_kotor);
                        } else {
                            echo 'Rp ' . number_format($laba_kotor, 0, ',', '.');
                        }
                        ?>
                    </td>
                    <td><strong>Margin:</strong></td>
                    <td class="text-right text-bold <?php echo $margin >= 0 ? 'profit-positive' : 'profit-negative'; ?>">
                        <?php echo formatPersenExport($margin); ?>
                    </td>
                </tr>
            </table>
        </div>
        
        <table border="1">
            <thead>
                <tr>
                    <th>No</th>
                    <th>Produk</th>
                    <th>SKU</th>
                    <th>Kategori</th>
                    <th>Harga Beli</th>
                    <th>Harga Jual</th>
                    <th>Stock Awal</th>
                    <th>Terjual</th>
                    <th>Dibeli</th>
                    <th>Stock Akhir</th>
                    <th>Penjualan</th>
                    <th>HPP</th>
                    <th>Laba/Rugi</th>
                    <th>Margin</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $no = 1;
                $total_penjualan_all = 0;
                $total_hpp_all = 0;
                $total_laba_all = 0;
                
                mysqli_data_seek($query_detail, 0);
                while($data = mysqli_fetch_assoc($query_detail)): 
                    // Hitung HPP per produk (SESUAI DENGAN LAPORAN.PHP)
                    $nilai_stock_awal = $data['stock_awal'] * $data['harga_beli'];
                    $nilai_pembelian = $data['dibeli'] * $data['harga_beli'];
                    $nilai_stock_akhir = $data['stock_sekarang'] * $data['harga_beli'];
                    
                    $hpp_produk = $nilai_stock_awal + $nilai_pembelian - $nilai_stock_akhir;
                    $laba_produk = $data['penjualan'] - $hpp_produk;
                    $margin_produk = ($data['penjualan'] > 0) ? ($laba_produk / $data['penjualan'] * 100) : 0;
                    
                    $total_penjualan_all += $data['penjualan'];
                    $total_hpp_all += $hpp_produk;
                    $total_laba_all += $laba_produk;
                ?>
                <tr>
                    <td class="text-center"><?php echo $no++; ?></td>
                    <td><?php echo htmlspecialchars($data['nama_produk']); ?></td>
                    <td><?php echo htmlspecialchars($data['sku']); ?></td>
                    <td><?php echo htmlspecialchars($data['kategori']); ?></td>
                    <td class="text-right"><?php echo formatRupiahExport($data['harga_beli']); ?></td>
                    <td class="text-right"><?php echo formatRupiahExport($data['harga_jual']); ?></td>
                    <td class="text-right"><?php echo number_format($data['stock_awal'], 0, ',', '.'); ?></td>
                    <td class="text-right"><?php echo number_format($data['terjual'], 0, ',', '.'); ?></td>
                    <td class="text-right"><?php echo number_format($data['dibeli'], 0, ',', '.'); ?></td>
                    <td class="text-right"><?php echo number_format($data['stock_sekarang'], 0, ',', '.'); ?></td>
                    <td class="text-right"><?php echo formatRupiahExport($data['penjualan']); ?></td>
                    <td class="text-right"><?php echo formatRupiahExport($hpp_produk); ?></td>
                    <td class="text-right <?php echo $laba_produk >= 0 ? 'profit-positive' : 'profit-negative'; ?>">
                        <?php 
                        if ($laba_produk >= 0) {
                            echo formatRupiahExport($laba_produk);
                        } else {
                            echo 'Rp ' . number_format($laba_produk, 0, ',', '.');
                        }
                        ?>
                    </td>
                    <td class="text-right <?php echo $margin_produk >= 20 ? 'profit-positive' : ($margin_produk >= 10 ? '' : 'profit-negative'); ?>">
                        <?php echo formatPersenExport($margin_produk); ?>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
            <tfoot>
                <tr class="total-row">
                    <td colspan="10" class="text-right"><strong>TOTAL:</strong></td>
                    <td class="text-right"><strong><?php echo formatRupiahExport($total_penjualan_all); ?></strong></td>
                    <td class="text-right"><strong><?php echo formatRupiahExport($total_hpp_all); ?></strong></td>
                    <td class="text-right <?php echo $total_laba_all >= 0 ? 'profit-positive' : 'profit-negative'; ?>">
                        <strong>
                            <?php 
                            if ($total_laba_all >= 0) {
                                echo formatRupiahExport($total_laba_all);
                            } else {
                                echo 'Rp ' . number_format($total_laba_all, 0, ',', '.');
                            }
                            ?>
                        </strong>
                    </td>
                    <td class="text-right">
                        <?php 
                        $total_margin_all = ($total_penjualan_all > 0) ? ($total_laba_all / $total_penjualan_all * 100) : 0;
                        echo formatPersenExport($total_margin_all);
                        ?>
                    </td>
                </tr>
                <!-- Verifikasi -->
                <tr>
                    <td colspan="14" style="background-color: #e8f4fd; font-size: 10px;">
                        <strong>VERIFIKASI:</strong> 
                        <?php 
                        $selisih_laba = abs($laba_kotor - $total_laba_all);
                        $selisih_penjualan = abs($total_penjualan - $total_penjualan_all);
                        $status = ($selisih_laba < 0.01 && $selisih_penjualan < 0.01) ? '✓ SESUAI' : '✗ TIDAK SESUAI';
                        $color = ($selisih_laba < 0.01 && $selisih_penjualan < 0.01) ? '#198754' : '#dc3545';
                        ?>
                        <span style="color: <?php echo $color; ?>; font-weight: bold;">
                            <?php echo $status; ?> - 
                            Selisih Laba: Rp <?php echo number_format($selisih_laba, 0, ',', '.'); ?> | 
                            Selisih Penjualan: Rp <?php echo number_format($selisih_penjualan, 0, ',', '.'); ?>
                        </span>
                    </td>
                </tr>
            </tfoot>
        </table>
        
        <div style="margin-top: 20px; font-size: 9px; color: #666;">
            <strong>Catatan:</strong><br>
            1. Dokumen ini dihasilkan secara otomatis oleh Sistem Inventory Es Krim<br>
            2. Tanggal ekspor: <?php echo date('d F Y H:i:s'); ?><br>
            3. User: <?php echo $_SESSION['nama']; ?> (Manajer)<br>
            4. Perhitungan laba/rugi menggunakan rumus akuntansi yang valid<br>
            5. Nilai negatif pada kolom Laba/Rugi menunjukkan kerugian
        </div>
    </body>
    </html>
    <?php
    $content = ob_get_clean();
    echo $content;
    exit();

// ============ EKSPOR PDF ============
} elseif ($export_type == 'pdf') {
    // SIMPLE PDF FALLBACK - Karena tidak ada library
    $filename = 'Laporan_Laba_Rugi_' . date('Ymd_His') . '.pdf';
    
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    // Buat PDF sederhana dengan FPDF fallback atau tampilkan pesan
    $html_content = "
    <html>
    <head>
        <title>Laporan Laba Rugi</title>
        <style>
            body { font-family: Arial, sans-serif; font-size: 10px; }
            .header { text-align: center; margin-bottom: 20px; }
            .title { font-size: 14px; font-weight: bold; }
            .period { font-size: 11px; margin-bottom: 15px; }
            table { width: 100%; border-collapse: collapse; }
            th { background-color: #f2f2f2; border: 1px solid #000; padding: 5px; }
            td { border: 1px solid #000; padding: 4px; }
            .total { font-weight: bold; }
            .negative { color: #ff0000; }
            .positive { color: #008000; }
        </style>
    </head>
    <body>
        <div class='header'>
            <div class='title'>LAPORAN LABA RUGI - INVENTORY ES KRIM</div>
            <div class='period'>Periode: $periode_text</div>
        </div>
        
        <p><strong>STATISTIK UTAMA:</strong></p>
        <p>Total Penjualan: " . formatRupiahExport($total_penjualan) . "</p>
        <p>Total Pembelian: " . formatRupiahExport($total_pembelian) . "</p>
        <p>HPP: " . formatRupiahExport($total_hpp) . "</p>
        <p>Laba/Rugi Kotor: <span class='" . ($laba_kotor >= 0 ? 'positive' : 'negative') . "'>" . 
            ($laba_kotor >= 0 ? formatRupiahExport($laba_kotor) : 'Rp ' . number_format($laba_kotor, 0, ',', '.')) . 
        "</span></p>
        <p>Margin: " . formatPersenExport($margin) . "</p>
        
        <br>
        
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Produk</th>
                    <th>Penjualan</th>
                    <th>HPP</th>
                    <th>Laba/Rugi</th>
                    <th>Margin</th>
                </tr>
            </thead>
            <tbody>";
    
    $no = 1;
    $total_penjualan_all = 0;
    $total_hpp_all = 0;
    $total_laba_all = 0;
    
    mysqli_data_seek($query_detail, 0);
    while($data = mysqli_fetch_assoc($query_detail)) {
        // Hitung HPP per produk (SESUAI DENGAN LAPORAN.PHP)
        $nilai_stock_awal = $data['stock_awal'] * $data['harga_beli'];
        $nilai_pembelian = $data['dibeli'] * $data['harga_beli'];
        $nilai_stock_akhir = $data['stock_sekarang'] * $data['harga_beli'];
        
        $hpp_produk = $nilai_stock_awal + $nilai_pembelian - $nilai_stock_akhir;
        $laba_produk = $data['penjualan'] - $hpp_produk;
        $margin_produk = ($data['penjualan'] > 0) ? ($laba_produk / $data['penjualan'] * 100) : 0;
        
        $html_content .= "
                <tr>
                    <td>$no</td>
                    <td>" . htmlspecialchars($data['nama_produk']) . "</td>
                    <td>" . formatRupiahExport($data['penjualan']) . "</td>
                    <td>" . formatRupiahExport($hpp_produk) . "</td>
                    <td class='" . ($laba_produk >= 0 ? 'positive' : 'negative') . "'>" . 
                        ($laba_produk >= 0 ? formatRupiahExport($laba_produk) : 'Rp ' . number_format($laba_produk, 0, ',', '.')) . 
                    "</td>
                    <td>" . formatPersenExport($margin_produk) . "</td>
                </tr>";
        
        $total_penjualan_all += $data['penjualan'];
        $total_hpp_all += $hpp_produk;
        $total_laba_all += $laba_produk;
        
        $no++;
    }
    
    $total_margin_all = ($total_penjualan_all > 0) ? ($total_laba_all / $total_penjualan_all * 100) : 0;
    
    $html_content .= "
            </tbody>
            <tfoot>
                <tr class='total'>
                    <td colspan='2'>TOTAL</td>
                    <td>" . formatRupiahExport($total_penjualan_all) . "</td>
                    <td>" . formatRupiahExport($total_hpp_all) . "</td>
                    <td class='" . ($total_laba_all >= 0 ? 'positive' : 'negative') . "'>" . 
                        ($total_laba_all >= 0 ? formatRupiahExport($total_laba_all) : 'Rp ' . number_format($total_laba_all, 0, ',', '.')) . 
                    "</td>
                    <td>" . formatPersenExport($total_margin_all) . "</td>
                </tr>
            </tfoot>
        </table>
        
        <br>
        <p style='font-size: 8px;'>
            <strong>Catatan:</strong><br>
            Dokumen dihasilkan otomatis oleh Sistem Inventory Es Krim<br>
            Tanggal ekspor: " . date('d F Y H:i:s') . "<br>
            User: " . $_SESSION['nama'] . " (Manajer)
        </p>
    </body>
    </html>";
    
    // Gunakan DOMPDF jika tersedia, jika tidak tampilkan HTML biasa
    $dompdfPath = '../../../vendor/dompdf/dompdf/autoload.inc.php';
    
    if (file_exists($dompdfPath)) {
        try {
            require_once $dompdfPath;
        
            // instantiate and use the dompdf class
            $dompdf = new Dompdf();
            $dompdf->loadHtml($html_content);
            
            // (Optional) Setup the paper size and orientation
            $dompdf->setPaper('A4', 'landscape');
            
            // Render the HTML as PDF
            $dompdf->render();
            
            // Output the generated PDF to Browser
            $dompdf->stream($filename);
            exit();
            
        } catch (Exception $e) {
            // Fallback ke output HTML biasa
            echo $html_content;
            exit();
        }
    } else {
        // Tampilkan HTML biasa
        echo $html_content;
        exit();
    }

// ============ EKSPOR CSV ============  
} elseif ($export_type == 'csv') {
    $filename = 'Laporan_Laba_Rugi_' . date('Ymd_His') . '.csv';
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    // Gunakan output buffer
    $output = fopen('php://output', 'w');
    
    // Tambahkan BOM untuk UTF-8
    fwrite($output, "\xEF\xBB\xBF");
    
    // Header
    fputcsv($output, ["LAPORAN LABA RUGI - Inventory Es Krim"]);
    fputcsv($output, ["Periode", $periode_text]);
    fputcsv($output, ["Jenis Laporan", $filter_periode == 'harian' ? 'Harian' : 'Bulanan']);
    fputcsv($output, ["Kategori", $filter_kategori == 'all' ? 'Semua Kategori' : $filter_kategori]);
    fputcsv($output, ["Tanggal Ekspor", date('d F Y H:i:s')]);
    fputcsv($output, ["User", $_SESSION['nama']]);
    fputcsv($output, []); // Baris kosong
    
    // Rumus Perhitungan
    fputcsv($output, ["RUMUS PERHITUNGAN:"]);
    fputcsv($output, ["Laba/Rugi = Total Penjualan - Harga Pokok Penjualan (HPP)"]);
    fputcsv($output, ["HPP = (Stock Awal × Harga Beli) + (Pembelian × Harga Beli) - (Stock Akhir × Harga Beli)"]);
    fputcsv($output, []); // Baris kosong
    
    // Statistik
    fputcsv($output, ["STATISTIK UTAMA"]);
    fputcsv($output, ["Total Penjualan", formatRupiahExport($total_penjualan)]);
    fputcsv($output, ["Total Pembelian", formatRupiahExport($total_pembelian)]);
    fputcsv($output, ["Nilai Stock Awal", formatRupiahExport($total_hpp_stock_awal)]);
    fputcsv($output, ["Nilai Stock Akhir", formatRupiahExport($total_hpp_stock_akhir)]);
    fputcsv($output, ["Harga Pokok Penjualan (HPP)", formatRupiahExport($total_hpp)]);
    fputcsv($output, ["Laba/Rugi Kotor", formatRupiahExport($laba_kotor)]);
    fputcsv($output, ["Margin", formatPersenExport($margin)]);
    fputcsv($output, []); // Baris kosong
    
    // Data produk
    fputcsv($output, ["No", "Produk", "SKU", "Kategori", "Harga Beli", "Harga Jual", "Stock Awal", "Terjual", "Dibeli", "Stock Akhir", "Penjualan", "HPP", "Laba/Rugi", "Margin"]);
    
    $no = 1;
    $total_penjualan_all = 0;
    $total_hpp_all = 0;
    $total_laba_all = 0;
    
    mysqli_data_seek($query_detail, 0);
    while($data = mysqli_fetch_assoc($query_detail)) {
        // Hitung HPP per produk (SESUAI DENGAN LAPORAN.PHP)
        $nilai_stock_awal = $data['stock_awal'] * $data['harga_beli'];
        $nilai_pembelian = $data['dibeli'] * $data['harga_beli'];
        $nilai_stock_akhir = $data['stock_sekarang'] * $data['harga_beli'];
        
        $hpp_produk = $nilai_stock_awal + $nilai_pembelian - $nilai_stock_akhir;
        $laba_produk = $data['penjualan'] - $hpp_produk;
        $margin_produk = ($data['penjualan'] > 0) ? ($laba_produk / $data['penjualan'] * 100) : 0;
        
        fputcsv($output, [
            $no++,
            $data['nama_produk'],
            $data['sku'],
            $data['kategori'],
            $data['harga_beli'],
            $data['harga_jual'],
            $data['stock_awal'],
            $data['terjual'],
            $data['dibeli'],
            $data['stock_sekarang'],
            $data['penjualan'],
            $hpp_produk,
            $laba_produk,
            $margin_produk
        ]);
        
        $total_penjualan_all += $data['penjualan'];
        $total_hpp_all += $hpp_produk;
        $total_laba_all += $laba_produk;
    }
    
    // Total
    fputcsv($output, []); // Baris kosong
    fputcsv($output, ["TOTAL", "", "", "", "", "", "", "", "", "", 
        $total_penjualan_all,
        $total_hpp_all,
        $total_laba_all,
        ($total_penjualan_all > 0 ? ($total_laba_all / $total_penjualan_all * 100) : 0)
    ]);
    
    fclose($output);
    exit();
}

// Jika tidak ada parameter export yang valid, redirect ke laporan utama
header("location:laporan_laba_fix.php");
exit();
?>