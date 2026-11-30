<?php

namespace App\Controllers;

use App\Models\WeekModel;
use App\Services\GapService;
use App\Services\SuggestionService;

class Planner extends BaseController
{
    /** GET planner?week=2026-W49 */
    public function index()
    {
        $weeks = new WeekModel();
        $code  = (string) ($this->request->getGet('week') ?? '');
        $week  = ($code !== '' ? $weeks->findByCode($code) : null) ?? $weeks->current();

        if ($week === null) {
            return view('planner/no_weeks');
        }

        $user    = $this->currentUser();
        $batchId = (session('suggest_batch') ?? [])[(int) $week['id']] ?? null;

        return view('planner/index', [
            'title'       => 'Deployment gaps',
            'nav'         => 'planner',
            'user'        => $user,
            'week'        => $week,
            'weeks'       => $weeks->orderBy('start_date')->findAll(),
            'gaps'        => (new GapService())->forWeek((int) $week['id']),
            'canSuggest'  => in_array($user['role'], ['planner', 'admin'], true),
            'suggestions' => $batchId ? (new SuggestionService())->show((int) $batchId) : null,
        ]);
    }
}
