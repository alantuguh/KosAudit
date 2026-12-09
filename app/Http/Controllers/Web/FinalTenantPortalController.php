<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\FinalUiReadModel;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class FinalTenantPortalController extends Controller
{
    private function payload(Request $request, FinalUiReadModel $data): array
    {
        $tenant = $request->user();
        abort_unless($tenant?->isTenant() ?? false, 403);
        \App\Support\DepositDeadlines::sweepIfDue();
        return ['tenant' => $tenant] + $data->tenantSnapshot((int) $tenant->id);
    }

    public function dashboard(Request $request, FinalUiReadModel $data): View
    {
        return view('final-ui.tenant.dashboard', $this->payload($request, $data));
    }

    public function home(Request $request, FinalUiReadModel $data): View
    {
        return view('final-ui.mobile.home', $this->payload($request, $data));
    }

    public function condition(Request $request, FinalUiReadModel $data): View
    {
        return view('final-ui.mobile.condition', $this->payload($request, $data));
    }

    public function deposit(Request $request, FinalUiReadModel $data): View
    {
        return view('final-ui.mobile.deposit', $this->payload($request, $data));
    }
}
