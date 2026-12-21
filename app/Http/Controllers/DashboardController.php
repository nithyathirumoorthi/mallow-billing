<?php

namespace App\Http\Controllers;

use App\Models\Merchant;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function show(Request $request, Merchant $merchant, DashboardService $dashboard): JsonResponse|View
    {
        $payload = $dashboard->forMerchant($merchant);

        if ($request->wantsJson() || $request->expectsJson()) {
            return response()->json($payload);
        }

        return view('dashboard', [
            'dashboard' => $payload,
            'merchant' => $merchant,
        ]);
    }
}
