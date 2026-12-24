<?php

use App\Http\Controllers\Api\BrainController;
use App\Http\Controllers\Api\LinkController;
use App\Http\Controllers\Api\PlannerController;
use Illuminate\Support\Facades\Route;

// For Martin's Leads and other systems, with the workspace key as a Bearer token.
Route::prefix('v1')->middleware('throttle:120,1')->controller(LinkController::class)->group(function () {
    Route::post('forms/{slug}/links', 'link');
    Route::post('forms/{slug}/invite-codes', 'inviteCode');
    Route::get('entries/{id}', 'entry')->whereNumber('id');
    Route::get('entries/{id}/files/{file}', 'file')->whereNumber(['id', 'file']);
});

// For Martin's brain, which passes them on to any AI connected to it. Brain key (Admin > Settings), not the Leads key.
// Reads forms and responses, makes and changes drafts. Nothing here publishes or deletes.
Route::prefix('v1/brain')->middleware('throttle:120,1')->controller(BrainController::class)->group(function () {
    Route::get('format', 'format');
    Route::get('forms', 'forms');
    Route::post('forms', 'create');
    Route::get('forms/{slug}', 'form');
    Route::patch('forms/{slug}', 'update');
    Route::put('forms/{slug}/criteria', 'criteria');
    Route::get('forms/{slug}/entries', 'entries');
    Route::get('entries/{id}', 'entry')->whereNumber('id');
});

// For YEUK Marketing, with its own key (Admin > Settings). Drafts of forms and landing pages, totals per campaign,
// and which tagged link brought each finished form.
// No route here publishes, deletes, or returns a name, an email or an answer. Keep it that way.
Route::prefix('v1/planner')->middleware('throttle:120,1')->controller(PlannerController::class)->group(function () {
    Route::get('format', 'format');
    Route::get('forms', 'forms');
    Route::post('forms', 'create');
    Route::get('forms/{slug}', 'form');
    Route::patch('forms/{slug}', 'update');
    Route::put('forms/{slug}/page', 'savePage');
    Route::get('forms/{slug}/totals', 'totals');
    Route::get('enquiries', 'enquiries');
});
