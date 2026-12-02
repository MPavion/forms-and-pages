<?php

use App\Http\Controllers\Api\LinkController;
use Illuminate\Support\Facades\Route;

// For Martin's Leads and other systems, with the workspace key as a Bearer token.
Route::prefix('v1')->middleware('throttle:120,1')->controller(LinkController::class)->group(function () {
    Route::post('forms/{slug}/links', 'link');
    Route::get('entries/{id}', 'entry')->whereNumber('id');
    Route::get('entries/{id}/files/{file}', 'file')->whereNumber(['id', 'file']);
});
