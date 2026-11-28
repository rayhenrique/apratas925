<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Services\Admin\AdminDashboardService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, AdminDashboardService $dashboardService): View
    {
        abort_unless($request->user()?->isAdmin() === true, 403);

        return view('admin.dashboard', [
            'user' => $request->user(),
            'metrics' => $dashboardService->metrics(),
            'statusCases' => OrderStatus::cases(),
        ]);
    }
}
