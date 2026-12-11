<?php
 
namespace App\Commands;
 
use App\Libraries\PermissionSync;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
 
class PermissionsSync extends BaseCommand
{
    protected $group       = 'App';
    protected $name        = 'permissions:sync';
    protected $description = 'Menyelaraskan katalog permission (Config\\Permissions) ke database.';
 
    public function run(array $params)
    {
        $result = (new PermissionSync())->sync();
 
        CLI::write('Permission baru   : ' . ($result['added'] === [] ? '-' : implode(', ', $result['added'])), 'green');
        CLI::write('Label diperbarui  : ' . $result['updated']);
    }
}
 