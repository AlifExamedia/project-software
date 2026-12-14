<?php

namespace App\Http\Controllers;

use App\Services\System\SystemStats;
use Illuminate\Http\JsonResponse;

class SystemStatsController extends Controller
{
    /**
     * The Mac's memory and disk space: total, used and free, in bytes.
     */
    public function __invoke(SystemStats $stats): JsonResponse
    {
        return response()->json([
            'memory' => $stats->memory(),
            'storage' => $stats->storage(),
        ]);
    }
}
