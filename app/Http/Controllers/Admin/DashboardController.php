<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DashboardRequest;
use App\Services\Admin\AdminAudienceService;
use App\Services\Admin\AdminDashboardService;
use App\Services\Admin\ReleaseService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(
        DashboardRequest $request,
        AdminDashboardService $dashboardService,
        ReleaseService $releaseService,
        AdminAudienceService $audience,
    ): View {
        $admin = $request->user();
        abort_unless($admin?->isAdmin() === true, 403);

        return view('admin.dashboard', [
            'user' => $admin,
            'metrics' => $dashboardService->metrics(),
            'audience' => $audience->stats((int) $request->validated('periodo', 30)),
            'statusCases' => OrderStatus::cases(),
            'pendingReleaseModal' => $releaseService->pendingModalPayloadFor($admin),
        ]);
    }
}
