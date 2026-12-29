<?php

namespace App\Support;

use App\Models\Institution;
use App\Services\Platform\AgentConfiguration;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

final class InstitutionAgentCenter
{
    public static function resolve(Request $request): Institution
    {
        $user = $request->user();
        if ($user?->institution) {
            abort_if($request->filled('institution') && $request->integer('institution') !== $user->institution->id, 403);

            return Institution::query()->findOrFail($user->institution->id);
        }

        abort_unless(in_array($user?->role, ['superadmin', 'admin'], true), 403);

        return $request->filled('institution')
            ? Institution::query()->findOrFail($request->integer('institution'))
            : Institution::query()->orderBy('name')->firstOrFail();
    }

    public static function agents(Institution $institution): Collection
    {
        return AgentConfiguration::agents($institution);
    }
}
