<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tata Kelola — CodeIgniter 4</title>
    <style>
        :root {
            --bg: #f4f6f9;
            --surface: #ffffff;
            --text: #182230;
            --muted: #5b687a;
            --border: #e2e8f0;
            --primary: #0f4c81;
            --primary-hover: #0b3961;
            --accent-bg: #eef5fc;
            --accent-text: #0f4c81;
            --shadow: 0 10px 30px rgba(15, 23, 42, 0.06);
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: linear-gradient(180deg, #eef3f8 0%, var(--bg) 100%);
            color: var(--text);
            min-height: 100vh;
            line-height: 1.6;
        }

        .container {
            max-width: 900px;
            margin: 0 auto;
            padding: 3rem 1.25rem;
        }

        .hero {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 1.5rem;
            margin-bottom: 1.5rem;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            background: var(--accent-bg);
            color: var(--accent-text);
            font-size: 0.82rem;
            font-weight: 600;
            padding: 0.3rem 0.75rem;
            border-radius: 999px;
            margin-bottom: 0.75rem;
        }

        h1 {
            margin: 0 0 0.4rem;
            font-size: 1.85rem;
            letter-spacing: -0.02em;
        }

        .subtitle {
            margin: 0;
            color: var(--muted);
            max-width: 540px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            padding: 0.7rem 1.25rem;
            background: var(--primary);
            color: #fff;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.95rem;
            border-radius: 10px;
            transition: background-color 0.15s ease, transform 0.15s ease;
            white-space: nowrap;
        }

        .btn:hover {
            background: var(--primary-hover);
            transform: translateY(-1px);
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
        }

        .card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 1.35rem;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.03);
        }

        .card-label {
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--muted);
            font-weight: 700;
            margin-bottom: 0.35rem;
        }

        .card-value {
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--text);
            margin: 0;
        }

        .card-desc {
            margin: 0.35rem 0 0;
            font-size: 0.9rem;
            color: var(--muted);
        }

        code {
            background: #f1f5f9;
            padding: 0.15rem 0.4rem;
            border-radius: 6px;
            font-size: 0.88em;
        }
    </style>
</head>
<body>
    <main class="container">
        <section class="hero">
            <div>
                <span class="badge">CodeIgniter 4 &bull; Signed Release Ready</span>
                <h1>Aplikasi Tata Kelola fix</h1>
                <p class="subtitle">
                    Pondasi aplikasi CodeIgniter 4 dengan verifikasi tanda tangan digital RSA SHA-256,
                    checksum SHA-256, dan pembaruan otomatis dari GitHub.
                </p>
            </div>
            <a class="btn" href="<?= site_url('updater') ?>">
                <span>Cek Pembaruan</span>
                <span aria-hidden="true">&rarr;</span>
            </a>
        </section>

        <section class="grid" aria-label="Informasi Versi dan Sistem">
            <article class="card">
                <div class="card-label">Versi Terpasang</div>
                <p class="card-value">v<?= esc($local['name'] ?? '1.0.0') ?></p>
                <p class="card-desc">Build aktif: <code>#<?= esc((string) ($local['build'] ?? 1)) ?></code></p>
            </article>

            <article class="card">
                <div class="card-label">Tanggal Rilis Lokal</div>
                <p class="card-value"><?= esc($local['version'] !== '' ? $local['version'] : '-') ?></p>
                <p class="card-desc">Tercatat pada manifes <code>version.json</code></p>
            </article>

            <article class="card">
                <div class="card-label">Integritas Paket</div>
                <p class="card-value">RSA + SHA-256</p>
                <p class="card-desc">Diverifikasi lewat <code>integrity.json</code> &amp; <code>version.sig</code></p>
            </article>
        </section>
    </main>
</body>
</html>