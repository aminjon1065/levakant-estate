<?php

use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\StoreLeadController;
use App\Http\Controllers\Api\StoreWaClickController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('throttle:public-api')->group(function () {
    Route::get('inventory', InventoryController::class);
    Route::post('leads', StoreLeadController::class)->middleware('throttle:leads');
    Route::post('wa-clicks', StoreWaClickController::class)->middleware('throttle:wa-clicks');
});
