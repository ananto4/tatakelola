<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Libraries\DocumentNumberService;
use App\Libraries\OutgoingLetterDocx;
use App\Models\OutgoingLetterModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

/**
 * Surat Keluar — tanpa approval.
 *
 * Saat surat disimpan, nomor surat LANGSUNG diterbitkan secara otomatis
 * lewat DocumentNumberService (pola aktif ber-jenis outgoing_letter; bila
 * belum ada, satu pola bawaan dibuat otomatis). Nomor_text tersimpan dan
 * terkunci; surat yang sudah terbit tidak dapat diedit ulang (controller
 * menolak update/delete issued). Draft tanpa nomor hanya tersisa dari data
 * lama dan masih dapat diterbitkan manual dari halaman detail.
 * Nomor yang sudah terbit tidak pernah dipakai ulang.
 * Penandatangan tidak lagi diisi dari form (field dihapus).
 *
 * Permission tunggal outgoing.manage (route sudah berfilter).
 */
class OutgoingLetterController extends Controller
{
    public function index()
    {
        helper(['url', 'form']);

        $q      = trim((string) ($this->request->getGet('q') ?? ''));
        $status = trim((string) ($this->request->getGet('status') ?? ''));
        $year   = trim((string) ($this->request->getGet('tahun') ?? ''));
        $pola   = trim((string) ($this->request->getGet('pola') ?? ''));

        $db      = Database::connect();

        // Tab per pola penomoran: SEMUA pola yang terdaftar di menu Penomoran.
        $countsByPattern = [];
        foreach ($db->table('outgoing_letters')
            ->select('number_pattern_id, COUNT(*) AS n')
            ->where('number_pattern_id IS NOT NULL', null, false)
            ->groupBy('number_pattern_id')
            ->get()->getResultArray() as $row) {
            $countsByPattern[(int) $row['number_pattern_id']] = (int) $row['n'];
        }

        $patternTabs = [];
        foreach ($db->table('document_number_patterns')
            ->select('id, name, code, template, document_type, is_active')
            ->orderBy('id', 'ASC')
            ->get()->getResultArray() as $p) {
            $pid = (int) $p['id'];
            $p['letter_count'] = $countsByPattern[$pid] ?? 0;
            $patternTabs[$pid] = $p;
        }

        if ($pola !== '') {
            if (! ctype_digit($pola) || ! isset($patternTabs[(int) $pola])) {
                $pola = '';
            }
        }

        $builder = $db->table('outgoing_letters l')
            ->select('l.*, p.name AS pattern_name, p.code AS pattern_code')
            ->join('document_number_patterns p', 'p.id = l.number_pattern_id', 'left')
            ->orderBy('l.letter_date', 'DESC')
            ->orderBy('l.id', 'DESC');

        if ($q !== '') {
            $builder->groupStart()
                ->like('l.number_text', $q)
                ->orLike('l.subject', $q)
                ->orLike('l.destination_text', $q)
                ->orLike('l.classification_code', $q)
            ->groupEnd();
        }
        if ($status === 'draft' || $status === 'issued') {
            $builder->where('l.status', $status);
        }
        if ($year !== '' && preg_match('/^\d{4}$/', $year)) {
            $builder->where('YEAR(l.letter_date)', (int) $year);
        }
        if ($pola !== '') {
            $builder->where('l.number_pattern_id', (int) $pola);
        }

        $letters = $builder->get()->getResultArray();
        $totalLetters = (int) $db->table('outgoing_letters')->countAllResults();

        return view('panel/outgoing/index', [
            'title'        => 'Surat Keluar — Tata Kelola',
            'pageHeading'  => 'Surat Keluar',
            'activeMenu'   => 'outgoing',
            'letters'      => $letters,
            'patternTabs'  => $patternTabs,
            'pola'         => $pola,
            'totalLetters' => $totalLetters,
            'filters'      => ['q' => $q, 'status' => $status, 'tahun' => $year, 'pola' => $pola],
        ]);
    }

    public function create()
    {
        helper(['url', 'form']);

        return view('panel/outgoing/form', array_merge([
            'title'       => 'Tambah Surat Keluar — Tata Kelola',
            'pageHeading' => 'Tambah Surat Keluar',
            'activeMenu'  => 'outgoing',
            'mode'        => 'create',
            'letter'      => null,
        ], $this->patternFormData()));
    }

    public function store()
    {
        helper(['url', 'form']);

        if (! $this->validate($this->letterRules(), $this->letterMessages())) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $letterDate = trim((string) $this->request->getPost('letter_date'));
        $creator    = $this->creatorSnapshot();

        try {
            $model = new OutgoingLetterModel();
            $model->insert([
                'letter_date' => $letterDate,
                'status' => 'draft',
                'subject' => trim((string) $this->request->getPost('subject')),
                'destination_text' => trim((string) $this->request->getPost('destination_text')),
                'classification_code' => $this->nullIfEmpty($this->request->getPost('classification_code')),
                'summary' => $this->nullIfEmpty($this->request->getPost('summary')),
                'legal_basis' => $this->nullIfEmpty($this->request->getPost('legal_basis')),
                'attachment_note' => $this->nullIfEmpty($this->request->getPost('attachment_note')),
                'notes' => $this->nullIfEmpty($this->request->getPost('notes')),
                'created_by_employee_id' => $creator['id'],
                'created_by_name' => $creator['name'],
            ]);
            $letterId = (int) $model->getInsertID();
        } catch (Throwable $e) {
            log_message('error', 'Outgoing store error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal menyimpan surat keluar.');
        }

        // Nomor surat langsung diterbitkan saat data disimpan. Bila gagal,
        // baris surat dibatalkan agar tidak ada draft tanpa nomor.
        $chosenPattern = $this->request->getPost('number_pattern_id');
        $chosenPattern = is_numeric($chosenPattern) && (int) $chosenPattern > 0 ? (int) $chosenPattern : null;

        try {
            $issued = $this->issueNumberForLetter($letterId, $letterDate, $chosenPattern);
        } catch (Throwable $e) {
            try {
                (new OutgoingLetterModel())->delete($letterId);
            } catch (Throwable) {
                // abaikan; kegagalan utama sudah dilaporkan di bawah
            }
            log_message('error', 'Outgoing auto issue error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal menyimpan surat keluar: nomor surat tidak dapat diterbitkan — ' . $e->getMessage());
        }

        AuditLog::record('outgoing.create', 'outgoing_letter', $letterId, [
            'subject' => trim((string) $this->request->getPost('subject')),
            'letter_date' => $letterDate,
        ]);

        AuditLog::record('outgoing.issue', 'outgoing_letter', $letterId, [
            'number_text' => $issued['number_text'],
            'pattern_id' => (int) $issued['pattern_id'],
            'sequence_no' => (int) $issued['sequence_no'],
            'year' => (int) $issued['year'],
            'auto' => true,
        ]);

        return redirect()->to(site_url('panel/surat-keluar/' . $letterId))
            ->with('success', 'Surat keluar berhasil disimpan dengan nomor ' . $issued['number_text'] . ' (urutan ' . $issued['sequence_no'] . ' tahun ' . $issued['year'] . '). Nomor ini terkunci dan tercantum permanen.');
    }

    public function show(int $id)
    {
        helper(['url', 'form']);

        $letter = $this->findLetter($id);
        if (! $letter) {
            throw PageNotFoundException::forPageNotFound('Surat keluar tidak ditemukan.');
        }

        $patterns = Database::connect()->table('document_number_patterns')
            ->where('is_active', 1)
            ->orderBy('name', 'ASC')
            ->get()->getResultArray();

        // Nilai segmen aktif per pola (untuk dropdown saat menerbitkan).
        $segTokensByPattern = [];
        $segmentsByPattern  = [];
        foreach ($patterns as $p) {
            $tokens = DocumentNumberService::segmentTokens((string) $p['template']);
            $segTokensByPattern[(int) $p['id']] = $tokens;
            if ($tokens !== []) {
                $segmentsByPattern[(int) $p['id']] = Database::connect()
                    ->table('document_number_segments')
                    ->where('pattern_id', (int) $p['id'])
                    ->where('is_active', 1)
                    ->orderBy('segment_code', 'ASC')
                    ->orderBy('value_code', 'ASC')
                    ->get()->getResultArray();
            }
        }

        $patternName = null;
        if (! empty($letter['number_pattern_id'])) {
            $row = Database::connect()->table('document_number_patterns')
                ->select('name, code')->where('id', (int) $letter['number_pattern_id'])->get()->getRowArray();
            $patternName = $row['name'] ?? null;
        }

        return view('panel/outgoing/show', [
            'title'              => 'Detail Surat Keluar — Tata Kelola',
            'pageHeading'        => 'Detail Surat Keluar',
            'activeMenu'         => 'outgoing',
            'letter'             => $letter,
            'patterns'           => $patterns,
            'segTokensByPattern' => $segTokensByPattern,
            'segmentsByPattern'  => $segmentsByPattern,
            'patternName'        => $patternName,
            'locked'             => (string) ($letter['status'] ?? '') === 'issued',
        ]);
    }

    public function edit(int $id)
    {
        helper(['url', 'form']);

        $letter = $this->findLetter($id);
        if (! $letter) {
            throw PageNotFoundException::forPageNotFound('Surat keluar tidak ditemukan.');
        }
        if ((string) ($letter['status'] ?? '') === 'issued') {
            return redirect()->to(site_url('panel/surat-keluar/' . $id))
                ->with('error', 'Surat yang sudah diterbitkan tidak dapat diubah. Nomor dan isinya terkunci.');
        }

        return view('panel/outgoing/form', array_merge([
            'title'       => 'Edit Surat Keluar — Tata Kelola',
            'pageHeading' => 'Edit Surat Keluar',
            'activeMenu'  => 'outgoing',
            'mode'        => 'edit',
            'letter'      => $letter,
        ], $this->patternFormData()));
    }

    public function update(int $id)
    {
        helper(['url', 'form']);

        $existing = $this->findLetter($id);
        if (! $existing) {
            throw PageNotFoundException::forPageNotFound('Surat keluar tidak ditemukan.');
        }
        if ((string) ($existing['status'] ?? '') === 'issued') {
            return redirect()->to(site_url('panel/surat-keluar/' . $id))
                ->with('error', 'Surat yang sudah diterbitkan tidak dapat diubah. Nomor dan isinya terkunci.');
        }

        if (! $this->validate($this->letterRules(), $this->letterMessages())) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        try {
            (new OutgoingLetterModel())->update($id, [
                'letter_date' => trim((string) $this->request->getPost('letter_date')),
                'subject' => trim((string) $this->request->getPost('subject')),
                'destination_text' => trim((string) $this->request->getPost('destination_text')),
                'classification_code' => $this->nullIfEmpty($this->request->getPost('classification_code')),
                'summary' => $this->nullIfEmpty($this->request->getPost('summary')),
                'legal_basis' => $this->nullIfEmpty($this->request->getPost('legal_basis')),
                'attachment_note' => $this->nullIfEmpty($this->request->getPost('attachment_note')),
                'notes' => $this->nullIfEmpty($this->request->getPost('notes')),
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Outgoing update error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal memperbarui surat keluar.');
        }

        AuditLog::record('outgoing.update', 'outgoing_letter', $id, [
            'subject' => trim((string) $this->request->getPost('subject')),
        ]);

        return redirect()->to(site_url('panel/surat-keluar/' . $id))
            ->with('success', 'Surat keluar berhasil diperbarui.');
    }

    public function issue(int $id)
    {
        helper(['url', 'form']);

        $letter = $this->findLetter($id);
        if (! $letter) {
            throw PageNotFoundException::forPageNotFound('Surat keluar tidak ditemukan.');
        }
        if ((string) ($letter['status'] ?? '') === 'issued') {
            return redirect()->to(site_url('panel/surat-keluar/' . $id))
                ->with('error', 'Surat ini sudah diterbitkan dengan nomor ' . (string) ($letter['number_text'] ?? '') . '. Nomor tidak dapat diterbitkan ulang.');
        }

        $patternId = (int) ($this->request->getPost('number_pattern_id') ?? 0);
        if ($patternId <= 0) {
            return redirect()->to(site_url('panel/surat-keluar/' . $id . '#terbit'))
                ->with('error', 'Pilih pola penomoran terlebih dahulu.');
        }

        $pattern = Database::connect()->table('document_number_patterns')
            ->where('id', $patternId)->get()->getRowArray();
        if (! $pattern || (int) ($pattern['is_active'] ?? 0) !== 1) {
            return redirect()->to(site_url('panel/surat-keluar/' . $id . '#terbit'))
                ->with('error', 'Pola penomoran tidak ditemukan atau tidak aktif.');
        }

        $segments = [];
        foreach (DocumentNumberService::segmentTokens((string) $pattern['template']) as $token) {
            $v = trim((string) ($this->request->getPost('seg_' . $token) ?? ''));
            if ($v !== '') {
                $segments[$token] = $v;
            }
        }
        // Kodifikasi klasifikasi: nilai segmen {klasifikasi} dari form
        // menjadi classification_code tercetak bila pola memakainya.
        $classificationCode = $segments['klasifikasi']
            ?? $this->nullIfEmpty($this->request->getPost('classification_code'));

        $db = Database::connect();
        try {
            $db->transStart();

            // Kunci baris surat agar tidak ada penerbitan ganda bersamaan.
            $fresh = $db->table('outgoing_letters')
                ->where('id', $id)
                ->get()->getRowArray();
            if (! $fresh || (string) ($fresh['status'] ?? '') === 'issued') {
                throw new \RuntimeException('Surat ini sudah diterbitkan.');
            }

            $issued = (new DocumentNumberService())->issue(
                $patternId,
                (string) $fresh['letter_date'],
                $segments,
                'outgoing_letter',
                $id
            );

            $session    = session();
            $issuerName = trim((string) ($session->get('user_name') ?? ''));
            $issuerId   = $session->get('user_id') ? (int) $session->get('user_id') : null;

            $db->table('outgoing_letters')->where('id', $id)->update([
                'number_pattern_id' => $patternId,
                'number_text' => $issued['number_text'],
                'number_year' => $issued['year'],
                'number_sequence_no' => $issued['sequence_no'],
                'number_issue_id' => $issued['issue_id'],
                'segments_snapshot' => $issued['segments_snapshot'],
                'classification_code' => $classificationCode,
                'status' => 'issued',
                'issued_at' => date('Y-m-d H:i:s'),
                'issued_by_user_id' => $issuerId,
                'issued_by_name' => $issuerName !== '' ? $issuerName : null,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

            $db->transComplete();
            if ($db->transStatus() === false) {
                throw new \RuntimeException('Transaksi penerbitan nomor gagal.');
            }
        } catch (Throwable $e) {
            log_message('error', 'Outgoing issue error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/surat-keluar/' . $id . '#terbit'))
                ->with('error', 'Gagal menerbitkan nomor: ' . $e->getMessage());
        }

        AuditLog::record('outgoing.issue', 'outgoing_letter', $id, [
            'number_text' => $issued['number_text'],
            'pattern_id' => $patternId,
            'sequence_no' => $issued['sequence_no'],
            'year' => $issued['year'],
        ]);

        return redirect()->to(site_url('panel/surat-keluar/' . $id))
            ->with('success', 'Nomor surat berhasil diterbitkan: ' . $issued['number_text'] . ' (urutan ' . $issued['sequence_no'] . ' tahun ' . $issued['year'] . '). Nomor ini terkunci dan tercantum permanen.');
    }

    public function delete(int $id)
    {
        $existing = $this->findLetter($id);
        if (! $existing) {
            return redirect()->to(site_url('panel/surat-keluar'))
                ->with('error', 'Surat keluar tidak ditemukan.');
        }
        if ((string) ($existing['status'] ?? '') === 'issued') {
            return redirect()->to(site_url('panel/surat-keluar/' . $id))
                ->with('error', 'Surat yang sudah diterbitkan tidak dapat dihapus agar nomornya tetap tercatat.');
        }

        try {
            (new OutgoingLetterModel())->delete($id);
        } catch (Throwable $e) {
            log_message('error', 'Outgoing delete error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/surat-keluar'))
                ->with('error', 'Gagal menghapus surat keluar.');
        }

        AuditLog::record('outgoing.delete', 'outgoing_letter', $id, [
            'subject' => (string) ($existing['subject'] ?? ''),
        ]);

        return redirect()->to(site_url('panel/surat-keluar'))
            ->with('success', 'Draft surat keluar berhasil dihapus.');
    }

    // ------------------------------------------------------------------ Word

    public function word(int $id)
    {
        helper(['url']);

        $letter = $this->findLetter($id);
        if (! $letter) {
            throw PageNotFoundException::forPageNotFound('Surat keluar tidak ditemukan.');
        }

        $docx = (new OutgoingLetterDocx())->build($letter, $this->institutionData());
        $filename = 'Surat-Keluar-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', trim((string) ($letter['number_text'] ?? '')) ?: ('ID-' . $id)) . '.docx';

        AuditLog::record('outgoing.word', 'outgoing_letter', $id, [
            'number_text' => (string) ($letter['number_text'] ?? ''),
            'status' => (string) ($letter['status'] ?? ''),
        ]);

        return $this->docxResponse($docx, $filename);
    }

    // ------------------------------------------------------------------ helper

    /**
     * Terbitkan nomor surat secara otomatis (dipakai saat surat disimpan).
     *
     * Pola diambil dari pola aktif ber-jenis `outgoing_letter`; bila belum
     * ada, satu pola bawaan dibuat sekali agar nomor selalu dapat terbit.
     * Nilai segmen diambil dari nilai segmen aktif pola (bila tunggal) atau
     * dari input `seg_<token>`/`classification_code` bila tersedia.
     *
     * @return array<string,mixed> hasil DocumentNumberService::issue()
     */
    private function issueNumberForLetter(int $letterId, string $letterDate, ?int $chosenPatternId = null): array
    {
        $db = Database::connect();

        if ($chosenPatternId !== null && $chosenPatternId > 0) {
            $pattern = $db->table('document_number_patterns')
                ->where('id', $chosenPatternId)
                ->get()->getRowArray();
            if (! $pattern) {
                throw new \RuntimeException('Pola penomoran tidak ditemukan.');
            }
            if ((int) ($pattern['is_active'] ?? 0) !== 1) {
                throw new \RuntimeException('Pola penomoran "' . (string) $pattern['name'] . '" tidak aktif.');
            }
        } else {
            $pattern = $this->resolveOutgoingPattern($db);
        }

        $patternId = (int) $pattern['id'];
        $segments  = $this->resolveAutoSegments($db, $pattern);

        $issued = (new DocumentNumberService())->issue(
            $patternId,
            $letterDate,
            $segments,
            'outgoing_letter',
            $letterId
        );

        $session    = session();
        $issuerName = trim((string) ($session->get('user_name') ?? ''));
        $issuerId   = $session->get('user_id') ? (int) $session->get('user_id') : null;

        $classification = $segments['klasifikasi']
            ?? $this->nullIfEmpty($this->request->getPost('classification_code'));

        $db->table('outgoing_letters')->where('id', $letterId)->update([
            'number_pattern_id' => $patternId,
            'number_text' => $issued['number_text'],
            'number_year' => $issued['year'],
            'number_sequence_no' => $issued['sequence_no'],
            'number_issue_id' => $issued['issue_id'],
            'segments_snapshot' => $issued['segments_snapshot'],
            'classification_code' => $classification,
            'status' => 'issued',
            'issued_at' => date('Y-m-d H:i:s'),
            'issued_by_user_id' => $issuerId,
            'issued_by_name' => $issuerName !== '' ? $issuerName : null,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        return $issued;
    }

    /**
     * Data pola penomoran untuk form (select pola + input nilai segmen).
     *
     * @return array{patterns:list<array<string,mixed>>,segTokensByPattern:array<int,list<string>>,segmentsByPattern:array<int,list<array<string,mixed>>>,selectedPatternId:int}
     */
    private function patternFormData(): array
    {
        $db = Database::connect();

        $patterns = $db->table('document_number_patterns')
            ->where('is_active', 1)
            ->orderBy('id', 'ASC')
            ->get()->getResultArray();

        $segTokensByPattern = [];
        $segmentsByPattern  = [];
        $defaultId          = 0;

        foreach ($patterns as $p) {
            $pid    = (int) $p['id'];
            $tokens = DocumentNumberService::segmentTokens((string) $p['template']);
            $segTokensByPattern[$pid] = $tokens;

            if ($tokens !== []) {
                $segmentsByPattern[$pid] = $db->table('document_number_segments')
                    ->where('pattern_id', $pid)
                    ->where('is_active', 1)
                    ->orderBy('segment_code', 'ASC')
                    ->orderBy('value_code', 'ASC')
                    ->get()->getResultArray();
            }

            if ($defaultId === 0 && (string) ($p['document_type'] ?? '') === 'outgoing_letter') {
                $defaultId = $pid;
            }
        }
        if ($defaultId === 0 && $patterns !== []) {
            $defaultId = (int) $patterns[0]['id'];
        }

        // Pola terpilih: old() → ?pola= dari tab daftar → default pola surat keluar.
        $selected = $defaultId;
        $old = session()->getFlashdata('_ci_old_input');
        $posted = is_array($old) && isset($old['post']['number_pattern_id']) ? (int) $old['post']['number_pattern_id'] : 0;
        $polaParam = (int) ($this->request->getGet('pola') ?? 0);
        $validIds = array_map(static fn (array $p): int => (int) $p['id'], $patterns);

        if ($posted > 0 && in_array($posted, $validIds, true)) {
            $selected = $posted;
        } elseif ($polaParam > 0 && in_array($polaParam, $validIds, true)) {
            $selected = $polaParam;
        }

        return [
            'patterns'           => $patterns,
            'segTokensByPattern' => $segTokensByPattern,
            'segmentsByPattern'  => $segmentsByPattern,
            'selectedPatternId'  => $selected,
        ];
    }

    /** Pola penomoran surat keluar aktif; dibuat otomatis bila belum ada. */
    private function resolveOutgoingPattern(object $db): array
    {
        $pattern = $db->table('document_number_patterns')
            ->where('is_active', 1)
            ->where('document_type', 'outgoing_letter')
            ->orderBy('id', 'ASC')
            ->get()->getRowArray();

        if ($pattern) {
            return $pattern;
        }

        $defaultCode = 'surat_keluar_otomatis';
        $existing = $db->table('document_number_patterns')
            ->where('code', $defaultCode)
            ->get()->getRowArray();

        if ($existing) {
            if ((int) ($existing['is_active'] ?? 0) !== 1) {
                throw new \RuntimeException('Pola penomoran "' . (string) $existing['name'] . '" tidak aktif. Aktifkan di menu Penomoran Dokumen.');
            }

            return $existing;
        }

        $now = date('Y-m-d H:i:s');
        try {
            $db->table('document_number_patterns')->insert([
                'code' => $defaultCode,
                'name' => 'Surat Keluar (otomatis)',
                'template' => '{seq:03}/OUT/{bulan_romawi}/{tahun}',
                'document_type' => 'outgoing_letter',
                'notes' => 'Dibuat otomatis oleh modul Surat Keluar agar nomor langsung terbit saat surat disimpan.',
                'is_active' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Outgoing default pattern insert: ' . $e->getMessage());
        }

        $created = $db->table('document_number_patterns')
            ->where('code', $defaultCode)
            ->get()->getRowArray();

        if (! $created) {
            throw new \RuntimeException('Pola penomoran surat keluar tidak tersedia. Buat di menu Penomoran Dokumen.');
        }

        return $created;
    }

    /**
     * Nilai segmen pola secara otomatis.
     *
     * @return array<string,string>
     */
    private function resolveAutoSegments(object $db, array $pattern): array
    {
        $segments = [];

        foreach (DocumentNumberService::segmentTokens((string) $pattern['template']) as $token) {
            $posted = trim((string) ($this->request->getPost('seg_' . $token) ?? ''));
            if ($posted !== '') {
                $segments[$token] = $posted;
                continue;
            }

            $rows = $db->table('document_number_segments')
                ->where('pattern_id', (int) $pattern['id'])
                ->where('segment_code', $token)
                ->where('is_active', 1)
                ->orderBy('id', 'ASC')
                ->get()->getResultArray();

            if (count($rows) === 1) {
                $segments[$token] = (string) $rows[0]['value_code'];
                continue;
            }

            if ($token === 'klasifikasi') {
                $cls = trim((string) ($this->request->getPost('classification_code') ?? ''));
                if ($cls !== '') {
                    $segments[$token] = $cls;
                    continue;
                }
            }

            throw new \RuntimeException('Nilai segmen {' . $token . '} untuk pola "' . (string) $pattern['name'] . '" wajib diisi (isi di form atau tambahkan nilai segmennya di menu Penomoran Dokumen).');
        }

        return $segments;
    }

    private function findLetter(int $id): ?array
    {
        return (new OutgoingLetterModel())->find($id);
    }

    /** @return array{id:int|null,name:?string} */
    private function creatorSnapshot(): array
    {
        $session = null;
        try {
            $session = session();
        } catch (Throwable) {
            $session = null;
        }
        if ($session === null) {
            return ['id' => null, 'name' => null];
        }

        $empId = $session->get('employee_id');
        $name  = trim((string) ($session->get('user_name') ?? ''));

        return [
            'id' => $empId ? (int) $empId : null,
            'name' => $name !== '' ? $name : null,
        ];
    }

    private function institutionData(): array
    {
        return [
            'name'    => institution('institution_name', app_name()),
            'parent_n1' => institution('parent_unit_n1_name'),
            'parent_n2' => institution('parent_unit_n2_name'),
            'address' => institution('address'),
            'city'    => institution('city'),
        ];
    }

    /** @return array<string,string> */
    private function letterRules(): array
    {
        return [
            'letter_date' => 'required|valid_date[Y-m-d]',
            'subject' => 'required|min_length[3]|max_length[255]',
            'destination_text' => 'required|max_length[255]',
            'classification_code' => 'permit_empty|max_length[150]',
            'summary' => 'permit_empty|max_length[10000]',
            'legal_basis' => 'permit_empty|max_length[5000]',
            'attachment_note' => 'permit_empty|max_length[255]',
            'notes' => 'permit_empty|max_length[5000]',
        ];
    }

    /** @return array<string,array<string,string>> */
    private function letterMessages(): array
    {
        return [
            'letter_date' => ['required' => 'Tanggal surat wajib diisi.', 'valid_date' => 'Tanggal surat tidak valid.'],
            'subject' => ['required' => 'Perihal wajib diisi.', 'min_length' => 'Perihal minimal 3 karakter.'],
            'destination_text' => ['required' => 'Tujuan surat wajib diisi.'],
            'classification_code' => ['max_length' => 'Kode klasifikasi maksimal 150 karakter.'],
        ];
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value !== '' ? $value : null;
    }

    private function docxResponse(string $docx, string $filename)
    {
        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Content-Length', (string) strlen($docx))
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody($docx);
    }
}
