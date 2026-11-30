<?php

namespace App\Controllers;

use CodeIgniter\Database\Seeder;
use Config\Database;
use Config\Services;

/**
 * POST demo/reset – development only. Rebuilds the schema and re-seeds, like
 * "Clear demo data" in the prototype. Signs everyone out (sessions refer to old rows).
 */
class Demo extends BaseController
{
    public function reset()
    {
        // Never in production. 'testing' is allowed so the reset itself has a test.
        if (! in_array(ENVIRONMENT, ['development', 'testing'], true) || ! in_array($this->currentUser()['role'] ?? '', ['planner', 'admin'], true)) {
            return $this->response->setStatusCode(403)->setJSON(['error' => 'FORBIDDEN', 'message' => 'Demo reset is only available to planners in development.']);
        }

        @set_time_limit(120);
        $migrations = Services::migrations();
        $migrations->setNamespace(null);
        $migrations->regress(0);
        $migrations->latest();
        (new Seeder(new Database()))->setSilent(true)->call('DatabaseSeeder');

        session()->remove('user');
        session()->destroy();

        return $this->response->setJSON(['message' => 'Demo data cleared. Sign in again.', 'redirect' => url_to('login')]);
    }
}
