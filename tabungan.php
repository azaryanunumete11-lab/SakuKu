<?php
require 'config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id  = $_SESSION['user_id'];
$username = $_SESSION['username'];

// Tambah Target Tabungan / Wishlist Baru
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['tambah_target'])) {
    $nama_target    = mysqli_real_escape_string($conn, trim($_POST['nama_target']));
    $kategori       = mysqli_real_escape_string($conn, $_POST['kategori']);
    $prioritas      = in_array($_POST['prioritas'], ['Tinggi', 'Sedang', 'Rendah']) ? $_POST['prioritas'] : 'Sedang';
    $target_dana    = max(1, (float) $_POST['target_dana']);
    $dana_awal      = isset($_POST['dana_awal']) && $_POST['dana_awal'] !== '' ? max(0, (float) $_POST['dana_awal']) : 0;
    $tenggat_waktu  = !empty($_POST['tenggat_waktu']) ? "'" . mysqli_real_escape_string($conn, $_POST['tenggat_waktu']) . "'" : "NULL";
    $catatan        = mysqli_real_escape_string($conn, trim($_POST['catatan']));

    $status = ($dana_awal >= $target_dana) ? 'Tercapai' : 'Berjalan';

    mysqli_query($conn, "INSERT INTO tabungan (user_id, nama_target, kategori, prioritas, target_dana, dana_terkumpul, tenggat_waktu, status, catatan) 
                         VALUES ('$user_id', '$nama_target', '$kategori', '$prioritas', '$target_dana', '$dana_awal', $tenggat_waktu, '$status', '$catatan')");

    // Jika ada setoran awal dan dicentang potong anggaran bulanan
    if ($dana_awal > 0 && isset($_POST['potong_anggaran'])) {
        $tgl_hari_ini = date('Y-m-d');
        $ket_trans = "Tabungan: $nama_target ($kategori)";
        mysqli_query($conn, "INSERT INTO transaksi (user_id, tipe, kategori, nominal, keterangan, tanggal) 
                             VALUES ('$user_id', 'pengeluaran', 'Tabungan', '$dana_awal', '$ket_trans', '$tgl_hari_ini')");
    }

    header("Location: tabungan.php");
    exit;
}

// Tambah Setoran ke Celengan / Wishlist Tertentu
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['setor_tabungan'])) {
    $id_tab         = (int) $_POST['id_tabungan'];
    $nominal_setor  = max(1, (float) $_POST['nominal_setor']);

    $q_item = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM tabungan WHERE id='$id_tab' AND user_id='$user_id'"));
    if ($q_item) {
        $terkumpul_baru = $q_item['dana_terkumpul'] + $nominal_setor;
        $status_baru    = ($terkumpul_baru >= $q_item['target_dana']) ? 'Tercapai' : 'Berjalan';

        mysqli_query($conn, "UPDATE tabungan SET dana_terkumpul='$terkumpul_baru', status='$status_baru' WHERE id='$id_tab' AND user_id='$user_id'");

        if (isset($_POST['potong_anggaran_setor'])) {
            $tgl_hari_ini = date('Y-m-d');
            $ket_trans = "Setor Tabungan: " . $q_item['nama_target'];
            mysqli_query($conn, "INSERT INTO transaksi (user_id, tipe, kategori, nominal, keterangan, tanggal) 
                                 VALUES ('$user_id', 'pengeluaran', 'Tabungan', '$nominal_setor', '$ket_trans', '$tgl_hari_ini')");
        }
    }
    header("Location: tabungan.php");
    exit;
}

// Tandai Wishlist Sudah Dibeli / Direalisasikan
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['tandai_dibeli'])) {
    $id_tab = (int) $_POST['id_tabungan'];
    mysqli_query($conn, "UPDATE tabungan SET status='Dibeli' WHERE id='$id_tab' AND user_id='$user_id'");
    header("Location: tabungan.php");
    exit;
}

// Hapus Target / Wishlist
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['hapus_tabungan'])) {
    $id_tab = (int) $_POST['id_tabungan'];
    mysqli_query($conn, "DELETE FROM tabungan WHERE id='$id_tab' AND user_id='$user_id'");
    header("Location: tabungan.php");
    exit;
}

// Filter Kategori & Status
$filter_kat    = isset($_GET['kategori']) ? $_GET['kategori'] : 'ALL';
$filter_status = isset($_GET['status']) ? $_GET['status'] : 'AKTIF';

$where_sql = "WHERE user_id='$user_id'";
if ($filter_kat !== 'ALL') {
    $kat_esc = mysqli_real_escape_string($conn, $filter_kat);
    $where_sql .= " AND kategori='$kat_esc'";
}
if ($filter_status === 'AKTIF') {
    $where_sql .= " AND status IN ('Berjalan', 'Tercapai')";
} elseif ($filter_status === 'DIBELI') {
    $where_sql .= " AND status = 'Dibeli'";
}

// Ringkasan Statistik Tabungan
$q_stat = mysqli_fetch_assoc(mysqli_query($conn, "SELECT 
    SUM(CASE WHEN status IN ('Berjalan', 'Tercapai') THEN dana_terkumpul ELSE 0 END) as total_terkumpul,
    SUM(CASE WHEN status IN ('Berjalan', 'Tercapai') THEN target_dana ELSE 0 END) as total_target,
    COUNT(CASE WHEN status = 'Berjalan' THEN 1 END) as jml_berjalan,
    COUNT(CASE WHEN status = 'Tercapai' THEN 1 END) as jml_siap_beli
    FROM tabungan WHERE user_id='$user_id'"));

$total_terkumpul = $q_stat['total_terkumpul'] ?? 0;
$total_target    = $q_stat['total_target'] ?? 0;
$sisa_kebutuhan  = max(0, $total_target - $total_terkumpul);
$jml_berjalan    = $q_stat['jml_berjalan'] ?? 0;
$jml_siap_beli   = $q_stat['jml_siap_beli'] ?? 0;

$daftar_wishlist = mysqli_query($conn, "SELECT * FROM tabungan $where_sql 
    ORDER BY FIELD(status, 'Tercapai', 'Berjalan', 'Dibeli'), FIELD(prioritas, 'Tinggi', 'Sedang', 'Rendah'), id DESC");

$daftar_kategori_wishlist = [
    'Elektronik & Gadget',
    'Komponen / Proyek Kuliah',
    'Otomotif & Kendaraan',
    'Dana Darurat',
    'Outfit & Aksesoris',
    'Liburan & Nongkrong',
    'Sertifikasi & Kursus',
    'Keperluan Kos',
    'Lainnya'
];
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SakuKu — Tabungan & Wishlist Barang</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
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
        .wishlist-card {
            background-color: #ffffff;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 1rem 1.15rem;
            transition: border-color 0.15s;
        }
        .wishlist-card:hover {
            border-color: #94a3b8;
        }
        .wishlist-card.tercapai {
            border-left: 4px solid #16a34a;
        }
        .wishlist-card.dibeli {
            opacity: 0.72;
            background-color: #f8fafc;
        }
        .cat-tag {
            display: inline-block;
            padding: 0.16rem 0.5rem;
            font-size: 0.72rem;
            font-weight: 500;
            border-radius: 4px;
            background-color: #f1f5f9;
            color: #334155;
            border: 1px solid #e2e8f0;
        }
        .prio-Tinggi { background-color: #fef2f2; color: #b91c1c; border-color: #fecaca; }
        .prio-Sedang { background-color: #fefce8; color: #a16207; border-color: #fef08a; }
        .prio-Rendah { background-color: #f0fdf4; color: #15803d; border-color: #bbf7d0; }
        .progress { height: 8px; background-color: #e2e8f0; border-radius: 4px; }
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
                <a class="nav-link active" href="tabungan.php">Tabungan & Wishlist</a>
                <a class="nav-link" href="investasi.php">Portofolio Investasi</a>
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
    <!-- Ringkasan Tabungan & Wishlist -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-6 col-lg-3">
            <div class="metric-card primary-accent">
                <div class="metric-label">Total Dana Terkumpul</div>
                <div class="metric-value num" style="color: var(--pens-navy);"><?= formatRupiah($total_terkumpul) ?></div>
                <div class="small text-muted mt-1">Saldo seluruh celengan aktif</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="metric-card">
                <div class="metric-label">Total Harga Wishlist</div>
                <div class="metric-value num text-dark"><?= formatRupiah($total_target) ?></div>
                <div class="small text-muted mt-1">Akumulasi target barang/tujuan</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="metric-card">
                <div class="metric-label">Kekurangan Dana</div>
                <div class="metric-value num text-danger"><?= formatRupiah($sisa_kebutuhan) ?></div>
                <div class="small text-muted mt-1">Sisa yang perlu ditabung</div>
            </div>
        </div>
        <div class="col-12 col-md-6 col-lg-3">
            <div class="metric-card">
                <div class="metric-label">Status Wishlist</div>
                <div class="metric-value num text-success"><?= $jml_siap_beli ?> Siap Beli</div>
                <div class="small text-muted mt-1"><?= $jml_berjalan ?> target sedang ditabung</div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <!-- Kolom Kiri: Form Tambah Wishlist / Tujuan Tabungan -->
        <div class="col-lg-5">
            <div class="panel">
                <div class="panel-header">
                    <span>Tambah Wishlist / Tujuan Tabungan</span>
                </div>
                <div class="panel-body">
                    <form method="POST">
                        <div class="mb-3">
                            <label class="form-label small fw-medium text-secondary">Nama Barang / Tujuan Uang</label>
                            <input type="text" name="nama_target" class="form-control" placeholder="Contoh: SSD NVMe 1TB, Servis CVT Motor, Dana Darurat" required>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-7">
                                <label class="form-label small fw-medium text-secondary">Kategori</label>
                                <select name="kategori" class="form-select" required>
                                    <?php foreach ($daftar_kategori_wishlist as $kat): ?>
                                        <option value="<?= $kat ?>"><?= $kat ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-5">
                                <label class="form-label small fw-medium text-secondary">Prioritas</label>
                                <select name="prioritas" class="form-select">
                                    <option value="Tinggi">Tinggi (Mendesak)</option>
                                    <option value="Sedang" selected>Sedang</option>
                                    <option value="Rendah">Rendah (Santai)</option>
                                </select>
                            </div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label small fw-medium text-secondary">Harga / Target (Rp)</label>
                                <input type="number" name="target_dana" class="form-control num" placeholder="500000" min="1" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-medium text-secondary">Tabungan Awal (Rp)</label>
                                <input type="number" name="dana_awal" class="form-control num" placeholder="0 (Opsional)" min="0">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-medium text-secondary">Target Waktu Tercapai (Opsional)</label>
                            <input type="date" name="tenggat_waktu" class="form-control">
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-medium text-secondary">Catatan / Link Toko</label>
                            <input type="text" name="catatan" class="form-control" placeholder="Contoh: Merk Samsung, cek promo tanggal kembar">
                        </div>

                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" name="potong_anggaran" id="potong_anggaran" checked>
                            <label class="form-check-label small text-secondary" for="potong_anggaran">
                                Jika ada tabungan awal, potong otomatis dari <strong>Anggaran Bulanan</strong>
                            </label>
                        </div>

                        <button type="submit" name="tambah_target" class="btn btn-navy w-100">
                            Simpan ke Daftar Tabungan
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Kolom Kanan: Daftar Celengan & Wishlist Barang -->
        <div class="col-lg-7">
            <!-- Bar Filter Kategori & Status -->
            <div class="panel mb-3">
                <div class="panel-body py-2.5 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <form method="GET" class="d-flex align-items-center gap-2 flex-wrap m-0 w-100 justify-content-between">
                        <div class="d-flex align-items-center gap-2">
                            <select name="kategori" class="form-select form-select-sm" style="width: auto;" onchange="this.form.submit()">
                                <option value="ALL" <?= $filter_kat === 'ALL' ? 'selected' : '' ?>>Semua Kategori</option>
                                <?php foreach ($daftar_kategori_wishlist as $kat): ?>
                                    <option value="<?= $kat ?>" <?= $filter_kat === $kat ? 'selected' : '' ?>><?= $kat ?></option>
                                <?php endforeach; ?>
                            </select>

                            <select name="status" class="form-select form-select-sm" style="width: auto;" onchange="this.form.submit()">
                                <option value="AKTIF" <?= $filter_status === 'AKTIF' ? 'selected' : '' ?>>Sedang Ditabung & Siap Beli</option>
                                <option value="DIBELI" <?= $filter_status === 'DIBELI' ? 'selected' : '' ?>>Riwayat Sudah Dibeli</option>
                                <option value="SEMUA" <?= $filter_status === 'SEMUA' ? 'selected' : '' ?>>Semua Status</option>
                            </select>
                        </div>
                        <span class="small text-muted"><?= mysqli_num_rows($daftar_wishlist) ?> item</span>
                    </form>
                </div>
            </div>

            <!-- List Kartu Wishlist -->
            <div class="d-flex flex-column gap-3">
                <?php if (mysqli_num_rows($daftar_wishlist) == 0): ?>
                    <div class="panel">
                        <div class="panel-body text-center py-5 text-muted small">
                            Belum ada daftar tabungan atau wishlist barang pada filter ini.
                        </div>
                    </div>
                <?php else: ?>
                    <?php while ($item = mysqli_fetch_assoc($daftar_wishlist)): 
                        $persen = ($item['target_dana'] > 0) ? min(100, round(($item['dana_terkumpul'] / $item['target_dana']) * 100, 1)) : 0;
                        $kurang = max(0, $item['target_dana'] - $item['dana_terkumpul']);
                        
                        // Hitung saran nabung harian jika ada tenggat waktu
                        $saran_harian = '';
                        if (!empty($item['tenggat_waktu']) && $kurang > 0 && $item['status'] === 'Berjalan') {
                            $selisih_hari = (int) ceil((strtotime($item['tenggat_waktu']) - time()) / 86400);
                            if ($selisih_hari > 0) {
                                $per_hari = ceil($kurang / $selisih_hari);
                                $saran_harian = "Saran sisihkan " . formatRupiah($per_hari) . "/hari ($selisih_hari hari lagi)";
                            } else {
                                $saran_harian = "Tenggat waktu sudah lewat";
                            }
                        }
                    ?>
                        <div class="wishlist-card <?= strtolower($item['status']) ?>">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                <div>
                                    <div class="d-flex align-items-center gap-1 flex-wrap mb-1">
                                        <span class="cat-tag"><?= htmlspecialchars($item['kategori']) ?></span>
                                        <span class="cat-tag prio-<?= $item['prioritas'] ?>">Prioritas <?= $item['prioritas'] ?></span>
                                        <?php if ($item['status'] === 'Tercapai'): ?>
                                            <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Dana Terkumpul</span>
                                        <?php elseif ($item['status'] === 'Dibeli'): ?>
                                            <span class="badge bg-secondary">Sudah Dibeli / Terealisasi</span>
                                        <?php endif; ?>
                                    </div>
                                    <h6 class="fw-bold mb-0 text-dark"><?= htmlspecialchars($item['nama_target']) ?></h6>
                                    <?php if (!empty($item['catatan'])): ?>
                                        <div class="small text-muted mt-0.5"><?= htmlspecialchars($item['catatan']) ?></div>
                                    <?php endif; ?>
                                </div>

                                <div class="d-flex align-items-center gap-1 flex-shrink-0">
                                    <?php if ($item['status'] !== 'Dibeli'): ?>
                                        <button type="button" class="btn btn-sm btn-navy" 
                                                onclick='bukaModalSetor(<?= json_encode($item) ?>)'>
                                            <i class="bi bi-plus-lg me-1"></i>Nabung
                                        </button>
                                    <?php endif; ?>

                                    <?php if ($item['status'] === 'Tercapai'): ?>
                                        <form method="POST" class="m-0" onsubmit="return confirm('Tandai wishlist ini sudah dibeli/direalisasikan?');">
                                            <input type="hidden" name="id_tabungan" value="<?= $item['id'] ?>">
                                            <button type="submit" name="tandai_dibeli" class="btn btn-sm btn-success" title="Tandai Sudah Dibeli">
                                                <i class="bi bi-bag-check"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <form method="POST" class="m-0" onsubmit="return confirm('Hapus item wishlist ini?');">
                                        <input type="hidden" name="id_tabungan" value="<?= $item['id'] ?>">
                                        <button type="submit" name="hapus_tabungan" class="btn btn-sm btn-outline-danger" title="Hapus">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>

                            <!-- Progress Bar & Angka -->
                            <div class="d-flex justify-content-between small mb-1 num">
                                <span>Terkumpul: <strong class="text-dark"><?= formatRupiah($item['dana_terkumpul']) ?></strong> <span class="text-muted">(<?= $persen ?>%)</span></span>
                                <span>Target: <strong><?= formatRupiah($item['target_dana']) ?></strong></span>
                            </div>
                            <div class="progress mb-2">
                                <div class="progress-bar <?= $item['status'] === 'Tercapai' || $item['status'] === 'Dibeli' ? 'bg-success' : '' ?>" 
                                     style="width: <?= $persen ?>%; <?= $item['status'] === 'Berjalan' ? 'background-color: var(--pens-navy);' : '' ?>"></div>
                            </div>

                            <div class="d-flex justify-content-between align-items-center small text-muted num">
                                <span><?= $kurang > 0 ? 'Kurang: ' . formatRupiah($kurang) : 'Target dana terpenuhi 100%' ?></span>
                                <?php if (!empty($saran_harian)): ?>
                                    <span class="text-primary fw-medium"><?= $saran_harian ?></span>
                                <?php elseif (!empty($item['tenggat_waktu'])): ?>
                                    <span>Target: <?= date('d M Y', strtotime($item['tenggat_waktu'])) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</main>

<!-- Modal Tambah Setoran Tabungan -->
<div class="modal fade" id="modalSetor" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 8px; border: 1px solid var(--border-color);">
            <form method="POST">
                <div class="modal-header py-2.5 px-3">
                    <h6 class="modal-title fw-semibold" id="judul_modal_setor">Tambah Tabungan</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-3">
                    <input type="hidden" name="id_tabungan" id="setor_id">
                    
                    <div class="p-2.5 rounded bg-light border mb-3 small d-flex justify-content-between num">
                        <span>Sisa kekurangan target:</span>
                        <strong class="text-danger" id="info_kurang_target">Rp 0</strong>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-medium">Nominal yang Ditabung (Rp)</label>
                        <input type="number" name="nominal_setor" id="input_nominal_setor" class="form-control num" min="1" required>
                        <div class="d-flex gap-1 mt-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="isiCepat(10000)">+10rb</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="isiCepat(20000)">+20rb</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="isiCepat(50000)">+50rb</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="isiLunas()">Lunasi Sisa</button>
                        </div>
                    </div>

                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="potong_anggaran_setor" id="potong_anggaran_setor" checked>
                        <label class="form-check-label small text-secondary" for="potong_anggaran_setor">
                            Potong otomatis dari saldo <strong>Anggaran Bulanan</strong> hari ini
                        </label>
                    </div>
                </div>
                <div class="modal-footer py-2 px-3 bg-light">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" name="setor_tabungan" class="btn btn-sm btn-navy">Simpan Setoran</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
let sisaTargetAktif = 0;

function bukaModalSetor(data) {
    document.getElementById('judul_modal_setor').innerText = 'Nabung: ' + data.nama_target;
    document.getElementById('setor_id').value = data.id;
    sisaTargetAktif = Math.max(0, parseFloat(data.target_dana) - parseFloat(data.dana_terkumpul));
    document.getElementById('info_kurang_target').innerText = 'Rp ' + Math.round(sisaTargetAktif).toLocaleString('id-ID');
    document.getElementById('input_nominal_setor').value = '';
    new bootstrap.Modal(document.getElementById('modalSetor')).show();
}

function isiCepat(angka) {
    const input = document.getElementById('input_nominal_setor');
    const saatIni = parseFloat(input.value) || 0;
    input.value = saatIni + angka;
}

function isiLunas() {
    if (sisaTargetAktif > 0) {
        document.getElementById('input_nominal_setor').value = Math.round(sisaTargetAktif);
    }
}
</script>

</body>
</html>