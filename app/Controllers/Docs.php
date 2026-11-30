<?php

namespace App\Controllers;

class Docs extends BaseController
{
    public function brief()
    {
        return view('docs/brief', ['title' => 'Assignment brief', 'nav' => 'brief', 'user' => $this->currentUser()]);
    }

    public function api()
    {
        return view('docs/api', ['title' => 'API contract', 'nav' => 'api', 'user' => $this->currentUser()]);
    }

    public function notes()
    {
        return view('docs/notes', ['title' => 'Build notes', 'nav' => 'notes', 'user' => $this->currentUser()]);
    }
}
