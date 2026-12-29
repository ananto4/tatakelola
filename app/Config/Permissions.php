<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Katalog permission aplikasi (hidup di kode, ikut rilis).
 *
 * Format:  'kode.permission' => [
 *              'module' => 'nama modul',
 *              'label'  => 'deskripsi singkat untuk layar admin',
 *              'roles'  => ['peran bawaan yang otomatis mendapat permission ini'],
 *          ]
 *
 * - Role "admin" selalu mendapat semua permission (tidak perlu ditulis).
 * - 'roles' hanya dipakai saat permission PERTAMA KALI didaftarkan ke database.
 *   Sesudah itu pemetaan peran → permission dikelola admin dan TIDAK ditimpa oleh update.
 * - Setelah menambah baris di sini, jalankan `php spark permissions:sync`
 *   (updater menjalankannya otomatis).
 * - Penamaan: modul.aksi  (mis. atk.request, bmn.loan.approve).
 */
class Permissions extends BaseConfig
{
    /**
     * @var array<string, array{module:string,label:string,roles?:list<string>}>
     */
    public array $catalog = [
        // ---- Cuti
        'leave.request'            => ['module' => 'Cuti', 'label' => 'Mengajukan dan melihat cuti sendiri', 'roles' => ['employee', 'hr_verifier', 'approver']],
        'create.leave.all'         => ['module' => 'Cuti', 'label' => 'Membuat pengajuan cuti tahunan untuk pegawai lain (semua pegawai aktif)', 'roles' => ['hr_verifier']],
        'leave.list.all'           => ['module' => 'Cuti', 'label' => 'Melihat daftar seluruh pengajuan cuti di menu Pengajuan Cuti', 'roles' => ['hr_verifier']],
        'leave.view.all'           => ['module' => 'Cuti', 'label' => 'Membuka detail dan mengunduh formulir pengajuan cuti pegawai lain', 'roles' => ['hr_verifier', 'approver']],
        'leave.permit.view'        => ['module' => 'Cuti', 'label' => 'Membuka Surat Izin Cuti resmi (halaman cetak) untuk cuti sendiri yang disetujui', 'roles' => ['employee', 'hr_verifier', 'approver']],
        'leave.permit.issue'       => ['module' => 'Cuti', 'label' => 'Menerbitkan Surat Izin Cuti manual (mengisi nomor surat; terkunci setelah terbit)', 'roles' => ['approver']],
        'leave.approval.access'    => ['module' => 'Cuti', 'label' => 'Membuka antrean persetujuan cuti', 'roles' => ['hr_verifier', 'approver']],
        'leave.approve.supervisor' => ['module' => 'Cuti', 'label' => 'Memberi pertimbangan atasan langsung untuk semua pengajuan', 'roles' => ['hr_verifier']],
        'leave.verify'             => ['module' => 'Cuti', 'label' => 'Verifikasi SDM atas pengajuan cuti', 'roles' => ['hr_verifier']],
        'leave.approve.final'      => ['module' => 'Cuti', 'label' => 'Memutuskan sebagai pejabat berwenang', 'roles' => ['approver']],
        'leave.adjust.decide'      => ['module' => 'Cuti', 'label' => 'Memutuskan pembatalan / pemendekan cuti', 'roles' => ['hr_verifier']],
        'leave.balance.manage'     => ['module' => 'Cuti', 'label' => 'Mengelola saldo cuti tahunan', 'roles' => ['hr_verifier']],
        'leave.type.manage'        => ['module' => 'Cuti', 'label' => 'Mengelola jenis cuti', 'roles' => ['hr_verifier']],
        'leave.holiday.manage'     => ['module' => 'Cuti', 'label' => 'Mengelola hari libur dan cuti bersama', 'roles' => ['hr_verifier']],

        // ---- Absensi
        'attendance.checkin'       => ['module' => 'Absensi', 'label' => 'Melakukan absen masuk/keluar, rapat, dan apel', 'roles' => ['employee', 'hr_verifier', 'approver']],
        'attendance.schedule.manage' => ['module' => 'Absensi', 'label' => 'Mengelola jadwal absensi (rapat, masuk/keluar, apel)', 'roles' => ['hr_verifier']],
        'attendance.session.manage'  => ['module' => 'Absensi', 'label' => 'Membuka/menutup sesi, menampilkan QR, dan mencatat manual sebagai PJ', 'roles' => ['hr_verifier', 'approver']],
        'attendance.report.view'     => ['module' => 'Absensi', 'label' => 'Melihat rekap dan mengunduh laporan absensi', 'roles' => ['hr_verifier']],

        // ---- Kepegawaian
        'delegation.manage'        => ['module' => 'Kepegawaian', 'label' => 'Mengelola penunjukan Plt/Plh dan delegasi wewenang (PPK)', 'roles' => ['hr_verifier']],
        'organization.manage'      => ['module' => 'Kepegawaian', 'label' => 'Mengelola unit kerja dan jabatan', 'roles' => ['hr_verifier']],
        'employee.manage'          => ['module' => 'Kepegawaian', 'label' => 'Mengelola data pegawai', 'roles' => ['hr_verifier']],
        'hr.admin.manage'            => ['module' => 'Kepegawaian', 'label' => 'Administrator HR: membuat izin keluar atas nama pegawai lain', 'roles' => []],
        'bmn.manage'                 => ['module' => 'BMN', 'label' => 'Mengelola BMN: aset, ruangan, perawatan, SK pengguna, dan BAST (tanpa approval)', 'roles' => ['hr_verifier']],
        'travel.manage'              => ['module' => 'Surat Tugas & SPPD', 'label' => 'Mengelola Surat Tugas dan SPPD untuk pencetakan Word (tanpa approval)', 'roles' => ['hr_verifier']],
        'number.manage'              => ['module' => 'Penomoran', 'label' => 'Mengelola pola penomoran dokumen, nilai segmen, dan menguji penerbitan nomor (tanpa approval)', 'roles' => ['hr_verifier']],
        'outgoing.manage'            => ['module' => 'Surat Keluar', 'label' => 'Mengelola surat keluar: draft, penerbitan nomor otomatis, dan cetak Word (tanpa approval)', 'roles' => ['hr_verifier']],
        'documents.manage'           => ['module' => 'Dokumen & SK', 'label' => 'Mengelola dokumen generik dan SK tahunan: jenis dokumen, draft, nomor manual/otomatis, masa berlaku, anggota, dan cetak Word (tanpa approval)', 'roles' => ['hr_verifier']],
        'meeting.manage'             => ['module' => 'Rapat', 'label' => 'Mengelola rapat: undangan, sesi absensi rapat, notulen, dan tindak lanjut (tanpa approval)', 'roles' => ['hr_verifier']],
        'meeting.view'               => ['module' => 'Rapat', 'label' => 'Melihat rapat yang mengundangnya, notulen peserta, dan memperbarui tindak lanjut sebagai PIC', 'roles' => ['employee', 'hr_verifier', 'approver']],
        'stock.manage'               => ['module' => 'Persediaan', 'label' => 'Mengelola persediaan: gudang, item, penerimaan, verifikasi & reservasi, pengeluaran/tanda terima, opname, disposal, dan laporan (tanpa approval)', 'roles' => ['hr_verifier']],
        'stock.request'              => ['module' => 'Persediaan', 'label' => 'Mengajukan permintaan persediaan (bon) sendiri dan mencetak bon permintaan/tanda terima miliknya', 'roles' => ['employee', 'hr_verifier', 'approver']],
        'exitpermit.request'         => ['module' => 'Izin Keluar', 'label' => 'Mengajukan dan melihat izin keluar kantor sendiri (keluar sementara / pulang awal, tanpa potong cuti)', 'roles' => ['employee', 'hr_verifier', 'approver']],
        'exitpermit.approve'         => ['module' => 'Izin Keluar', 'label' => 'Menyetujui/menolak izin keluar sebagai atasan langsung', 'roles' => ['hr_verifier', 'approver']],
        'exitpermit.report'          => ['module' => 'Izin Keluar', 'label' => 'Melihat layar pantau izin keluar hari ini dan mengunduh rekap izin keluar', 'roles' => ['hr_verifier']],
        'sakip.manage'               => ['module' => 'SAKIP', 'label' => 'Mengelola SAKIP: Sasaran Strategis, IKU, Perjanjian Kinerja & target, periode pengumpulan bulanan, dan rekap (verifikasi semua IKU)', 'roles' => ['hr_verifier']],
        'sakip.report'               => ['module' => 'SAKIP', 'label' => 'Mengisi realisasi capaian bulanan IKU yang di-PIC-kan kepadanya dan mengunggah bukti', 'roles' => ['employee', 'hr_verifier', 'approver']],
        'sakip.verify'               => ['module' => 'SAKIP', 'label' => 'Memverifikasi/mengoreksi realisasi bulanan IKU yang menjadi tanggung jawab verifikasinya', 'roles' => ['hr_verifier', 'approver']],
        'guestbook.manage'           => ['module' => 'Buku Tamu', 'label' => 'Petugas buku tamu: mengaktifkan form publik & QR, memproses antrean kunjungan, menandai masuk/keluar, mengelola tujuan dan titik GPS (tanpa approval)', 'roles' => ['hr_verifier']],
        'guestbook.view'             => ['module' => 'Buku Tamu', 'label' => 'Melihat kunjungan yang menemuinya dan mengonfirmasi pertemuan tamu', 'roles' => ['employee', 'hr_verifier', 'approver']],
        'reminder.manage'            => ['module' => 'Pengingat', 'label' => 'Mengelola jadwal pengingat notifikasi: sasaran, jendela, pola pengulangan, pesan child, dan log kirim (tanpa approval)', 'roles' => ['hr_verifier']],
        'sop.manage'                 => ['module' => 'SOP', 'label' => 'Mengelola SOP: buat draft, terbitkan bernomor (manual/otomatis dari pola), revisi versi, arsip, kategori, dan lampiran prosedur (tanpa approval)', 'roles' => ['hr_verifier']],
        'sop.view'                   => ['module' => 'SOP', 'label' => 'Melihat SOP terbit beserta riwayat versi dan mengunduh berkas prosedur', 'roles' => ['employee', 'hr_verifier', 'approver']],
        'todo.manage'                => ['module' => 'Daftar Tugas', 'label' => 'Mengelola daftar tugas personal: buat, delegasikan ke pegawai, tenggat, prioritas, dan selesaikan (tanpa approval)', 'roles' => ['employee', 'hr_verifier', 'approver', 'admin']],
        'report.manage'              => ['module' => 'Pelaporan', 'label' => 'Mengelola register & pelacakan laporan wajib satker: jenis, periodisitas, tenggat periode berjalan, penanggung jawab, status penyusunan/penyerahan, dan berkas pendukung (tanpa approval)', 'roles' => ['hr_verifier']],
        'renja.manage'               => ['module' => 'Perencanaan', 'label' => 'Mengelola matriks Rencana Kerja/RKA per tahun anggaran: kegiatan, indikator kinerja, target, pagu indikatif & realisasi, ekspor Excel, dan cetak Word (template/fallback bawaan) (tanpa approval)', 'roles' => ['hr_verifier']],
        'tik.manage'                 => ['module' => 'TIK', 'label' => 'Mengelola daftar aplikasi & infrastruktur TI: item, jenis, vendor, PIC, status, lisensi & masa berlaku, dan ekspor Excel (tanpa approval)', 'roles' => ['hr_verifier']],
        'tik.view'                   => ['module' => 'TIK', 'label' => 'Melihat daftar aplikasi & infrastruktur TI beserta status, lisensi, dan masa berlakunya', 'roles' => ['employee', 'hr_verifier', 'approver']],
        'helpdesk.manage'            => ['module' => 'Helpdesk TI', 'label' => 'Mengelola antrean helpdesk/insiden TI: status, penugasan PIC, resolusi, dan balasan diskusi (tanpa approval berjenjang)', 'roles' => ['hr_verifier']],
        'helpdesk.request'           => ['module' => 'Helpdesk TI', 'label' => 'Membuat tiket helpdesk/insiden TI dan melihat tiket miliknya sendiri', 'roles' => ['employee', 'hr_verifier', 'approver']],
        'bendahara.manage'           => ['module' => 'Bendahara', 'label' => 'Mengelola penghasilan & cicilan/pinjaman pegawai: tipe penghasilan, isian bulanan, pinjaman, penangguhan angsuran, dan pelunasan (tanpa approval berjenjang)', 'roles' => ['hr_verifier']],
        'bendahara.view'             => ['module' => 'Bendahara', 'label' => 'Melihat penghasilan dan cicilan/pinjaman miliknya sendiri', 'roles' => ['employee', 'hr_verifier', 'approver']],
        'wa.manage'                  => ['module' => 'WhatsApp', 'label' => 'Mengelola integrasi WhatsApp: mengaktifkan/nonaktifkan modul, URL API kustom, provider, nomor uji, riwayat push keluar, dan jawaban otomatis kustom (admin saja)', 'roles' => []],

        // ---- Monitor Backup
        'backup.manage'              => ['module' => 'Monitor Backup', 'label' => 'Mengelola job monitor backup cron eksternal: tambah/ubah label, ambang stale, dan aktif-nonaktif; menerima notifikasi hasil backup gagal/bisu; serta melihat log dan laporan', 'roles' => ['hr_verifier']],
        'backup.view'                => ['module' => 'Monitor Backup', 'label' => 'Melihat log hasil backup/cron sinkronisasi eksternal dan laporan bulanan/triwulanan/tahunan (read-only, tidak dapat mengelola job)', 'roles' => ['hr_verifier']],

        // ---- Sistem
        'user.manage'              => ['module' => 'Sistem', 'label' => 'Mengelola akun pengguna', 'roles' => []],
        'institution.manage'       => ['module' => 'Sistem', 'label' => 'Mengubah nama aplikasi, identitas satker, PPK, dan logo (admin saja)', 'roles' => []],
        'audit.view'               => ['module' => 'Sistem', 'label' => 'Melihat log audit perubahan hak akses', 'roles' => []],
        'role.manage'              => ['module' => 'Sistem', 'label' => 'Mengelola peran dan permission', 'roles' => []],
        'system.update'            => ['module' => 'Sistem', 'label' => 'Memperbarui aplikasi', 'roles' => []],
        'system.backup'            => ['module' => 'Sistem', 'label' => 'Membuat, mengunduh, dan memulihkan cadangan database; backup pra-update otomatis ikut berjalan', 'roles' => []],
    ];
}