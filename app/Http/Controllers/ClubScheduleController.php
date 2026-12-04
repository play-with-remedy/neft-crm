<?php

namespace App\Http\Controllers;

use App\Services\ClubSchedule;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

class ClubScheduleController extends Controller
{
    public function index(ClubSchedule $schedule): View
    {
        return view('club.schedule', ['schedule' => $schedule->data()]);
    }

    public function data(ClubSchedule $schedule): JsonResponse
    {
        return response()->json($schedule->data())->header('Cache-Control', 'no-store');
    }
}
