<?php

namespace App\Services;

use App\Models\PettyCashRequest;

class RequestNumberService
{
    public const PREFIX = 'KC';

    public function next(): string
    {
        $year = now()->format('Y');

        $last = PettyCashRequest::query()
            ->where('request_number', 'like', self::PREFIX.'-'.$year.'-%')
            // Length first so KC-2026-10000 sorts after KC-2026-9999.
            ->orderByRaw('LENGTH(request_number) DESC')
            ->orderByDesc('request_number')
            ->value('request_number');

        $sequence = 1;

        if ($last !== null) {
            $sequence = ((int) substr($last, strrpos($last, '-') + 1)) + 1;
        }

        return sprintf('%s-%s-%04d', self::PREFIX, $year, $sequence);
    }
}
