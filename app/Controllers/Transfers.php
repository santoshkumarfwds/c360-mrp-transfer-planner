<?php

namespace App\Controllers;

use App\Models\TransferModel;

class Transfers extends BaseController
{
    /** GET transfers?status=open */
    public function index()
    {
        $status = $this->request->getGet('status');

        return view('transfers/index', [
            'title'     => 'Transfer requests',
            'nav'       => 'transfers',
            'user'      => $this->currentUser(),
            'status'    => $status,
            'transfers' => (new TransferModel())->listing($status),
        ]);
    }
}
