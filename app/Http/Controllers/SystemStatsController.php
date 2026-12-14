<?php

namespace App\Http\Controllers;

use App\Services\System\SystemStats;
use Illuminate\Http\JsonResponse;

class SystemStatsController extends Controller
{
    /**
     * The Mac's memory, swap and disk space (total, used and free, in bytes)
     * and its memory pressure.
     */
    public function __invoke(SystemStats $stats): JsonResponse
    {
        return response()->json([
            'memory' => $stats->memory(),
            'swap' => $stats->swap(),
            'pressure' => $stats->memoryPressure(),
            'storage' => $stats->storage(),
        ]);
    }
}
