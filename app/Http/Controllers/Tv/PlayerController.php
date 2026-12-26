<?php

namespace App\Http\Controllers\Tv;

use App\Http\Controllers\Controller;
use App\Models\Mosque;
use App\Models\TvDevice;
use App\Services\Display\DisplaySnapshotService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PlayerController extends Controller
{
    public function __construct(private readonly DisplaySnapshotService $snapshotService) {}

    public function show(Request $request): View
    {
        /** @var TvDevice $device */
        $device = $request->attributes->get('tvDevice');
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');

        $initialPayload = $this->snapshotService->applyDebugSlides(
            $mosque,
            $this->snapshotService->currentLivePayload($mosque),
        );

        return view('tv.player', [
            'device' => $device,
            'mosque' => $mosque,
            'initialSnapshot' => $initialPayload,
            'isPreview' => false,
            'displayMode' => 'paired',
            'debugSlides' => $this->snapshotService->debugSlidesEnabled(),
        ]);
    }

    public function diagnostics(Request $request): View
    {
        /** @var TvDevice $device */
        $device = $request->attributes->get('tvDevice');
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');

        return view('tv.diagnostics', [
            'device' => $device,
            'mosque' => $mosque,
            'deviceSuffix' => substr($device->id, -6),
        ]);
    }
}
