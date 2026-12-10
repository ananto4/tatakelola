<div class="flex gap-1" style="margin-bottom: 1rem;">
    <a class="btn btn-sm <?= ($tab ?? '') === 'units' ? 'btn-primary' : 'btn-outline' ?>" href="<?= site_url('panel/organisasi') ?>">Unit Kerja</a>
    <a class="btn btn-sm <?= ($tab ?? '') === 'positions' ? 'btn-primary' : 'btn-outline' ?>" href="<?= site_url('panel/organisasi/jabatan') ?>">Jabatan</a>
</div>