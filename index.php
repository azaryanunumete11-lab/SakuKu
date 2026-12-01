<?php
require 'config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id  = $_SESSION['user_id'];
$username = $_SESSION['username'];

$bulan_pilih = isset($_GET['bulan']) ? $_GET['bulan'] : date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $bulan_pilih)) {
    $bulan_pilih = date('Y-m');
}

// Export CSV
if (isset($_GET['export']) && $_GET['export'] == 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=SakuKu_Rekap_' . $username . '_' . $bulan_pilih . '.csv');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Tanggal', 'Jenis', 'Kategori', 'Keterangan', 'Nominal']);
    
    $q_exp = mysqli_query($conn, "SELECT tanggal, tipe, kategori, keterangan, nominal FROM transaksi 
                                  WHERE user_id='$user_id' AND tanggal LIKE '$bulan_pilih%' ORDER BY tanggal ASC");
    while ($r = mysqli_fetch_assoc($q_exp)) {
        fputcsv($output, [$r['tanggal'], ucfirst($r['tipe']), $r['kategori'], $r['keterangan'], $r['nominal']]);
    }
    fclose($output);
    exit;
}

$daftar_metode = [
    '50_30_20' => [
        'nama'      => 'Standar Mahasiswa (50 / 30 / 20)',
        'pokok'     => 0.50,
        'penunjang' => 0.30,
        'tabungan'  => 0.20,
        'ket'       => '50% kebutuhan pokok, 30% penunjang kuliah & mobilitas, 20% simpanan & investasi.'
    ],
    '60_20_20' => [
        'nama'      => 'Prioritas Kos & Makan (60 / 20 / 20)',
        'pokok'     => 0.60,
        'penunjang' => 0.20,
        'tabungan'  => 0.20,
        'ket'       => 'Alokasi lebih besar untuk biaya sewa tempat tinggal, listrik, dan konsumsi harian.'
    ],
    '50_20_30' => [
        'nama'      => 'Akumulasi Tabungan (50 / 20 / 30)',
        'pokok'     => 0.50,
        'penunjang' => 0.20,
        'tabungan'  => 0.30,
        'ket'       => 'Menekan belanja variabel untuk memperbesar porsi dana cadangan & investasi.'
    ],
    '70_20_10' => [
        'nama'      => 'Kebutuhan Pokok Tinggi (70 / 20 / 10)',
        'pokok'     => 0.70,
        'penunjang' => 0.20,
        'tabungan'  => 0.10,
        'ket'       => 'Penyesuaian saat tagihan tetap atau biaya operasional bulanan meningkat.'
    ]
];

// Proses Tambah Transaksi & Sinkronisasi Tabungan / Investasi
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['tambah_transaksi'])) {
    $tipe       = $_POST['tipe'];
    $kategori   = mysqli_real_escape_string($conn, $_POST['kategori']);
    $nominal    = max(0, (float) $_POST['nominal']);
    $keterangan = mysqli_real_escape_string($conn, $_POST['keterangan']);
    $tanggal    = $_POST['tanggal'];

    if ($nominal > 0) {
        mysqli_query($conn, "INSERT INTO transaksi (user_id, tipe, kategori, nominal, keterangan, tanggal) 
                             VALUES ('$user_id', '$tipe', '$kategori', '$nominal', '$keterangan', '$tanggal')");

        // Otomatis masuk ke portofolio investasi jika kategori = Investasi
        if ($kategori === 'Investasi' && $tipe === 'pengeluaran') {
            $nama_aset = !empty($keterangan) ? $keterangan : 'Setoran Investasi Bulanan';
            mysqli_query($conn, "INSERT INTO investasi (user_id, instrumen, nama_aset, modal_awal, nilai_sekarang, tanggal_beli) 
                                 VALUES ('$user_id', 'Reksa Dana Pasar Uang', '$nama_aset', '$nominal', '$nominal', '$tanggal')");
        }

        // Otomatis masuk ke celengan tabungan jika kategori = Tabungan
        if ($kategori === 'Tabungan' && $tipe === 'pengeluaran') {
            $nama_target = !empty($keterangan) ? $keterangan : 'Tabungan Umum (' . date('M Y', strtotime($tanggal)) . ')';
            $cek_tab = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id, dana_terkumpul, target_dana FROM tabungan WHERE user_id='$user_id' AND nama_target='$nama_target' AND status != 'Dibeli' LIMIT 1"));
            
            if ($cek_tab) {
                $terkumpul_baru = $cek_tab['dana_terkumpul'] + $nominal;
                $status_baru    = ($terkumpul_baru >= $cek_tab['target_dana']) ? 'Tercapai' : 'Berjalan';
                mysqli_query($conn, "UPDATE tabungan SET dana_terkumpul='$terkumpul_baru', status='$status_baru' WHERE id='{$cek_tab['id']}'");
            } else {
                mysqli_query($conn, "INSERT INTO tabungan (user_id, nama_target, kategori, prioritas, target_dana, dana_terkumpul, status) 
                                     VALUES ('$user_id', '$nama_target', 'Dana Darurat', 'Sedang', '$nominal', '$nominal', 'Tercapai')");
            }
        }
    }
    header("Location: index.php?bulan=" . substr($tanggal, 0, 7));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_transaksi'])) {
    $id_edit    = (int) $_POST['id_transaksi'];
    $tipe       = $_POST['tipe'];
    $kategori   = mysqli_real_escape_string($conn, $_POST['kategori']);
    $nominal    = max(0, (float) $_POST['nominal']);
    $keterangan = mysqli_real_escape_string($conn, $_POST['keterangan']);
    $tanggal    = $_POST['tanggal'];

    if ($nominal > 0) {
        mysqli_query($conn, "UPDATE transaksi SET tipe='$tipe', kategori='$kategori', nominal='$nominal', 
                             keterangan='$keterangan', tanggal='$tanggal' WHERE id='$id_edit' AND user_id='$user_id'");
    }
    header("Location: index.php?bulan=$bulan_pilih");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['hapus_satu'])) {
    $id_transaksi = (int) $_POST['id_transaksi'];
    mysqli_query($conn, "DELETE FROM transaksi WHERE id = '$id_transaksi' AND user_id = '$user_id'");
    header("Location: index.php?bulan=$bulan_pilih");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['reset_transaksi'])) {
    mysqli_query($conn, "DELETE FROM transaksi WHERE user_id = '$user_id' AND tanggal LIKE '$bulan_pilih%'");
    header("Location: index.php?bulan=$bulan_pilih");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_target'])) {
    $target_baru = max(0, (float) $_POST['target_bulanan']);
    mysqli_query($conn, "UPDATE users SET target_bulanan = '$target_baru' WHERE id = '$user_id'");
    header("Location: index.php?bulan=$bulan_pilih");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['ubah_metode'])) {
    $metode_pilihan = $_POST['metode_anggaran'];
    if (array_key_exists($metode_pilihan, $daftar_metode)) {
        mysqli_query($conn, "UPDATE users SET metode_anggaran = '$metode_pilihan' WHERE id = '$user_id'");
    }
    header("Location: index.php?bulan=$bulan_pilih");
    exit;
}

$user_data      = mysqli_fetch_assoc(mysqli_query($conn, "SELECT target_bulanan, metode_anggaran FROM users WHERE id = '$user_id'"));
$target_bulanan = $user_data['target_bulanan'];
$metode_aktif   = isset($daftar_metode[$user_data['metode_anggaran']]) ? $user_data['metode_anggaran'] : '50_30_20';
$detail_metode  = $daftar_metode[$metode_aktif];

$q_masuk     = mysqli_fetch_assoc(mysqli_query($conn, "SELECT SUM(nominal) as total FROM transaksi WHERE user_id='$user_id' AND tipe='pemasukan' AND tanggal LIKE '$bulan_pilih%'"));
$total_masuk = $q_masuk['total'] ?? 0;

$q_keluar     = mysqli_fetch_assoc(mysqli_query($conn, "SELECT SUM(nominal) as total FROM transaksi WHERE user_id='$user_id' AND tipe='pengeluaran' AND tanggal LIKE '$bulan_pilih%'"));
$total_keluar = $q_keluar['total'] ?? 0;

$basis_anggaran = ($total_masuk > 0) ? $total_masuk : $target_bulanan;
$sisa_uang      = $basis_anggaran - $total_keluar;

// Realisasi Pokok
$q_pokok = mysqli_fetch_assoc(mysqli_query($conn, "SELECT SUM(nominal) as total FROM transaksi WHERE user_id='$user_id' AND tipe='pengeluaran' AND tanggal LIKE '$bulan_pilih%' AND kategori IN ('Makan & Minum', 'Kos & Listrik')"));
$realisasi_pokok = $q_pokok['total'] ?? 0;

// Realisasi Penunjang (tidak termasuk Pokok, Tabungan, dan Investasi)
$q_penunjang = mysqli_fetch_assoc(mysqli_query($conn, "SELECT SUM(nominal) as total FROM transaksi WHERE user_id='$user_id' AND tipe='pengeluaran' AND tanggal LIKE '$bulan_pilih%' AND kategori NOT IN ('Makan & Minum', 'Kos & Listrik', 'Tabungan', 'Investasi')"));
$realisasi_penunjang = $q_penunjang['total'] ?? 0;

// Realisasi Simpanan (Tabungan + Investasi Bulan Ini)
$q_simpanan = mysqli_fetch_assoc(mysqli_query($conn, "SELECT SUM(nominal) as total FROM transaksi WHERE user_id='$user_id' AND tipe='pengeluaran' AND tanggal LIKE '$bulan_pilih%' AND kategori IN ('Tabungan', 'Investasi')"));
$realisasi_simpanan = $q_simpanan['total'] ?? 0;

$rek_pokok     = $basis_anggaran * $detail_metode['pokok'];
$rek_penunjang = $basis_anggaran * $detail_metode['penunjang'];
$rek_tabungan  = $basis_anggaran * $detail_metode['tabungan'];

$persen_pakai_pokok     = ($rek_pokok > 0) ? min(100, round(($realisasi_pokok / $rek_pokok) * 100)) : 0;
$persen_pakai_penunjang = ($rek_penunjang > 0) ? min(100, round(($realisasi_penunjang / $rek_penunjang) * 100)) : 0;
$persen_pakai_tabungan  = ($rek_tabungan > 0) ? min(100, round(($realisasi_simpanan / $rek_tabungan) * 100)) : 0;

$q_tetap = mysqli_fetch_assoc(mysqli_query($conn, "SELECT SUM(nominal) as total FROM transaksi WHERE user_id='$user_id' AND tipe='pengeluaran' AND tanggal LIKE '$bulan_pilih%' AND kategori IN ('Kos & Listrik', 'Tabungan', 'Investasi')"));
$biaya_tetap    = $q_tetap['total'] ?? 0;
$biaya_variabel = $total_keluar - $biaya_tetap;

$total_hari_bulan = (int) date('t', strtotime($bulan_pilih . '-01'));
$hari_berjalan    = ($bulan_pilih == date('Y-m')) ? (int) date('j') : $total_hari_bulan;

$rata_harian_variabel = ($hari_berjalan > 0) ? ($biaya_variabel / $hari_berjalan) : 0;
$proyeksi_akhir_bulan = $biaya_tetap + ($rata_harian_variabel * $total_hari_bulan);

$q_kategori = mysqli_query($conn, "SELECT kategori, SUM(nominal) as total FROM transaksi 
                                   WHERE user_id='$user_id' AND tipe='pengeluaran' AND tanggal LIKE '$bulan_pilih%' 
                                   GROUP BY kategori ORDER BY total DESC");

// Pemetaan warna tetap per kategori agar Chart Donat & Progress Bar selalu sinkron
$peta_warna_kategori = [
    'Makan & Minum'       => '#0c2d57', // Navy PENS
    'Kos & Listrik'       => '#475569', // Slate
    'Transport & Bensin'  => '#0d9488', // Teal
    'Kuota & Kuliah'      => '#6366f1', // Indigo
    'Nongkrong & Hiburan' => '#ec4899', // Pink
    'Tabungan'            => '#2563eb', // Biru
    'Investasi'           => '#ca8a04', // Gold / Kuning Emas
    'Lainnya'             => '#94a3b8'  // Abu-abu
];

$data_kategori = [];
$chart_labels  = [];
$chart_values  = [];
$chart_colors  = [];

while ($row = mysqli_fetch_assoc($q_kategori)) {
    $persen = ($total_keluar > 0) ? round(($row['total'] / $total_keluar) * 100, 1) : 0;
    $estimasi_akhir = in_array($row['kategori'], ['Kos & Listrik', 'Tabungan', 'Investasi'])
        ? $row['total']
        : (($hari_berjalan > 0) ? ($row['total'] / $hari_berjalan) * $total_hari_bulan : 0);

    $warna_kat = $peta_warna_kategori[$row['kategori']] ?? '#64748b';

    $row['persen']         = $persen;
    $row['estimasi_akhir'] = $estimasi_akhir;
    $row['warna']          = $warna_kat;
    $data_kategori[]       = $row;

    $chart_labels[] = $row['kategori'];
    $chart_values[] = (float) $row['total'];
    $chart_colors[] = $warna_kat;
}

$riwayat = mysqli_query($conn, "SELECT * FROM transaksi WHERE user_id='$user_id' AND tanggal LIKE '$bulan_pilih%' ORDER BY tanggal DESC, id DESC");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SakuKu — Manajemen Anggaran</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root {
            --pens-navy: #0c2d57;
            --pens-navy-hover: #143f75;
            --pens-gold: #eab308;
            --pens-gold-dark: #ca8a04;
            --border-color: #e2e8f0;
            --bg-page: #f8fafc;
            --text-main: #0f172a;
            --text-muted: #64748b;
        }
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background-color: var(--bg-page);
            color: var(--text-main);
            font-size: 0.925rem;
        }
        .num { font-variant-numeric: tabular-nums; }
        .topbar {
            background-color: var(--pens-navy);
            border-bottom: 3px solid var(--pens-gold);
            color: #ffffff;
        }
        .nav-switcher .nav-link {
            color: #cbd5e1;
            font-size: 0.85rem;
            font-weight: 500;
            padding: 0.4rem 0.85rem;
            border-radius: 6px;
        }
        .nav-switcher .nav-link:hover {
            color: #ffffff;
            background-color: rgba(255,255,255,0.08);
        }
        .nav-switcher .nav-link.active {
            background-color: rgba(234, 179, 8, 0.18);
            color: var(--pens-gold);
            font-weight: 600;
        }
        .panel {
            background-color: #ffffff;
            border: 1px solid var(--border-color);
            border-radius: 8px;
        }
        .panel-header {
            padding: 0.85rem 1.15rem;
            border-bottom: 1px solid var(--border-color);
            font-weight: 600;
            font-size: 0.9rem;
            color: var(--text-main);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .panel-body { padding: 1.15rem; }
        .metric-card {
            background-color: #ffffff;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 1rem 1.15rem;
            height: 100%;
        }
        .metric-card.primary-accent { border-top: 3px solid var(--pens-navy); }
        .metric-label {
            font-size: 0.78rem;
            font-weight: 500;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }
        .metric-value {
            font-size: 1.35rem;
            font-weight: 700;
            margin-top: 0.25rem;
            letter-spacing: -0.02em;
        }
        .form-control, .form-select {
            border-radius: 6px;
            border: 1px solid #cbd5e1;
            font-size: 0.875rem;
            padding: 0.45rem 0.75rem;
        }
        .form-control:focus, .form-select:focus {
            border-color: var(--pens-navy);
            box-shadow: 0 0 0 2px rgba(12, 45, 87, 0.12);
        }
        .btn { border-radius: 6px; font-size: 0.85rem; font-weight: 500; }
        .btn-navy { background-color: var(--pens-navy); border-color: var(--pens-navy); color: #ffffff; }
        .btn-navy:hover { background-color: var(--pens-navy-hover); border-color: var(--pens-navy-hover); color: #ffffff; }
        .btn-gold { background-color: var(--pens-gold); border-color: var(--pens-gold); color: var(--pens-navy); font-weight: 600; }
        .btn-gold:hover { background-color: var(--pens-gold-dark); border-color: var(--pens-gold-dark); color: #ffffff; }
        .progress { height: 6px; background-color: #e2e8f0; border-radius: 3px; }
        .progress-bar { border-radius: 3px; }
        .table { font-size: 0.85rem; }
        .table thead th {
            background-color: #f1f5f9;
            color: #475569;
            font-weight: 600;
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            border-bottom: 1px solid var(--border-color);
            padding: 0.65rem 0.85rem;
        }
        .table tbody td { padding: 0.65rem 0.85rem; border-bottom: 1px solid #f1f5f9; }
        .cat-tag {
            display: inline-block;
            padding: 0.18rem 0.55rem;
            font-size: 0.75rem;
            font-weight: 500;
            border-radius: 4px;
            background-color: #f1f5f9;
            color: #334155;
            border: 1px solid #e2e8f0;
        }
        .cat-tag.tabungan {
            background-color: #eff6ff;
            color: #1d4ed8;
            border-color: #bfdbfe;
        }
        .cat-tag.investasi {
            background-color: #fef9c3;
            color: #854d0e;
            border-color: #fde047;
        }
        .segmented-control .btn-check:checked + .btn {
            background-color: var(--pens-navy);
            border-color: var(--pens-navy);
            color: #ffffff;
        }
    </style>
</head>
<body>

<!-- Topbar -->
<header class="topbar mb-4">
    <div class="container py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="d-flex align-items-center gap-3 flex-wrap">
            <div class="d-flex align-items-center gap-2">
                <div class="bg-white rounded p-1 d-inline-flex align-items-center justify-content-center" style="width: 34px; height: 34px;">
                    <img src="logo-pens.png" alt="Logo PENS" style="max-width: 100%; max-height: 100%; object-fit: contain;">
                </div>
                <div>
                    <div class="fw-semibold lh-1" style="font-size: 0.95rem;">SakuKu</div>
                    <div style="font-size: 0.7rem; color: #cbd5e1;">Manajemen Keuangan & Aset</div>
                </div>
            </div>

            <nav class="nav nav-switcher gap-1 ms-md-3">
                <a class="nav-link active" href="index.php">Anggaran Bulanan</a>
                <a class="nav-link" href="tabungan.php">Tabungan & Wishlist</a>
                <a class="nav-link" href="investasi.php">Portofolio Investasi</a>
            </nav>
        </div>

        <div class="d-flex align-items-center gap-2">
            <span class="small me-2" style="color: #e2e8f0;">
                <i class="bi bi-person me-1"></i><?= htmlspecialchars($username) ?>
            </span>
            <form method="POST" class="m-0" onsubmit="return confirm('Hapus seluruh catatan transaksi pada periode <?= $bulan_pilih ?>?');">
                <button type="submit" name="reset_transaksi" class="btn btn-sm btn-outline-light">
                    Reset Periode
                </button>
            </form>
            <a href="logout.php" class="btn btn-sm btn-gold">Keluar</a>
        </div>
    </div>
</header>

<main class="container pb-5">
    <!-- Filter & Export Bar -->
    <div class="panel mb-3">
        <div class="panel-body py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <form method="GET" class="d-flex align-items-center gap-2 m-0">
                <label class="small fw-medium text-secondary mb-0">Periode:</label>
                <input type="month" name="bulan" class="form-control form-control-sm" style="width: auto;" value="<?= $bulan_pilih ?>" onchange="this.form.submit()">
            </form>
            <a href="index.php?bulan=<?= $bulan_pilih ?>&export=csv" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-download me-1"></i> Ekspor CSV
            </a>
        </div>
    </div>

    <!-- Ringkasan Metrik -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-6 col-lg-3">
            <div class="metric-card primary-accent">
                <div class="metric-label">Plafon / Anggaran Bulanan</div>
                <div class="metric-value num" style="color: var(--pens-navy);"><?= formatRupiah($basis_anggaran) ?></div>
                <form method="POST" class="mt-2 d-flex gap-1">
                    <input type="number" name="target_bulanan" class="form-control form-control-sm num" value="<?= $target_bulanan ?>" min="1" required>
                    <button type="submit" name="update_target" class="btn btn-sm btn-navy">Ubah</button>
                </form>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="metric-card">
                <div class="metric-label">Pemasukan Tercatat</div>
                <div class="metric-value num text-success"><?= formatRupiah($total_masuk) ?></div>
                <div class="small text-muted mt-1">Dana masuk periode ini</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="metric-card">
                <div class="metric-label">Total Pengeluaran & Alokasi</div>
                <div class="metric-value num text-danger"><?= formatRupiah($total_keluar) ?></div>
                <div class="small text-muted mt-1">Belanja, tabungan & investasi</div>
            </div>
        </div>
        <div class="col-12 col-md-6 col-lg-3">
            <div class="metric-card">
                <div class="metric-label">Sisa Dana Tersedia</div>
                <div class="metric-value num <?= $sisa_uang >= 0 ? 'text-dark' : 'text-danger' ?>"><?= formatRupiah($sisa_uang) ?></div>
                <div class="small text-muted mt-1"><?= $sisa_uang >= 0 ? 'Dalam batas anggaran' : 'Melebihi plafon bulanan' ?></div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <!-- Kolom Kiri: Input & Alokasi -->
        <div class="col-lg-5">
            <!-- Form Input -->
            <div class="panel mb-4">
                <div class="panel-header">
                    <span>Input Transaksi</span>
                </div>
                <div class="panel-body">
                    <form method="POST">
                        <div class="btn-group w-100 mb-3 segmented-control" role="group">
                            <input type="radio" class="btn-check" name="tipe" id="tipe_keluar" value="pengeluaran" checked>
                            <label class="btn btn-outline-secondary" for="tipe_keluar">Pengeluaran / Alokasi</label>

                            <input type="radio" class="btn-check" name="tipe" id="tipe_masuk" value="pemasukan">
                            <label class="btn btn-outline-secondary" for="tipe_masuk">Pemasukan</label>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-7">
                                <label class="form-label small fw-medium text-secondary">Nominal (Rp)</label>
                                <input type="number" name="nominal" class="form-control num" placeholder="0" min="1" required>
                            </div>
                            <div class="col-5">
                                <label class="form-label small fw-medium text-secondary">Tanggal</label>
                                <input type="date" name="tanggal" class="form-control" value="<?= ($bulan_pilih == date('Y-m')) ? date('Y-m-d') : $bulan_pilih . '-01' ?>" required>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-medium text-secondary">Kategori</label>
                            <select name="kategori" id="input_kategori" class="form-select" onchange="cekInfoAlokasi()" required>
                                <option value="Makan & Minum">Makan & Minum</option>
                                <option value="Kos & Listrik">Kos & Listrik</option>
                                <option value="Transport & Bensin">Transport & Bensin</option>
                                <option value="Kuota & Kuliah">Kuota & Kuliah</option>
                                <option value="Nongkrong & Hiburan">Nongkrong & Hiburan</option>
                                <option value="Tabungan">Tabungan</option>
                                <option value="Investasi">Investasi</option>
                                <option value="Kiriman / Gaji">Kiriman / Gaji</option>
                                <option value="Lainnya">Lainnya</option>
                            </select>
                            <div id="info_tabungan" class="form-text small text-primary d-none mt-1">
                                <i class="bi bi-info-circle me-1"></i>Nominal ini akan otomatis tercatat di halaman Tabungan & Wishlist.
                            </div>
                            <div id="info_investasi" class="form-text small text-primary d-none mt-1">
                                <i class="bi bi-info-circle me-1"></i>Nominal ini akan otomatis ditambahkan ke Portofolio Investasi.
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-medium text-secondary">Keterangan / Nama Tujuan</label>
                            <input type="text" name="keterangan" class="form-control" placeholder="Contoh: Makan siang, Tabungan SSD, atau RDPU">
                        </div>

                        <button type="submit" name="tambah_transaksi" class="btn btn-navy w-100">
                            Simpan Transaksi
                        </button>
                    </form>
                </div>
            </div>

            <!-- Rekomendasi Alokasi -->
            <div class="panel">
                <div class="panel-header">
                    <span>Alokasi Anggaran vs Realisasi</span>
                </div>
                <div class="panel-body">
                    <form method="POST" class="mb-3 pb-3 border-bottom">
                        <label class="form-label small fw-medium text-secondary">Skema Pembagian:</label>
                        <div class="input-group input-group-sm">
                            <select name="metode_anggaran" class="form-select">
                                <?php foreach ($daftar_metode as $kode => $item): ?>
                                    <option value="<?= $kode ?>" <?= $metode_aktif == $kode ? 'selected' : '' ?>>
                                        <?= $item['nama'] ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" name="ubah_metode" class="btn btn-navy">Terapkan</button>
                        </div>
                        <div class="form-text small text-muted mt-1"><?= $detail_metode['ket'] ?></div>
                    </form>

                    <!-- Pos Pokok -->
                    <div class="mb-3">
                        <div class="d-flex justify-content-between small mb-1">
                            <span class="fw-semibold">Kebutuhan Pokok (<?= $detail_metode['pokok'] * 100 ?>%)</span>
                            <span class="num fw-semibold"><?= formatRupiah($rek_pokok) ?></span>
                        </div>
                        <div class="d-flex justify-content-between small text-muted mb-1 num">
                            <span>Realisasi: <?= formatRupiah($realisasi_pokok) ?></span>
                            <span class="<?= $realisasi_pokok > $rek_pokok ? 'text-danger fw-semibold' : '' ?>">
                                <?= $realisasi_pokok > $rek_pokok ? 'Melebihi batas' : 'Sisa: ' . formatRupiah($rek_pokok - $realisasi_pokok) ?>
                            </span>
                        </div>
                        <div class="progress">
                            <div class="progress-bar <?= $realisasi_pokok > $rek_pokok ? 'bg-danger' : '' ?>" 
                                 style="width: <?= $persen_pakai_pokok ?>%; <?= $realisasi_pokok <= $rek_pokok ? 'background-color: var(--pens-navy);' : '' ?>"></div>
                        </div>
                    </div>

                    <!-- Pos Penunjang -->
                    <div class="mb-3">
                        <div class="d-flex justify-content-between small mb-1">
                            <span class="fw-semibold">Penunjang & Kuliah (<?= $detail_metode['penunjang'] * 100 ?>%)</span>
                            <span class="num fw-semibold"><?= formatRupiah($rek_penunjang) ?></span>
                        </div>
                        <div class="d-flex justify-content-between small text-muted mb-1 num">
                            <span>Realisasi: <?= formatRupiah($realisasi_penunjang) ?></span>
                            <span class="<?= $realisasi_penunjang > $rek_penunjang ? 'text-danger fw-semibold' : '' ?>">
                                <?= $realisasi_penunjang > $rek_penunjang ? 'Melebihi batas' : 'Sisa: ' . formatRupiah($rek_penunjang - $realisasi_penunjang) ?>
                            </span>
                        </div>
                        <div class="progress">
                            <div class="progress-bar <?= $realisasi_penunjang > $rek_penunjang ? 'bg-danger' : '' ?>" 
                                 style="width: <?= $persen_pakai_penunjang ?>%; <?= $realisasi_penunjang <= $rek_penunjang ? 'background-color: var(--pens-gold-dark);' : '' ?>"></div>
                        </div>
                    </div>

                    <!-- Pos Tabungan & Investasi -->
                    <div class="pt-2 border-top">
                        <div class="d-flex justify-content-between small mb-1">
                            <span class="fw-semibold">Tabungan & Investasi (<?= $detail_metode['tabungan'] * 100 ?>%)</span>
                            <span class="num fw-semibold" style="color: var(--pens-navy);"><?= formatRupiah($rek_tabungan) ?></span>
                        </div>
                        <div class="d-flex justify-content-between small text-muted mb-1 num">
                            <span>Teralokasi: <?= formatRupiah($realisasi_simpanan) ?></span>
                            <span class="text-success fw-medium">
                                <?= $realisasi_simpanan >= $rek_tabungan ? 'Target tercapai' : 'Kurang: ' . formatRupiah($rek_tabungan - $realisasi_simpanan) ?>
                            </span>
                        </div>
                        <div class="progress">
                            <div class="progress-bar bg-success" style="width: <?= $persen_pakai_tabungan ?>%;"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Kolom Kanan: Analisis & Mutasi -->
        <div class="col-lg-7">
            <!-- Distribusi & Proyeksi -->
            <div class="panel mb-4">
                <div class="panel-header">
                    <span>Distribusi & Proyeksi Akhir Bulan</span>
                </div>
                <div class="panel-body">
                    <?php if (empty($data_kategori)): ?>
                        <div class="text-center py-4 text-muted small">
                            Belum ada data pengeluaran atau alokasi pada periode <?= $bulan_pilih ?>.
                        </div>
                    <?php else: ?>
                        <div class="p-2.5 px-3 mb-3 rounded small d-flex justify-content-between align-items-center flex-wrap gap-2" 
                             style="background-color: #f1f5f9; border-left: 3px solid <?= $proyeksi_akhir_bulan > $basis_anggaran ? '#dc2626' : 'var(--pens-navy)' ?>;">
                            <div>
                                Rata-rata harian variabel: <strong class="num"><?= formatRupiah($rata_harian_variabel) ?></strong> &bull; 
                                Estimasi akhir bulan: <strong class="num"><?= formatRupiah($proyeksi_akhir_bulan) ?></strong>
                            </div>
                            <span class="badge <?= $proyeksi_akhir_bulan > $basis_anggaran ? 'bg-danger' : 'bg-secondary' ?>">
                                <?= $proyeksi_akhir_bulan > $basis_anggaran ? 'Berpotensi Defisit' : 'Terkendali' ?>
                            </span>
                        </div>

                        <div class="row align-items-center">
                            <div class="col-md-5 mb-3 mb-md-0 d-flex justify-content-center">
                                <div style="width: 175px; height: 175px;">
                                    <canvas id="chartPengeluaran"></canvas>
                                </div>
                            </div>
                            <div class="col-md-7">
                                <?php foreach ($data_kategori as $kat): ?>
                                    <div class="mb-2.5 pb-2 border-bottom">
                                        <div class="d-flex justify-content-between small mb-1">
                                            <span class="fw-medium d-flex align-items-center gap-1.5">
                                                <span class="d-inline-block rounded-circle" style="width: 8px; height: 8px; background-color: <?= $kat['warna'] ?>;"></span>
                                                <?= htmlspecialchars($kat['kategori']) ?> <span class="text-muted">(<?= $kat['persen'] ?>%)</span>
                                            </span>
                                            <span class="fw-semibold num"><?= formatRupiah($kat['total']) ?></span>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div class="progress flex-grow-1 me-3" style="height: 5px;">
                                                <div class="progress-bar" style="width: <?= $kat['persen'] ?>%; background-color: <?= $kat['warna'] ?>;"></div>
                                            </div>
                                            <small class="text-muted num" style="font-size: 0.72rem; white-space: nowrap;">
                                                <?= in_array($kat['kategori'], ['Kos & Listrik', 'Tabungan', 'Investasi']) ? 'Tetap' : 'Est: ' . formatRupiah($kat['estimasi_akhir']) ?>
                                            </small>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Tabel Riwayat Transaksi -->
            <div class="panel overflow-hidden">
                <div class="panel-header">
                    <span>Mutasi Transaksi (<?= $bulan_pilih ?>)</span>
                    <span class="text-muted small fw-normal"><?= mysqli_num_rows($riwayat) ?> entri</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Kategori</th>
                                <th>Keterangan</th>
                                <th class="text-end">Nominal</th>
                                <th class="text-center" style="width: 85px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($riwayat) == 0): ?>
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4 small">Tidak ada mutasi transaksi pada periode ini.</td>
                                </tr>
                            <?php else: ?>
                                <?php while ($row = mysqli_fetch_assoc($riwayat)): ?>
                                    <tr>
                                        <td class="text-muted num" style="white-space: nowrap;"><?= date('d/m/Y', strtotime($row['tanggal'])) ?></td>
                                        <td>
                                            <?php
                                                $tag_class = '';
                                                if ($row['kategori'] == 'Investasi') $tag_class = 'investasi';
                                                elseif ($row['kategori'] == 'Tabungan') $tag_class = 'tabungan';
                                            ?>
                                            <span class="cat-tag <?= $tag_class ?>">
                                                <?= htmlspecialchars($row['kategori']) ?>
                                            </span>
                                        </td>
                                        <td class="text-secondary"><?= htmlspecialchars($row['keterangan'] ?: '-') ?></td>
                                        <td class="text-end fw-semibold num <?= $row['tipe'] == 'pemasukan' ? 'text-success' : 'text-dark' ?>" style="white-space: nowrap;">
                                            <?= $row['tipe'] == 'pemasukan' ? '+' : '-' ?> <?= formatRupiah($row['nominal']) ?>
                                        </td>
                                        <td class="text-center text-nowrap">
                                            <button type="button" class="btn btn-sm btn-link text-secondary p-1" 
                                                    onclick='bukaModalEdit(<?= json_encode($row) ?>)' title="Ubah">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <form method="POST" class="d-inline m-0" onsubmit="return confirm('Hapus catatan transaksi ini?');">
                                                <input type="hidden" name="id_transaksi" value="<?= $row['id'] ?>">
                                                <button type="submit" name="hapus_satu" class="btn btn-sm btn-link text-danger p-1" title="Hapus">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</main>

<!-- Modal Edit -->
<div class="modal fade" id="modalEdit" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 8px; border: 1px solid var(--border-color);">
            <form method="POST">
                <div class="modal-header py-2.5 px-3">
                    <h6 class="modal-title fw-semibold">Ubah Catatan Transaksi</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-3">
                    <input type="hidden" name="id_transaksi" id="edit_id">
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-medium">Jenis</label>
                            <select name="tipe" id="edit_tipe" class="form-select" required>
                                <option value="pengeluaran">Pengeluaran / Alokasi</option>
                                <option value="pemasukan">Pemasukan</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-medium">Kategori</label>
                            <select name="kategori" id="edit_kategori" class="form-select" required>
                                <option value="Makan & Minum">Makan & Minum</option>
                                <option value="Kos & Listrik">Kos & Listrik</option>
                                <option value="Transport & Bensin">Transport & Bensin</option>
                                <option value="Kuota & Kuliah">Kuota & Kuliah</option>
                                <option value="Nongkrong & Hiburan">Nongkrong & Hiburan</option>
                                <option value="Tabungan">Tabungan</option>
                                <option value="Investasi">Investasi</option>
                                <option value="Kiriman / Gaji">Kiriman / Gaji</option>
                                <option value="Lainnya">Lainnya</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-medium">Nominal (Rp)</label>
                        <input type="number" name="nominal" id="edit_nominal" class="form-control num" min="1" required>
                    </div>
                    <div class="row g-2">
                        <div class="col-7">
                            <label class="form-label small fw-medium">Keterangan</label>
                            <input type="text" name="keterangan" id="edit_keterangan" class="form-control">
                        </div>
                        <div class="col-5">
                            <label class="form-label small fw-medium">Tanggal</label>
                            <input type="date" name="tanggal" id="edit_tanggal" class="form-control" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2 px-3 bg-light">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" name="edit_transaksi" class="btn btn-sm btn-navy">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
<?php if (!empty($data_kategori)): ?>
const ctx = document.getElementById('chartPengeluaran').getContext('2d');
new Chart(ctx, {
    type: 'doughnut',
    data: {
        labels: <?= json_encode($chart_labels) ?>,
        datasets: [{
            data: <?= json_encode($chart_values) ?>,
            backgroundColor: <?= json_encode($chart_colors) ?>,
            borderWidth: 2,
            borderColor: '#ffffff'
        }]
    },
    options: {
        cutout: '65%',
        plugins: {
            legend: { display: false }
        }
    }
});
<?php endif; ?>

function cekInfoAlokasi() {
    const kat = document.getElementById('input_kategori').value;
    const infoTab = document.getElementById('info_tabungan');
    const infoInv = document.getElementById('info_investasi');
    
    infoTab.classList.add('d-none');
    infoInv.classList.add('d-none');
    
    if (kat === 'Tabungan') {
        infoTab.classList.remove('d-none');
    } else if (kat === 'Investasi') {
        infoInv.classList.remove('d-none');
    }
}

function bukaModalEdit(data) {
    document.getElementById('edit_id').value = data.id;
    document.getElementById('edit_tipe').value = data.tipe;
    document.getElementById('edit_kategori').value = data.kategori;
    document.getElementById('edit_nominal').value = data.nominal;
    document.getElementById('edit_keterangan').value = data.keterangan;
    document.getElementById('edit_tanggal').value = data.tanggal;
    new bootstrap.Modal(document.getElementById('modalEdit')).show();
}
</script>

</body>
</html>