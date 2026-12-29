<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Services\Patient\PatientNotificationFeed;
use App\Support\MobileApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PatientNotificationController extends Controller
{
    public function __invoke(Request $request, PatientNotificationFeed $feed): JsonResponse
    {
        $user = $request->user();
        $patient = $user->patient()->firstOrFail();

        return MobileApiResponse::success([
            'notifications' => $feed->forPatient($patient, $user),
        ])->header('Cache-Control', 'private, no-store');
    }
}
