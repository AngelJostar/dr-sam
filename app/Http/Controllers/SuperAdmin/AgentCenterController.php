<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AgentCenterController extends Controller
{
    public function __invoke(Request $request): View
    {
        abort_unless($request->user()?->role === 'superadmin' && $request->user()->status === 'active', 403);

        return view('superadmin.agent-center', ['cnisConfigured' => filled(config('cnis_search.api_key'))]);
    }
}
