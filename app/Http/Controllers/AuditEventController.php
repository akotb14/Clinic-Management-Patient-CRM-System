<?php

namespace App\Http\Controllers;

use App\Http\Requests\AuditRequests\AuditIndexRequest;
use App\Models\AuditEvent;
use App\Services\AuditTrailService;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AuditEventController extends Controller
{
    public function __construct(private AuditTrailService $auditTrailService) {}

    /**
     * The read-only view of the trail.
     *
     * There is no store, update or destroy action by design: the log is written
     * by the services that make the change, and this screen only looks at it.
     */
    public function index(AuditIndexRequest $request): View
    {
        Gate::authorize('viewAny', AuditEvent::class);

        return view('audit.index', $this->auditTrailService->paginateIndex($request->validated()));
    }
}
