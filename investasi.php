<?php
require 'config.php';
require 'daftar_saham.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id  = $_SESSION['user_id'];
$username = $_SESSION['username'];

$daftar_profil = [
    'konservatif' => [
        'nama'   => 'Konservatif (Dana Darurat / < 1 Tahun)',
        'rdpu'   => 0.70,
        'emas'   => 0.20,
        'saham'  => 0.10,
        'ket'    => 'Prioritas keamanan modal dan pencairan cepat (Reksa Dana Pasar Uang & Emas).'
    ],
    'moderat' => [
        'nama'   => 'Moderat (Target 1 - 3 Tahun / Lulus Kuliah)',
        'rdpu'   => 0.40,
        'emas'   => 0.35,
        'saham'  => 0.25,
        'ket'    => 'Seimbang antara stabilitas Obligasi/Emas dan pertumbuhan Reksa Dana Saham.'
    ],
    'agresif' => [
        'nama'   => 'Agresif (Jangka Panjang > 3 Tahun)',
        'rdpu'   => 0.20,
        'emas'   => 0.20,
        'saham'  => 0.60,
        'ket'    => 'Memaksimalkan pertumbuhan aset pada Saham / Indeks dengan fluktuasi lebih tinggi.'
    ]
];

$profil_aktif  = isset($_GET['profil']) && array_key_exists($_GET['profil'], $daftar_profil) ? $_GET['profil'] : 'konservatif';
$detail_profil = $daftar_profil[$profil_aktif];

// Inisialisasi Watchlist Bawaan jika user baru pertama kali membuka halaman
$cek_wl = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as jml FROM watchlist WHERE user_id='$user_id'"));
if ($cek_wl['jml'] == 0) {
    $default_wl = [
        ['COMPOSITE', 'Indeks Harga Saham Gabungan', 'Indeks'],
        ['BBCA', 'Bank Central Asia Tbk', 'Keuangan'],
        ['BBRI', 'Bank Rakyat Indonesia Tbk', 'Keuangan'],
        ['BMRI', 'Bank Mandiri Tbk', 'Keuangan'],
        ['TLKM', 'Telkom Indonesia Tbk', 'Infrastruktur'],
        ['ASII', 'Astra International Tbk', 'Perindustrian']
    ];
    foreach ($default_wl as $item) {
        mysqli_query($conn, "INSERT IGNORE INTO watchlist (user_id, kode_saham, nama_perusahaan, sektor) 
                             VALUES ('$user_id', '{$item[0]}', '{$item[1]}', '{$item[2]}')");
    }
}

// Tambah dari Katalog ke Watchlist (Bisa multi-pilih)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['simpan_watchlist'])) {
    if (!empty($_POST['pilih_saham']) && is_array($_POST['pilih_saham'])) {
        foreach ($_POST['pilih_saham'] as $kode) {
            $kode_clean   = strtoupper(trim(mysqli_real_escape_string($conn, $kode)));
            $nama_found   = $kode_clean;
            $sektor_found = 'Lainnya';
            foreach ($katalog_saham_idx as $k) {
                if ($k['kode'] === $kode_clean) {
                    $nama_found   = mysqli_real_escape_string($conn, $k['nama']);
                    $sektor_found = mysqli_real_escape_string($conn, $k['sektor']);
                    break;
                }
            }
            mysqli_query($conn, "INSERT IGNORE INTO watchlist (user_id, kode_saham, nama_perusahaan, sektor) 
                                 VALUES ('$user_id', '$kode_clean', '$nama_found', '$sektor_found')");
        }
    }
    // Jika user mengetikkan kode emiten IDX kustom manual
    if (!empty($_POST['kode_manual'])) {
        $kode_m   = strtoupper(trim(preg_replace('/[^A-Za-z0-9]/', '', $_POST['kode_manual'])));
        $nama_m   = !empty($_POST['nama_manual']) ? mysqli_real_escape_string($conn, trim($_POST['nama_manual'])) : $kode_m . ' Tbk';
        $sektor_m = mysqli_real_escape_string($conn, $_POST['sektor_manual'] ?? 'Kustom');
        if (strlen($kode_m) >= 3) {
            mysqli_query($conn, "INSERT IGNORE INTO watchlist (user_id, kode_saham, nama_perusahaan, sektor) 
                                 VALUES ('$user_id', '$kode_m', '$nama_m', '$sektor_m')");
        }
    }
    header("Location: investasi.php?profil=$profil_aktif");
    exit;
}

// Hapus item dari Watchlist
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['hapus_watchlist'])) {
    $id_wl = (int) $_POST['id_wl'];
    mysqli_query($conn, "DELETE FROM watchlist WHERE id='$id_wl' AND user_id='$user_id'");
    header("Location: investasi.php?profil=$profil_aktif");
    exit;
}

// Tambah Aset Investasi & Sinkron ke Anggaran Bulanan
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['tambah_aset'])) {
    $instrumen      = mysqli_real_escape_string($conn, $_POST['instrumen']);
    $nama_aset      = mysqli_real_escape_string($conn, $_POST['nama_aset']);
    $modal_awal     = max(1, (float) $_POST['modal_awal']);
    $nilai_sekarang = isset($_POST['nilai_sekarang']) && $_POST['nilai_sekarang'] !== '' ? max(0, (float) $_POST['nilai_sekarang']) : $modal_awal;
    $tanggal_beli   = $_POST['tanggal_beli'];

    mysqli_query($conn, "INSERT INTO investasi (user_id, instrumen, nama_aset, modal_awal, nilai_sekarang, tanggal_beli) 
                         VALUES ('$user_id', '$instrumen', '$nama_aset', '$modal_awal', '$nilai_sekarang', '$tanggal_beli')");

    if (isset($_POST['potong_anggaran'])) {
        $ket_transaksi = "$nama_aset ($instrumen)";
        mysqli_query($conn, "INSERT INTO transaksi (user_id, tipe, kategori, nominal, keterangan, tanggal) 
                             VALUES ('$user_id', 'pengeluaran', 'Investasi', '$modal_awal', '$ket_transaksi', '$tanggal_beli')");
    }

    header("Location: investasi.php?profil=$profil_aktif");
    exit;
}

// Update Nilai Pasar Aset
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_aset'])) {
    $id_aset        = (int) $_POST['id_aset'];
    $modal_awal     = max(1, (float) $_POST['modal_awal']);
    $nilai_sekarang = max(0, (float) $_POST['nilai_sekarang']);

    mysqli_query($conn, "UPDATE investasi SET modal_awal='$modal_awal', nilai_sekarang='$nilai_sekarang' 
                         WHERE id='$id_aset' AND user_id='$user_id'");
    header("Location: investasi.php?profil=$profil_aktif");
    exit;
}

// Hapus Aset
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['hapus_aset'])) {
    $id_aset = (int) $_POST['id_aset'];
    mysqli_query($conn, "DELETE FROM investasi WHERE id='$id_aset' AND user_id='$user_id'");
    header("Location: investasi.php?profil=$profil_aktif");
    exit;
}

// Ambil Watchlist User
$q_wl = mysqli_query($conn, "SELECT * FROM watchlist WHERE user_id='$user_id' ORDER BY id ASC");
$user_watchlist = [];
$kode_sudah_ada = [];
while ($w = mysqli_fetch_assoc($q_wl)) {
    $user_watchlist[] = $w;
    $kode_sudah_ada[] = $w['kode_saham'];
}

$user_data = mysqli_fetch_assoc(mysqli_query($conn, "SELECT target_bulanan FROM users WHERE id = '$user_id'"));
$saran_investasi_bulanan = ($user_data['target_bulanan'] ?? 1500000) * 0.20;

$q_sum = mysqli_fetch_assoc(mysqli_query($conn, "SELECT SUM(modal_awal) as total_modal, SUM(nilai_sekarang) as total_nilai FROM investasi WHERE user_id='$user_id'"));
$total_modal  = $q_sum['total_modal'] ?? 0;
$total_nilai  = $q_sum['total_nilai'] ?? 0;
$total_profit = $total_nilai - $total_modal;
$persen_roi   = ($total_modal > 0) ? round(($total_profit / $total_modal) * 100, 2) : 0;

$q_dist = mysqli_query($conn, "SELECT instrumen, SUM(nilai_sekarang) as total FROM investasi WHERE user_id='$user_id' GROUP BY instrumen ORDER BY total DESC");
$chart_labels = [];
while ($d = mysqli_fetch_assoc($q_dist)) {
    $chart_labels[] = $d['instrumen'];
}

$daftar_aset = mysqli_query($conn, "SELECT * FROM investasi WHERE user_id='$user_id' ORDER BY nilai_sekarang DESC, id DESC");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SakuKu — Portofolio Investasi & Watchlist IDX</title>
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
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 0.5rem;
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
        .btn-navy { background-color: var(--pens-navy); border-color: var(--pens-navy); color: #fff; }
        .btn-navy:hover { background-color: var(--pens-navy-hover); border-color: var(--pens-navy-hover); color: #fff; }
        .btn-gold { background-color: var(--pens-gold); border-color: var(--pens-gold); color: var(--pens-navy); font-weight: 600; }
        .btn-gold:hover { background-color: var(--pens-gold-dark); border-color: var(--pens-gold-dark); color: #fff; }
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
        /* Styling Watchlist ala Stockbit */
        .wl-list {
            max-height: 390px;
            overflow-y: auto;
        }
        .wl-item {
            padding: 0.65rem 0.9rem;
            border-bottom: 1px solid #f1f5f9;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            cursor: pointer;
            transition: background-color 0.12s;
        }
        .wl-item:hover {
            background-color: #f8fafc;
        }
        .wl-item.active {
            background-color: #eff6ff;
            border-left: 3px solid var(--pens-navy);
        }
        .wl-info {
            min-width: 0;
            flex: 1;
        }
        .wl-ticker {
            font-weight: 700;
            font-size: 0.88rem;
            color: var(--pens-navy);
        }
        .wl-name {
            font-size: 0.72rem;
            color: var(--text-muted);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .wl-quote-box {
            width: 112px;
            height: 44px;
            overflow: hidden;
            flex-shrink: 0;
            pointer-events: none;
            position: relative;
        }
        .wl-quote-inner {
            width: 265px;
            margin-left: -145px;
            margin-top: -6px;
        }
        /* Styling Modal Katalog Saham */
        .katalog-scroll {
            max-height: 310px;
            overflow-y: auto;
            border: 1px solid var(--border-color);
            border-radius: 6px;
        }
        .katalog-row {
            padding: 0.55rem 0.85rem;
            border-bottom: 1px solid #f1f5f9;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .katalog-row:hover {
            background-color: #f8fafc;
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
    <a class="nav-link" href="index.php">Anggaran Bulanan</a>
    <a class="nav-link" href="tabungan.php">Tabungan & Wishlist</a>
    <a class="nav-link active" href="investasi.php">Portofolio Investasi</a>
</nav>
        </div>

        <div class="d-flex align-items-center gap-2">
            <span class="small me-2" style="color: #e2e8f0;">
                <i class="bi bi-person me-1"></i><?= htmlspecialchars($username) ?>
            </span>
            <a href="logout.php" class="btn btn-sm btn-gold">Keluar</a>
        </div>
    </div>
</header>

<main class="container pb-5">
    <!-- Ringkasan Portofolio -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-6 col-lg-3">
            <div class="metric-card primary-accent">
                <div class="metric-label">Total Nilai Portofolio</div>
                <div class="metric-value num" style="color: var(--pens-navy);"><?= formatRupiah($total_nilai) ?></div>
                <div class="small text-muted mt-1">Nilai aset berjalan saat ini</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="metric-card">
                <div class="metric-label">Total Modal Pokok</div>
                <div class="metric-value num text-dark"><?= formatRupiah($total_modal) ?></div>
                <div class="small text-muted mt-1">Akumulasi dana disetor</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="metric-card">
                <div class="metric-label">Imbal Hasil (Gain/Loss)</div>
                <div class="metric-value num <?= $total_profit >= 0 ? 'text-success' : 'text-danger' ?>">
                    <?= ($total_profit >= 0 ? '+' : '') . formatRupiah($total_profit) ?>
                </div>
                <div class="small text-muted mt-1">Selisih nilai pasar vs modal</div>
            </div>
        </div>
        <div class="col-12 col-md-6 col-lg-3">
            <div class="metric-card">
                <div class="metric-label">Persentase Return (ROI)</div>
                <div class="metric-value num <?= $persen_roi >= 0 ? 'text-success' : 'text-danger' ?>">
                    <?= ($persen_roi >= 0 ? '+' : '') . $persen_roi ?>%
                </div>
                <div class="small text-muted mt-1">Performa keseluruhan aset</div>
            </div>
        </div>
    </div>

    <!-- Seksi Pasar IDX & Watchlist Pribadi (Ala Stockbit) -->
    <div class="row g-4 mb-4">
        <!-- Grafik Utama IDX (7 Kolom) -->
        <div class="col-lg-7">
            <div class="panel h-100 overflow-hidden">
                <div class="panel-header">
                    <div>
                        <span id="judul_chart">Indeks Harga Saham Gabungan (IDX:COMPOSITE)</span>
                        <span class="badge bg-light text-secondary border ms-1" style="font-size: 0.68rem;">IDX Live</span>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="catatDariChart()">
                        <i class="bi bi-plus-lg me-1"></i>Catat ke Portofolio
                    </button>
                </div>
                <div class="panel-body p-0" style="height: 390px;">
                    <div id="tv_chart_container" style="width: 100%; height: 100%;"></div>
                </div>
            </div>
        </div>

        <!-- Panel Watchlist Pribadi (5 Kolom di Samping Kanan Grafik) -->
        <div class="col-lg-5">
            <div class="panel h-100 overflow-hidden">
                <div class="panel-header">
                    <span>Watchlist Saya (<?= count($user_watchlist) ?>)</span>
                    <button type="button" class="btn btn-sm btn-navy" data-bs-toggle="modal" data-bs-target="#modalWatchlist">
                        <i class="bi bi-plus-circle me-1"></i>Kelola Saham
                    </button>
                </div>
                <div class="wl-list" id="watchlist_container">
                    <?php if (empty($user_watchlist)): ?>
                        <div class="text-center py-5 text-muted small">
                            Watchlist kosong. Klik <strong>Kelola Saham</strong> untuk menambahkan emiten IDX.
                        </div>
                    <?php else: ?>
                        <?php foreach ($user_watchlist as $idx => $wl): ?>
                            <div class="wl-item <?= $idx === 0 ? 'active' : '' ?>" 
                                 onclick="pilihWatchlist('<?= htmlspecialchars($wl['kode_saham']) ?>', '<?= htmlspecialchars($wl['nama_perusahaan']) ?>', this)">
                                <div class="wl-info">
                                    <div class="d-flex align-items-center gap-1">
                                        <span class="wl-ticker"><?= htmlspecialchars($wl['kode_saham']) ?></span>
                                        <span class="badge bg-light text-secondary border" style="font-size: 0.6rem;"><?= htmlspecialchars($wl['sektor']) ?></span>
                                    </div>
                                    <div class="wl-name" title="<?= htmlspecialchars($wl['nama_perusahaan']) ?>">
                                        <?= htmlspecialchars($wl['nama_perusahaan']) ?>
                                    </div>
                                </div>

                                <div class="d-flex align-items-center gap-1 flex-shrink-0">
                                    <div class="wl-quote-box">
                                        <div class="wl-quote-inner">
                                            <div class="tradingview-widget-container">
                                                <div class="tradingview-widget-container__widget"></div>
                                                <script type="text/javascript" src="https://s3.tradingview.com/external-embedding/embed-widget-single-quote.js" async>
                                                {
                                                    "symbol": "IDX:<?= htmlspecialchars($wl['kode_saham']) ?>",
                                                    "width": 265,
                                                    "isTransparent": true,
                                                    "colorTheme": "light",
                                                    "locale": "id"
                                                }
                                                </script>
                                            </div>
                                        </div>
                                    </div>

                                    <form method="POST" class="m-0" onclick="event.stopPropagation();">
                                        <input type="hidden" name="id_wl" value="<?= $wl['id'] ?>">
                                        <button type="submit" name="hapus_watchlist" class="btn btn-sm btn-link text-muted p-1" title="Hapus dari Watchlist">
                                            <i class="bi bi-x-lg" style="font-size: 0.72rem;"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Seksi Portofolio Pribadi & Simulasi -->
    <div class="row g-4">
        <div class="col-lg-5">
            <!-- Form Catat Aset -->
            <div class="panel mb-4" id="panel_catat_aset">
                <div class="panel-header">
                    <span>Catat Aset Investasi</span>
                </div>
                <div class="panel-body">
                    <form method="POST">
                        <div class="mb-3">
                            <label class="form-label small fw-medium text-secondary">Instrumen</label>
                            <select name="instrumen" id="form_instrumen" class="form-select" required>
                                <option value="Reksa Dana Pasar Uang">Reksa Dana Pasar Uang (RDPU)</option>
                                <option value="Reksa Dana Obligasi">Reksa Dana Pendapatan Tetap / Obligasi</option>
                                <option value="Saham / ETF">Saham / Reksa Dana Saham</option>
                                <option value="Emas Digital">Emas Digital / Antam</option>
                                <option value="Deposito / SBN">Deposito / SBN Ritel</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-medium text-secondary">Nama Produk / Kode Emiten</label>
                            <input type="text" name="nama_aset" id="form_nama_aset" class="form-control" placeholder="Contoh: BBCA, Sucorinvest Money Market, Emas" required>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label small fw-medium text-secondary">Modal Disetor (Rp)</label>
                                <input type="number" name="modal_awal" class="form-control num" placeholder="100000" min="1" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-medium text-secondary">Nilai Saat Ini (Rp)</label>
                                <input type="number" name="nilai_sekarang" class="form-control num" placeholder="Opsional jika baru" min="0">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-medium text-secondary">Tanggal Mulai</label>
                            <input type="date" name="tanggal_beli" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>

                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" name="potong_anggaran" id="potong_anggaran" checked>
                            <label class="form-check-label small text-secondary" for="potong_anggaran">
                                Catat otomatis sebagai pengeluaran di <strong>Anggaran Bulanan</strong>
                            </label>
                        </div>

                        <button type="submit" name="tambah_aset" class="btn btn-navy w-100">Simpan ke Portofolio</button>
                    </form>
                </div>
            </div>

            <!-- Rekomendasi Alokasi Mahasiswa -->
            <div class="panel">
                <div class="panel-header">
                    <span>Rekomendasi Alokasi Investasi</span>
                </div>
                <div class="panel-body">
                    <form method="GET" class="mb-3 pb-3 border-bottom">
                        <label class="form-label small fw-medium text-secondary">Profil Risiko & Tujuan:</label>
                        <select name="profil" class="form-select form-select-sm" onchange="this.form.submit()">
                            <?php foreach ($daftar_profil as $kode => $item): ?>
                                <option value="<?= $kode ?>" <?= $profil_aktif == $kode ? 'selected' : '' ?>>
                                    <?= $item['nama'] ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text small text-muted mt-1"><?= $detail_profil['ket'] ?></div>
                    </form>

                    <div class="small text-muted mb-3">
                        Acuan dana investasi bulanan (20% dari anggaran): <strong class="text-dark num"><?= formatRupiah($saran_investasi_bulanan) ?>/bln</strong>
                    </div>

                    <div class="d-flex justify-content-between small py-2 border-bottom">
                        <span>Reksa Dana Pasar Uang (<?= $detail_profil['rdpu'] * 100 ?>%)</span>
                        <span class="fw-semibold num"><?= formatRupiah($saran_investasi_bulanan * $detail_profil['rdpu']) ?></span>
                    </div>
                    <div class="d-flex justify-content-between small py-2 border-bottom">
                        <span>Emas / Obligasi (<?= $detail_profil['emas'] * 100 ?>%)</span>
                        <span class="fw-semibold num"><?= formatRupiah($saran_investasi_bulanan * $detail_profil['emas']) ?></span>
                    </div>
                    <div class="d-flex justify-content-between small pt-2">
                        <span>Saham / Indeks (<?= $detail_profil['saham'] * 100 ?>%)</span>
                        <span class="fw-semibold num"><?= formatRupiah($saran_investasi_bulanan * $detail_profil['saham']) ?></span>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <!-- Tabel Portofolio -->
            <div class="panel mb-4 overflow-hidden">
                <div class="panel-header">
                    <span>Daftar Kepemilikan Aset</span>
                    <?php if (!empty($chart_labels)): ?>
                        <span class="text-muted small fw-normal"><?= count($chart_labels) ?> jenis instrumen</span>
                    <?php endif; ?>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Aset & Instrumen</th>
                                <th class="text-end">Modal</th>
                                <th class="text-end">Nilai Kini</th>
                                <th class="text-end">Return</th>
                                <th class="text-center" style="width: 85px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($daftar_aset) == 0): ?>
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4 small">Belum ada aset investasi tercatat.</td>
                                </tr>
                            <?php else: ?>
                                <?php while ($aset = mysqli_fetch_assoc($daftar_aset)): 
                                    $gain = $aset['nilai_sekarang'] - $aset['modal_awal'];
                                    $roi  = ($aset['modal_awal'] > 0) ? round(($gain / $aset['modal_awal']) * 100, 1) : 0;
                                ?>
                                    <tr>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= htmlspecialchars($aset['nama_aset']) ?></div>
                                            <span class="cat-tag mt-1"><?= htmlspecialchars($aset['instrumen']) ?></span>
                                        </td>
                                        <td class="text-end num text-muted"><?= formatRupiah($aset['modal_awal']) ?></td>
                                        <td class="text-end num fw-semibold"><?= formatRupiah($aset['nilai_sekarang']) ?></td>
                                        <td class="text-end num small <?= $gain >= 0 ? 'text-success' : 'text-danger' ?>">
                                            <?= ($gain >= 0 ? '+' : '') . formatRupiah($gain) ?><br>
                                            <span class="fw-semibold">(<?= ($roi >= 0 ? '+' : '') . $roi ?>%)</span>
                                        </td>
                                        <td class="text-center text-nowrap">
                                            <button type="button" class="btn btn-sm btn-link text-secondary p-1" 
                                                    onclick='bukaModalUpdate(<?= json_encode($aset) ?>)' title="Update Nilai / Top-Up">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <form method="POST" class="d-inline m-0" onsubmit="return confirm('Hapus aset ini dari portofolio?');">
                                                <input type="hidden" name="id_aset" value="<?= $aset['id'] ?>">
                                                <button type="submit" name="hapus_aset" class="btn btn-sm btn-link text-danger p-1" title="Hapus">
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

            <!-- Kalkulator Simulasi Compound Interest -->
            <div class="panel">
                <div class="panel-header">
                    <span>Simulasi Investasi Rutin (Compound Interest)</span>
                </div>
                <div class="panel-body">
                    <div class="row g-2 mb-3">
                        <div class="col-4">
                            <label class="form-label small fw-medium text-secondary">Setoran / Bulan (Rp)</label>
                            <input type="number" id="sim_bulanan" class="form-control form-control-sm num" value="<?= (int)$saran_investasi_bulanan ?>" min="10000" step="50000" oninput="hitungSimulasi()">
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-medium text-secondary">Durasi (Tahun)</label>
                            <select id="sim_tahun" class="form-select form-select-sm" onchange="hitungSimulasi()">
                                <option value="1">1 Tahun</option>
                                <option value="2">2 Tahun</option>
                                <option value="3" selected>3 Tahun (Lulus D3)</option>
                                <option value="4">4 Tahun (Lulus D4/S1)</option>
                                <option value="5">5 Tahun</option>
                            </select>
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-medium text-secondary">Est. Return / Thn (%)</label>
                            <select id="sim_return" class="form-select form-select-sm" onchange="hitungSimulasi()">
                                <option value="5">5% (RDPU / Deposito)</option>
                                <option value="7" selected>7% (Obligasi / SBN)</option>
                                <option value="10">10% (Emas / Campuran)</option>
                                <option value="12">12% (Saham Indeks)</option>
                            </select>
                        </div>
                    </div>

                    <div class="row g-2 mb-3 text-center">
                        <div class="col-4">
                            <div class="p-2 rounded bg-light border">
                                <div class="small text-muted">Total Modal</div>
                                <div class="fw-bold num small" id="res_modal">Rp 0</div>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="p-2 rounded bg-light border">
                                <div class="small text-muted">Est. Imbal Hasil</div>
                                <div class="fw-bold num small text-success" id="res_bunga">Rp 0</div>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="p-2 rounded border" style="background-color: #f1f5f9; border-color: var(--pens-navy) !important;">
                                <div class="small text-muted">Nilai Akhir</div>
                                <div class="fw-bold num small" style="color: var(--pens-navy);" id="res_akhir">Rp 0</div>
                            </div>
                        </div>
                    </div>

                    <div style="height: 185px;">
                        <canvas id="chartSimulasi"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>
<?php include 'berita_investasi.php'; ?>

<!-- Modal Kelola Watchlist (Pencarian Emiten IDX ala Stockbit) -->
<div class="modal fade" id="modalWatchlist" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content" style="border-radius: 8px; border: 1px solid var(--border-color);">
            <form method="POST">
                <div class="modal-header py-2.5 px-3">
                    <h6 class="modal-title fw-semibold">Pilih Emiten IDX ke Watchlist</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="row g-2 mb-3">
                        <div class="col-md-8">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                                <input type="text" id="cari_saham" class="form-control" placeholder="Cari kode atau nama emiten (contoh: BBCA, Adaro, Telkom, Cimory)..." onkeyup="filterKatalog()">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <select id="filter_sektor" class="form-select form-select-sm" onchange="filterKatalog()">
                                <option value="ALL">Semua Sektor</option>
                                <option value="Indeks">Indeks Utama</option>
                                <option value="Keuangan">Keuangan & Bank</option>
                                <option value="Energi">Energi & Batubara</option>
                                <option value="Bahan Baku">Bahan Baku & Tambang</option>
                                <option value="Konsumer">Konsumer & Ritel</option>
                                <option value="Infrastruktur">Infrastruktur & Telko</option>
                                <option value="Perindustrian">Perindustrian & Otomotif</option>
                                <option value="Teknologi">Teknologi</option>
                                <option value="Kesehatan">Kesehatan</option>
                                <option value="Properti">Properti</option>
                                <option value="Transportasi">Transportasi & Logistik</option>
                            </select>
                        </div>
                    </div>

                    <div class="katalog-scroll mb-3" id="katalog_container">
                        <?php foreach ($katalog_saham_idx as $saham): 
                            $terdaftar = in_array($saham['kode'], $kode_sudah_ada);
                        ?>
                            <label class="katalog-row mb-0" data-kode="<?= strtolower($saham['kode']) ?>" data-nama="<?= strtolower($saham['nama']) ?>" data-sektor="<?= $saham['sektor'] ?>" style="cursor: pointer;">
                                <div class="d-flex align-items-center gap-2">
                                    <input type="checkbox" class="form-check-input mt-0" name="pilih_saham[]" value="<?= $saham['kode'] ?>" <?= $terdaftar ? 'checked disabled' : '' ?>>
                                    <div>
                                        <span class="fw-bold text-dark small"><?= $saham['kode'] ?></span>
                                        <span class="text-secondary small ms-1">— <?= htmlspecialchars($saham['nama']) ?></span>
                                    </div>
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="cat-tag" style="font-size: 0.7rem;"><?= $saham['sektor'] ?></span>
                                    <?php if ($terdaftar): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.68rem;">Di Watchlist</span>
                                    <?php endif; ?>
                                </div>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <div class="p-2.5 rounded bg-light border">
                        <div class="small fw-semibold text-secondary mb-2">Tambah Kode Emiten IDX Lainnya Secara Manual:</div>
                        <div class="row g-2">
                            <div class="col-4">
                                <input type="text" name="kode_manual" class="form-control form-control-sm text-uppercase" placeholder="Kode (mis: ULTJ)" maxlength="10">
                            </div>
                            <div class="col-5">
                                <input type="text" name="nama_manual" class="form-control form-control-sm" placeholder="Nama Perusahaan (opsional)">
                            </div>
                            <div class="col-3">
                                <select name="sektor_manual" class="form-select form-select-sm">
                                    <option value="Konsumer">Konsumer</option>
                                    <option value="Keuangan">Keuangan</option>
                                    <option value="Energi">Energi</option>
                                    <option value="Bahan Baku">Bahan Baku</option>
                                    <option value="Infrastruktur">Infrastruktur</option>
                                    <option value="Perindustrian">Perindustrian</option>
                                    <option value="Teknologi">Teknologi</option>
                                    <option value="Kesehatan">Kesehatan</option>
                                    <option value="Properti">Properti</option>
                                    <option value="Lainnya" selected>Lainnya</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2 px-3 bg-light">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Tutup</button>
                    <button type="submit" name="simpan_watchlist" class="btn btn-sm btn-navy">Tambahkan ke Watchlist</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Update Nilai / Top-up Aset -->
<div class="modal fade" id="modalUpdateAset" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 8px; border: 1px solid var(--border-color);">
            <form method="POST">
                <div class="modal-header py-2.5 px-3">
                    <h6 class="modal-title fw-semibold" id="modal_judul_aset">Update Nilai Aset</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-3">
                    <input type="hidden" name="id_aset" id="upd_id">
                    <div class="mb-3">
                        <label class="form-label small fw-medium">Total Modal Pokok (Rp)</label>
                        <input type="number" name="modal_awal" id="upd_modal" class="form-control num" min="1" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-medium">Nilai Pasar Saat Ini (Rp)</label>
                        <input type="number" name="nilai_sekarang" id="upd_nilai" class="form-control num" min="0" required>
                    </div>
                </div>
                <div class="modal-footer py-2 px-3 bg-light">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" name="update_aset" class="btn btn-sm btn-navy">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script type="text/javascript" src="https://s3.tradingview.com/tv.js"></script>
<script>
let kodeAktif = '<?= !empty($user_watchlist) ? htmlspecialchars($user_watchlist[0]['kode_saham']) : 'COMPOSITE' ?>';
let namaAktif = '<?= !empty($user_watchlist) ? htmlspecialchars($user_watchlist[0]['nama_perusahaan']) : 'Indeks Harga Saham Gabungan' ?>';

function renderChartIDX(kode) {
    document.getElementById('tv_chart_container').innerHTML = '';
    new TradingView.widget({
        "autosize": true,
        "symbol": "IDX:" + kode,
        "interval": "D",
        "timezone": "Asia/Jakarta",
        "theme": "light",
        "style": "3",
        "locale": "id",
        "toolbar_bg": "#f8fafc",
        "enable_publishing": false,
        "hide_top_toolbar": false,
        "hide_legend": false,
        "save_image": false,
        "container_id": "tv_chart_container"
    });
}

function pilihWatchlist(kode, nama, el) {
    kodeAktif = kode;
    namaAktif = nama;
    document.getElementById('judul_chart').innerText = nama + ' (IDX:' + kode + ')';
    document.querySelectorAll('.wl-item').forEach(item => item.classList.remove('active'));
    el.classList.add('active');
    renderChartIDX(kode);
}

function catatDariChart() {
    document.getElementById('form_instrumen').value = 'Saham / ETF';
    document.getElementById('form_nama_aset').value = kodeAktif + ' - ' + namaAktif;
    document.getElementById('panel_catat_aset').scrollIntoView({ behavior: 'smooth' });
    document.getElementById('form_nama_aset').focus();
}

function filterKatalog() {
    const keyword = document.getElementById('cari_saham').value.toLowerCase();
    const sektor  = document.getElementById('filter_sektor').value;
    const rows    = document.querySelectorAll('#katalog_container .katalog-row');

    rows.forEach(row => {
        const kode = row.getAttribute('data-kode');
        const nama = row.getAttribute('data-nama');
        const sek  = row.getAttribute('data-sektor');

        const cocokTeks   = kode.includes(keyword) || nama.includes(keyword);
        const cocokSektor = (sektor === 'ALL') || (sek === sektor);

        row.style.display = (cocokTeks && cocokSektor) ? 'flex' : 'none';
    });
}

document.getElementById('judul_chart').innerText = namaAktif + ' (IDX:' + kodeAktif + ')';
renderChartIDX(kodeAktif);

function bukaModalUpdate(data) {
    document.getElementById('modal_judul_aset').innerText = 'Update: ' + data.nama_aset;
    document.getElementById('upd_id').value = data.id;
    document.getElementById('upd_modal').value = data.modal_awal;
    document.getElementById('upd_nilai').value = data.nilai_sekarang;
    new bootstrap.Modal(document.getElementById('modalUpdateAset')).show();
}

function formatRp(angka) {
    return 'Rp ' + Math.round(angka).toLocaleString('id-ID');
}

let simChart = null;
function hitungSimulasi() {
    const pmt   = parseFloat(document.getElementById('sim_bulanan').value) || 0;
    const tahun = parseInt(document.getElementById('sim_tahun').value) || 1;
    const rate  = (parseFloat(document.getElementById('sim_return').value) || 0) / 100 / 12;
    const bulan = tahun * 12;

    let labels = ['Awal'];
    let dataModal = [0];
    let dataTotal = [0];

    let saldo = 0;
    let modal = 0;

    for (let m = 1; m <= bulan; m++) {
        modal += pmt;
        saldo = (saldo + pmt) * (1 + rate);
        if (m % 12 === 0) {
            labels.push('Thn ' + (m / 12));
            dataModal.push(Math.round(modal));
            dataTotal.push(Math.round(saldo));
        }
    }

    document.getElementById('res_modal').innerText = formatRp(modal);
    document.getElementById('res_bunga').innerText = '+' + formatRp(saldo - modal);
    document.getElementById('res_akhir').innerText = formatRp(saldo);

    const ctx = document.getElementById('chartSimulasi').getContext('2d');
    if (simChart) simChart.destroy();
    simChart = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [
                {
                    label: 'Modal Pokok',
                    data: dataModal,
                    backgroundColor: '#94a3b8',
                    borderRadius: 4
                },
                {
                    label: 'Total Nilai + Imbal Hasil',
                    data: dataTotal,
                    backgroundColor: '#0c2d57',
                    borderRadius: 4
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } } },
            scales: {
                y: { ticks: { callback: v => 'Rp ' + (v/1000000).toFixed(1) + 'jt', font: { size: 10 } } },
                x: { ticks: { font: { size: 11 } } }
            }
        }
    });
}

hitungSimulasi();
</script>

</body>
</html>