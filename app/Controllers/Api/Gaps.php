<?php

namespace App\Controllers\Api;

use App\Services\GapService;

class Gaps extends ApiController
{
    /** GET api/mrp/gaps?week=2026-W49 */
    public function index()
    {
        $week = $this->week();
        if ($week === null) {
            return $this->error(404, 'NOT_FOUND', 'Unknown week.');
        }

        $g     = (new GapService())->forWeek((int) $week['id']);
        $cells = [];

        foreach ($g['projects'] as $p) {
            foreach ($g['trades'] as $t) {
                $cells[] = ['project' => $p['code'], 'trade' => $t['name']] + $g['cells'][$p['id']][$t['id']];
            }
        }

        return $this->respond([
            'week'     => $week['code'],
            'projects' => array_map(static fn ($p) => ['code' => $p['code'], 'name' => $p['name'], 'location' => $p['location']], $g['projects']),
            'trades'   => array_column($g['trades'], 'name'),
            'cells'    => $cells,
            'kpis'     => $g['kpis'],
        ]);
    }
}
