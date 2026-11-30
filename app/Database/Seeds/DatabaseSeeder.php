<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Seeds everything in dependency order. Run on an empty schema:
 *   php spark migrate:refresh -f
 *   php spark db:seed DatabaseSeeder
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call('TradeSeeder');
        $this->call('ProjectSeeder');
        $this->call('WeekSeeder');
        $this->call('UserSeeder');
        $this->call('DeploymentPlanSeeder');
        $this->call('WorkerSeeder');
        $this->call('WorkerLeaveSeeder');
        $this->call('SiteDistanceSeeder');
        $this->call('SettingSeeder');
        $this->call('DemoProposalSeeder');
    }
}
