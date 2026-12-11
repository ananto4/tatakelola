<?php

namespace App\Controllers;

use App\Libraries\VersionCheck;

class Home extends BaseController
{
    public function index(): string
    {
        $checker = new VersionCheck();

        return view('home', [
            'local' => $checker->localVersion(),
        ]);
    }
}