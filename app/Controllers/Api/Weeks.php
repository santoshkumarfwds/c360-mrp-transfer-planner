<?php

namespace App\Controllers\Api;

use App\Models\WeekModel;

class Weeks extends ApiController
{
    /** GET api/mrp/weeks – planning weeks, plus which one is current. */
    public function index()
    {
        $weeks   = new WeekModel();
        $current = $weeks->current();

        return $this->respond([
            'current' => $current['code'] ?? null,
            'weeks'   => array_map(static fn ($w) => [
                'code'  => $w['code'],
                'label' => $w['label'],
                'start' => $w['start_date'],
                'end'   => $w['end_date'],
            ], $weeks->orderBy('start_date')->findAll()),
        ]);
    }
}
