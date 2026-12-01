<?php
require 'config.php';

if (isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim(mysqli_real_escape_string($conn, $_POST['username']));
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $target   = max(1, (float) $_POST['target_bulanan']);

    if (strlen($username) < 3) {
        $error = "Username minimal 3 karakter.";
    } else {
        $cek = mysqli_query($conn, "SELECT id FROM users WHERE username = '$username'");
        if (mysqli_num_rows($cek) > 0) {
            $error = "Username sudah terdaftar, silakan pilih yang lain.";
        } else {
            $query = "INSERT INTO users (username, password, target_bulanan) VALUES ('$username', '$password', '$target')";
            if (mysqli_query($conn, $query)) {
                header("Location: login.php?registered=1");
                exit;
            } else {
                $error = "Gagal memproses pendaftaran.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pendaftaran Akun — SakuKu</title>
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
        }
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background-color: #f1f5f9;
            min-height: 100vh;
            display: flex;
            align-items: center;
            color: #0f172a;
        }
        .login-box {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-top: 4px solid var(--pens-navy);
            border-radius: 8px;
            padding: 2rem;
        }
        .brand-mark {
            width: 34px;
            height: 34px;
            background-color: var(--pens-navy);
            color: var(--pens-gold);
            font-weight: 700;
            font-size: 0.9rem;
            border-radius: 6px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .form-control {
            border-radius: 6px;
            border: 1px solid #cbd5e1;
            font-size: 0.9rem;
            padding: 0.55rem 0.8rem;
        }
        .form-control:focus {
            border-color: var(--pens-navy);
            box-shadow: 0 0 0 2px rgba(12, 45, 87, 0.12);
        }
        .btn-navy {
            background-color: var(--pens-navy);
            border-color: var(--pens-navy);
            color: #ffffff;
            font-weight: 600;
            font-size: 0.9rem;
            border-radius: 6px;
            padding: 0.55rem;
        }
        .btn-navy:hover {
            background-color: var(--pens-navy-hover);
            border-color: var(--pens-navy-hover);
            color: #ffffff;
        }
    </style>
</head>
<body>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-sm-9 col-md-6 col-lg-4">
            <div class="login-box">
                <div class="d-flex align-items-center gap-2 mb-4">
                    <img src="logo-pens.png" alt="Logo PENS" style="width: 38px; height: 38px; object-fit: contain;">
                    <div>
                        <div class="fw-bold lh-1" style="color: var(--pens-navy);">SakuKu</div>
                        <div class="text-muted" style="font-size: 0.75rem;">Sistem Keuangan Pribadi</div>
                    </div>
                </div>

                <h5 class="fw-bold mb-1">Pendaftaran Akun</h5>
                <p class="text-muted small mb-4">Buat akun pribadi untuk mulai mencatat anggaran bulanan.</p>

                <?php if ($error): ?>
                    <div class="alert alert-danger py-2 small rounded-1">
                        <?= $error ?>
                    </div>
                <?php endif; ?>

                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label small fw-medium text-secondary">Username</label>
                        <input type="text" name="username" class="form-control" required autofocus>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-medium text-secondary">Kata Sandi</label>
                        <div class="input-group">
                            <input type="password" name="password" id="reg_pass" class="form-control" required>
                            <button class="btn btn-outline-secondary" type="button" onclick="togglePass('reg_pass', this)" style="border-color: #cbd5e1;">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label small fw-medium text-secondary">Estimasi Anggaran Bulanan (Rp)</label>
                        <input type="number" name="target_bulanan" class="form-control" value="1500000" min="1" required>
                        <div class="form-text small">Dapat disesuaikan kembali di dalam dashboard.</div>
                    </div>

                    <button type="submit" class="btn btn-navy w-100 mb-3">Daftar</button>
                </form>

                <div class="text-center pt-3 border-top small text-secondary">
                    Sudah terdaftar? <a href="login.php" class="fw-semibold text-decoration-none" style="color: var(--pens-navy);">Masuk di sini</a>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function togglePass(id, btn) {
    const el = document.getElementById(id);
    const ic = btn.querySelector('i');
    if (el.type === 'password') {
        el.type = 'text';
        ic.classList.replace('bi-eye', 'bi-eye-slash');
    } else {
        el.type = 'password';
        ic.classList.replace('bi-eye-slash', 'bi-eye');
    }
}
</script>
</body>
</html>