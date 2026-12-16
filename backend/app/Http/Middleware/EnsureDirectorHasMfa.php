<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Руководитель без включённой двухфакторной защиты может открыть только
 * страницу профиля (чтобы её настроить) и выйти.
 */
class EnsureDirectorHasMfa
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user?->isDirector() || $user->hasMfaEnabled()) {
            return $next($request);
        }

        $panel = Filament::getCurrentPanel() ?? Filament::getPanel('admin');

        if ($request->routeIs("filament.{$panel->getId()}.auth.profile", "filament.{$panel->getId()}.auth.logout")) {
            return $next($request);
        }

        return redirect()->to($panel->getProfileUrl());
    }
}
