<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LeadPayload;
use App\Models\Lead;
use App\Services\Leads\LeadIntake;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StoreLeadController extends Controller
{
    public function __invoke(Request $request, LeadIntake $intake): JsonResponse
    {
        // Ловушка для ботов: скрытое поле заполняют только роботы.
        if ($request->filled('website')) {
            return response()->json(['number' => (Lead::max('id') ?? 0) + 1], 201);
        }

        $data = $request->validate(LeadPayload::rules(), LeadPayload::messages());
        $lead = $intake->fromSite($data);

        return response()->json(['number' => $lead->id], 201);
    }
}
