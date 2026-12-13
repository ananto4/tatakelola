<?php

namespace App\Controllers;

use App\Libraries\LeaveFormDocx;
use App\Models\BmnAssetModel;
use App\Models\BmnMaintenanceModel;
use App\Models\BmnVerifyLogModel;
use CodeIgniter\Controller;
use Config\Database;
use Throwable;

/**
 * Verifikasi publik Kartu Perawatan BMN via QR/token (tanpa login).
 * Data yang tampil sengaja minimal: tanpa NIP, tanpa kontak, tanpa nilai.
 * Setiap upaya (temuan/tidak) dicatat ke bmn_verify_logs.
 */
class BmnVerifyController extends Controller
{
    public function verify(string $token = '')
    {
        helper(['url']);

        $token = trim($token);
        $ip    = $this->request->getIPAddress();
        $ua    = (string) ($this->request->getHeaderLine('User-Agent') ?: '');

        $asset = null;
        if ($token !== '') {
            $asset = Database::connect()->table('bmn_assets a')
                ->select('a.id, a.asset_code, a.name, a.category, a.brand, a.model_type, a.serial_number, a.vehicle_plate, a.vehicle_year, a.condition, a.photo_path, r.name AS room_name, pic.full_name AS pic_full_name, pic.front_title AS pic_front_title, pic.back_title AS pic_back_title')
                ->join('bmn_rooms r', 'r.id = a.room_id', 'left')
                ->join('employees pic', 'pic.id = r.pic_employee_id', 'left')
                ->where('a.verify_token', $token)
                ->get()
                ->getRowArray();
        }

        $result = $asset !== null ? 'VALID' : 'NOT_FOUND';

        try {
            (new BmnVerifyLogModel())->insert([
                'asset_id'            => $asset['id'] ?? null,
                'queried_token'       => substr($token, 0, 100),
                'verified_at'         => date('Y-m-d H:i:s'),
                'ip_address'          => $ip !== '' ? substr($ip, 0, 45) : null,
                'user_agent'          => $ua !== '' ? substr($ua, 0, 500) : null,
                'verification_result' => $result,
            ]);
        } catch (Throwable $e) {
            log_message('error', 'BmnVerify log gagal: ' . $e->getMessage());
        }

        $maintenances = [];
        if ($asset !== null) {
            $maintenances = (new BmnMaintenanceModel())
                ->where('asset_id', (int) $asset['id'])
                ->orderBy('maintained_date', 'DESC')
                ->orderBy('id', 'DESC')
                ->findAll(10);
        }

        $picName = null;
        if ($asset !== null && trim((string) ($asset['pic_full_name'] ?? '')) !== '') {
            $picName = BmnAssetModel::picDisplayName($asset);
        }

        return view('public/verify_bmn', [
            'result'         => $result,
            'asset'          => $asset,
            'maintenances'   => $maintenances,
            'picName'        => $picName,
            'categoryLabel'  => $asset !== null ? BmnAssetModel::categoryLabel((string) ($asset['category'] ?? '')) : '',
            'conditionLabel' => $asset !== null ? BmnAssetModel::conditionLabel((string) ($asset['condition'] ?? 'good')) : '',
            'detailLine'     => $asset !== null ? (new BmnAssetModel())->detailLine($asset) : '',
            'institutionName' => institution('institution_name', app_name()),
            'formatDate'     => static fn (?string $d): string => LeaveFormDocx::formatDate($d),
            'maintenanceTypeLabel' => static fn (?string $t): string => BmnMaintenanceModel::typeLabel($t),
        ]);
    }
}
