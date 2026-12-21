<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\IntegrationSyncLog;
use App\Models\Mosque;
use App\Services\Health\SystemHealthService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SystemHealthController extends Controller
{
    public function __construct(private readonly SystemHealthService $healthService) {}

    public function index(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');

        $health = $this->healthService->report($mosque);
        $recentSyncLogs = IntegrationSyncLog::query()
            ->forMosque($mosque->id)
            ->orderByDesc('started_at')
            ->limit(15)
            ->get();

        return view('admin.system-health', [
            'health' => $health,
            'recentSyncLogs' => $recentSyncLogs,
        ]);
    }
}
