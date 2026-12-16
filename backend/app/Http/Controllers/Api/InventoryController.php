<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\Inventory\InventorySnapshot;
use Illuminate\Http\JsonResponse;

class InventoryController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()
            ->json(InventorySnapshot::for(Project::current()))
            ->header('Cache-Control', 'public, max-age=30');
    }
}
