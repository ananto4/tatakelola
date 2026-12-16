<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Libraries\DocumentNumberService;
use App\Libraries\OutgoingLetterDocx;
use App\Models\EmployeeModel;
use App\Models\OutgoingLetterModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

/**
 * Surat Keluar — tanpa approval.
 *
 * Surat dibuat sebagai draft (status=draft, belum bernomor, dapat
 * diedit). Penerbitan nomor dilakukan SEKALI dari halaman detail:
 * petugas memilih pola penomoran + nilai segmen (mis. {klasifikasi}),
 * lalu DocumentNumberService menerbitkan nomor final dalam transaksi
 * terkunci. Nomor_text tersimpan dan terkunci; draft yang diterbitkan
 * tidak dapat diedit ulang (controller menolak update/delete issued).
 * Hapus hanya untuk draft; nomor yang sudah terbit tidak pernah
 * dipakai ulang walau surat draft lain dihapus.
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

        $db      = Database::connect();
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

        $letters = $builder->get()->getResultArray();

        return view('panel/outgoing/index', [
            'title'       => 'Surat Keluar — Tata Kelola',
            'pageHeading' => 'Surat Keluar',
            'activeMenu'  => 'outgoing',
            'letters'     => $letters,
            'filters'     => ['q' => $q, 'status' => $status, 'tahun' => $year],
        ]);
    }

    public function create()
    {
        helper(['url', 'form']);

        return view('panel/outgoing/form', [
            'title'       => 'Tambah Surat Keluar — Tata Kelola',
            'pageHeading' => 'Tambah Surat Keluar',
            'activeMenu'  => 'outgoing',
            'mode'        => 'create',
            'letter'      => null,
            'employees'   => $this->activeEmployees(),
        ]);
    }

    public function store()
    {
        helper(['url', 'form']);

        if (! $this->validate($this->letterRules(), $this->letterMessages())) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $signatory = $this->resolveSignatory($this->request->getPost('signature_employee_id'));
        $creator   = $this->creatorSnapshot();

        try {
            $model = new OutgoingLetterModel();
            $model->insert([
                'letter_date' => trim((string) $this->request->getPost('letter_date')),
                'status' => 'draft',
                'subject' => trim((string) $this->request->getPost('subject')),
                'destination_text' => trim((string) $this->request->getPost('destination_text')),
                'classification_code' => $this->nullIfEmpty($this->request->getPost('classification_code')),
                'summary' => $this->nullIfEmpty($this->request->getPost('summary')),
                'legal_basis' => $this->nullIfEmpty($this->request->getPost('legal_basis')),
                'attachment_note' => $this->nullIfEmpty($this->request->getPost('attachment_note')),
                'notes' => $this->nullIfEmpty($this->request->getPost('notes')),
                'signature_employee_id' => $signatory['id'],
                'signature_name' => $signatory['name'] !== '' ? $signatory['name'] : null,
                'signature_nip' => $signatory['nip'],
                'signature_position' => $signatory['position'] !== '' ? $signatory['position'] : null,
                'created_by_employee_id' => $creator['id'],
                'created_by_name' => $creator['name'],
            ]);
            $letterId = (int) $model->getInsertID();
        } catch (Throwable $e) {
            log_message('error', 'Outgoing store error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal menyimpan surat keluar.');
        }

        AuditLog::record('outgoing.create', 'outgoing_letter', $letterId, [
            'subject' => trim((string) $this->request->getPost('subject')),
            'letter_date' => trim((string) $this->request->getPost('letter_date')),
        ]);

        return redirect()->to(site_url('panel/surat-keluar/' . $letterId))
            ->with('success', 'Draft surat keluar berhasil ditambahkan. Terbitkan nomor dari halaman detail.');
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
            'employees'          => $this->activeEmployees(),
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

        return view('panel/outgoing/form', [
            'title'       => 'Edit Surat Keluar — Tata Kelola',
            'pageHeading' => 'Edit Surat Keluar',
            'activeMenu'  => 'outgoing',
            'mode'        => 'edit',
            'letter'      => $letter,
            'employees'   => $this->activeEmployees(),
        ]);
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

        $signatory = $this->resolveSignatory($this->request->getPost('signature_employee_id'));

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
                'signature_employee_id' => $signatory['id'],
                'signature_name' => $signatory['name'] !== '' ? $signatory['name'] : null,
                'signature_nip' => $signatory['nip'],
                'signature_position' => $signatory['position'] !== '' ? $signatory['position'] : null,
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

    private function findLetter(int $id): ?array
    {
        return (new OutgoingLetterModel())->find($id);
    }

    private function activeEmployees(): array
    {
        return Database::connect()->table('employees e')
            ->select('e.id, e.nip, e.full_name, e.front_title, e.back_title, e.rank_grade, p.name AS position_name, wu.name AS work_unit_name')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
            ->where('e.is_active', 1)
            ->orderBy('e.full_name', 'ASC')
            ->get()
            ->getResultArray();
    }

    private function findActiveEmployee(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        return Database::connect()->table('employees e')
            ->select('e.id, e.nip, e.full_name, e.front_title, e.back_title, e.rank_grade, p.name AS position_name, wu.name AS work_unit_name')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
            ->where('e.id', $id)
            ->where('e.is_active', 1)
            ->get()
            ->getRowArray();
    }

    /**
     * Penandatangan dipilih manual; kosong = tanpa penandatangan.
     *
     * @return array{id:int|null,name:string,nip:?string,position:string}
     */
    private function resolveSignatory(mixed $chosenId): array
    {
        $chosenId = is_numeric($chosenId) ? (int) $chosenId : 0;
        if ($chosenId <= 0) {
            return ['id' => null, 'name' => '', 'nip' => null, 'position' => ''];
        }

        $emp = $this->findActiveEmployee($chosenId);
        if (! $emp) {
            return ['id' => null, 'name' => '', 'nip' => null, 'position' => ''];
        }

        return [
            'id' => (int) $emp['id'],
            'name' => (new EmployeeModel())->formatDisplayName($emp),
            'nip' => trim((string) ($emp['nip'] ?? '')) !== '' ? (string) $emp['nip'] : null,
            'position' => trim((string) ($emp['position_name'] ?? '')) !== '' ? (string) ($emp['position_name'] ?? 'Pejabat yang Berwenang') : 'Pejabat yang Berwenang',
        ];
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
            'signature_employee_id' => 'permit_empty|is_natural_no_zero',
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
            'signature_employee_id' => ['is_natural_no_zero' => 'Penandatangan tidak valid.'],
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
