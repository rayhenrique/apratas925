<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Services\Admin\AdminDashboardService;
use App\Services\Admin\ReleaseService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        AdminDashboardService $dashboardService,
        ReleaseService $releaseService,
    ): View {
        $admin = $request->user();
        abort_unless($admin?->isAdmin() === true, 403);

        return view('admin.dashboard', [
            'user' => $admin,
            'metrics' => $dashboardService->metrics(),
            'statusCases' => OrderStatus::cases(),
            'pendingReleaseModal' => $releaseService->pendingModalPayloadFor($admin),
        ]);
    }
}
