<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\GacetaPublicController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::middleware('auth:api')->get('/user', function (Request $request) {
    return $request->user();
});

// ─── Endpoints públicos de Gaceta Oficial ───────────────────────────────
Route::prefix('v1/public')->group(function () {
    Route::get('/tipos', [GacetaPublicController::class, 'tipos']);
    Route::get('/normas', [GacetaPublicController::class, 'index']);
    Route::get('/normas/{id}', [GacetaPublicController::class, 'show']);
});
