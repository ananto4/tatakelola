<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Modul Rapat (tanpa approval) — undangan, absensi per rapat, notulen,
 * dan tindak lanjut.
 *
 * Satu rapat = satu baris `meetings` + satu jadwal/sesi Absensi khusus
 * (attendance_schedules kind=rapat, schedule_mode=once) yang dibuat
 * saat undangan diterbitkan; sesi dibuat lazy oleh AttendanceService
 * pada tanggal rapat. Kehadiran peserta dibaca dari
 * attendance_records sesi tersebut (tidak diduplikasi).
 *
 * - meetings: judul/agenda/waktu/tempat, pimpinan/notulis dan
 *   penandatangan sebagai snapshot, status rapat, nomor undangan
 *   manual/otomatis (terkunci setelah terbit), dan jadwal absensi
 *   terkait. Pembatalan tidak menghapus nomor yang sudah terbit.
 * - meeting_participants: peserta (pegawai snapshot atau pihak luar
 *   nama bebas), peran bebas, status kehadiran manual PJ untuk tamu;
 *   pegawai mengikuti attendance_records.
 * - meeting_agendas: urutan bahasan + penyaji snapshot.
 * - meeting_minutes: satu notulen per rapat; nomor manual/otomatis
 *   independen dari undangan; status none/draft/issued.
 * - meeting_minute_items: hasil per agenda — pembahasan, keputusan,
 *   tindak lanjut, PIC pegawai snapshot, tenggat, status tindak lanjut.
 * - meeting_attachments: lampiran materi rapat privat (file di
 *   writable/uploads/meetings/{uuid}.{ext}; metadata di DB).
 */
class CreateMeetingsTables extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('meetings')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'title' => ['type' => 'VARCHAR', 'constraint' => 255, 'comment' => 'Judul/perihal rapat'],
                'agenda_text' => ['type' => 'TEXT', 'null' => true, 'comment' => 'Agenda umum rapat'],
                'meeting_date' => ['type' => 'DATE', 'comment' => 'Tanggal rapat (tahunnya menentukan tahun counter nomor otomatis)'],
                'start_time' => ['type' => 'TIME', 'comment' => 'Jam mulai rapat'],
                'end_time' => ['type' => 'TIME', 'null' => true, 'comment' => 'Jam selesai rapat (rencana)'],
                'place_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true, 'comment' => 'Tempat rapat'],
                'location_name' => ['type' => 'VARCHAR', 'constraint' => 200, 'null' => true, 'comment' => 'Nama titik lokasi absensi (snapshot jadwal)'],
                'latitude' => ['type' => 'DECIMAL', 'constraint' => '10,7', 'null' => true, 'comment' => 'Latitude titik absensi rapat'],
                'longitude' => ['type' => 'DECIMAL', 'constraint' => '10,7', 'null' => true, 'comment' => 'Longitude titik absensi rapat'],
                'radius_m' => [
                    'type'       => 'INT',
                    'constraint' => 6,
                    'unsigned'   => true,
                    'default'    => 100,
                    'comment'    => 'Radius izin absen rapat (meter)',
                ],
                'attendance_method' => [
                    'type'       => 'ENUM',
                    'constraint' => ['qr', 'geo', 'both'],
                    'default'    => 'geo',
                    'comment'    => 'Metode absensi rapat (ikut jadwal absensi)',
                ],
                'attendance_qr_mode' => [
                    'type'       => 'ENUM',
                    'constraint' => ['static', 'rotating'],
                    'default'    => 'static',
                    'comment'    => 'Mode QR sesi rapat',
                ],
                'open_before_minutes' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'unsigned'   => true,
                    'default'    => 30,
                    'comment'    => 'Menit sebelum mulai sesi absensi dibuka',
                ],
                'close_after_minutes' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'unsigned'   => true,
                    'default'    => 30,
                    'comment'    => 'Menit sesudah selesai sesi absensi ditutup',
                ],
                'status' => [
                    'type'       => 'ENUM',
                    'constraint' => ['draft', 'invitation_issued', 'completed', 'cancelled'],
                    'default'    => 'draft',
                    'comment'    => 'draft = belum terbit; invitation_issued = undangan terbit; completed = rapat selesai; cancelled = dibatalkan',
                ],
                // Nomor undangan (manual atau otomatis; terkunci setelah terbit)
                'invitation_number_mode' => [
                    'type'       => 'ENUM',
                    'constraint' => ['manual', 'auto'],
                    'default'    => 'manual',
                    'comment'    => 'Cara nomor undangan diperoleh',
                ],
                'invitation_number_text' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 500,
                    'null'       => true,
                    'unique'     => true,
                    'comment'    => 'Nomor undangan final (terkunci setelah terbit)',
                ],
                'invitation_pattern_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                    'comment'  => 'Pola penomoran undangan yang dipakai (mode auto)',
                ],
                'invitation_number_year' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'invitation_sequence_no' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'invitation_issue_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                    'comment'  => 'Baris log document_number_issues undangan (mode auto)',
                ],
                'invitation_segments_snapshot' => ['type' => 'TEXT', 'null' => true],
                'invitation_issued_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'invitation_issued_by_user_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ],
                'invitation_issued_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                // Jadwal absensi khusus rapat ini (dibuat saat undangan terbit)
                'attendance_schedule_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                    'comment'  => 'Jadwal absensi sekali jalan milik rapat ini',
                ],
                // Pimpinan rapat (snapshot; boleh non-pegawai)
                'chair_employee_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'chair_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'chair_nip' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'chair_position' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                // Notulis (snapshot; boleh non-pegawai)
                'note_taker_employee_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'note_taker_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'note_taker_nip' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'note_taker_position' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                // Penandatangan undangan (snapshot; dipilih manual per rapat)
                'signature_employee_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'signature_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'signature_nip' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'signature_position' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                // Pembuat (snapshot)
                'created_by_employee_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'created_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'cancelled_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'cancelled_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'cancel_reason' => ['type' => 'TEXT', 'null' => true],
                'notes' => ['type' => 'TEXT', 'null' => true, 'comment' => 'Catatan internal petugas'],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['status', 'meeting_date'], false, false, 'idx_meetings_status_date');
            $this->forge->addKey(['attendance_schedule_id'], false, false, 'idx_meetings_schedule');
            $this->forge->addUniqueKey(['invitation_pattern_id', 'invitation_number_year', 'invitation_sequence_no'], 'uq_meetings_inv_pattern_year_seq');
            $this->forge->addForeignKey('invitation_pattern_id', 'document_number_patterns', 'id', 'CASCADE', 'SET NULL', 'fk_meetings_inv_pattern');
            $this->forge->addForeignKey('invitation_issue_id', 'document_number_issues', 'id', 'CASCADE', 'SET NULL', 'fk_meetings_inv_issue');
            $this->forge->addForeignKey('attendance_schedule_id', 'attendance_schedules', 'id', 'CASCADE', 'SET NULL', 'fk_meetings_schedule');
            $this->forge->addForeignKey('chair_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_meetings_chair');
            $this->forge->addForeignKey('note_taker_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_meetings_notetaker');
            $this->forge->addForeignKey('signature_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_meetings_signatory');
            $this->forge->addForeignKey('created_by_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_meetings_creator');
            $this->forge->createTable('meetings');
        }

        if (! $this->db->tableExists('meeting_participants')) {
            $this->forge->addField([
                'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'meeting_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'employee_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                    'comment'  => 'Pegawai terkait (NULL = pihak luar, nama bebas di snapshot)',
                ],
                'sequence_no' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 1],
                'role_text' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'default'    => 'Peserta',
                    'comment'    => 'Peran bebas: Ketua/Sekretaris/Notulis/Narasumber/Peserta/Tamu',
                ],
                // Snapshot identitas saat rapat dibuat
                'participant_name' => ['type' => 'VARCHAR', 'constraint' => 255],
                'participant_nip' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'participant_rank_grade' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
                'participant_position_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'participant_work_unit_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                // Kehadiran: pegawai mengikuti attendance_records; kolom ini
                // hanya untuk pihak luar / pencatatan manual PJ.
                'attendance_status' => [
                    'type'       => 'ENUM',
                    'constraint' => ['invited', 'present', 'late', 'absent'],
                    'default'    => 'invited',
                    'comment'    => 'Status kehadiran manual (pihak luar); pegawai dibaca dari sesi absensi',
                ],
                'attendance_note' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true, 'comment' => 'Alasan/catatan PJ untuk kehadiran manual'],
                'attendance_recorded_by' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'attendance_recorded_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['meeting_id', 'sequence_no'], false, false, 'idx_meeting_part_order');
            $this->forge->addForeignKey('meeting_id', 'meetings', 'id', 'CASCADE', 'CASCADE', 'fk_meeting_part_meeting');
            $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_meeting_part_employee');
            $this->forge->createTable('meeting_participants');
        }

        if (! $this->db->tableExists('meeting_agendas')) {
            $this->forge->addField([
                'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'meeting_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'sequence_no' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 1],
                'title' => ['type' => 'VARCHAR', 'constraint' => 255, 'comment' => 'Judul bahasan'],
                'description' => ['type' => 'TEXT', 'null' => true, 'comment' => 'Uraian bahasan'],
                'duration_minutes' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true, 'comment' => 'Alokasi waktu (menit, opsional)'],
                // Penyaji (snapshot; boleh non-pegawai)
                'presenter_employee_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'presenter_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'presenter_nip' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'presenter_position' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['meeting_id', 'sequence_no'], false, false, 'idx_meeting_agenda_order');
            $this->forge->addForeignKey('meeting_id', 'meetings', 'id', 'CASCADE', 'CASCADE', 'fk_meeting_agenda_meeting');
            $this->forge->addForeignKey('presenter_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_meeting_agenda_presenter');
            $this->forge->createTable('meeting_agendas');
        }

        if (! $this->db->tableExists('meeting_minutes')) {
            $this->forge->addField([
                'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'meeting_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'unique'     => true,
                    'comment'  => 'Satu notulen per rapat',
                ],
                'summary_text' => ['type' => 'TEXT', 'null' => true, 'comment' => 'Ringkasan pembahasan'],
                'notes_text' => ['type' => 'TEXT', 'null' => true, 'comment' => 'Catatan penting lain'],
                'status' => [
                    'type'       => 'ENUM',
                    'constraint' => ['draft', 'issued'],
                    'default'    => 'draft',
                    'comment'    => 'draft = belum bernomor; issued = nomor final terkunci',
                ],
                // Nomor notulen (manual atau otomatis; independen dari undangan)
                'number_mode' => [
                    'type'       => 'ENUM',
                    'constraint' => ['manual', 'auto'],
                    'default'    => 'manual',
                ],
                'number_text' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 500,
                    'null'       => true,
                    'unique'     => true,
                    'comment'    => 'Nomor notulen final (terkunci setelah terbit)',
                ],
                'number_pattern_id' => ['type'       => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'number_year' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'number_sequence_no' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'number_issue_id' => ['type'       => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'segments_snapshot' => ['type' => 'TEXT', 'null' => true],
                'issued_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'issued_by_user_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'issued_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                // Penandatangan notulen (snapshot; default mengikuti pimpinan rapat bila kosong)
                'signature_employee_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'signature_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'signature_nip' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'signature_position' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['number_pattern_id', 'number_year', 'number_sequence_no'], 'uq_meeting_minutes_pattern_year_seq');
            $this->forge->addForeignKey('meeting_id', 'meetings', 'id', 'CASCADE', 'CASCADE', 'fk_meeting_minutes_meeting');
            $this->forge->addForeignKey('number_pattern_id', 'document_number_patterns', 'id', 'CASCADE', 'SET NULL', 'fk_meeting_minutes_pattern');
            $this->forge->addForeignKey('number_issue_id', 'document_number_issues', 'id', 'CASCADE', 'SET NULL', 'fk_meeting_minutes_issue');
            $this->forge->addForeignKey('signature_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_meeting_minutes_signatory');
            $this->forge->createTable('meeting_minutes');
        }

        if (! $this->db->tableExists('meeting_minute_items')) {
            $this->forge->addField([
                'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'minutes_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'agenda_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                    'comment'  => 'Agenda terkait (NULL = hasil di luar agenda)',
                ],
                'sequence_no' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 1],
                'discussion_text' => ['type' => 'TEXT', 'null' => true, 'comment' => 'Uraian pembahasan'],
                'decision_text' => ['type' => 'TEXT', 'null' => true, 'comment' => 'Keputusan'],
                'follow_up_text' => ['type' => 'TEXT', 'null' => true, 'comment' => 'Tindak lanjut yang disepakati'],
                // PIC tindak lanjut (snapshot pegawai; NULL = belum ditentukan)
                'pic_employee_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'pic_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'pic_nip' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'pic_position' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'due_date' => ['type' => 'DATE', 'null' => true, 'comment' => 'Tenggat tindak lanjut'],
                'follow_up_status' => [
                    'type'       => 'ENUM',
                    'constraint' => ['open', 'done'],
                    'default'    => 'open',
                    'comment'    => 'open = belum selesai; done = selesai',
                ],
                'follow_up_note' => ['type' => 'TEXT', 'null' => true, 'comment' => 'Catatan penyelesaian tindak lanjut'],
                'completed_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'completed_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['minutes_id', 'sequence_no'], false, false, 'idx_meeting_items_order');
            $this->forge->addKey(['pic_employee_id', 'follow_up_status'], false, false, 'idx_meeting_items_pic_status');
            $this->forge->addForeignKey('minutes_id', 'meeting_minutes', 'id', 'CASCADE', 'CASCADE', 'fk_meeting_items_minutes');
            $this->forge->addForeignKey('agenda_id', 'meeting_agendas', 'id', 'CASCADE', 'SET NULL', 'fk_meeting_items_agenda');
            $this->forge->addForeignKey('pic_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_meeting_items_pic');
            $this->forge->createTable('meeting_minute_items');
        }

        if (! $this->db->tableExists('meeting_attachments')) {
            $this->forge->addField([
                'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'meeting_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'label' => ['type' => 'VARCHAR', 'constraint' => 255, 'comment' => 'Label berkas materi'],
                'file_name_asli' => ['type' => 'VARCHAR', 'constraint' => 255],
                'file_path' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 500,
                    'comment'    => 'Relatif WRITEPATH, mis. uploads/meetings/{meeting}/{uuid}.{ext}',
                ],
                'mime_type' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
                'file_size_bytes' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
                'uploaded_by_employee_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'uploaded_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addForeignKey('meeting_id', 'meetings', 'id', 'CASCADE', 'CASCADE', 'fk_meeting_attachments_meeting');
            $this->forge->addForeignKey('uploaded_by_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_meeting_attachments_uploader');
            $this->forge->createTable('meeting_attachments');
        }
    }

    public function down()
    {
        $this->forge->dropTable('meeting_attachments', true);
        $this->forge->dropTable('meeting_minute_items', true);
        $this->forge->dropTable('meeting_minutes', true);
        $this->forge->dropTable('meeting_agendas', true);
        $this->forge->dropTable('meeting_participants', true);
        $this->forge->dropTable('meetings', true);
    }
}
