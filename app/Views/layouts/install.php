<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#102b46">
    <title><?= esc($title ?? 'Instalasi Tata Kelola') ?></title>
    <link rel="stylesheet" href="<?= base_url('assets/css/tatakelola.css') ?>">
    <style>
        .install-wrap { max-width: 860px; margin: 0 auto; padding: 1.5rem 1rem 3rem; }
        .install-brand { text-align: center; margin: 1.2rem 0 1.4rem; }
        .install-brand .mark {
            width: 52px; height: 52px; margin: 0 auto; border-radius: 12px;
            background: #102b46; color: #fff; display: flex; align-items: center; justify-content: center;
            font-weight: 700; font-size: 1.2rem;
        }
        .install-brand h1 { font-size: 1.35rem; margin: .6rem 0 .2rem; }
        .install-brand p { margin: 0; color: var(--text-muted, #667); font-size: .9rem; }
        .install-steps { display: flex; gap: .4rem; flex-wrap: wrap; justify-content: center; margin-bottom: 1.2rem; }
        .install-steps .step {
            border: 1px solid #d9dee6; border-radius: 999px; padding: .3rem .8rem;
            font-size: .8rem; background: #fff; color: #556;
        }
        .install-steps .step.active { background: #102b46; border-color: #102b46; color: #fff; font-weight: 600; }
        .install-card { background: #fff; border: 1px solid #d9dee6; border-radius: 12px; padding: 1.4rem; }
        .req-table { width: 100%; border-collapse: collapse; }
        .req-table th, .req-table td { padding: .55rem .6rem; border-bottom: 1px solid #eef1f5; text-align: left; vertical-align: top; }
        .req-table th { font-size: .8rem; color: #667; }
        .req-badge { display: inline-block; min-width: 74px; text-align: center; border-radius: 999px; padding: .15rem .6rem; font-size: .75rem; font-weight: 600; }
        .req-badge.ok { background: #e6f4ea; color: #137333; }
        .req-badge.bad { background: #fce8e6; color: #b3261e; }
        .req-hint { font-size: .78rem; color: #667; }
        .install-actions { display: flex; gap: .6rem; flex-wrap: wrap; margin-top: 1.2rem; }
        .field-error { color: #b3261e; font-size: .82rem; margin-top: .25rem; }
        .grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
        @media (max-width: 700px) { .grid2 { grid-template-columns: 1fr; } }
    </style>
    <?= $this->renderSection('styles') ?>
</head>
<body>
<div class="install-wrap">
    <div class="install-brand">
        <div class="mark" aria-hidden="true">TK</div>
        <h1>Instalasi Tata Kelola</h1>
        <p>Sistem Manajemen Kepegawaian — penyiapan pertama kali</p>
    </div>

    <?php if (isset($step) && $step !== ''): ?>
        <div class="install-steps" aria-label="Langkah instalasi">
            <?php foreach (['required' => '1. Pemeriksaan', 'form' => '2. Formulir', 'finish' => '3. Migrasi & Seed', 'done' => '4. Selesai'] as $key => $label): ?>
                <span class="step <?= $step === $key ? 'active' : '' ?>"><?= esc($label) ?></span>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (session()->getFlashdata('error')): ?>
        <div class="alert alert-danger" role="alert" style="margin-bottom:1rem;"><?= esc((string) session()->getFlashdata('error')) ?></div>
    <?php endif; ?>

    <?= $this->renderSection('content') ?>
</div>
<?= $this->renderSection('scripts') ?>
</body>
</html>
