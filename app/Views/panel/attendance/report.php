<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <h2 style="margin: 0; font-size: 1.15rem;">Rekap Absensi</h2>
        <span style="display:flex; gap:.5rem; flex-wrap:wrap;">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/absensi/rekap/export?' . http_build_query(['from' => $from, 'to' => $to, 'kind' => $kind, 'employee_id' => $employeeId, 'schedule_id' => $scheduleId ?? 0])) ?>">Unduh CSV (Excel)</a>
            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/absensi/rekap/pdf?' . http_build_query(['from' => $from, 'to' => $to, 'kind' => $kind, 'employee_id' => $employeeId, 'schedule_id' => $scheduleId ?? 0])) ?>">Unduh PDF</a>
        </span>
    </div>

    <form method="get" action="<?= site_url('panel/absensi/rekap') ?>" class="flex wrap gap-2" style="align-items: end;">
        <div style="flex: 0 1 150px;">
            <label class="form-label" for="from">Dari Tanggal</label>
            <input class="form-control" id="from" name="from" type="date" value="<?= esc((string) $from, 'attr') ?>">
        </div>
        <div style="flex: 0 1 150px;">
            <label class="form-label" for="to">Sampai Tanggal</label>
            <input class="form-control" id="to" name="to" type="date" value="<?= esc((string) $to, 'attr') ?>">
        </div>
        <div style="flex: 0 1 210px;">
            <label class="form-label" for="schedule_id">Jadwal Absensi</label>
            <select class="form-control" id="schedule_id" name="schedule_id">
                <option value="0">Semua Jadwal</option>
                <?php foreach (($schedules ?? []) as $sid => $sch): ?>
                    <option value="<?= (int) $sid ?>" <?= (int) ($scheduleId ?? 0) === (int) $sid ? 'selected' : '' ?>>
                        <?= esc((string) $sch['name']) ?> — <?= esc((string) ($kindLabels[$sch['kind']] ?? $sch['kind'])) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex: 0 1 210px;">
            <label class="form-label" for="kind">Jenis Absensi</label>
            <select class="form-control" id="kind" name="kind">
                <option value="">Semua Jenis</option>
                <?php foreach ($kindLabels as $k => $label): ?>
                    <option value="<?= esc($k, 'attr') ?>" <?= ($kind ?? '') === $k ? 'selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex: 1 1 220px;">
            <label class="form-label" for="employee_id">Pegawai</label>
            <select class="form-control" id="employee_id" name="employee_id">
                <option value="0">Semua Pegawai</option>
                <?php foreach ($employees as $emp): ?>
                    <option value="<?= (int) $emp['id'] ?>" <?= (int) ($employeeId ?? 0) === (int) $emp['id'] ? 'selected' : '' ?>>
                        <?= esc((string) $emp['display_name']) ?> (<?= esc((string) $emp['nip']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <button class="btn btn-primary" type="submit">Tampilkan</button>
        <a class="btn btn-outline" href="<?= site_url('panel/absensi/rekap') ?>">Reset</a>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Tanggal</th>
                <th>Jadwal</th>
                <th>Pegawai</th>
                <th>Masuk</th>
                <th>Keluar</th>
                <th>Metode</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($rows)): ?>
                <tr><td colspan="7" style="text-align:center; padding:1.75rem; color:var(--text-muted);">Tidak ada data absensi pada periode ini.</td></tr>
            <?php else: ?>
                <?php foreach ($rows as $r): ?>
                    <?php $st = (string) ($r['status'] ?? 'present'); ?>
                    <tr>
                        <td><?= esc((string) $r['session_date']) ?></td>
                        <td>
                            <?= esc((string) $r['schedule_name']) ?><br>
                            <small style="color:var(--text-muted);"><?= esc((string) ($kindLabels[$r['kind']] ?? $r['kind'])) ?></small>
                        </td>
                        <td>
                            <?= esc((string) ($r['employee_name'] ?? '-')) ?><br>
                            <small style="color:var(--text-muted);"><?= esc((string) ($r['nip'] ?? '')) ?></small>
                        </td>
                        <td>
                            <?= esc(! empty($r['checkin_at']) ? substr((string) $r['checkin_at'], 11, 5) : '-') ?>
                            <?php if (! empty($r['checkin_distance_m'])): ?><br><small style="color:var(--text-muted);">±<?= esc((string) $r['checkin_distance_m']) ?> m</small><?php endif; ?>
                        </td>
                        <td><?= esc(! empty($r['checkout_at']) ? substr((string) $r['checkout_at'], 11, 5) : '-') ?></td>
                        <td>
                            <?= esc((string) ($r['checkin_method'] ?? '-')) ?>
                            <?php if (! empty($r['checkout_method'])): ?> / <?= esc((string) $r['checkout_method']) ?><?php endif; ?>
                        </td>
                        <td>
                            <span class="badge <?= $st === 'present' ? 'badge-success' : 'badge-warning' ?>"><?= esc((string) ($statusLabels[$st] ?? $st)) ?></span>
                            <?php if (! empty($r['manual_note'])): ?><br><small style="color:var(--text-muted);">Manual: <?= esc((string) $r['manual_note']) ?></small><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>
