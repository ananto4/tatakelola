<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Libraries\TravelDocumentDocx;
use App\Libraries\TravelTemplateService;
use App\Models\EmployeeModel;
use App\Models\SppdModel;
use App\Models\TravelOrderModel;
use App\Models\TravelParticipantModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

/**
 * Surat Tugas & SPPD — tanpa approval; hanya pencetakan Word.
 *
 * Satu ST memuat banyak peserta; SPPD diterbitkan terpisah per peserta.
 * Nomor ST/SPPD manual dan terkunci sesudah terisi (controller menolak
 * perubahan kedua). Penandatangan dipilih manual per dokumen dan
 * disimpan sebagai snapshot. Komponen biaya SPPD angka manual petugas.
 */
class TravelController extends Controller
{
    public function index()
    {
        helper(['url', 'form']);

        $q     = trim((string) ($this->request->getGet('q') ?? ''));
        $month = trim((string) ($this->request->getGet('bulan') ?? ''));

        $db      = Database::connect();
        $builder = $db->table('travel_orders o')
            ->select('o.*, COUNT(DISTINCT p.id) AS participant_count, COUNT(DISTINCT s.id) AS sppd_total, COUNT(DISTINCT CASE WHEN s.sppd_number IS NOT NULL AND s.sppd_number <> \'\' THEN s.id END) AS sppd_numbered')
            ->join('travel_participants p', 'p.travel_order_id = o.id', 'left')
            ->join('sppds s', 's.travel_order_id = o.id', 'left')
            ->groupBy('o.id')
            ->orderBy('o.departure_date', 'DESC')
            ->orderBy('o.id', 'DESC');

        if ($q !== '') {
            $builder->groupStart()
                ->like('o.st_number', $q)
                ->orLike('o.purpose', $q)
                ->orLike('o.destination_text', $q)
                ->orLike('p.employee_full_name', $q)
            ->groupEnd();
        }

        if ($month !== '' && preg_match('/^\d{4}-\d{2}$/', $month)) {
            $builder->where('DATE_FORMAT(o.departure_date, \'%Y-%m\')', $month);
        }

        $orders = $builder->get()->getResultArray();

        foreach ($orders as &$order) {
            $order['duration_days'] = $this->durationDays((string) $order['departure_date'], (string) $order['return_date']);
            $order['document_state'] = $this->documentState($order);
        }
        unset($order);

        return view('panel/travel/index', [
            'title'       => 'Surat Tugas & SPPD — Tata Kelola',
            'pageHeading' => 'Surat Tugas & SPPD',
            'activeMenu'  => 'travel',
            'orders'      => $orders,
            'filters'     => ['q' => $q, 'bulan' => $month],
        ]);
    }

    public function create()
    {
        helper(['url', 'form']);

        return view('panel/travel/form', [
            'title'       => 'Tambah Surat Tugas — Tata Kelola',
            'pageHeading' => 'Tambah Surat Tugas',
            'activeMenu'  => 'travel',
            'mode'        => 'create',
            'order'       => null,
            'employees'   => $this->activeEmployees(),
            'vehicles'    => $this->vehicleOptions(),
            'defaultOrigin' => trim((string) institution('city')),
        ]);
    }

    public function store()
    {
        helper(['url', 'form']);

        if (! $this->validate($this->orderRules(), $this->orderMessages())) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $participantIds = $this->participantIdsFromPost();
        if ($participantIds === []) {
            return redirect()->back()->withInput()
                ->with('error', 'Pilih minimal satu peserta perjalanan.');
        }

        if ($this->travelDateOrderInvalid(trim((string) $this->request->getPost('departure_date')), trim((string) $this->request->getPost('return_date')))) { return redirect()->back()->withInput()->with('error', 'Tanggal kembali tidak boleh lebih awal dari tanggal berangkat.'); }
        $signatory = $this->resolveSignatory($this->request->getPost('st_signature_employee_id'));
        $vehicle   = $this->resolveVehicle($this->request->getPost('vehicle_asset_id'));
        $empModel  = new EmployeeModel();

        $db = Database::connect();
        try {
            $db->transStart();

            $orderModel = new TravelOrderModel();
            $orderModel->insert([
                'st_number' => $this->nullIfEmpty($this->request->getPost('st_number')),
                'st_date' => $this->nullIfEmpty($this->request->getPost('st_date')),
                'legal_basis' => $this->nullIfEmpty($this->request->getPost('legal_basis')),
                'purpose' => trim((string) $this->request->getPost('purpose')),
                'origin_text' => trim((string) $this->request->getPost('origin_text')),
                'destination_text' => trim((string) $this->request->getPost('destination_text')),
                'departure_date' => trim((string) $this->request->getPost('departure_date')),
                'return_date' => trim((string) $this->request->getPost('return_date')),
                'transport_text' => $this->nullIfEmpty($this->request->getPost('transport_text')),
                'vehicle_asset_id' => $vehicle['id'],
                'vehicle_detail_snapshot' => $vehicle['snapshot'],
                'st_signature_employee_id' => $signatory['id'],
                'st_signature_name' => $signatory['name'] !== '' ? $signatory['name'] : null,
                'st_signature_nip' => $signatory['nip'],
                'st_signature_position' => $signatory['position'] !== '' ? $signatory['position'] : null,
                'event_date' => $this->nullIfEmpty($this->request->getPost('event_date')),
                'event_time' => $this->nullIfEmpty($this->request->getPost('event_time')),
                'event_place' => $this->nullIfEmpty($this->request->getPost('event_place')),
                'event_name' => $this->nullIfEmpty($this->request->getPost('event_name')),
                'budget_text' => $this->nullIfEmpty($this->request->getPost('budget_text')),
                'carbon_copy' => $this->nullIfEmpty($this->request->getPost('carbon_copy')),
                'notes' => $this->nullIfEmpty($this->request->getPost('notes')),
            ]);
            $orderId = (int) $orderModel->getInsertID();

            $seq = 1;
            foreach ($participantIds as $empId) {
                $emp = $this->findActiveEmployee((int) $empId);
                if (! $emp) {
                    continue;
                }
                (new TravelParticipantModel())->insert([
                    'travel_order_id' => $orderId,
                    'employee_id' => (int) $emp['id'],
                    'sequence_no' => $seq,
                    'employee_full_name' => $empModel->formatDisplayName($emp),
                    'employee_nip' => trim((string) ($emp['nip'] ?? '')) !== '' ? (string) $emp['nip'] : null,
                    'employee_rank_grade' => trim((string) ($emp['rank_grade'] ?? '')) !== '' ? (string) $emp['rank_grade'] : null,
                    'employee_position_name' => trim((string) ($emp['position_name'] ?? '')) !== '' ? (string) $emp['position_name'] : null,
                    'employee_work_unit_name' => trim((string) ($emp['work_unit_name'] ?? '')) !== '' ? (string) $emp['work_unit_name'] : null,
                ]);
                $seq++;
            }

            $db->transComplete();
            if ($db->transStatus() === false) {
                throw new \RuntimeException('transaksi gagal');
            }
        } catch (Throwable $e) {
            log_message('error', 'Travel store error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal menyimpan Surat Tugas. Nomor ST mungkin sudah digunakan.');
        }

        AuditLog::record('travel.create', 'travel_order', $orderId, [
            'st_number' => trim((string) $this->request->getPost('st_number')),
            'participants' => count($participantIds),
        ]);

        return redirect()->to(site_url('panel/surat-tugas-sppd/' . $orderId))
            ->with('success', 'Surat Tugas berhasil ditambahkan.');
    }

    public function show(int $id)
    {
        helper(['url', 'form']);

        $order = $this->findOrder($id);
        if (! $order) {
            throw PageNotFoundException::forPageNotFound('Surat Tugas tidak ditemukan.');
        }

        $participants = (new TravelParticipantModel())
            ->where('travel_order_id', $id)
            ->orderBy('sequence_no', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        $sppds = [];
        if ($participants !== []) {
            $rows = Database::connect()->table('sppds sp')
                ->select('sp.*, p.employee_full_name, p.employee_nip, p.employee_rank_grade, p.employee_position_name, p.employee_work_unit_name')
                ->join('travel_participants p', 'p.id = sp.participant_id', 'left')
                ->where('sp.travel_order_id', $id)
                ->orderBy('p.sequence_no', 'ASC')
                ->get()->getResultArray();
            foreach ($rows as $row) {
                $row['cost_total'] = SppdModel::totalCost($row);
                $sppds[(int) $row['participant_id']] = $row;
            }
        }

        return view('panel/travel/show', [
            'title'        => 'Detail Surat Tugas — Tata Kelola',
            'pageHeading'  => 'Detail Surat Tugas',
            'activeMenu'   => 'travel',
            'order'        => $order,
            'participants' => $participants,
            'sppds'        => $sppds,
            'employees'    => $this->activeEmployees(),
            'vehicles'     => $this->vehicleOptions(),
            'locked'       => trim((string) ($order['st_number'] ?? '')) !== '',
        ]);
    }

    public function edit(int $id)
    {
        helper(['url', 'form']);

        $order = $this->findOrder($id);
        if (! $order) {
            throw PageNotFoundException::forPageNotFound('Surat Tugas tidak ditemukan.');
        }

        $participantIds = array_map(
            static fn (array $p): int => (int) $p['employee_id'],
            (new TravelParticipantModel())->where('travel_order_id', $id)->orderBy('sequence_no', 'ASC')->findAll()
        );

        return view('panel/travel/form', [
            'title'       => 'Edit Surat Tugas — Tata Kelola',
            'pageHeading' => 'Edit Surat Tugas',
            'activeMenu'  => 'travel',
            'mode'        => 'edit',
            'order'       => $order,
            'participantIds' => $participantIds,
            'employees'   => $this->activeEmployees(),
            'vehicles'    => $this->vehicleOptions(),
            'defaultOrigin' => trim((string) institution('city')),
        ]);
    }

    public function update(int $id)
    {
        helper(['url', 'form']);

        $existing = $this->findOrder($id);
        if (! $existing) {
            throw PageNotFoundException::forPageNotFound('Surat Tugas tidak ditemukan.');
        }

        if (! $this->validate($this->orderRules($id), $this->orderMessages())) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $locked = trim((string) ($existing['st_number'] ?? '')) !== '';
        if ($locked) {
            // Nomor ST terkunci: identitas dokumen tidak diubah dari form edit.
            $newNumber = trim((string) $this->request->getPost('st_number'));
            if ($newNumber !== '' && $newNumber !== trim((string) $existing['st_number'])) {
                return redirect()->back()->withInput()
                    ->with('error', 'Nomor Surat Tugas sudah terkunci dan tidak dapat diubah.');
            }
        }

        $participantIds = $this->participantIdsFromPost();
        if ($participantIds === []) {
            return redirect()->back()->withInput()
                ->with('error', 'Pilih minimal satu peserta perjalanan.');
        }

        if ($this->travelDateOrderInvalid(trim((string) $this->request->getPost('departure_date')), trim((string) $this->request->getPost('return_date')))) { return redirect()->back()->withInput()->with('error', 'Tanggal kembali tidak boleh lebih awal dari tanggal berangkat.'); }
        $signatory = $this->resolveSignatory($this->request->getPost('st_signature_employee_id'));
        $vehicle   = $this->resolveVehicle($this->request->getPost('vehicle_asset_id'));
        $empModel  = new EmployeeModel();

        $db = Database::connect();
        try {
            $db->transStart();

            $data = [
                'st_date' => $locked ? $existing['st_date'] : $this->nullIfEmpty($this->request->getPost('st_date')),
                'legal_basis' => $locked ? $existing['legal_basis'] : $this->nullIfEmpty($this->request->getPost('legal_basis')),
                'purpose' => $locked ? $existing['purpose'] : trim((string) $this->request->getPost('purpose')),
                'origin_text' => $locked ? $existing['origin_text'] : trim((string) $this->request->getPost('origin_text')),
                'destination_text' => $locked ? $existing['destination_text'] : trim((string) $this->request->getPost('destination_text')),
                'departure_date' => $locked ? $existing['departure_date'] : trim((string) $this->request->getPost('departure_date')),
                'return_date' => $locked ? $existing['return_date'] : trim((string) $this->request->getPost('return_date')),
                'transport_text' => $locked ? $existing['transport_text'] : $this->nullIfEmpty($this->request->getPost('transport_text')),
                'vehicle_asset_id' => $locked ? $existing['vehicle_asset_id'] : $vehicle['id'],
                'vehicle_detail_snapshot' => $locked ? $existing['vehicle_detail_snapshot'] : $vehicle['snapshot'],
                'st_signature_employee_id' => $locked ? $existing['st_signature_employee_id'] : $signatory['id'],
                'st_signature_name' => $locked ? $existing['st_signature_name'] : ($signatory['name'] !== '' ? $signatory['name'] : null),
                'st_signature_nip' => $locked ? $existing['st_signature_nip'] : $signatory['nip'],
                'st_signature_position' => $locked ? $existing['st_signature_position'] : ($signatory['position'] !== '' ? $signatory['position'] : null),
                'event_date' => $locked ? $existing['event_date'] : $this->nullIfEmpty($this->request->getPost('event_date')),
                'event_time' => $locked ? $existing['event_time'] : $this->nullIfEmpty($this->request->getPost('event_time')),
                'event_place' => $locked ? $existing['event_place'] : $this->nullIfEmpty($this->request->getPost('event_place')),
                'event_name' => $locked ? $existing['event_name'] : $this->nullIfEmpty($this->request->getPost('event_name')),
                'budget_text' => $locked ? $existing['budget_text'] : $this->nullIfEmpty($this->request->getPost('budget_text')),
                'carbon_copy' => $locked ? $existing['carbon_copy'] : $this->nullIfEmpty($this->request->getPost('carbon_copy')),
                'notes' => $locked ? $existing['notes'] : $this->nullIfEmpty($this->request->getPost('notes')),
            ];
            if (! $locked) {
                $data['st_number'] = $this->nullIfEmpty($this->request->getPost('st_number'));
            }
            (new TravelOrderModel())->update($id, $data);

            if (! $locked) {
                // Ganti peserta hanya sebelum nomor ST terkunci; snapshot SPPD lama
                // ikut dibersihkan oleh cascade bila peserta dihapus.
                $this->replaceParticipants($id, $participantIds, $empModel);
            }

            $db->transComplete();
            if ($db->transStatus() === false) {
                throw new \RuntimeException('transaksi gagal');
            }
        } catch (Throwable $e) {
            log_message('error', 'Travel update error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal memperbarui Surat Tugas. Nomor ST mungkin sudah digunakan data lain.');
        }

        AuditLog::record('travel.update', 'travel_order', $id, [
            'st_number' => (string) ($data['st_number'] ?? $existing['st_number'] ?? ''),
            'locked' => $locked,
        ]);

        return redirect()->to(site_url('panel/surat-tugas-sppd/' . $id))
            ->with('success', 'Surat Tugas berhasil diperbarui.');
    }

    public function delete(int $id)
    {
        $existing = $this->findOrder($id);
        if (! $existing) {
            return redirect()->to(site_url('panel/surat-tugas-sppd'))
                ->with('error', 'Surat Tugas tidak ditemukan.');
        }

        try {
            (new TravelOrderModel())->delete($id);
        } catch (Throwable $e) {
            log_message('error', 'Travel delete error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/surat-tugas-sppd'))
                ->with('error', 'Gagal menghapus Surat Tugas.');
        }

        AuditLog::record('travel.delete', 'travel_order', $id, [
            'st_number' => (string) ($existing['st_number'] ?? ''),
        ]);

        return redirect()->to(site_url('panel/surat-tugas-sppd'))
            ->with('success', 'Surat Tugas berhasil dihapus.');
    }

    // ------------------------------------------------------------------ SPPD

    public function storeSppd(int $orderId, int $participantId)
    {
        helper(['url', 'form']);

        $order = $this->findOrder($orderId);
        if (! $order) {
            throw PageNotFoundException::forPageNotFound('Surat Tugas tidak ditemukan.');
        }

        $participant = (new TravelParticipantModel())->find($participantId);
        if (! $participant || (int) $participant['travel_order_id'] !== $orderId) {
            throw PageNotFoundException::forPageNotFound('Peserta tidak ditemukan pada Surat Tugas ini.');
        }

        $existing = Database::connect()->table('sppds')
            ->where('travel_order_id', $orderId)
            ->where('participant_id', $participantId)
            ->get()->getRowArray();
        if ($existing) {
            return redirect()->to(site_url('panel/surat-tugas-sppd/' . $orderId))
                ->with('error', 'SPPD untuk peserta ini sudah dibuat.');
        }

        $rules = $this->sppdRules();
        if (! $this->validate($rules, $this->sppdMessages())) {
            return redirect()->to(site_url('panel/surat-tugas-sppd/' . $orderId . '#sppd-' . $participantId))
                ->with('errors', $this->validator->getErrors())
                ->withInput();
        }

        $signatory = $this->resolveSignatory($this->request->getPost('sppd_signature_employee_id'));

        try {
            $sppdId = (int) (new SppdModel())->insert([
                'travel_order_id' => $orderId,
                'participant_id' => $participantId,
                'employee_id' => (int) $participant['employee_id'],
                'sppd_number' => $this->nullIfEmpty($this->request->getPost('sppd_number')),
                'sppd_date' => $this->nullIfEmpty($this->request->getPost('sppd_date')),
                'origin_text' => (string) $order['origin_text'],
                'destination_text' => (string) $order['destination_text'],
                'departure_date' => (string) $order['departure_date'],
                'return_date' => (string) $order['return_date'],
                'transport_text' => $order['transport_text'] ?? null,
                'purpose' => (string) $order['purpose'],
                'allowance_level' => $this->nullIfEmpty($this->request->getPost('allowance_level')),
                'companion_text' => $this->nullIfEmpty($this->request->getPost('companion_text')),
                'cost_daily' => $this->moneyValue($this->request->getPost('cost_daily')),
                'cost_lodging' => $this->moneyValue($this->request->getPost('cost_lodging')),
                'cost_transport' => $this->moneyValue($this->request->getPost('cost_transport')),
                'cost_other' => $this->moneyValue($this->request->getPost('cost_other')),
                'cost_notes' => $this->nullIfEmpty($this->request->getPost('cost_notes')),
                'sppd_signature_employee_id' => $signatory['id'],
                'sppd_signature_name' => $signatory['name'] !== '' ? $signatory['name'] : null,
                'sppd_signature_nip' => $signatory['nip'],
                'sppd_signature_position' => $signatory['position'] !== '' ? $signatory['position'] : null,
                'notes' => $this->nullIfEmpty($this->request->getPost('notes')),
            ]);
        } catch (Throwable $e) {
            log_message('error', 'SPPD store error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/surat-tugas-sppd/' . $orderId . '#sppd-' . $participantId))
                ->with('error', 'Gagal membuat SPPD. Nomor SPPD mungkin sudah digunakan.');
        }

        AuditLog::record('travel.sppd.create', 'sppd', $sppdId, [
            'sppd_number' => trim((string) $this->request->getPost('sppd_number')),
            'participant_id' => $participantId,
        ]);

        return redirect()->to(site_url('panel/surat-tugas-sppd/' . $orderId . '#sppd-' . $participantId))
            ->with('success', 'SPPD berhasil dibuat.');
    }

    public function updateSppd(int $orderId, int $sppdId)
    {
        helper(['url', 'form']);

        $existing = (new SppdModel())->find($sppdId);
        if (! $existing || (int) $existing['travel_order_id'] !== $orderId) {
            throw PageNotFoundException::forPageNotFound('SPPD tidak ditemukan.');
        }

        $locked = trim((string) ($existing['sppd_number'] ?? '')) !== '';
        if ($locked) {
            $newNumber = trim((string) $this->request->getPost('sppd_number'));
            if ($newNumber !== '' && $newNumber !== trim((string) $existing['sppd_number'])) {
                return redirect()->to(site_url('panel/surat-tugas-sppd/' . $orderId . '#sppd-' . (int) $existing['participant_id']))
                    ->with('error', 'Nomor SPPD sudah terkunci dan tidak dapat diubah.');
            }
        }

        $rules = $this->sppdRules($sppdId);
        if (! $this->validate($rules, $this->sppdMessages())) {
            return redirect()->to(site_url('panel/surat-tugas-sppd/' . $orderId . '#sppd-' . (int) $existing['participant_id']))
                ->with('errors', $this->validator->getErrors())
                ->withInput();
        }

        $signatory = $this->resolveSignatory($this->request->getPost('sppd_signature_employee_id'));

        $data = [
            'allowance_level' => $locked ? $existing['allowance_level'] : $this->nullIfEmpty($this->request->getPost('allowance_level')),
            'companion_text' => $locked ? $existing['companion_text'] : $this->nullIfEmpty($this->request->getPost('companion_text')),
            'cost_daily' => $locked ? $existing['cost_daily'] : $this->moneyValue($this->request->getPost('cost_daily')),
            'cost_lodging' => $locked ? $existing['cost_lodging'] : $this->moneyValue($this->request->getPost('cost_lodging')),
            'cost_transport' => $locked ? $existing['cost_transport'] : $this->moneyValue($this->request->getPost('cost_transport')),
            'cost_other' => $locked ? $existing['cost_other'] : $this->moneyValue($this->request->getPost('cost_other')),
            'cost_notes' => $locked ? $existing['cost_notes'] : $this->nullIfEmpty($this->request->getPost('cost_notes')),
            'sppd_signature_employee_id' => $locked ? $existing['sppd_signature_employee_id'] : $signatory['id'],
            'sppd_signature_name' => $locked ? $existing['sppd_signature_name'] : ($signatory['name'] !== '' ? $signatory['name'] : null),
            'sppd_signature_nip' => $locked ? $existing['sppd_signature_nip'] : $signatory['nip'],
            'sppd_signature_position' => $locked ? $existing['sppd_signature_position'] : ($signatory['position'] !== '' ? $signatory['position'] : null),
            'notes' => $locked ? $existing['notes'] : $this->nullIfEmpty($this->request->getPost('notes')),
        ];
        if (! $locked) {
            $data['sppd_number'] = $this->nullIfEmpty($this->request->getPost('sppd_number'));
            $data['sppd_date'] = $this->nullIfEmpty($this->request->getPost('sppd_date'));
        }

        try {
            (new SppdModel())->update($sppdId, $data);
        } catch (Throwable $e) {
            log_message('error', 'SPPD update error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/surat-tugas-sppd/' . $orderId . '#sppd-' . (int) $existing['participant_id']))
                ->with('error', 'Gagal memperbarui SPPD. Nomor SPPD mungkin sudah digunakan data lain.');
        }

        AuditLog::record('travel.sppd.update', 'sppd', $sppdId, [
            'sppd_number' => (string) ($data['sppd_number'] ?? $existing['sppd_number'] ?? ''),
            'locked' => $locked,
        ]);

        return redirect()->to(site_url('panel/surat-tugas-sppd/' . $orderId . '#sppd-' . (int) $existing['participant_id']))
            ->with('success', 'SPPD berhasil diperbarui.');
    }

    public function deleteSppd(int $orderId, int $sppdId)
    {
        $existing = (new SppdModel())->find($sppdId);
        if (! $existing || (int) $existing['travel_order_id'] !== $orderId) {
            return redirect()->to(site_url('panel/surat-tugas-sppd/' . $orderId))
                ->with('error', 'SPPD tidak ditemukan.');
        }

        try {
            (new SppdModel())->delete($sppdId);
        } catch (Throwable $e) {
            log_message('error', 'SPPD delete error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/surat-tugas-sppd/' . $orderId))
                ->with('error', 'Gagal menghapus SPPD.');
        }

        AuditLog::record('travel.sppd.delete', 'sppd', $sppdId, [
            'sppd_number' => (string) ($existing['sppd_number'] ?? ''),
        ]);

        return redirect()->to(site_url('panel/surat-tugas-sppd/' . $orderId))
            ->with('success', 'SPPD berhasil dihapus.');
    }

    // ------------------------------------------------------------------ Word

    public function travelOrderWord(int $id)
    {
        helper(['url']);

        $order = $this->findOrder($id);
        if (! $order) {
            throw PageNotFoundException::forPageNotFound('Surat Tugas tidak ditemukan.');
        }

        $participants = (new TravelParticipantModel())
            ->where('travel_order_id', $id)
            ->orderBy('sequence_no', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        // Template DOCX custom bila ada versi aktif; selain itu fallback
        // ke layout bawaan (renderStOrNull tidak pernah melempar).
        $bytes = (new TravelTemplateService())->renderStOrNull($order, $participants, $this->institutionData());
        if ($bytes !== null) {
            $filenameTpl = 'Surat-Tugas-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', trim((string) ($order['st_number'] ?? '')) ?: ('ID-' . $id)) . '.docx';

            AuditLog::record('travel.word', 'travel_order', $id, ['st_number' => (string) ($order['st_number'] ?? ''), 'source' => 'template']);

            return $this->docxResponse($bytes, $filenameTpl);
        }

        $docx = (new TravelDocumentDocx())->buildTravelOrder($order, $participants, $this->institutionData());
        $filename = 'Surat-Tugas-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', trim((string) ($order['st_number'] ?? '')) ?: ('ID-' . $id)) . '.docx';

        AuditLog::record('travel.word', 'travel_order', $id, ['st_number' => (string) ($order['st_number'] ?? '')]);

        return $this->docxResponse($docx, $filename);
    }

    public function sppdWord(int $orderId, int $sppdId)
    {
        helper(['url']);

        $joined = $this->findSppdJoined($orderId, $sppdId);
        if (! $joined) {
            throw PageNotFoundException::forPageNotFound('SPPD tidak ditemukan.');
        }

        // Template DOCX custom satu lembar; gabungan banyak SPPD selalu
        // layout bawaan. renderSppdOrNull tidak pernah melempar.
        $bytes = (new TravelTemplateService())->renderSppdOrNull($joined, $this->institutionData());
        if ($bytes !== null) {
            AuditLog::record('travel.sppd.word', 'sppd', $sppdId, ['sppd_number' => (string) ($joined['sppd_number'] ?? ''), 'source' => 'template']);

            return $this->docxResponse($bytes, $this->sppdFilename($joined, $sppdId));
        }

        $docx = (new TravelDocumentDocx())->buildSppd($joined, $joined['order'], $this->institutionData());

        AuditLog::record('travel.sppd.word', 'sppd', $sppdId, ['sppd_number' => (string) ($joined['sppd_number'] ?? '')]);

        return $this->docxResponse($docx, $this->sppdFilename($joined, $sppdId));
    }

    /** Nama berkas unduh SPPD dari nomor (fallback ID saat kosong). */
    private function sppdFilename(array $sppd, int $sppdId): string
    {
        return 'SPPD-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', trim((string) ($sppd['sppd_number'] ?? '')) ?: ('ID-' . $sppdId)) . '.docx';
    }

    public function sppdCombinedWord(int $orderId)
    {
        helper(['url']);

        $order = $this->findOrder($orderId);
        if (! $order) {
            throw PageNotFoundException::forPageNotFound('Surat Tugas tidak ditemukan.');
        }

        $list = Database::connect()->table('sppds sp')
            ->select('sp.*, p.employee_full_name, p.employee_nip, p.employee_rank_grade, p.employee_position_name, p.employee_work_unit_name')
            ->join('travel_participants p', 'p.id = sp.participant_id', 'left')
            ->where('sp.travel_order_id', $orderId)
            ->orderBy('p.sequence_no', 'ASC')
            ->get()->getResultArray();

        if ($list === []) {
            return redirect()->to(site_url('panel/surat-tugas-sppd/' . $orderId))
                ->with('error', 'Belum ada SPPD untuk Surat Tugas ini.');
        }

        $docx = (new TravelDocumentDocx())->buildSppdCombined($list, $order, $this->institutionData());
        $filename = 'SPPD-Semua-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', trim((string) ($order['st_number'] ?? '')) ?: ('ID-' . $orderId)) . '.docx';

        AuditLog::record('travel.sppd.word_all', 'travel_order', $orderId, ['count' => count($list)]);

        return $this->docxResponse($docx, $filename);
    }

    // ------------------------------------------------------------------ helper

    private function findOrder(int $id): ?array
    {
        return (new TravelOrderModel())->find($id);
    }

    /** @return array<string,mixed>|null */
    private function findSppdJoined(int $orderId, int $sppdId): ?array
    {
        $row = Database::connect()->table('sppds sp')
            ->select('sp.*, p.employee_full_name, p.employee_nip, p.employee_rank_grade, p.employee_position_name, p.employee_work_unit_name')
            ->join('travel_participants p', 'p.id = sp.participant_id', 'left')
            ->where('sp.id', $sppdId)
            ->where('sp.travel_order_id', $orderId)
            ->get()->getRowArray();

        if (! $row) {
            return null;
        }

        $order = $this->findOrder($orderId);
        if (! $order) {
            return null;
        }

        $row['order'] = $order;

        return $row;
    }

    /** @param array<int,int> $participantIds */
    private function replaceParticipants(int $orderId, array $participantIds, EmployeeModel $empModel): void
    {
        $db = Database::connect();
        $db->table('travel_participants')->where('travel_order_id', $orderId)->delete();

        $seq = 1;
        foreach ($participantIds as $empId) {
            $emp = $this->findActiveEmployee((int) $empId);
            if (! $emp) {
                continue;
            }
            (new TravelParticipantModel())->insert([
                'travel_order_id' => $orderId,
                'employee_id' => (int) $emp['id'],
                'sequence_no' => $seq,
                'employee_full_name' => $empModel->formatDisplayName($emp),
                'employee_nip' => trim((string) ($emp['nip'] ?? '')) !== '' ? (string) $emp['nip'] : null,
                'employee_rank_grade' => trim((string) ($emp['rank_grade'] ?? '')) !== '' ? (string) $emp['rank_grade'] : null,
                'employee_position_name' => trim((string) ($emp['position_name'] ?? '')) !== '' ? (string) $emp['position_name'] : null,
                'employee_work_unit_name' => trim((string) ($emp['work_unit_name'] ?? '')) !== '' ? (string) $emp['work_unit_name'] : null,
            ]);
            $seq++;
        }
    }

    /** @return array<int,int> */
    private function participantIdsFromPost(): array
    {
        $raw = $this->request->getPost('participants');
        $ids = [];
        if (is_array($raw)) {
            foreach ($raw as $value) {
                if (is_numeric($value) && (int) $value > 0) {
                    $ids[] = (int) $value;
                }
            }
        }

        return array_values(array_unique($ids));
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
     * Penandatangan dipilih manual; kosong = tanpa penandatangan (snapshot kosong).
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
            'position' => trim((string) ($emp['position_name'] ?? '')) !== '' ? (string) $emp['position_name'] : 'Pejabat yang Berwenang',
        ];
    }

    /** @return array{id:int|null,snapshot:?string} */
    private function resolveVehicle(mixed $chosenId): array
    {
        $chosenId = is_numeric($chosenId) ? (int) $chosenId : 0;
        if ($chosenId <= 0) {
            return ['id' => null, 'snapshot' => null];
        }

        $vehicle = Database::connect()->table('bmn_assets')
            ->select('id, name, vehicle_plate, asset_code')
            ->where('id', $chosenId)
            ->where('category', 'vehicle')
            ->where('is_active', 1)
            ->get()->getRowArray();

        if (! $vehicle) {
            return ['id' => null, 'snapshot' => null];
        }

        $parts = [trim((string) $vehicle['name'])];
        if (trim((string) ($vehicle['vehicle_plate'] ?? '')) !== '') {
            $parts[] = trim((string) $vehicle['vehicle_plate']);
        }
        $parts[] = trim((string) $vehicle['asset_code']);

        return ['id' => (int) $vehicle['id'], 'snapshot' => implode(' — ', array_filter($parts))];
    }

    private function vehicleOptions(): array
    {
        return Database::connect()->table('bmn_assets')
            ->select('id, asset_code, name, vehicle_plate')
            ->where('category', 'vehicle')
            ->where('is_active', 1)
            ->orderBy('name', 'ASC')
            ->get()->getResultArray();
    }

    private function institutionData(): array
    {
        return [
            'name' => institution('institution_name', app_name()),
            'parent_n1' => institution('parent_unit_n1_name'),
            'parent_n2' => institution('parent_unit_n2_name'),
            'address' => institution('address'),
            'city' => institution('city'),
            'logo_path' => institution('logo_path'),
        ];
    }

    /** @param array<string,mixed> $order */
    private function documentState(array $order): string
    {
        $numbered = (int) ($order['sppd_numbered'] ?? 0);
        $total    = (int) ($order['sppd_total'] ?? 0);
        $parts    = (int) ($order['participant_count'] ?? 0);
        $hasSt    = trim((string) ($order['st_number'] ?? '')) !== '';

        if (! $hasSt || $parts === 0) {
            return 'Belum Lengkap';
        }
        if ($total < $parts || $numbered < $total) {
            return 'SPPD Belum Lengkap';
        }

        return 'Siap Cetak';
    }

    private function travelDateOrderInvalid(string $departure, string $return): bool { $a = strtotime($departure); $b = strtotime($return); return $a !== false && $b !== false && $b < $a; }

    private function durationDays(string $from, string $to): ?int
    {
        $a = strtotime($from);
        $b = strtotime($to);
        if ($a === false || $b === false) {
            return null;
        }

        return (int) floor(($b - $a) / 86400) + 1;
    }

    /** @return array<string,string> */
    private function orderRules(?int $excludeId = null): array
    {
        $unique = $excludeId !== null
            ? 'permit_empty|max_length[100]|is_unique[travel_orders.st_number,id,' . $excludeId . ']'
            : 'permit_empty|max_length[100]|is_unique[travel_orders.st_number]';

        return [
            'st_number' => $unique,
            'st_date' => 'permit_empty|valid_date[Y-m-d]',
            'legal_basis' => 'permit_empty|max_length[5000]',
            'purpose' => 'required|min_length[3]|max_length[5000]',
            'origin_text' => 'required|max_length[255]',
            'destination_text' => 'required|max_length[255]',
            'departure_date' => 'required|valid_date[Y-m-d]',
            'return_date' => 'required|valid_date[Y-m-d]',
            'transport_text' => 'permit_empty|max_length[255]',
            'vehicle_asset_id' => 'permit_empty|is_natural_no_zero',
            'st_signature_employee_id' => 'permit_empty|is_natural_no_zero',
            'event_date' => 'permit_empty|valid_date[Y-m-d]',
            'event_time' => 'permit_empty|max_length[100]',
            'event_place' => 'permit_empty|max_length[255]',
            'event_name' => 'permit_empty|max_length[255]',
            'budget_text' => 'permit_empty|max_length[500]',
            'carbon_copy' => 'permit_empty|max_length[5000]',
            'notes' => 'permit_empty|max_length[5000]',
        ];
    }

    /** @return array<string,string> */
    private function orderMessages(): array
    {
        return [
            'st_number' => [
                'is_unique' => 'Nomor Surat Tugas sudah digunakan data lain.',
                'max_length' => 'Nomor Surat Tugas maksimal 100 karakter.',
            ],
            'purpose' => [
                'required' => 'Maksud tugas wajib diisi.',
                'min_length' => 'Maksud tugas minimal 3 karakter.',
            ],
            'origin_text' => ['required' => 'Tempat berangkat wajib diisi.'],
            'destination_text' => ['required' => 'Tempat tujuan wajib diisi.'],
            'departure_date' => ['required' => 'Tanggal berangkat wajib diisi.', 'valid_date' => 'Tanggal berangkat tidak valid.'],
            'return_date' => ['required' => 'Tanggal kembali wajib diisi.', 'valid_date' => 'Tanggal kembali tidak valid.'],
            'st_signature_employee_id' => ['is_natural_no_zero' => 'Penandatangan ST tidak valid.'],
            'event_date' => ['valid_date' => 'Tanggal acara tidak valid.'],
        ];
    }

    /** @return array<string,string> */
    private function sppdRules(?int $excludeId = null): array
    {
        $unique = $excludeId !== null
            ? 'permit_empty|max_length[100]|is_unique[sppds.sppd_number,id,' . $excludeId . ']'
            : 'permit_empty|max_length[100]|is_unique[sppds.sppd_number]';

        $money = 'permit_empty|numeric|greater_than_equal_to[0]';

        return [
            'sppd_number' => $unique,
            'sppd_date' => 'permit_empty|valid_date[Y-m-d]',
            'allowance_level' => 'permit_empty|max_length[100]',
            'companion_text' => 'permit_empty|max_length[5000]',
            'cost_daily' => $money,
            'cost_lodging' => $money,
            'cost_transport' => $money,
            'cost_other' => $money,
            'cost_notes' => 'permit_empty|max_length[5000]',
            'sppd_signature_employee_id' => 'permit_empty|is_natural_no_zero',
            'notes' => 'permit_empty|max_length[5000]',
        ];
    }

    /** @return array<string,string> */
    private function sppdMessages(): array
    {
        return [
            'sppd_number' => [
                'is_unique' => 'Nomor SPPD sudah digunakan data lain.',
                'max_length' => 'Nomor SPPD maksimal 100 karakter.',
            ],
            'sppd_date' => ['valid_date' => 'Tanggal SPPD tidak valid.'],
            'cost_daily' => ['numeric' => 'Uang harian harus berupa angka.', 'greater_than_equal_to' => 'Uang harian tidak boleh negatif.'],
            'cost_lodging' => ['numeric' => 'Penginapan harus berupa angka.', 'greater_than_equal_to' => 'Penginapan tidak boleh negatif.'],
            'cost_transport' => ['numeric' => 'Transportasi harus berupa angka.', 'greater_than_equal_to' => 'Transportasi tidak boleh negatif.'],
            'cost_other' => ['numeric' => 'Biaya lain-lain harus berupa angka.', 'greater_than_equal_to' => 'Biaya lain-lain tidak boleh negatif.'],
            'sppd_signature_employee_id' => ['is_natural_no_zero' => 'Penandatangan SPPD tidak valid.'],
        ];
    }

    private function moneyValue(mixed $value): ?float
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        if (! is_numeric($value)) {
            return null;
        }

        return (float) $value;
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
