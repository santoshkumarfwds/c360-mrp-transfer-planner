<?php

namespace App\Controllers\Api;

use App\Services\SuggestionService;

class Suggestions extends ApiController
{
    /**
     * POST api/mrp/suggestions  {week, live?}
     * live=1 skips the seeded demo batch and runs the LLM planner (or the rules fallback).
     * Never returns 503: if the model is unavailable the rules engine answers and
     * "engine"/"fallback" say so.
     */
    public function create()
    {
        $week = $this->week();
        if ($week === null) {
            return $this->error(404, 'NOT_FOUND', 'Unknown week.');
        }

        $live   = in_array((string) $this->request->getPost('live'), ['1', 'true', 'on'], true);
        $result = (new SuggestionService())->run((int) $week['id'], $this->actor()['id'], $live);

        // Remember the batch so the planner page still shows it after a reload.
        $shown = session('suggest_batch') ?? [];
        $shown[(int) $week['id']] = (int) $result['batch']['id'];
        session()->set('suggest_batch', $shown);

        return $this->respond([
            'week'      => $week['code'],
            'engine'    => $result['engine'],
            'fallback'  => $result['fallback'],
            'batchId'   => (int) $result['batch']['id'],
            'trace'     => $result['trace'],
            'proposals' => $result['proposals'],
            'html'      => view('planner/_suggestions', ['result' => $result, 'fresh' => true, 'user' => $this->currentUser()]),
        ]);
    }
}
