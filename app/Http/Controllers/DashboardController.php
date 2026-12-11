<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Dashboard\GetDashboardLeadsAction;
use App\Actions\Dashboard\UpdateLeadStatusAction;
use App\Http\Requests\DashboardLeadsRequest;
use App\Http\Requests\UpdateLeadStatusRequest;
use App\Models\Lead;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController extends Controller
{
    public function index(DashboardLeadsRequest $request, GetDashboardLeadsAction $action): Response
    {
        return Inertia::render('Dashboard', $action->execute(
            $request->user(), $request->validated('temperature'), trim($request->validated('search') ?? ''),
        ));
    }

    public function updateStatus(UpdateLeadStatusRequest $request, Lead $lead, UpdateLeadStatusAction $action): RedirectResponse
    {
        $action->execute($request->user(), $lead, $request->validated('status'));

        return back(303);
    }
}
