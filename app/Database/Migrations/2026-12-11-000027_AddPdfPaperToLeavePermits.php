<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddPdfPaperToLeavePermits extends Migration
{
    public function up()
    {
        $this->forge->addColumn('leave_permits', [
            'pdf_paper' => [
                'type'       => 'VARCHAR',
                'constraint' => 10,
                'default'    => 'F4',
                'after'      => 'pdf_sha256_hash',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('leave_permits', 'pdf_paper');
    }
}
