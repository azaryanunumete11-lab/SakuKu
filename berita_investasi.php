<?php
function ambilBeritaInvestasi($limit = 6) {
    $cache_file = __DIR__ . '/cache_berita.json';
    $cache_time = 900; // Refresh otomatis setiap 15 menit (900 detik)

    // Gunakan cache jika masih baru agar loading cepat
    if (file_exists($cache_file) && (time() - filemtime($cache_file) < $cache_time)) {
        $cached = json_decode(file_get_contents($cache_file), true);
        if (!empty($cached)) {
            return array_slice($cached, 0, $limit);
        }
    }

    // Daftar sumber RSS resmi kanal Pasar Modal & Investasi
    $feeds = [
        [
            'sumber' => 'CNBC Indonesia',
            'url'    => 'https://www.cnbcindonesia.com/market/rss'
        ],
        [
            'sumber' => 'Kontan Investasi',
            'url'    => 'https://investasi.kontan.co.id/rss'
        ],
        [
            'sumber' => 'Bisnis Market',
            'url'    => 'https://market.bisnis.com/rss'
        ]
    ];

    $semua_berita = [];

    foreach ($feeds as $feed) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $feed['url']);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 4);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)');
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        $xml_string = curl_exec($ch);
        curl_close($ch);

        if ($xml_string) {
            libxml_use_internal_errors(true);
            $xml = simplexml_load_string($xml_string);
            if ($xml && isset($xml->channel->item)) {
                $count = 0;
                foreach ($xml->channel->item as $item) {
                    if ($count >= 4) break;
                    $pubDate = isset($item->pubDate) ? strtotime((string)$item->pubDate) : time();
                    $semua_berita[] = [
                        'sumber'    => $feed['sumber'],
                        'judul'     => trim((string)$item->title),
                        'link'      => trim((string)$item->link),
                        'timestamp' => $pubDate,
                        'waktu'     => date('d M Y, H:i', $pubDate) . ' WIB'
                    ];
                    $count++;
                }
            }
        }
    }

    // Urutkan dari berita paling baru
    usort($semua_berita, function($a, $b) {
        return $b['timestamp'] - $a['timestamp'];
    });

    if (!empty($semua_berita)) {
        file_put_contents($cache_file, json_encode($semua_berita));
    }

    return array_slice($semua_berita, 0, $limit);
}

$daftar_berita = ambilBeritaInvestasi(6);
?>

<div class="panel mt-4">
    <div class="panel-header">
        <div>
            <i class="bi bi-newspaper me-1" style="color: var(--pens-navy);"></i>
            <span>Berita Pasar Modal & Investasi Terkini</span>
        </div>
        <span class="badge bg-light text-secondary border" style="font-size: 0.7rem;">Auto-Update RSS</span>
    </div>
    <div class="panel-body">
        <?php if (empty($daftar_berita)): ?>
            <div class="text-center text-muted small py-3">
                Berita belum dapat dimuat (periksa koneksi internet XAMPP atau ekstensi cURL PHP).
            </div>
        <?php else: ?>
            <div class="row g-3">
                <?php foreach ($daftar_berita as $b): ?>
                    <div class="col-md-6 col-lg-4">
                        <a href="<?= htmlspecialchars($b['link']) ?>" target="_blank" rel="noopener noreferrer" 
                           class="text-decoration-none d-block h-100 p-3 rounded border bg-white" 
                           style="transition: border-color 0.15s, background-color 0.15s;"
                           onmouseover="this.style.borderColor='var(--pens-navy)'; this.style.backgroundColor='#f8fafc';"
                           onmouseout="this.style.borderColor='#e2e8f0'; this.style.backgroundColor='#ffffff';">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="badge" style="background-color: rgba(12, 45, 87, 0.08); color: var(--pens-navy); font-size: 0.68rem;">
                                    <?= htmlspecialchars($b['sumber']) ?>
                                </span>
                                <span class="text-muted" style="font-size: 0.7rem;"><?= $b['waktu'] ?></span>
                            </div>
                            <div class="fw-semibold text-dark small lh-sm" style="display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden;">
                                <?= htmlspecialchars($b['judul']) ?>
                            </div>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>