<?php

/**
 * View helpers for the MRP screens: icons, badges and who-can-act checks.
 */

if (! function_exists('icon')) {
    /** Inline SVG icon (from the prototype's icon set). */
    function icon(string $name, int $size = 0): string
    {
        static $paths = [
            'grid'   => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
            'swap'   => '<path d="M7 4 3 8l4 4"/><path d="M3 8h13"/><path d="m17 20 4-4-4-4"/><path d="M21 16H8"/>',
            'spark'  => '<path d="M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5 18 18M6 18l2.5-2.5M15.5 8.5 18 6"/>',
            'check'  => '<path d="m5 12 5 5 9-10"/>',
            'x'      => '<path d="M6 6l12 12M18 6 6 18"/>',
            'alert'  => '<path d="M12 9v4M12 17h.01"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/>',
            'eye'    => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
            'moon'   => '<path d="M21 13A9 9 0 1 1 11 3a7 7 0 0 0 10 10z"/>',
            'clock'  => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
            'doc'    => '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6"/><path d="M8 13h8M8 17h5"/>',
            'plug'   => '<path d="M9 7V3M15 7V3"/><path d="M6 7h12v4a6 6 0 0 1-12 0z"/><path d="M12 17v4"/>',
            'wrench' => '<path d="M14.7 6.3a4 4 0 0 0 5 5L21 13l-8 8-3-3 8-8z"/><path d="M14.7 6.3 9 12"/><path d="M3 21l6-6"/>',
        ];

        $wh = $size > 0 ? ' width="' . $size . '" height="' . $size . '"' : '';

        return '<svg' . $wh . ' viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            . ($paths[$name] ?? '') . '</svg>';
    }
}

if (! function_exists('gap_badge')) {
    /** 0 grey, +n amber (surplus that could move), -n red (shortfall). */
    function gap_badge(int $delta): string
    {
        if ($delta === 0) {
            return '<span class="badge">0</span>';
        }

        return $delta > 0
            ? '<span class="badge warn">+' . $delta . '</span>'
            : '<span class="badge bad">' . $delta . '</span>';
    }
}

if (! function_exists('status_badge')) {
    function status_badge(string $status): string
    {
        $kind = match ($status) {
            'Completed' => 'ok',
            'Rejected'  => 'bad',
            default     => 'warn',
        };

        return '<span class="badge ' . $kind . '"><span class="dot"></span>' . esc($status) . '</span>';
    }
}

if (! function_exists('plural_trade')) {
    function plural_trade(string $trade, int $n): string
    {
        return strtolower($trade) . ($n === 1 ? '' : 's');
    }
}

if (! function_exists('approve_label')) {
    /**
     * Button label if this user may approve the transfer's current step, else null.
     * Mirrors the server rule in TransferWorkflow (the server still decides).
     */
    function approve_label(array $t, array $user): ?string
    {
        $step = match ($t['status']) {
            'Awaiting sending PM'   => ['Approve as sending PM', (int) $t['from_project_id']],
            'Awaiting receiving PM' => ['Approve as receiving PM', (int) $t['to_project_id']],
            default                 => null,
        };

        if ($step === null) {
            return null;
        }

        $isPm = $user['role'] === 'project_manager' && in_array($step[1], $user['projects'] ?? [], true);

        return ($user['role'] === 'admin' || $isPm) ? $step[0] : null;
    }
}

if (! function_exists('can_reject')) {
    function can_reject(array $t, array $user): bool
    {
        if (! in_array($t['status'], ['Awaiting sending PM', 'Awaiting receiving PM'], true)) {
            return false;
        }

        return approve_label($t, $user) !== null || (int) $t['created_by'] === (int) $user['id'];
    }
}
