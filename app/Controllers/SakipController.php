<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Libraries\DompdfRenderer;
use App\Libraries\Notifier;
use App\Libraries\SakipService;
use App\Libraries\SakipTemplateService;
use App\Models\EmployeeModel;
use App\Models\SakipAchievementModel;
use App\Models\SakipCollectionPeriodModel;
use App\Models\SakipEvidenceModel;
use App\Models\SakipIndicatorModel;
use App\Models\SakipIndicatorTargetModel;
use App\Models\SakipMonthlyTargetModel;
use App\Models\SakipPerformanceAgreementModel;
use App\Models\SakipStrategicGoalModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

/**
 * SAKIP — Pengumpulan Capaian Kinerja Bulanan.
 *
 * Alur: pengelola menyusun Sasaran Strategis + IKU + Perjanjian
 * Kinerja (PK) tahunan dan membuka periode pengumpulan bulanan;
 * PIC mengisi realisasi per IKU per bulan + bukti; verifikator
 * per IKU memverifikasi / mengembalikan untuk koreksi; rekap
 * bulanan/triwulanan/tahunan dihitung otomatis (agregasi IKU).
 *
 * Permission grup route: sakip.manage,sakip.report,sakip.verify (OR).
 * Aksi dicek ulang di controller:
 *   - master (SS/IKU/PK/periode): sakip.manage
 *   - pengisian: PIC snapshot pada target (atau sakip.manage)
 *   - verifikasi: verifikator snapshot pada target (atau sakip.manage),
 *     tidak boleh memverifikasi isian sendiri
 *   - rekap: sakip.manage (atau pemegang sakip.verify untuk IKU-nya)
 */
class SakipController extends Controller
{
    private const ATTACH_DIR = 'uploads/sakip';
    private const ATTACH_MAX_KB = 10240;

    private const ATTACH_MIMES = [
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'application/vnd.ms-powerpoint',
        'image/jpeg',
        'image/png',
        'image/webp',
        'text/plain',
        'text/csv',
    ];

    private SakipService $svc;

    public function __construct()
    {
        $this->svc = new SakipService();
    }

    /* ------------------------------------------------------------------
     | Ringkasan
     * ------------------------------------------------------------------ */

    public function index()
    {
        helper(['url']);

        $db             = Database::connect();
        $employeeId     = $this->employeeId();
        $canManage      = can('sakip.manage');
        $canReport      = can('sakip.report');
        $canVerify      = can('sakip.verify');
        $year           = (int) ($this->request->getGet('year') ?: active_year());

        $agreement = $db->table('sakip_performance_agreements')
            ->where('year', $year)
            ->get()->getRowArray();

        $goals = [];
        $recap = [];
        $myTargets = [];
        $myPendingVerify = 0;
        $currentPeriod = $this->svc->collectionPeriod((int) date('Y'), (int) date('n'));

        if ($agreement) {
            $goals = $db->table('sakip_strategic_goals')
                ->orderBy('sort_order', 'ASC')->orderBy('code', 'ASC')
                ->get()->getResultArray();

            if ($canManage || $canVerify) {
                $recap = $this->svc->recapRows((int) $agreement['id'], range(1, 12));
            }
            if ($employeeId && $canReport) {
                $myTargets = $db->table('sakip_indicator_targets t')
                    ->select('t.*, a.year AS agreement_year')
                    ->join('sakip_performance_agreements a', 'a.id = t.agreement_id', 'inner')
                    ->where('t.pic_employee_id', $employeeId)
                    ->where('a.year', $year)
                    ->orderBy('t.code_snapshot', 'ASC')
                    ->get()->getResultArray();
            }
            if ($employeeId && $canVerify) {
                $myPendingVerify = $this->pendingVerifyCount($employeeId, $canManage);
            }
        }

        return view('panel/sakip/index', [
            'title'             => 'Kinerja SAKIP — Tata Kelola',
            'pageHeading'       => 'Kinerja SAKIP',
            'activeMenu'        => 'sakip',
            'year'              => $year,
            'agreement'         => $agreement,
            'goals'             => $goals,
            'recap'             => $recap,
            'myTargets'         => $myTargets,
            'canManage'         => $canManage,
            'canReport'         => $canReport,
            'canVerify'         => $canVerify,
            'myPendingVerify'   => $myPendingVerify,
            'currentPeriod'     => $currentPeriod,
            'svc'               => $this->svc,
        ]);
    }

    /* ------------------------------------------------------------------
     | Sasaran Strategis (master, sakip.manage)
     * ------------------------------------------------------------------ */

    public function goals()
    {
        helper(['url']);

        if (! can('sakip.manage')) {
            return redirect()->to(site_url('panel/sakip'))->with('error', 'Hanya pengelola SAKIP yang dapat mengelola Sasaran Strategis.');
        }

        $goals = Database::connect()->table('sakip_strategic_goals')
            ->orderBy('sort_order', 'ASC')->orderBy('code', 'ASC')
            ->get()->getResultArray();

        return view('panel/sakip/goals', [
            'title'       => 'Sasaran Strategis SAKIP — Tata Kelola',
            'pageHeading' => 'Sasaran Strategis',
            'activeMenu'  => 'sakip_goals',
            'goals'       => $goals,
        ]);
    }

    public function storeGoal()
    {
        helper(['url']);

        if (! can('sakip.manage')) {
            return redirect()->to(site_url('panel/sakip/sasaran'))->with('error', 'Hanya pengelola SAKIP.');
        }

        $code  = trim((string) ($this->request->getPost('code') ?? ''));
        $title = trim((string) ($this->request->getPost('title') ?? ''));

        if ($code === '' || $title === '') {
            return redirect()->back()->withInput()->with('error', 'Kode dan judul Sasaran Strategis wajib diisi.');
        }

        $exists = Database::connect()->table('sakip_strategic_goals')->where('code', $code)->countAllResults();
        if ($exists > 0) {
            return redirect()->back()->withInput()->with('error', 'Kode Sasaran Strategis sudah dipakai.');
        }

        $id = (new SakipStrategicGoalModel())->insert([
            'code'        => $code,
            'title'       => $title,
            'description' => trim((string) ($this->request->getPost('description') ?? '')) ?: null,
            'sort_order'  => (int) ($this->request->getPost('sort_order') ?? 0),
        ], true);

        AuditLog::record('sakip.goal.create', 'sakip_strategic_goal', (int) $id, ['code' => $code]);

        return redirect()->to(site_url('panel/sakip/sasaran'))->with('success', 'Sasaran Strategis berhasil ditambahkan.');
    }

    /**
     * Perbarui Sasaran Strategis. Kode TIDAK dapat diubah (terkunci setelah
     * dibuat —IKU dan snapshot target PK merujuk padanya); hanya judul,
     * keterangan, dan urutan yang boleh berubah.
     */
    public function updateGoal(int $id)
    {
        helper(['url']);

        if (! can('sakip.manage')) {
            return redirect()->to(site_url('panel/sakip/sasaran'))->with('error', 'Hanya pengelola SAKIP.');
        }

        $model = new SakipStrategicGoalModel();
        $goal  = $model->find($id);
        if ($goal === null) {
            return redirect()->to(site_url('panel/sakip/sasaran'))->with('error', 'Sasaran Strategis tidak ditemukan.');
        }

        $title = trim((string) ($this->request->getPost('title') ?? ''));
        if ($title === '') {
            return redirect()->to(site_url('panel/sakip/sasaran'))->with('error', 'Judul Sasaran Strategis wajib diisi.');
        }
        if (mb_strlen($title) > 255) {
            $title = mb_substr($title, 0, 255);
        }

        $model->update((int) $id, [
            'title'       => $title,
            'description' => trim((string) ($this->request->getPost('description') ?? '')) ?: null,
            'sort_order'  => (int) ($this->request->getPost('sort_order') ?? 0),
        ]);
        AuditLog::record('sakip.goal.update', 'sakip_strategic_goal', (int) $id, ['code' => (string) $goal['code']]);

        return redirect()->to(site_url('panel/sakip/sasaran'))->with('success', 'Sasaran Strategis berhasil diperbarui. Kode tetap terkunci.');
    }

    public function deleteGoal(int $id)
    {
        helper(['url']);

        if (! can('sakip.manage')) {
            return redirect()->to(site_url('panel/sakip/sasaran'))->with('error', 'Hanya pengelola SAKIP.');
        }

        // Guard: sasaran yang masih direferensikan IKU/PK aktif tidak boleh
        // dihapus (mencegah data "berdiri sendiri" tanpa disadari).
        $db   = Database::connect();
        $goal = $db->table('sakip_strategic_goals')->where('id', $id)->get()->getRowArray();
        if ($goal === null) {
            return redirect()->to(site_url('panel/sakip/sasaran'))->with('error', 'Sasaran Strategis tidak ditemukan.');
        }
        $ikuCount = (int) $db->table('sakip_indicators')->where('goal_id', $id)->countAllResults();
        if ($ikuCount > 0) {
            return redirect()->to(site_url('panel/sakip/sasaran'))
                ->with('error', 'Sasaran masih dipakai ' . $ikuCount . ' IKU. Pindahkan atau hapus IKU tersebut terlebih dahulu.');
        }
        $targetRefs = (int) $db->table('sakip_indicator_targets t')
            ->join('sakip_performance_agreements a', 'a.id = t.agreement_id', 'left')
            ->where('t.strategic_goal_id', $id)
            ->whereIn('a.status', ['draft', 'active'])
            ->countAllResults();
        if ($targetRefs > 0) {
            return redirect()->to(site_url('panel/sakip/sasaran'))
                ->with('error', 'Sasaran masih direferensikan target pada Perjanjian Kinerja draft/aktif. Lepas tautan tersebut terlebih dahulu.');
        }

        (new SakipStrategicGoalModel())->delete($id);
        AuditLog::record('sakip.goal.delete', 'sakip_strategic_goal', $id, []);

        return redirect()->to(site_url('panel/sakip/sasaran'))->with('success', 'Sasaran Strategis dihapus.');
    }

    /* ------------------------------------------------------------------
     | Indikator Kinerja (master IKU, sakip.manage)
     * ------------------------------------------------------------------ */

    public function indicators()
    {
        helper(['url']);

        if (! can('sakip.manage')) {
            return redirect()->to(site_url('panel/sakip'))->with('error', 'Hanya pengelola SAKIP yang dapat mengelola IKU.');
        }

        $db = Database::connect();
        $indicators = $db->table('sakip_indicators i')
            ->select('i.*, g.code AS goal_code, g.title AS goal_title')
            ->join('sakip_strategic_goals g', 'g.id = i.goal_id', 'left')
            ->orderBy('g.sort_order', 'ASC')->orderBy('i.code', 'ASC')
            ->get()->getResultArray();

        return view('panel/sakip/indicators', [
            'title'       => 'Indikator Kinerja (IKU) — Tata Kelola',
            'pageHeading' => 'Indikator Kinerja (IKU)',
            'activeMenu'  => 'sakip_indicators',
            'indicators'  => $indicators,
            'goals'       => $db->table('sakip_strategic_goals')->orderBy('sort_order', 'ASC')->orderBy('code', 'ASC')->get()->getResultArray(),
            'employees'   => $this->svc->activeEmployees(),
            'aggregations'=> SakipService::AGGREGATION_LABELS,
        ]);
    }

    public function storeIndicator()
    {
        helper(['url']);

        if (! can('sakip.manage')) {
            return redirect()->to(site_url('panel/sakip/iku'))->with('error', 'Hanya pengelola SAKIP.');
        }

        $data = $this->validateIndicatorPayload();
        if ($data === null) {
            return redirect()->back()->withInput()->with('error', (string) session()->getFlashdata('sakip_error') ?: 'Periksa kembali isian IKU.');
        }

        $id = (new SakipIndicatorModel())->insert($data, true);
        AuditLog::record('sakip.indicator.create', 'sakip_indicator', (int) $id, ['code' => $data['code']]);

        return redirect()->to(site_url('panel/sakip/iku'))->with('success', 'Indikator kinerja berhasil ditambahkan.');
    }

    public function updateIndicator(int $id)
    {
        helper(['url']);

        if (! can('sakip.manage')) {
            return redirect()->to(site_url('panel/sakip/iku'))->with('error', 'Hanya pengelola SAKIP.');
        }

        $data = $this->validateIndicatorPayload($id);
        if ($data === null) {
            return redirect()->back()->withInput()->with('error', (string) session()->getFlashdata('sakip_error') ?: 'Periksa kembali isian IKU.');
        }

        (new SakipIndicatorModel())->update($id, $data);
        AuditLog::record('sakip.indicator.update', 'sakip_indicator', $id, ['code' => $data['code']]);

        return redirect()->to(site_url('panel/sakip/iku'))->with('success', 'Indikator kinerja berhasil diperbarui.');
    }

    public function deleteIndicator(int $id)
    {
        helper(['url']);

        if (! can('sakip.manage')) {
            return redirect()->to(site_url('panel/sakip/iku'))->with('error', 'Hanya pengelola SAKIP.');
        }

        // Guard: IKU yang masih jadi dasar target PK draft/aktif tidak boleh
        // dihapus (target lama memang memakai snapshot, tapi tautan master
        // aktif jangan dilepas diam-diam).
        $refCount = (int) Database::connect()->table('sakip_indicator_targets t')
            ->join('sakip_performance_agreements a', 'a.id = t.agreement_id', 'left')
            ->where('t.indicator_id', $id)
            ->whereIn('a.status', ['draft', 'active'])
            ->countAllResults();
        if ($refCount > 0) {
            return redirect()->to(site_url('panel/sakip/iku'))
                ->with('error', 'IKU masih dipakai target pada Perjanjian Kinerja draft/aktif. Nonaktifkan saja IKU-nya bila tidak lagi digunakan.');
        }

        (new SakipIndicatorModel())->delete($id);
        AuditLog::record('sakip.indicator.delete', 'sakip_indicator', $id, []);

        return redirect()->to(site_url('panel/sakip/iku'))->with('success', 'Indikator kinerja dihapus. Snapshot pada Perjanjian Kinerja lama tetap utuh.');
    }

    /* ------------------------------------------------------------------
     | Perjanjian Kinerja (PK) tahunan + target
     * ------------------------------------------------------------------ */

    public function agreements()
    {
        helper(['url']);

        if (! can('sakip.manage')) {
            return redirect()->to(site_url('panel/sakip'))->with('error', 'Hanya pengelola SAKIP yang dapat mengelola Perjanjian Kinerja.');
        }

        $db = Database::connect();
        $agreements = $db->table('sakip_performance_agreements a')
            ->select('a.*, (SELECT COUNT(*) FROM sakip_indicator_targets t WHERE t.agreement_id = a.id) AS target_count')
            ->orderBy('a.year', 'DESC')
            ->get()->getResultArray();

        return view('panel/sakip/agreements', [
            'title'       => 'Perjanjian Kinerja — Tata Kelola',
            'pageHeading' => 'Perjanjian Kinerja',
            'activeMenu'  => 'sakip_agreements',
            'agreements'  => $agreements,
            'svc'         => $this->svc,
        ]);
    }

    public function storeAgreement()
    {
        helper(['url']);

        if (! can('sakip.manage')) {
            return redirect()->to(site_url('panel/sakip/perjanjian-kerja'))->with('error', 'Hanya pengelola SAKIP.');
        }

        $year  = (int) ($this->request->getPost('year') ?? 0);
        $title = trim((string) ($this->request->getPost('title') ?? ''));

        if ($year < 2000 || $year > 2100) {
            return redirect()->back()->withInput()->with('error', 'Tahun Perjanjian Kinerja tidak valid.');
        }
        if ($title === '') {
            $title = 'Perjanjian Kinerja ' . $year;
        }

        // Banyak PK per tahun kini dimungkinkan (revisi): nomor revisi
        // otomatis = maksimum revisi tahun tersebut + 1.
        $db  = Database::connect();
        $rev = (int) $db->table('sakip_performance_agreements')
            ->selectMax('revision')
            ->where('year', $year)
            ->get()->getRow()->revision ?? 0;
        $rev = max(1, $rev + 1);

        $id = (new SakipPerformanceAgreementModel())->insert([
            'year'     => $year,
            'revision' => $rev,
            'title'    => $title,
            'status'   => 'draft',
        ], true);

        AuditLog::record('sakip.agreement.create', 'sakip_performance_agreement', (int) $id, ['year' => $year, 'revision' => $rev]);

        return redirect()->to(site_url('panel/sakip/perjanjian-kerja/' . (int) $id))
            ->with('success', 'Perjanjian Kinerja dibuat sebagai draft (revisi ' . $rev . '). Tambahkan IKU dan targetnya.');
    }

    /**
     * Buat revisi baru dari PK aktif/closed: duplikasi judul + seluruh target
     * (snapshot ikut ter-copy, target baru mendapat ID baru). Revisi lama
     * TIDAK disentuh — aktivasi revisi baru yang akan menutup revisi lama.
     */
    public function reviseAgreement(int $id)
    {
        helper(['url']);

        if (! can('sakip.manage')) {
            return redirect()->to(site_url('panel/sakip/perjanjian-kerja'))->with('error', 'Hanya pengelola SAKIP.');
        }

        $db = Database::connect();
        $src = $this->findAgreement($id);
        if ($src === null) {
            return redirect()->to(site_url('panel/sakip/perjanjian-kerja'))->with('error', 'Perjanjian Kinerja tidak ditemukan.');
        }
        if ((string) $src['status'] === 'draft') {
            return redirect()->to(site_url('panel/sakip/perjanjian-kerja/' . $id))
                ->with('error', 'Draft cukup disunting langsung — tidak perlu dibuat revisi.');
        }

        $rev = (int) $db->table('sakip_performance_agreements')
            ->selectMax('revision')
            ->where('year', (int) $src['year'])
            ->get()->getRow()->revision ?? 0;
        $newRev = max(1, $rev + 1);

        $title = (string) $src['title'];
        if (mb_strlen($title) > 255) {
            $title = mb_substr($title, 0, 255);
        }

        $transaction = $db->transStrict();
        try {
            $newId = (int) (new SakipPerformanceAgreementModel())->insert([
                'year'     => (int) $src['year'],
                'revision' => $newRev,
                'title'    => $title,
                'status'   => 'draft',
            ], true);

            $targets = $db->table('sakip_indicator_targets')
                ->where('agreement_id', $id)
                ->orderBy('id', 'ASC')
                ->get()->getResultArray();
            foreach ($targets as $t) {
                unset($t['id'], $t['created_at'], $t['updated_at']);
                $t['agreement_id'] = $newId;
                $db->table('sakip_indicator_targets')->insert($t);
            }

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Revise PK gagal: ' . $e->getMessage());
            return redirect()->to(site_url('panel/sakip/perjanjian-kerja/' . $id))
                ->with('error', 'Pembuatan revisi gagal karena kendala teknis. Coba lagi.');
        }

        AuditLog::record('sakip.agreement.revise', 'sakip_performance_agreement', $newId, ['from' => $id, 'year' => (int) $src['year'], 'revision' => $newRev]);

        return redirect()->to(site_url('panel/sakip/perjanjian-kerja/' . $newId))
            ->with('success', 'Draft revisi ' . $newRev . ' dibuat (' . count($targets) . ' target ter-copy). Sesuaikan lalu aktifkan — revisi lama akan otomatis ditutup.');
    }

    public function showAgreement(int $id)
    {
        helper(['url']);

        if (! can('sakip.manage')) {
            return redirect()->to(site_url('panel/sakip'))->with('error', 'Hanya pengelola SAKIP.');
        }

        $agreement = $this->findAgreement($id);
        if (! $agreement) {
            throw PageNotFoundException::forPageNotFound('Perjanjian Kinerja tidak ditemukan.');
        }

        $db = Database::connect();
        $targets = $db->table('sakip_indicator_targets')
            ->where('agreement_id', $id)
            ->orderBy('code_snapshot', 'ASC')
            ->get()->getResultArray();

        $monthly = [];
        foreach ($targets as $t) {
            $monthly[(int) $t['id']] = $this->svc->monthlyTargets((int) $t['id']);
        }

        $inAgreement = array_map(static fn ($t) => (int) $t['indicator_id'], $targets);
        $available = $db->table('sakip_indicators i')
            ->select('i.*, g.code AS goal_code, g.title AS goal_title')
            ->join('sakip_strategic_goals g', 'g.id = i.goal_id', 'left')
            ->where('i.is_active', 1)
            ->whereNotIn('i.id', $inAgreement === [] ? [0] : $inAgreement)
            ->orderBy('i.code', 'ASC')
            ->get()->getResultArray();

        return view('panel/sakip/agreement_detail', [
            'title'       => 'Perjanjian Kinerja ' . $agreement['year'] . ' — Tata Kelola',
            'pageHeading' => 'Perjanjian Kinerja ' . esc((string) $agreement['year']),
            'activeMenu'  => 'sakip_agreements',
            'agreement'   => $agreement,
            'targets'     => $targets,
            'monthly'     => $monthly,
            'available'   => $available,
            'employees'   => $this->svc->activeEmployees(),
            'aggregations'=> SakipService::AGGREGATION_LABELS,
            'svc'         => $this->svc,
        ]);
    }

    public function addTarget(int $agreementId)
    {
        helper(['url']);

        if (! can('sakip.manage')) {
            return redirect()->to(site_url('panel/sakip/perjanjian-kerja/' . $agreementId))->with('error', 'Hanya pengelola SAKIP.');
        }

        $agreement = $this->findAgreement($agreementId);
        if (! $agreement || (string) $agreement['status'] !== 'draft') {
            return redirect()->to(site_url('panel/sakip/perjanjian-kerja/' . $agreementId))
                ->with('error', 'IKU hanya dapat ditambahkan pada Perjanjian Kinerja berstatus draft.');
        }

        $indicatorId = (int) ($this->request->getPost('indicator_id') ?? 0);
        $targetYear  = $this->parseDecimal((string) ($this->request->getPost('target_year') ?? ''));

        if ($indicatorId <= 0 || $targetYear === null) {
            return redirect()->back()->withInput()->with('error', 'Pilih IKU dan isi target tahunan dengan angka yang valid.');
        }

        $db = Database::connect();
        $ind = $db->table('sakip_indicators')->where('id', $indicatorId)->get()->getRowArray();
        if (! $ind) {
            return redirect()->back()->withInput()->with('error', 'IKU tidak ditemukan.');
        }
        if ($db->table('sakip_indicator_targets')->where('agreement_id', $agreementId)->where('indicator_id', $indicatorId)->countAllResults() > 0) {
            return redirect()->back()->withInput()->with('error', 'IKU tersebut sudah ada di Perjanjian Kinerja ini.');
        }

        $goal = $ind['goal_id']
            ? $db->table('sakip_strategic_goals')->where('id', (int) $ind['goal_id'])->get()->getRowArray()
            : null;

        $picId      = $this->parseNullableInt($this->request->getPost('pic_employee_id'));
        $verifierId = $this->parseNullableInt($this->request->getPost('verifier_employee_id'));
        $pic        = $this->svc->employeeSnapshot($picId);
        $verifier   = $this->svc->employeeSnapshot($verifierId);

        $targetId = (new SakipIndicatorTargetModel())->insert([
            'agreement_id'             => $agreementId,
            'indicator_id'             => $indicatorId,
            'strategic_goal_id'        => $ind['goal_id'] ? (int) $ind['goal_id'] : null,
            'goal_code_snapshot'       => $goal['code'] ?? null,
            'goal_title_snapshot'      => $goal['title'] ?? null,
            'code_snapshot'            => (string) $ind['code'],
            'name_snapshot'            => (string) $ind['name'],
            'unit_snapshot'            => (string) $ind['unit'],
            'aggregation_snapshot'     => (string) $ind['aggregation_method'],
            'pic_employee_id'          => $pic['id'],
            'pic_name_snapshot'        => $pic['name'],
            'pic_nip_snapshot'         => $pic['nip'],
            'verifier_employee_id'     => $verifier['id'],
            'verifier_name_snapshot'   => $verifier['name'],
            'verifier_nip_snapshot'    => $verifier['nip'],
            'target_year'              => $targetYear,
        ], true);

        $this->saveMonthlyTargets((int) $targetId);

        AuditLog::record('sakip.target.create', 'sakip_indicator_target', (int) $targetId, [
            'agreement_id' => $agreementId,
            'indicator_id' => $indicatorId,
        ]);

        return redirect()->to(site_url('panel/sakip/perjanjian-kerja/' . $agreementId))
            ->with('success', 'IKU ditambahkan ke Perjanjian Kinerja.');
    }

    public function updateTarget(int $agreementId, int $targetId)
    {
        helper(['url']);

        if (! can('sakip.manage')) {
            return redirect()->to(site_url('panel/sakip/perjanjian-kerja/' . $agreementId))->with('error', 'Hanya pengelola SAKIP.');
        }

        $agreement = $this->findAgreement($agreementId);
        if (! $agreement || (string) $agreement['status'] !== 'draft') {
            return redirect()->to(site_url('panel/sakip/perjanjian-kerja/' . $agreementId))
                ->with('error', 'Target hanya dapat diubah pada Perjanjian Kinerja berstatus draft.');
        }

        $target = Database::connect()->table('sakip_indicator_targets')
            ->where('id', $targetId)->where('agreement_id', $agreementId)
            ->get()->getRowArray();
        if (! $target) {
            throw PageNotFoundException::forPageNotFound('Baris target tidak ditemukan.');
        }

        $targetYear = $this->parseDecimal((string) ($this->request->getPost('target_year') ?? ''));
        if ($targetYear === null) {
            return redirect()->back()->withInput()->with('error', 'Target tahunan harus angka yang valid.');
        }

        $pic      = $this->svc->employeeSnapshot($this->parseNullableInt($this->request->getPost('pic_employee_id')));
        $verifier = $this->svc->employeeSnapshot($this->parseNullableInt($this->request->getPost('verifier_employee_id')));

        (new SakipIndicatorTargetModel())->update($targetId, [
            'target_year'              => $targetYear,
            'pic_employee_id'          => $pic['id'],
            'pic_name_snapshot'        => $pic['name'],
            'pic_nip_snapshot'         => $pic['nip'],
            'verifier_employee_id'     => $verifier['id'],
            'verifier_name_snapshot'   => $verifier['name'],
            'verifier_nip_snapshot'    => $verifier['nip'],
        ]);

        $this->saveMonthlyTargets($targetId);
        AuditLog::record('sakip.target.update', 'sakip_indicator_target', $targetId, ['agreement_id' => $agreementId]);

        return redirect()->to(site_url('panel/sakip/perjanjian-kerja/' . $agreementId))
            ->with('success', 'Target perjanjian kinerja diperbarui.');
    }

    public function deleteTarget(int $agreementId, int $targetId)
    {
        helper(['url']);

        if (! can('sakip.manage')) {
            return redirect()->to(site_url('panel/sakip/perjanjian-kerja/' . $agreementId))->with('error', 'Hanya pengelola SAKIP.');
        }

        $agreement = $this->findAgreement($agreementId);
        if (! $agreement || (string) $agreement['status'] !== 'draft') {
            return redirect()->to(site_url('panel/sakip/perjanjian-kerja/' . $agreementId))
                ->with('error', 'IKU hanya dapat dihapus dari Perjanjian Kinerja berstatus draft.');
        }

        (new SakipIndicatorTargetModel())->delete($targetId);
        AuditLog::record('sakip.target.delete', 'sakip_indicator_target', $targetId, ['agreement_id' => $agreementId]);

        return redirect()->to(site_url('panel/sakip/perjanjian-kerja/' . $agreementId))
            ->with('success', 'IKU dihapus dari Perjanjian Kinerja.');
    }

    public function activateAgreement(int $id)
    {
        helper(['url']);

        if (! can('sakip.manage')) {
            return redirect()->to(site_url('panel/sakip/perjanjian-kerja'))->with('error', 'Hanya pengelola SAKIP.');
        }

        $agreement = $this->findAgreement($id);
        if (! $agreement || (string) $agreement['status'] !== 'draft') {
            return redirect()->to(site_url('panel/sakip/perjanjian-kerja/' . $id))
                ->with('error', 'Perjanjian Kinerja ini tidak dapat diaktifkan.');
        }

        $count = Database::connect()->table('sakip_indicator_targets')->where('agreement_id', $id)->countAllResults();
        if ($count === 0) {
            return redirect()->to(site_url('panel/sakip/perjanjian-kerja/' . $id))
                ->with('error', 'Tambahkan minimal satu IKU beserta targetnya sebelum mengaktifkan.');
        }

        // Revisi: tutup revisi aktif tahun yang sama sebelum mengaktifkan
        // revisi baru (satu PK aktif per tahun; capaian lama tetap utuh
        // ter-link ke target revisi lamanya).
        $db = Database::connect();
        $prevActives = $db->table('sakip_performance_agreements')
            ->select('id, revision')
            ->where('year', (int) $agreement['year'])
            ->where('id !=', $id)
            ->where('status', 'active')
            ->get()->getResultArray();
        foreach ($prevActives as $pa) {
            $db->table('sakip_performance_agreements')->where('id', (int) $pa['id'])->update(['status' => 'closed']);
            AuditLog::record('sakip.agreement.close', 'sakip_performance_agreement', (int) $pa['id'], ['auto' => 'revisi ' . (int) $agreement['revision'] . ' diaktifkan']);
        }

        (new SakipPerformanceAgreementModel())->update($id, ['status' => 'active']);
        AuditLog::record('sakip.agreement.activate', 'sakip_performance_agreement', $id, ['year' => $agreement['year'], 'revision' => (int) ($agreement['revision'] ?? 1)]);

        $closedNote = $prevActives !== []
            ? ' Revisi sebelumnya (rev ' . implode(', ', array_map(fn($pa) => (string) $pa['revision'], $prevActives)) . ') otomatis ditutup.'
            : '';

        return redirect()->to(site_url('panel/sakip/perjanjian-kerja/' . $id))
            ->with('success', 'Perjanjian Kinerja revisi ' . (int) ($agreement['revision'] ?? 1) . ' diaktifkan.' . $closedNote . ' Target kini terkunci; pengisian bulanan dapat dimulai pada periode yang dibuka.');
    }

    public function closeAgreement(int $id)
    {
        helper(['url']);

        if (! can('sakip.manage')) {
            return redirect()->to(site_url('panel/sakip/perjanjian-kerja'))->with('error', 'Hanya pengelola SAKIP.');
        }

        $agreement = $this->findAgreement($id);
        if (! $agreement || (string) $agreement['status'] !== 'active') {
            return redirect()->to(site_url('panel/sakip/perjanjian-kerja/' . $id))
                ->with('error', 'Hanya Perjanjian Kinerja aktif yang dapat ditutup.');
        }

        (new SakipPerformanceAgreementModel())->update($id, ['status' => 'closed']);
        AuditLog::record('sakip.agreement.close', 'sakip_performance_agreement', $id, []);

        return redirect()->to(site_url('panel/sakip/perjanjian-kerja/' . $id))
            ->with('success', 'Perjanjian Kinerja ditutup.');
    }

    /* ------------------------------------------------------------------
     | Periode pengumpulan bulanan
     * ------------------------------------------------------------------ */

    public function periods()
    {
        helper(['url']);

        if (! can('sakip.manage')) {
            return redirect()->to(site_url('panel/sakip'))->with('error', 'Hanya pengelola SAKIP yang dapat mengelola periode pengumpulan.');
        }

        $periods = Database::connect()->table('sakip_collection_periods')
            ->orderBy('period_year', 'DESC')->orderBy('period_month', 'DESC')
            ->get()->getResultArray();

        return view('panel/sakip/periods', [
            'title'       => 'Periode Pengumpulan SAKIP — Tata Kelola',
            'pageHeading' => 'Periode Pengumpulan',
            'activeMenu'  => 'sakip_periods',
            'periods'     => $periods,
            'svc'         => $this->svc,
        ]);
    }

    public function storePeriod()
    {
        helper(['url']);

        if (! can('sakip.manage')) {
            return redirect()->to(site_url('panel/sakip/periode'))->with('error', 'Hanya pengelola SAKIP.');
        }

        $year  = (int) ($this->request->getPost('period_year') ?? 0);
        $month = (int) ($this->request->getPost('period_month') ?? 0);

        if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
            return redirect()->back()->withInput()->with('error', 'Tahun/bulan periode tidak valid.');
        }
        if (Database::connect()->table('sakip_collection_periods')->where('period_year', $year)->where('period_month', $month)->countAllResults() > 0) {
            return redirect()->back()->withInput()->with('error', 'Periode tersebut sudah ada.');
        }

        $id = (new SakipCollectionPeriodModel())->insert([
            'period_year'  => $year,
            'period_month' => $month,
            'opens_on'     => $this->parseDate($this->request->getPost('opens_on')),
            'deadline'     => $this->parseDate($this->request->getPost('deadline')),
            'status'       => 'open',
            'notes'        => trim((string) ($this->request->getPost('notes') ?? '')) ?: null,
        ], true);

        AuditLog::record('sakip.period.create', 'sakip_collection_period', (int) $id, ['year' => $year, 'month' => $month]);

        $this->notifyPeriodOpen($year, $month);

        return redirect()->to(site_url('panel/sakip/periode'))->with('success', 'Periode pengumpulan dibuka.');
    }

    public function togglePeriod(int $id)
    {
        helper(['url']);

        if (! can('sakip.manage')) {
            return redirect()->to(site_url('panel/sakip/periode'))->with('error', 'Hanya pengelola SAKIP.');
        }

        $period = Database::connect()->table('sakip_collection_periods')->where('id', $id)->get()->getRowArray();
        if (! $period) {
            throw PageNotFoundException::forPageNotFound('Periode tidak ditemukan.');
        }

        $newStatus = (string) $period['status'] === 'open' ? 'closed' : 'open';
        (new SakipCollectionPeriodModel())->update($id, ['status' => $newStatus]);
        AuditLog::record('sakip.period.toggle', 'sakip_collection_period', $id, ['status' => $newStatus]);

        if ($newStatus === 'open') {
            $this->notifyPeriodOpen((int) $period['period_year'], (int) $period['period_month']);
        }

        return redirect()->to(site_url('panel/sakip/periode'))
            ->with('success', 'Periode ' . $this->svc->monthLabel((int) $period['period_month']) . ' ' . $period['period_year'] . ' kini ' . ($newStatus === 'open' ? 'dibuka' : 'ditutup') . '.');
    }

    public function deletePeriod(int $id)
    {
        helper(['url']);

        if (! can('sakip.manage')) {
            return redirect()->to(site_url('panel/sakip/periode'))->with('error', 'Hanya pengelola SAKIP.');
        }

        $period = Database::connect()->table('sakip_collection_periods')->where('id', $id)->get()->getRowArray();
        if ($period) {
            $has = Database::connect()->table('sakip_achievements')
                ->where('period_year', (int) $period['period_year'])
                ->where('period_month', (int) $period['period_month'])
                ->countAllResults();
            if ($has > 0) {
                return redirect()->to(site_url('panel/sakip/periode'))
                    ->with('error', 'Periode tidak dapat dihapus karena sudah ada laporan capaian di dalamnya. Tutup periodenya saja.');
            }
        }

        (new SakipCollectionPeriodModel())->delete($id);
        AuditLog::record('sakip.period.delete', 'sakip_collection_period', $id, []);

        return redirect()->to(site_url('panel/sakip/periode'))->with('success', 'Periode pengumpulan dihapus.');
    }

    /* ------------------------------------------------------------------
     | Pengisian capaian PIC (per bulan)
     * ------------------------------------------------------------------ */

    public function myAchievements()
    {
        helper(['url']);

        $employeeId = $this->employeeId();
        if ($employeeId === null) {
            return redirect()->to(site_url('panel/sakip'))->with('error', 'Akun Anda belum terhubung ke data pegawai.');
        }

        $year  = (int) ($this->request->getGet('year') ?: active_year());
        $month = (int) ($this->request->getGet('month') ?: date('n'));
        if ($month < 1 || $month > 12) {
            $month = (int) date('n');
        }

        $db = Database::connect();
        $agreement = $this->currentAgreement($year);

        $rows = [];
        if ($agreement) {
            $targets = $db->table('sakip_indicator_targets')
                ->where('agreement_id', (int) $agreement['id'])
                ->where('pic_employee_id', $employeeId)
                ->orderBy('code_snapshot', 'ASC')
                ->get()->getResultArray();

            foreach ($targets as $t) {
                $ach = $db->table('sakip_achievements')
                    ->where('target_id', (int) $t['id'])
                    ->where('period_year', $year)
                    ->where('period_month', $month)
                    ->get()->getRowArray();

                $prevValues = $db->table('sakip_achievements')
                    ->select('realization_value, period_month')
                    ->where('target_id', (int) $t['id'])
                    ->where('period_year', $year)
                    ->where('period_month <', $month)
                    ->where('status', 'verified')
                    ->orderBy('period_month', 'DESC')
                    ->limit(1)
                    ->get()->getRowArray();

                $rows[] = [
                    'target'      => $t,
                    'month_target'=> $this->svc->monthTarget((int) $t['id'], (float) $t['target_year'], $month),
                    'achievement' => $ach ?: null,
                    'prev_value'  => $prevValues['realization_value'] ?? null,
                    'prev_month'  => $prevValues['period_month'] ?? null,
                ];
            }
        }

        return view('panel/sakip/my_achievements', [
            'title'       => 'Capaian Bulanan Saya — Tata Kelola',
            'pageHeading' => 'Capaian Bulanan Saya',
            'activeMenu'  => 'sakip_mine',
            'year'        => $year,
            'month'       => $month,
            'agreement'   => $agreement,
            'rows'        => $rows,
            'period'      => $this->svc->collectionPeriod($year, $month),
            'periodOpen'  => $this->svc->isPeriodOpen($year, $month),
            'svc'         => $this->svc,
        ]);
    }

    public function storeAchievement()
    {
        helper(['url']);

        $employeeId = $this->employeeId();
        if ($employeeId === null) {
            return redirect()->to(site_url('panel/sakip/capaian-saya'))->with('error', 'Akun Anda belum terhubung ke data pegawai.');
        }

        $targetId = (int) ($this->request->getPost('target_id') ?? 0);
        $year     = (int) ($this->request->getPost('period_year') ?? 0);
        $month    = (int) ($this->request->getPost('period_month') ?? 0);

        $target = $this->findTarget($targetId);
        if (! $target) {
            throw PageNotFoundException::forPageNotFound('IKU tidak ditemukan.');
        }
        if (! $this->canReportTarget($target)) {
            return redirect()->to(site_url('panel/sakip/capaian-saya'))->with('error', 'Anda bukan PIC untuk IKU tersebut.');
        }

        // Satu baris boleh sudah ada (draft/correction) -> perbarui.
        try {
            $this->saveAchievementRow($target, $year, $month, false);
        } catch (Throwable $e) {
            return redirect()->to(site_url('panel/sakip/capaian-saya'))->with('error', $e->getMessage());
        }

        $ach = Database::connect()->table('sakip_achievements')
            ->where('target_id', $targetId)->where('period_year', $year)->where('period_month', $month)
            ->get()->getRowArray();

        return redirect()->to(site_url('panel/sakip/capaian/' . (int) $ach['id']))
            ->with('success', 'Laporan capaian disimpan sebagai draft. Unggah bukti bila perlu, lalu ajukan.');
    }

    public function submitAchievement(int $id)
    {
        helper(['url']);

        $ach = $this->findAchievement($id);
        if (! $ach) {
            throw PageNotFoundException::forPageNotFound('Laporan capaian tidak ditemukan.');
        }
        $target = $this->findTarget((int) $ach['target_id']);
        if (! $target || ! $this->canReportTarget($target)) {
            return redirect()->to(site_url('panel/sakip/capaian-saya'))->with('error', 'Anda bukan PIC untuk IKU tersebut.');
        }
        if (! in_array((string) $ach['status'], ['draft', 'correction'], true)) {
            return redirect()->to(site_url('panel/sakip/capaian/' . $id))->with('error', 'Laporan ini tidak dapat diajukan dari status sekarang.');
        }
        if (! $this->svc->isPeriodOpen((int) $ach['period_year'], (int) $ach['period_month'])) {
            return redirect()->to(site_url('panel/sakip/capaian/' . $id))
                ->with('error', 'Periode pengumpulan untuk bulan tersebut tidak sedang dibuka atau sudah melewati batas waktu.');
        }
        if ($ach['realization_value'] === null || $ach['realization_value'] === '') {
            return redirect()->to(site_url('panel/sakip/capaian/' . $id))->with('error', 'Isi nilai realisasi terlebih dahulu sebelum mengajukan.');
        }

        (new SakipAchievementModel())->update($id, [
            'status'         => 'submitted',
            'submitted_at'   => date('Y-m-d H:i:s'),
            'verified_at'    => null,
            'verified_by_employee_id' => null,
            'verified_by_name'        => null,
            'verification_note'       => null,
        ]);

        AuditLog::record('sakip.achievement.submit', 'sakip_achievement', $id, [
            'target_id' => (int) $ach['target_id'],
            'period'    => $ach['period_year'] . '-' . $ach['period_month'],
        ]);

        $this->notifyVerifier($target, $ach, $id);

        return redirect()->to(site_url('panel/sakip/capaian/' . $id))
            ->with('success', 'Laporan capaian diajukan. Verifikator IKU akan menerima notifikasi.');
    }

    public function cancelAchievement(int $id)
    {
        helper(['url']);

        $ach = $this->findAchievement($id);
        if (! $ach) {
            throw PageNotFoundException::forPageNotFound('Laporan capaian tidak ditemukan.');
        }
        $target = $this->findTarget((int) $ach['target_id']);
        if (! $target || ! $this->canReportTarget($target)) {
            return redirect()->to(site_url('panel/sakip/capaian-saya'))->with('error', 'Anda bukan PIC untuk IKU tersebut.');
        }
        if (! in_array((string) $ach['status'], ['draft', 'submitted', 'correction'], true)) {
            return redirect()->to(site_url('panel/sakip/capaian/' . $id))->with('error', 'Laporan yang sudah terverifikasi tidak dapat dibatalkan.');
        }

        $reason = trim((string) ($this->request->getPost('cancel_reason') ?? ''));
        (new SakipAchievementModel())->update($id, [
            'status'                     => 'cancelled',
            'cancelled_at'               => date('Y-m-d H:i:s'),
            'cancelled_by_employee_id'   => $this->employeeId(),
            'cancel_reason'              => $reason !== '' ? $reason : null,
        ]);

        AuditLog::record('sakip.achievement.cancel', 'sakip_achievement', $id, ['reason' => $reason]);

        return redirect()->to(site_url('panel/sakip/capaian-saya'))
            ->with('success', 'Laporan capaian dibatalkan. Anda dapat membuat laporan baru untuk bulan yang sama bila periode masih terbuka.');
    }

    public function showAchievement(int $id)
    {
        helper(['url', 'form']);

        $ach = $this->findAchievement($id);
        if (! $ach) {
            throw PageNotFoundException::forPageNotFound('Laporan capaian tidak ditemukan.');
        }
        $target = $this->findTarget((int) $ach['target_id']);
        if (! $target || ! $this->canViewAchievement($ach, $target)) {
            throw PageNotFoundException::forPageNotFound('Laporan capaian tidak ditemukan.');
        }

        $db = Database::connect();
        $evidence = $db->table('sakip_evidence_attachments')
            ->where('achievement_id', $id)
            ->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC')
            ->get()->getResultArray();

        $fromApprovals = trim((string) ($this->request->getGet('from') ?? '')) === 'approvals';

        return view('panel/sakip/achievement_detail', [
            'title'          => 'Detail Capaian SAKIP — Tata Kelola',
            'pageHeading'    => 'Detail Capaian Bulanan',
            'activeMenu'     => $fromApprovals ? 'sakip_verify' : 'sakip_mine',
            'achievement'    => $ach,
            'target'         => $target,
            'evidence'       => $evidence,
            'canReport'      => $this->canReportTarget($target),
            'canVerify'      => $this->canVerifyAchievement($ach, $target),
            'periodOpen'     => $this->svc->isPeriodOpen((int) $ach['period_year'], (int) $ach['period_month']),
            'fromApprovals'  => $fromApprovals,
            'svc'            => $this->svc,
        ]);
    }

    /* ------------------------------------------------------------------
     | Verifikasi per IKU
     * ------------------------------------------------------------------ */

    public function verificationQueue()
    {
        helper(['url']);

        $employeeId = $this->employeeId();
        $canManage  = can('sakip.manage');

        if ($employeeId === null && ! $canManage) {
            return redirect()->to(site_url('panel/sakip'))->with('error', 'Anda tidak berhak membuka antrean verifikasi SAKIP.');
        }

        $year  = (int) ($this->request->getGet('year') ?: active_year());
        $month = (int) ($this->request->getGet('month') ?: 0);

        $db = Database::connect();
        $builder = $db->table('sakip_achievements a')
            ->select('a.*, t.code_snapshot, t.name_snapshot, t.unit_snapshot, t.pic_name_snapshot, t.verifier_name_snapshot, t.aggregation_snapshot, a.period_year AS ach_year')
            ->join('sakip_indicator_targets t', 't.id = a.target_id', 'inner')
            ->where('a.status', 'submitted')
            ->where('a.period_year', $year)
            ->orderBy('a.period_month', 'ASC')
            ->orderBy('a.submitted_at', 'ASC')
            ->orderBy('a.id', 'ASC');

        if ($month >= 1 && $month <= 12) {
            $builder->where('a.period_month', $month);
        }

        // Hanya IKU yang verifikatornya saya (atau pengelola semua).
        if (! $canManage) {
            $builder->where('t.verifier_employee_id', $employeeId);
        }
        // Laporan sendiri tidak pernah masuk antrean.
        if ($employeeId !== null) {
            $builder->where('a.submitted_by_employee_id !=', $employeeId);
        }

        $rows = $builder->get()->getResultArray();
        helper(['approval']);
        $pendingCount = pending_sakip_count();

        return view('panel/sakip/verify_queue', [
            'title'        => 'Verifikasi Capaian SAKIP — Tata Kelola',
            'pageHeading'  => 'Verifikasi Capaian Bulanan',
            'activeMenu'   => 'sakip_verify',
            'rows'         => $rows,
            'year'         => $year,
            'month'        => $month,
            'pendingCount' => $pendingCount,
            'svc'          => $this->svc,
        ]);
    }

    public function verifyAchievement(int $id)
    {
        helper(['url']);

        $ach = $this->findAchievement($id);
        if (! $ach) {
            throw PageNotFoundException::forPageNotFound('Laporan capaian tidak ditemukan.');
        }
        $target = $this->findTarget((int) $ach['target_id']);
        if (! $target || ! $this->canVerifyAchievement($ach, $target)) {
            return redirect()->to(site_url('panel/sakip/verifikasi'))
                ->with('error', 'Anda tidak berhak memverifikasi laporan ini, atau laporan sudah diputus.');
        }

        $decision = trim((string) ($this->request->getPost('decision') ?? ''));
        $note     = trim((string) ($this->request->getPost('verification_note') ?? ''));
        $fromQ    = trim((string) ($this->request->getPost('from_approvals') ?? '')) === '1';

        if (! in_array($decision, ['verified', 'correction'], true)) {
            return redirect()->back()->withInput()->with('error', 'Keputusan verifikasi tidak valid.');
        }
        if ($decision === 'correction' && $note === '') {
            return redirect()->back()->withInput()->with('error', 'Catatan koreksi wajib diisi agar PIC dapat memperbaikinya.');
        }

        $verifier = $this->svc->employeeSnapshot($this->employeeId());

        (new SakipAchievementModel())->update($id, [
            'status'                 => $decision,
            'verified_at'            => date('Y-m-d H:i:s'),
            'verified_by_employee_id'=> $this->employeeId(),
            'verified_by_name'       => $verifier['name'],
            'verification_note'      => $note !== '' ? $note : null,
        ]);

        AuditLog::record('sakip.achievement.verify', 'sakip_achievement', $id, [
            'decision' => $decision,
            'target_id' => (int) $ach['target_id'],
        ]);

        // Notifikasi ke pengisi (PIC).
        try {
            $actorId = session()->get('user_id') ? (int) session()->get('user_id') : null;
            $url     = Notifier::relativePath(site_url('panel/sakip/capaian/' . $id));
            $label   = $decision === 'verified' ? 'Terverifikasi' : 'Perlu Koreksi';
            $body    = 'Capaian ' . $this->svc->monthLabel((int) $ach['period_month']) . ' ' . $ach['period_year']
                . ' untuk ' . ($target['code_snapshot'] ?? '') . ' telah ' . mb_strtolower($label)
                . ($note !== '' ? '. Catatan: ' . mb_substr($note, 0, 200) : '.');
            if (! empty($ach['submitted_by_employee_id'])) {
                Notifier::notifyEmployees([(int) $ach['submitted_by_employee_id']], 'sakip.verified', 'Capaian SAKIP ' . mb_strtolower($label), $body, $url, $actorId, ['sakip_achievement_id' => $id]);
            }
        } catch (Throwable $e) {
            log_message('error', 'Notifikasi verifikasi SAKIP gagal: ' . $e->getMessage());
        }

        $back = $fromQ
            ? site_url('panel/sakip/verifikasi')
            : site_url('panel/sakip/capaian/' . $id);

        return redirect()->to($back)->with('success', $decision === 'verified'
            ? 'Laporan capaian terverifikasi.'
            : 'Laporan dikembalikan untuk koreksi. PIC akan menerima notifikasi beserta catatan Anda.');
    }

    /* ------------------------------------------------------------------
     | Bukti pendukung (privat)
     * ------------------------------------------------------------------ */

    public function storeEvidence(int $achievementId)
    {
        helper(['url']);

        $ach = $this->findAchievement($achievementId);
        if (! $ach) {
            throw PageNotFoundException::forPageNotFound('Laporan capaian tidak ditemukan.');
        }
        $target = $this->findTarget((int) $ach['target_id']);
        if (! $target || ! $this->canReportTarget($target)) {
            return redirect()->to(site_url('panel/sakip/capaian/' . $achievementId))->with('error', 'Anda bukan PIC untuk IKU tersebut.');
        }
        if (! in_array((string) $ach['status'], ['draft', 'correction'], true)) {
            return redirect()->to(site_url('panel/sakip/capaian/' . $achievementId))->with('error', 'Bukti hanya dapat ditambah pada laporan draft/perlu koreksi.');
        }

        $file = $this->request->getFile('evidence');
        if ($file === null || ! $file->isValid() || $file->hasMoved()) {
            return redirect()->to(site_url('panel/sakip/capaian/' . $achievementId . '#bukti'))->with('error', 'Berkas bukti tidak valid atau belum dipilih.');
        }
        if ($file->getSizeByUnit('kb') > self::ATTACH_MAX_KB) {
            return redirect()->to(site_url('panel/sakip/capaian/' . $achievementId . '#bukti'))->with('error', 'Ukuran berkas bukti melebihi 10 MB.');
        }
        $mime = (string) $file->getMimeType();
        if (! in_array($mime, self::ATTACH_MIMES, true)) {
            return redirect()->to(site_url('panel/sakip/capaian/' . $achievementId . '#bukti'))
                ->with('error', 'Format berkas tidak diizinkan. Gunakan PDF, Word, Excel, PowerPoint, gambar, atau teks.');
        }

        $label    = trim((string) ($this->request->getPost('label') ?? ''));
        $origName = (string) $file->getClientName();
        if ($label === '') {
            $label = $origName !== '' ? $origName : 'Bukti capaian';
        }

        $uploader  = $this->svc->employeeSnapshot($this->employeeId());
        $targetDir = WRITEPATH . self::ATTACH_DIR . '/' . $achievementId;
        if (! is_dir($targetDir)) {
            @mkdir($targetDir, 0755, true);
        }
        $newName = $file->getRandomName();

        try {
            $file->move($targetDir, $newName);
        } catch (Throwable $e) {
            log_message('error', 'Sakip evidence move error: ' . $e->getMessage());
            return redirect()->to(site_url('panel/sakip/capaian/' . $achievementId . '#bukti'))->with('error', 'Gagal menyimpan berkas bukti.');
        }

        $model = new SakipEvidenceModel();
        try {
            $model->insert([
                'achievement_id'            => $achievementId,
                'label'                     => $label,
                'file_name_asli'            => $origName,
                'file_path'                 => self::ATTACH_DIR . '/' . $achievementId . '/' . $newName,
                'mime_type'                 => $mime,
                'file_size_bytes'           => (int) $file->getSize(),
                'uploaded_by_employee_id'   => $uploader['id'],
                'uploaded_by_name'          => $uploader['name'],
                'sort_order'                => 0,
            ]);
            $evId = (int) $model->getInsertID();
        } catch (Throwable $e) {
            @unlink($targetDir . '/' . $newName);
            log_message('error', 'Sakip evidence insert error: ' . $e->getMessage());
            return redirect()->to(site_url('panel/sakip/capaian/' . $achievementId . '#bukti'))->with('error', 'Gagal mencatat berkas bukti.');
        }

        AuditLog::record('sakip.evidence.upload', 'sakip_evidence', $evId, ['achievement_id' => $achievementId]);

        return redirect()->to(site_url('panel/sakip/capaian/' . $achievementId . '#bukti'))
            ->with('success', 'Bukti capaian berhasil diunggah.');
    }

    public function downloadEvidence(int $achievementId, int $evidenceId)
    {
        $ach = $this->findAchievement($achievementId);
        if (! $ach) {
            throw PageNotFoundException::forPageNotFound('Laporan capaian tidak ditemukan.');
        }
        $target = $this->findTarget((int) $ach['target_id']);
        if (! $target || ! $this->canViewAchievement($ach, $target)) {
            throw PageNotFoundException::forPageNotFound('Laporan capaian tidak ditemukan.');
        }

        $evidence = (new SakipEvidenceModel())
            ->where('achievement_id', $achievementId)
            ->find($evidenceId);
        if (! $evidence) {
            throw PageNotFoundException::forPageNotFound('Bukti tidak ditemukan.');
        }

        $full = $this->evidenceFullPath($evidence);
        if ($full === null) {
            throw PageNotFoundException::forPageNotFound('Berkas bukti tidak tersedia.');
        }

        AuditLog::record('sakip.evidence.download', 'sakip_evidence', $evidenceId, ['achievement_id' => $achievementId]);

        $mime = trim((string) ($evidence['mime_type'] ?? '')) !== ''
            ? (string) $evidence['mime_type']
            : (mime_content_type($full) ?: 'application/octet-stream');

        return $this->response
            ->setHeader('Content-Type', $mime)
            ->setHeader('Content-Disposition', 'attachment; filename="' . $this->safeFilename((string) ($evidence['file_name_asli'] ?? 'bukti')) . '"')
            ->setHeader('Content-Length', (string) filesize($full))
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody(file_get_contents($full));
    }

    public function deleteEvidence(int $achievementId, int $evidenceId)
    {
        helper(['url']);

        $ach = $this->findAchievement($achievementId);
        if (! $ach) {
            throw PageNotFoundException::forPageNotFound('Laporan capaian tidak ditemukan.');
        }
        $target = $this->findTarget((int) $ach['target_id']);
        if (! $target || ! $this->canReportTarget($target)) {
            return redirect()->to(site_url('panel/sakip/capaian/' . $achievementId))->with('error', 'Anda bukan PIC untuk IKU tersebut.');
        }
        if (! in_array((string) $ach['status'], ['draft', 'correction'], true)) {
            return redirect()->to(site_url('panel/sakip/capaian/' . $achievementId))->with('error', 'Bukti hanya dapat dihapus pada laporan draft/perlu koreksi.');
        }

        $evidence = (new SakipEvidenceModel())->where('achievement_id', $achievementId)->find($evidenceId);
        if (! $evidence) {
            return redirect()->to(site_url('panel/sakip/capaian/' . $achievementId . '#bukti'))->with('error', 'Bukti tidak ditemukan.');
        }

        $full = $this->evidenceFullPath($evidence);
        try {
            (new SakipEvidenceModel())->delete($evidenceId);
            if ($full !== null) {
                @unlink($full);
            }
        } catch (Throwable $e) {
            log_message('error', 'Sakip evidence delete error: ' . $e->getMessage());
            return redirect()->to(site_url('panel/sakip/capaian/' . $achievementId . '#bukti'))->with('error', 'Gagal menghapus berkas bukti.');
        }

        AuditLog::record('sakip.evidence.delete', 'sakip_evidence', $evidenceId, ['achievement_id' => $achievementId]);

        return redirect()->to(site_url('panel/sakip/capaian/' . $achievementId . '#bukti'))
            ->with('success', 'Bukti capaian dihapus.');
    }

    /* ------------------------------------------------------------------
     | Rekap
     * ------------------------------------------------------------------ */

    public function recap()
    {
        helper(['url']);

        if (! can('sakip.manage') && ! can('sakip.verify')) {
            return redirect()->to(site_url('panel/sakip'))->with('error', 'Anda tidak berhak membuka rekap SAKIP.');
        }

        $year    = (int) ($this->request->getGet('year') ?: active_year());
        $quarter = (int) ($this->request->getGet('quarter') ?: 0); // 0 = tahunan
        $months  = SakipService::quarterMonths($quarter);

        $agreement = $this->currentAgreement($year);
        $rows = $agreement ? $this->svc->recapRows((int) $agreement['id'], $months) : [];

        // Verifikator non-pengelola hanya melihat IKU-nya sendiri di rekap.
        // tanpa data pegawai: tidak menampilkan apa pun (cegah lihat semua).
        if (! can('sakip.manage')) {
            $empId = $this->employeeId();
            $rows = $empId === null ? [] : array_values(array_filter($rows, static fn ($r) => (int) ($r['target']['verifier_employee_id'] ?? 0) === $empId));
        }

        return view('panel/sakip/recap', [
            'title'       => 'Rekap Capaian SAKIP — Tata Kelola',
            'pageHeading' => 'Rekap Capaian SAKIP',
            'activeMenu'  => 'sakip_recap',
            'year'        => $year,
            'quarter'     => $quarter,
            'months'      => $months,
            'agreement'   => $agreement,
            'rows'        => $rows,
            'svc'         => $this->svc,
        ]);
    }

    public function recapCsv()
    {
        helper(['url']);

        if (! can('sakip.manage') && ! can('sakip.verify')) {
            return redirect()->to(site_url('panel/sakip'))->with('error', 'Anda tidak berhak mengunduh rekap SAKIP.');
        }

        $year    = (int) ($this->request->getGet('year') ?: active_year());
        $quarter = (int) ($this->request->getGet('quarter') ?: 0);
        $months  = SakipService::quarterMonths($quarter);

        $agreement = $this->currentAgreement($year);
        $rows = $agreement ? $this->svc->recapRows((int) $agreement['id'], $months) : [];

        if (! can('sakip.manage')) {
            $empId = $this->employeeId();
            $rows = $empId === null ? [] : array_values(array_filter($rows, static fn ($r) => (int) ($r['target']['verifier_employee_id'] ?? 0) === $empId));
        }

        $lines = [];
        $lines[] = ['Sasaran Strategis', 'Kode IKU', 'Indikator Kinerja', 'Satuan', 'Metode', 'PIC', 'Verifikator', 'Target', 'Realisasi', 'Bulan Terlapor', 'Capaian (%)', 'Status'];
        foreach ($rows as $r) {
            $lines[] = [
                $r['goal_code'] . ($r['goal_title'] !== '' ? ' - ' . $r['goal_title'] : ''),
                $r['code'],
                $r['name'],
                $r['unit'],
                SakipService::AGGREGATION_LABELS[$r['aggregation']] ?? $r['aggregation'],
                $r['pic_name'],
                $r['verifier_name'],
                $r['target_period'],
                // Rasio: tampilkan Σpembilang / Σpenyebut sebagai realisasi.
                $r['aggregation'] === 'ratio' && $r['realization'] !== null
                    ? ($r['numerator'] ?? 0) . ' / ' . ($r['denominator'] ?? 0)
                    : ($r['realization'] ?? ''),
                $r['reported'] . ' bulan',
                $r['percentage'] === null ? '' : round((float) $r['percentage'], 2),
                $r['realization'] === null ? 'Belum lapor' : 'Terlapor',
            ];
        }

        $buf = fopen('php://temp', 'r+b');
        foreach ($lines as $line) {
            fputcsv($buf, $line, ';');
        }
        rewind($buf);
        $csv = stream_get_contents($buf);
        fclose($buf);

        $suffix = $quarter >= 1 && $quarter <= 4 ? '-triwulan' . $quarter : '-tahunan';
        AuditLog::record('sakip.recap.download', 'sakip_performance_agreement', (int) ($agreement['id'] ?? 0), ['year' => $year, 'quarter' => $quarter]);

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="rekap-sakip-' . $year . $suffix . '.csv"')
            ->setBody("\xEF\xBB\xBF" . (string) $csv);
    }

    /* ------------------------------------------------------------------
     | Helper
     * ------------------------------------------------------------------ */

    private function employeeId(): ?int
    {
        $id = session()->get('employee_id');
        return $id ? (int) $id : null;
    }

    private function findAgreement(int $id): ?array
    {
        $row = Database::connect()->table('sakip_performance_agreements')->where('id', $id)->get()->getRowArray();
        return $row ?: null;
    }

    /**
     * PK tahun yang relevan untuk pengisian/rekap: prioritaskan yang AKTIF
     * (revisi terbaru); jika belum ada yang aktif (mis. hanya draft), fallback
     * ke revisi terbaru. Penting sejak fitur revisi: satu tahun bisa punya
     * beberapa PK (rev lama closed + rev baru active).
     */
    private function currentAgreement(int $year): ?array
    {
        $db = Database::connect();
        $row = $db->table('sakip_performance_agreements')
            ->where('year', $year)
            ->where('status', 'active')
            ->orderBy('revision', 'DESC')
            ->get()->getRowArray();

        if ($row) {
            return $row;
        }

        return $db->table('sakip_performance_agreements')
            ->where('year', $year)
            ->orderBy('revision', 'DESC')
            ->get()->getRowArray();
    }

    /* ------------------------------------------------------------------
     | Cetak dokumen SAKIP — daftar IKU + target PK (Word & PDF)
     | Template aktif per satker (panel/sakip/templates) atau layout
     | bawaan; PDF memakai DompdfRenderer dengan fallback halaman HTML.
     * ------------------------------------------------------------------ */

    /** GET panel/sakip/perjanjian-kerja/{id}/cetak/word — DOCX. */
    public function cetakIkuWord(int $id)
    {
        helper(['url']);

        if (! can('sakip.manage')) {
            return redirect()->to(site_url('panel/sakip'))->with('error', 'Hanya pengelola SAKIP.');
        }

        $agreement = $this->findAgreement($id);
        if ($agreement === null) {
            throw PageNotFoundException::forPageNotFound('Perjanjian Kinerja tidak ditemukan.');
        }

        $targets     = $this->ikuTargetRows($id);
        $institution = $this->sakipInstitutionData();
        $signatories = $this->sakipSignatories();

        $bytes = (new SakipTemplateService())->renderOrNull($agreement, $targets, $institution, $signatories);
        $file  = 'IKU-PK-' . (int) $agreement['year'] . '-rev' . (int) ($agreement['revision'] ?? 1) . '.docx';

        AuditLog::record('sakip.export.word', 'sakip_performance_agreement', $id, [
            'format' => 'docx',
            'source' => $bytes !== null ? 'template' : 'fallback',
        ]);

        if ($bytes === null) {
            $bytes = $this->buildIkuFallbackWord($agreement, $targets, $institution, $signatories);
        }

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $file . '"')
            ->setHeader('Content-Length', (string) strlen($bytes))
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody($bytes);
    }

    /** GET panel/sakip/perjanjian-kerja/{id}/cetak/pdf — PDF (Dompdf + fallback HTML). */
    public function cetakIkuPdf(int $id)
    {
        helper(['url']);

        if (! can('sakip.manage')) {
            return redirect()->to(site_url('panel/sakip'))->with('error', 'Hanya pengelola SAKIP.');
        }

        $agreement = $this->findAgreement($id);
        if ($agreement === null) {
            throw PageNotFoundException::forPageNotFound('Perjanjian Kinerja tidak ditemukan.');
        }

        $targets     = $this->ikuTargetRows($id);
        $institution = $this->sakipInstitutionData();
        $signatories = $this->sakipSignatories();

        $html  = $this->buildIkuHtml($agreement, $targets, $institution, $signatories);
        $title = 'IKU & Target PK ' . (int) $agreement['year'];
        $res   = DompdfRenderer::render($html, $title, institution('institution_name', app_name()), $title, env('leave.formPaper') ?: 'a4 landscape');

        AuditLog::record('sakip.export.pdf', 'sakip_performance_agreement', $id, [
            'format'   => 'pdf',
            'fallback' => $res['fallback'] ? '1' : '0',
        ]);

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="IKU-PK-' . (int) $agreement['year'] . '-rev' . (int) ($agreement['revision'] ?? 1) . '.pdf"')
            ->setHeader('Content-Length', (string) strlen($res['output']))
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody($res['output']);
    }

    /**
     * Baris target untuk cetakan: snapshot + nama sasaran/PIC/verifikator
     * terkini (raw builder beralias eksplisit — pola alias CI4 4.7).
     *
     * @return list<array<string,mixed>>
     */
    private function ikuTargetRows(int $agreementId): array
    {
        return Database::connect()->table('sakip_indicator_targets t')
            ->select('t.*')
            ->where('t.agreement_id', $agreementId)
            ->orderBy('t.code_snapshot', 'ASC')
            ->get()->getResultArray();
    }

    /** Data satker untuk template cetak (pola institutionData Renja). */
    private function sakipInstitutionData(): array
    {
        return [
            'name'      => institution('institution_name', app_name()),
            'parent_n1' => institution('parent_unit_n1_name'),
            'parent_n2' => institution('parent_unit_n2_name'),
            'address'   => institution('address'),
            'city'      => institution('city'),
        ];
    }

    /**
     * Blok tanda tangan: pegawai = employee_id user login saat ini (bila
     * ada); atasan = PPK dari Pengaturan Satker. Kosong = '—'.
     *
     * @return array{pegawai_name:string,pegawai_nip:string,pegawai_jabatan:string,atasan_name:string,atasan_nip:string,atasan_jabatan:string}
     */
    private function sakipSignatories(): array
    {
        $blank = ['pegawai_name' => '', 'pegawai_nip' => '', 'pegawai_jabatan' => '', 'atasan_name' => '', 'atasan_nip' => '', 'atasan_jabatan' => ''];
        $db    = Database::connect();

        // Atasan = PPK institusi.
        $ppkId = (int) (institution_setting()['ppk_employee_id'] ?? 0);
        if ($ppkId > 0) {
            $ppk = $db->table('employees e')
                ->select('e.full_name, e.nip, p.name AS position_name')
                ->join('positions p', 'p.id = e.position_id', 'left')
                ->where('e.id', $ppkId)
                ->get()->getRowArray();
            if ($ppk !== null) {
                $blank['atasan_name']    = trim((string) ($ppk['full_name'] ?? ''));
                $blank['atasan_nip']     = trim((string) ($ppk['nip'] ?? ''));
                $blank['atasan_jabatan'] = trim((string) ($ppk['position_name'] ?? '')) !== '' ? trim((string) $ppk['position_name']) : 'Pejabat Penandatangan';
            }
        }

        // Pegawai = pemilik sesi login saat ini.
        $empId = session()->get('employee_id');
        if ($empId) {
            $emp = $db->table('employees e')
                ->select('e.full_name, e.nip, p.name AS position_name')
                ->join('positions p', 'p.id = e.position_id', 'left')
                ->where('e.id', (int) $empId)
                ->get()->getRowArray();
            if ($emp !== null) {
                $blank['pegawai_name']    = trim((string) ($emp['full_name'] ?? ''));
                $blank['pegawai_nip']     = trim((string) ($emp['nip'] ?? ''));
                $blank['pegawai_jabatan'] = trim((string) ($emp['position_name'] ?? ''));
            }
        }

        return $blank;
    }

    /** Layout bawaan Word: tabel IKU sederhana (pola buildFallbackWord Renja). */
    private function buildIkuFallbackWord(array $agreement, array $targets, array $institution, array $signatories): string
    {
        $satkerName = trim((string) ($institution['name'] ?? '')) !== ''
            ? (string) $institution['name']
            : app_name();
        $year  = (int) ($agreement['year'] ?? 0);
        $rev   = (int) ($agreement['revision'] ?? 1);
        $esc   = static fn ($v): string => htmlspecialchars((string) ($v ?? ''), ENT_XML1 | ENT_QUOTES);
        $svc   = new SakipService();

        $rowsXml = '';
        $no = 1;
        foreach ($targets as $t) {
            $rowsXml .= '<w:tr>'
                . '<w:tc><w:p><w:r><w:t>' . $no++ . '</w:t></w:r></w:p></w:tc>'
                . '<w:tc><w:p><w:r><w:t>' . $esc($t['code_snapshot'] ?? '') . '</w:t></w:r></w:p></w:tc>'
                . '<w:tc><w:p><w:r><w:t>' . $esc($t['name_snapshot'] ?? '') . '</w:t></w:r></w:p></w:tc>'
                . '<w:tc><w:p><w:r><w:t>' . $esc($svc->fmt((float) ($t['target_year'] ?? 0))) . ' ' . $esc($t['unit_snapshot'] ?? '') . '</w:t></w:r></w:p></w:tc>'
                . '<w:tc><w:p><w:r><w:t>' . $esc($t['pic_name_snapshot'] ?? '—') . '</w:t></w:r></w:p></w:tc>'
                . '</w:tr>';
        }

        $revLabel = $rev > 1 ? ' (Revisi ' . $rev . ')' : '';
        $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            . '<w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:rPr><w:b/><w:sz w:val="28"/></w:rPr><w:t>DAFTAR INDIKATOR KINERA (IKU) DAN TARGET</w:t></w:r></w:p>'
            . '<w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:t>PERJANJIAN KINERJA TAHUN ' . $year . $revLabel . '</w:t></w:r></w:p>'
            . '<w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:t>' . $esc($satkerName) . '</w:t></w:r></w:p>'
            . '<w:tbl><w:tr>'
            . '<w:tc><w:p><w:r><w:rPr><w:b/></w:rPr><w:t>No</w:t></w:r></w:p></w:tc>'
            . '<w:tc><w:p><w:r><w:rPr><w:b/></w:rPr><w:t>Kode</w:t></w:r></w:p></w:tc>'
            . '<w:tc><w:p><w:r><w:rPr><w:b/></w:rPr><w:t>Indikator Kinerja</w:t></w:r></w:p></w:tc>'
            . '<w:tc><w:p><w:r><w:rPr><w:b/></w:rPr><w:t>Target Tahunan</w:t></w:r></w:p></w:tc>'
            . '<w:tc><w:p><w:r><w:rPr><w:b/></w:rPr><w:t>PIC</w:t></w:r></w:p></w:tc>'
            . '</w:tr>' . $rowsXml . '</w:tbl>'
            . '<w:p><w:r><w:t xml:space="preserve">Ditetapkan: ' . $esc(date('d/m/Y')) . ' &bull; Atasan: ' . $esc($signatories['atasan_name'] !== '' ? $signatories['atasan_name'] : '—') . ' &bull; Pegawai: ' . $esc($signatories['pegawai_name'] !== '' ? $signatories['pegawai_name'] : '—') . '</w:t></w:r></w:p>'
            . '<w:sectPr><w:pgSz w:w="16838" w:h="11906" w:orient="landscape"/><w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134"/></w:sectPr>'
            . '</w:body></w:document>';

        $zipPath = tempnam(sys_get_temp_dir(), 'sakip_docx_');
        if ($zipPath === false) {
            throw PageNotFoundException::forPageNotFound('Server gagal membuat berkas Word.');
        }
        $zip = new \ZipArchive();
        $zip->open($zipPath, \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/document.xml', $document);
        $zip->close();
        $bin = (string) file_get_contents($zipPath);
        @unlink($zipPath);

        return $bin;
    }

    /** HTML bersama untuk PDF (Dompdf) — tabel IKU + blok tanda tangan. */
    private function buildIkuHtml(array $agreement, array $targets, array $institution, array $signatories): string
    {
        $satkerName = trim((string) ($institution['name'] ?? '')) !== ''
            ? (string) $institution['name']
            : app_name();
        $year = (int) ($agreement['year'] ?? 0);
        $rev  = (int) ($agreement['revision'] ?? 1);
        $e    = static fn ($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
        $svc  = new SakipService();

        $rows = '';
        $no = 1;
        foreach ($targets as $t) {
            $rows .= '<tr>'
                . '<td>' . $no++ . '</td>'
                . '<td><strong>' . $e($t['code_snapshot'] ?? '') . '</strong></td>'
                . '<td>' . $e($t['name_snapshot'] ?? '') . '<div class="sub">' . $e($t['goal_code_snapshot'] ?? '') . ' ' . $e($t['goal_title_snapshot'] ?? '') . '</div></td>'
                . '<td>' . $e($svc->fmt((float) ($t['target_year'] ?? 0))) . ' ' . $e($t['unit_snapshot'] ?? '') . '</td>'
                . '<td>' . $e($t['pic_name_snapshot'] ?? '—') . '</td>'
                . '<td>' . $e($t['verifier_name_snapshot'] ?? '—') . '</td>'
                . '</tr>';
        }

        $revLabel = $rev > 1 ? ' (Revisi ' . $rev . ')' : '';

        return '<!DOCTYPE html><html><head><meta charset="utf-8"><title>IKU & Target PK ' . $year . '</title>'
            . '<style>'
            . 'body{font-family:"DejaVu Serif",serif;font-size:11pt;color:#000;}'
            . 'h1{text-align:center;font-size:14pt;margin:0 0 4px;}h2{text-align:center;font-size:12pt;margin:0 0 4px;}'
            . '.satker{text-align:center;font-weight:bold;margin:0 0 14px;}'
            . 'table{width:100%;border-collapse:collapse;}th,td{border:1px solid #000;padding:5px 7px;vertical-align:top;font-size:10pt;}'
            . 'th{background:#eee;text-align:center;}.sub{font-size:8.5pt;color:#444;}'
            . '.ttd{margin-top:28px;width:100%;}.ttd td{border:0;width:50%;text-align:center;vertical-align:bottom;}'
            . '.ttd .nm{font-weight:bold;text-decoration:underline;margin-top:4px;display:inline-block;}'
            . '</style></head><body>'
            . '<h1>DAFTAR INDIKATOR KINERA (IKU) DAN TARGET</h1>'
            . '<h2>PERJANJIAN KINERJA TAHUN ' . $year . $revLabel . '</h2>'
            . '<p class="satker">' . $e($satkerName) . '</p>'
            . '<table><thead><tr><th style="width:4%;">No</th><th style="width:10%;">Kode</th><th>Indikator Kinerja / Sasaran</th><th style="width:14%;">Target Tahunan</th><th style="width:18%;">PIC</th><th style="width:18%;">Verifikator</th></tr></thead>'
            . '<tbody>' . $rows . '</tbody></table>'
            . '<table class="ttd"><tr>'
            . '<td>Ditetapkan di ' . $e($institution['city'] !== '' ? $institution['city'] : '—') . ' pada ' . $e(date('d/m/Y')) . '<br><strong>PEGAWAI</strong><br><br><br><span class="nm">' . $e($signatories['pegawai_name'] !== '' ? $signatories['pegawai_name'] : '(____________________)') . '</span><br>NIP. ' . $e($signatories['pegawai_nip'] !== '' ? $signatories['pegawai_nip'] : '—') . '</td>'
            . '<td>&nbsp;<br><strong>ATANASAN DIRECT</strong><br><br><br><span class="nm">' . $e($signatories['atasan_name'] !== '' ? $signatories['atasan_name'] : '(____________________)') . '</span><br>NIP. ' . $e($signatories['atasan_nip'] !== '' ? $signatories['atasan_nip'] : '—') . '</td>'
            . '</tr></table>'
            . '</body></html>';
    }

    private function findTarget(int $id): ?array
    {
        $row = Database::connect()->table('sakip_indicator_targets')->where('id', $id)->get()->getRowArray();
        return $row ?: null;
    }

    private function findAchievement(int $id): ?array
    {
        $row = Database::connect()->table('sakip_achievements')->where('id', $id)->get()->getRowArray();
        return $row ?: null;
    }

    /** PIC snapshot pada target boleh mengisi (pengelola juga boleh). */
    private function canReportTarget(array $target): bool
    {
        if (can('sakip.manage')) {
            return true;
        }
        $employeeId = $this->employeeId();
        return $employeeId !== null
            && (int) ($target['pic_employee_id'] ?? 0) === $employeeId;
    }

    /** Lihat laporan: pengelola, PIC, verifikator snapshot, atau pengisi. */
    private function canViewAchievement(array $ach, array $target): bool
    {
        if (can('sakip.manage')) {
            return true;
        }
        $employeeId = $this->employeeId();
        if ($employeeId === null) {
            return false;
        }
        if ((int) ($ach['submitted_by_employee_id'] ?? 0) === $employeeId) {
            return true;
        }
        if ((int) ($target['pic_employee_id'] ?? 0) === $employeeId) {
            return true;
        }
        return (int) ($target['verifier_employee_id'] ?? 0) === $employeeId;
    }

    /** Verifikator snapshot (atau pengelola) — tidak boleh laporan sendiri. */
    private function canVerifyAchievement(array $ach, array $target): bool
    {
        if ((string) ($ach['status'] ?? '') !== 'submitted') {
            return false;
        }
        $employeeId = $this->employeeId();
        if ($employeeId !== null && (int) ($ach['submitted_by_employee_id'] ?? 0) === $employeeId) {
            return false;
        }
        if (can('sakip.manage')) {
            return true;
        }
        return $employeeId !== null
            && (int) ($target['verifier_employee_id'] ?? 0) === $employeeId
            && can('sakip.verify');
    }

    /** Jumlah antrean verifikasi saya (definisi sama dengan helper badge). */
    private function pendingVerifyCount(?int $employeeId, bool $canManage): int
    {
        if ($employeeId === null && ! $canManage) {
            return 0;
        }
        try {
            $db = Database::connect();
            $b  = $db->table('sakip_achievements a')
                ->join('sakip_indicator_targets t', 't.id = a.target_id', 'inner')
                ->where('a.status', 'submitted');
            if ($employeeId !== null) {
                $b->where('a.submitted_by_employee_id !=', $employeeId);
            }
            if (! $canManage) {
                $b->where('t.verifier_employee_id', $employeeId ?? 0);
            }
            return (int) $b->countAllResults();
        } catch (Throwable $e) {
            return 0;
        }
    }

    private function notifyVerifier(array $target, array $ach, int $achievementId): void
    {
        try {
            $actorId   = session()->get('user_id') ? (int) session()->get('user_id') : null;
            $url       = Notifier::relativePath(site_url('panel/sakip/capaian/' . $achievementId));
            $verifierId = (int) ($target['verifier_employee_id'] ?? 0);
            $text      = 'Capaian bulanan ' . $this->svc->monthLabel((int) $ach['period_month']) . ' ' . $ach['period_year']
                . ' untuk ' . ($target['code_snapshot'] ?? '') . ' — ' . ($target['name_snapshot'] ?? '')
                . ' menunggu verifikasi Anda.';
            if ($verifierId > 0) {
                Notifier::notifyEmployees([$verifierId], 'sakip.submitted', 'Capaian SAKIP menunggu verifikasi', $text, $url, $actorId, ['sakip_achievement_id' => $achievementId]);
            } else {
                Notifier::notifyPermissionHolders('sakip.manage', 'sakip.submitted', 'Capaian SAKIP menunggu verifikasi', $text, $url, $actorId, ['sakip_achievement_id' => $achievementId]);
            }
        } catch (Throwable $e) {
            log_message('error', 'Notifikasi pengajuan SAKIP gagal: ' . $e->getMessage());
        }
    }

    /**
     * Notifikasi PIC target PK tahun terkait saat periode pengumpulan
     * dibuka (storePeriod selalu open; togglePeriod saat status → open).
     * Kegagalan kirim tidak menggagalkan aksi utama (pola notifyVerifier).
     */
    private function notifyPeriodOpen(int $year, int $month): void
    {
        try {
            helper(['url']);
            $db     = Database::connect();
            $picIds = array_map('intval', array_column(
                $db->table('sakip_indicator_targets')
                    ->select('pic_employee_id')
                    ->distinct()
                    ->where('pic_employee_id >', 0)
                    ->where("EXISTS (SELECT 1 FROM sakip_performance_agreements pk WHERE pk.id = sakip_indicator_targets.agreement_id AND pk.year = " . $year . " AND pk.status = 'active')")
                    ->get()->getResultArray(),
                'pic_employee_id'
            ));
            $picIds = array_values(array_unique(array_filter($picIds, static fn ($v) => $v > 0)));
            if ($picIds === []) {
                return;
            }
            $text = 'Pengisian realisasi capaian IKU bulan ' . $this->svc->monthLabel($month) . ' ' . $year
                . ' telah dibuka. Segera isi capaian yang menjadi PIC Anda.';
            Notifier::notifyEmployees(
                $picIds,
                'sakip.period_open',
                'Periode capaian SAKIP dibuka',
                $text,
                site_url('panel/sakip/capaian-saya?year=' . $year . '&month=' . $month),
                session()->get('user_id') ? (int) session()->get('user_id') : null
            );
        } catch (Throwable $e) {
            log_message('error', 'Notifikasi periode SAKIP gagal: ' . $e->getMessage());
        }
    }

    /**
     * Simpan/barbarui satu baris realisasi dari form PIC.
     * $submit=true tidak dipakai di sini (pengajuan lewat submitAchievement).
     */
    private function saveAchievementRow(array $target, int $year, int $month, bool $submit): int
    {
        $db = Database::connect();

        if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
            throw new \InvalidArgumentException('Periode laporan tidak valid.');
        }

        // Hanya boleh mengisi bulan yang dibuka (kecuali koreksi yang
        // sudah lebih dulu diajukan — tetap tunduk pada periode terbuka
        // untuk pengajuan ulang; penyimpanan draft mengikuti status ini
        // di submitAchievement).
        $existing = $db->table('sakip_achievements')
            ->where('target_id', (int) $target['id'])
            ->where('period_year', $year)
            ->where('period_month', $month)
            ->get()->getRowArray();

        if ($existing && ! in_array((string) $existing['status'], ['draft', 'correction', 'cancelled'], true)) {
            throw new \RuntimeException('Laporan bulan ini sudah diajukan/terverifikasi dan tidak dapat diubah.');
        }

        $value = $this->parseDecimal((string) ($this->request->getPost('realization_value') ?? ''));
        $note  = trim((string) ($this->request->getPost('realization_note') ?? ''));
        $link  = trim((string) ($this->request->getPost('evidence_link') ?? ''));

        // IKU rasio: komponen kedua (pembilang) — wajib bila metode ratio.
        $component = null;
        if ((string) ($target['aggregation_snapshot'] ?? '') === 'ratio') {
            $component = $this->parseDecimal((string) ($this->request->getPost('component_value') ?? ''));
            if ($component === null) {
                throw new \InvalidArgumentException('IKU rasio wajib mengisi nilai komponen (pembilang) selain nilai utama (penyebut).');
            }
        }

        $actor = $this->svc->employeeSnapshot($this->employeeId());
        $monthTarget = $this->svc->monthTarget((int) $target['id'], (float) $target['target_year'], $month);

        $data = [
            'target_id'              => (int) $target['id'],
            'period_year'            => $year,
            'period_month'           => $month,
            'target_month_snapshot'  => $monthTarget,
            'realization_value'      => $value,
            'component_value'        => $component,
            'realization_note'       => $note !== '' ? $note : null,
            'evidence_link'          => $link !== '' ? $link : null,
            'submitted_by_employee_id' => $this->employeeId(),
            'submitted_by_name'      => $actor['name'],
        ];

        $model = new SakipAchievementModel();
        if ($existing) {
            // Revisi dari correction/cancelled kembali menjadi draft.
            $data['status'] = 'draft';
            $data['verified_at'] = null;
            $data['verified_by_employee_id'] = null;
            $data['verified_by_name'] = null;
            $data['verification_note'] = null;
            $data['cancelled_at'] = null;
            $data['cancelled_by_employee_id'] = null;
            $data['cancel_reason'] = null;
            $model->update((int) $existing['id'], $data);
            return (int) $existing['id'];
        }

        $data['status'] = 'draft';
        return (int) $model->insert($data, true);
    }

    /** @return array<string,mixed>|null */
    private function validateIndicatorPayload(?int $excludeId = null): ?array
    {
        $code  = trim((string) ($this->request->getPost('code') ?? ''));
        $name  = trim((string) ($this->request->getPost('name') ?? ''));
        $unit  = trim((string) ($this->request->getPost('unit') ?? ''));
        $agg   = trim((string) ($this->request->getPost('aggregation_method') ?? 'sum'));

        if ($code === '' || $name === '' || $unit === '') {
            session()->setFlashdata('sakip_error', 'Kode, nama, dan satuan IKU wajib diisi.');
            return null;
        }
        if (! in_array($agg, SakipService::AGGREGATIONS, true)) {
            session()->setFlashdata('sakip_error', 'Metode agregasi IKU tidak valid.');
            return null;
        }

        $db = Database::connect();

        // Kode IKU terkunci setelah dibuat (dirujuk snapshot target PK lama);
        // pada perubahan, kode wajib sama dengan master aslinya.
        if ($excludeId !== null) {
            $original = $db->table('sakip_indicators')->select('code')->where('id', $excludeId)->get()->getRowArray();
            if ($original !== null && (string) $original['code'] !== $code) {
                session()->setFlashdata('sakip_error', 'Kode IKU terkunci setelah dibuat dan tidak dapat diubah.');
                return null;
            }
        }

        $q  = $db->table('sakip_indicators')->where('code', $code);
        if ($excludeId) {
            $q->where('id !=', $excludeId);
        }
        if ($q->countAllResults() > 0) {
            session()->setFlashdata('sakip_error', 'Kode IKU sudah dipakai indikator lain.');
            return null;
        }

        $pic      = $this->svc->employeeSnapshot($this->parseNullableInt($this->request->getPost('pic_employee_id')));
        $verifier = $this->svc->employeeSnapshot($this->parseNullableInt($this->request->getPost('verifier_employee_id')));
        $unitCostRaw = trim((string) ($this->request->getPost('unit_cost') ?? ''));

        return [
            'goal_id'              => $this->parseNullableInt($this->request->getPost('goal_id')),
            'code'                 => $code,
            'name'                 => $name,
            'unit'                 => $unit,
            'aggregation_method'   => $agg,
            'unit_cost'            => $unitCostRaw !== '' ? $this->parseDecimal($unitCostRaw) : null,
            'calculation_method'   => trim((string) ($this->request->getPost('calculation_method') ?? '')) ?: null,
            'pic_employee_id'      => $pic['id'],
            'pic_name'             => $pic['name'],
            'pic_nip'              => $pic['nip'],
            'verifier_employee_id' => $verifier['id'],
            'verifier_name'        => $verifier['name'],
            'verifier_nip'         => $verifier['nip'],
            'is_active'            => $this->request->getPost('is_active') ? 1 : 0,
        ];
    }

    private function saveMonthlyTargets(int $targetId): void
    {
        $model = new SakipMonthlyTargetModel();
        $db    = Database::connect();

        // Bersihkan target bulanan lama, isi ulang dari form (kosong = hapus).
        $db->table('sakip_indicator_monthly_targets')->where('target_id', $targetId)->delete();

        for ($m = 1; $m <= 12; $m++) {
            $raw = trim((string) ($this->request->getPost('month_' . $m) ?? ''));
            if ($raw === '') {
                continue;
            }
            $val = $this->parseDecimal($raw);
            if ($val !== null) {
                $model->insert([
                    'target_id'    => $targetId,
                    'month'        => $m,
                    'target_value' => $val,
                ]);
            }
        }
    }

    private function parseDecimal(string $raw): ?float
    {
        $raw = trim(str_replace(['.', ','], ['', '.'], $raw));
        // Format Indonesia: ribuan "." desimal "," -> setelah replace di atas
        // "1.250,5" menjadi "1250.5". Angka polos tetap valid.
        if ($raw === '' || ! is_numeric($raw)) {
            return null;
        }

        return (float) $raw;
    }

    private function parseNullableInt($value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $v = (int) $value;

        return $v > 0 ? $v : null;
    }

    private function parseDate($value): ?string
    {
        $v = trim((string) ($value ?? ''));
        if ($v === '') {
            return null;
        }
        if (preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $v)) {
            return $v;
        }

        return null;
    }

    /** @param array<string,mixed> $evidence */
    private function evidenceFullPath(array $evidence): ?string
    {
        $rel = trim((string) ($evidence['file_path'] ?? ''));
        if ($rel === '' || str_contains($rel, '..') || str_starts_with($rel, '/')) {
            return null;
        }
        $real = realpath(WRITEPATH . $rel);
        if ($real === false || ! str_starts_with($real, realpath(WRITEPATH . self::ATTACH_DIR) ?: WRITEPATH . self::ATTACH_DIR)) {
            // Toleransi bila direktori belum ada realpath (staging).
            $candidate = WRITEPATH . $rel;
            return is_file($candidate) ? $candidate : null;
        }

        return is_file($real) ? $real : null;
    }

    private function safeFilename(string $name): string
    {
        $name = basename($name);
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name) ?? 'bukti';
        return $name !== '' ? $name : 'bukti';
    }
}
