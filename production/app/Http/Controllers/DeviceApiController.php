<?php

namespace App\Http\Controllers;

use App\Services\Streaming\DeviceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeviceApiController extends Controller
{
    private function device(Request $request, DeviceService $devices): object
    {
        $d = $devices->authenticate($request->bearerToken());
        abort_if($d === null, 401, 'Invalid device token.');

        return $d;
    }

    public function commands(Request $request, DeviceService $devices): JsonResponse
    {
        $d = $this->device($request, $devices);

        return response()->json(['commands' => $devices->takeCommands($d->id)])->header('Cache-Control', 'no-store');
    }

    public function heartbeat(Request $request, DeviceService $devices): JsonResponse
    {
        $d = $this->device($request, $devices);
        $devices->heartbeat($d->id, $request->json()->all());

        return response()->json(['ok' => true])->header('Cache-Control', 'no-store');
    }
}
