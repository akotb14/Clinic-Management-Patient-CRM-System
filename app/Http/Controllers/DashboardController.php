<?php

namespace App\Http\Controllers;

use App\Http\Requests\DashboardRequests\DashboardIndexRequest;
use App\Services\DashboardService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private DashboardService $dashboardService) {}

    public function index(DashboardIndexRequest $request): View
    {
        return view('dashboard.index', $this->dashboardService->summary($request->period()));
    }
}
