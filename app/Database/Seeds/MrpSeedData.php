<?php

namespace App\Database\Seeds;

/**
 * Seed data lifted from the "C360 MRP Transfer Planner" HTML prototype.
 * Seeders read from here so the numbers live in one place.
 */
final class MrpSeedData
{
    public const DEMO_PASSWORD = 'demo123';

    /** In display order. */
    public const TRADES = ['Mason', 'Shuttering carpenter', 'Steel fixer', 'Electrician', 'Plumber', 'Painter'];

    /** code => [name, location] */
    public const PROJECTS = [
        'HTL2' => ['Sobha Hartland II', 'MBR City'],
        'ONE'  => ['Sobha One', 'Ras Al Khor'],
        'SEA'  => ['Sobha Seahaven', 'Dubai Harbour'],
        'SIN'  => ['Sobha Siniya Island', 'Umm Al Quwain'],
        'ELW'  => ['Sobha Elwood', 'Dubailand'],
    ];

    /** code => [start, end, label] */
    public const WEEKS = [
        '2026-W49' => ['2026-11-30', '2026-12-06', 'Week 49, 30 Nov to 6 Dec'],
        '2026-W50' => ['2026-12-07', '2026-12-13', 'Week 50, 7 to 13 Dec'],
    ];

    /**
     * Week 49 [required, deployed] per trade, same order as TRADES.
     * "deployed" decides how many active workers WorkerSeeder places on each site.
     */
    public const PLAN_W49 = [
        'HTL2' => [[120, 134], [90, 96], [80, 72], [40, 40], [30, 34], [25, 18]],
        'ONE'  => [[60, 52], [70, 80], [55, 61], [45, 38], [28, 28], [40, 46]],
        'SEA'  => [[70, 70], [65, 54], [60, 48], [30, 35], [22, 19], [15, 15]],
        'SIN'  => [[40, 45], [35, 35], [30, 36], [18, 14], [12, 15], [10, 12]],
        'ELW'  => [[85, 71], [50, 50], [45, 45], [25, 30], [20, 18], [30, 27]],
    ];

    /** Week 50 required per trade (not in the prototype; plausible next-week plan). */
    public const REQUIRED_W50 = [
        'HTL2' => [118, 92, 80, 42, 32, 28],
        'ONE'  => [60, 62, 58, 48, 30, 42],
        'SEA'  => [72, 68, 62, 32, 24, 18],
        'SIN'  => [38, 32, 28, 18, 12, 10],
        'ELW'  => [90, 55, 48, 28, 22, 32],
    ];

    /**
     * Worker numbers the demo proposals refer to, placed on the right site and trade.
     * [project, trade, first number, count]
     */
    public const RESERVED_WORKERS = [
        ['HTL2', 'Mason', 10210, 12],
        ['ONE', 'Shuttering carpenter', 11402, 10],
        ['ONE', 'Steel fixer', 11760, 12],
        ['SIN', 'Steel fixer', 13105, 6],
        ['ELW', 'Electrician', 20414, 5],
        ['SEA', 'Electrician', 14320, 4],
        ['SEA', 'Plumber', 14324, 1], // the wrong-trade worker in P6
    ];

    /** Remaining workers are numbered from here. */
    public const FILLER_START = 30000;

    /**
     * Extra workers with status 'inactive' (stood down / on rotation). They have a trade
     * and a home project but are not deployed, so the gap numbers stay as in the prototype
     * while the workforce passes the brief's 2,000-worker minimum.
     */
    public const INACTIVE_START = 40000;
    public const INACTIVE_COUNT = 700;

    /** Every Nth active filler worker gets an approved leave in week 49 or 50 (deterministic). */
    public const EXTRA_LEAVE_EVERY = 31;
    public const EXTRA_LEAVE_COUNT = 40;

    /** [project, project, km]; looked up in either direction. Missing pairs use the default from settings. */
    public const DISTANCES = [
        ['HTL2', 'ELW', 22],
        ['ONE', 'SEA', 24],
        ['SIN', 'SEA', 58],
        ['ELW', 'ONE', 18],
        ['HTL2', 'ONE', 9],
        ['HTL2', 'SEA', 27],
    ];

    /** [employee_id, name, role, managed project code or null] */
    public const USERS = [
        ['SC00001', 'System Admin', 'admin', null],
        ['SC10482', 'Demo Planner', 'planner', null],
        ['SC10483', 'Second Planner', 'planner', null],
        ['SC20001', 'PM Hartland II', 'project_manager', 'HTL2'],
        ['SC20002', 'PM Sobha One', 'project_manager', 'ONE'],
        ['SC20003', 'PM Seahaven', 'project_manager', 'SEA'],
        ['SC20004', 'PM Siniya Island', 'project_manager', 'SIN'],
        ['SC20005', 'PM Elwood', 'project_manager', 'ELW'],
    ];

    /** key => [value, description] */
    public const SETTINGS = [
        'distance_threshold_km' => ['40', 'DISTANCE_GUIDELINE warns above this distance'],
        'default_distance_km'   => ['30', 'Used when a project pair has no distance row'],
        'transfer_prefix'       => ['TR', 'Transfer code prefix'],
        'transfer_seq'          => ['41', 'Last used transfer number; next is 42'],
    ];

    /**
     * Demo proposals for week 49. Expected validator outcome:
     * P1, P2, P4 pass; P3 fails SOURCE_KEEPS_PLAN; P5 fails WORKER_AVAILABLE; P6 fails TRADE_MATCH.
     * [code, from, to, trade, first worker number, count, reason]
     */
    public const PROPOSALS = [
        ['P1', 'HTL2', 'ELW', 'Mason', 10210, 12,
            'Hartland II is 14 masons above plan for week 49 and Elwood is 14 short while podium blockwork starts. Same contractor, 22 km apart.'],
        ['P2', 'ONE', 'SEA', 'Shuttering carpenter', 11402, 10,
            'Sobha One has finished level 38 slab formwork and holds 10 extra carpenters. Seahaven is 11 short for the tower B core.'],
        ['P3', 'ONE', 'SEA', 'Steel fixer', 11760, 12,
            'Seahaven needs 12 steel fixers for raft reinforcement. Sobha One has spare steel fixers this week.'],
        ['P4', 'SIN', 'SEA', 'Steel fixer', 13105, 6,
            'Siniya Island has 6 steel fixers above plan after villa slabs closed. Covers half of the Seahaven shortfall.'],
        ['P5', 'ELW', 'ONE', 'Electrician', 20414, 5,
            'Elwood holds 5 extra electricians. Sobha One first-fix on levels 20 to 24 is 7 short.'],
        ['P6', 'SEA', 'ONE', 'Electrician', 14320, 5,
            'Seahaven has 5 electricians above plan. Moving them closes most of the remaining Sobha One gap.'],
    ];

    /** [worker code, type, start, end, status] */
    public const LEAVES = [
        ['W-20417', 'leave', '2026-11-28', '2026-12-08', 'approved'], // blocks P5
        ['W-30005', 'medical', '2026-11-30', '2026-12-03', 'approved'],
        ['W-30150', 'leave', '2026-12-07', '2026-12-13', 'approved'],
        ['W-30420', 'leave', '2026-12-01', '2026-12-02', 'pending'],
        ['W-30777', 'leave', '2026-11-20', '2026-11-27', 'approved'],
        ['W-31001', 'medical', '2026-12-05', '2026-12-10', 'approved'],
    ];

    private const FIRST = ['Ramesh', 'Abdul', 'Suresh', 'Mohammed', 'Rajan', 'Imran', 'Prakash', 'Anil', 'Bilal', 'Gopal',
        'Kamal', 'Sanjay', 'Farooq', 'Dinesh', 'Naveen', 'Yousuf', 'Manoj', 'Shafi', 'Ravi', 'Arjun'];

    private const LAST = ['Kumar', 'Rahman', 'Reddy', 'Khan', 'Pillai', 'Hussain', 'Singh', 'Nair', 'Ali', 'Yadav', 'Thapa', 'Das'];

    /** Deterministic name for a worker number. */
    public static function workerName(int $n): string
    {
        return self::FIRST[($n * 3) % count(self::FIRST)] . ' ' . self::LAST[($n * 7) % count(self::LAST)];
    }

    public static function workerCode(int $n): string
    {
        return 'W-' . $n;
    }
}
