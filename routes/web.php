<?php

use App\Http\Controllers\EntryFilesController;
use App\Http\Controllers\FormBuilderController;
use App\Http\Controllers\FormController;
use Illuminate\Support\Facades\Route;

// A plain page so the domain looks credible to anyone who checks it.
Route::view('/', 'home')->name('home');
// Stripe's message that an order was paid (under /f/ so it reaches this app on the form domain; CSRF-exempt there).
Route::post('f/stripe/webhook', [FormController::class, 'stripeWebhook'])->middleware('throttle:120,1')->name('stripe.webhook');

// The quiz pictures (public/forms/pictures), under /f/ so they load on formsandpages.com, where only /f/ and /admin reach this app.
Route::get('f/pictures/{name}.webp', [FormController::class, 'picture'])->where('name', '[a-z0-9\-]+')->name('forms.picture');

// Public forms. Private per-person links; throttled because they are public.
Route::prefix('f/{slug}')->where(['slug' => '[a-z0-9]+(?:-[a-z0-9]+)*'])->controller(FormController::class)->group(function () {
    Route::get('/', 'start')->middleware('throttle:20,1')->name('forms.start');
    Route::get('about', 'about')->middleware('throttle:120,1')->name('forms.about');
    Route::get('embed.js', 'embed')->name('forms.embed');
    Route::get('privacy', 'privacy')->name('forms.privacy');
    Route::get('style/{name}', 'style')->where('name', 'sketch\.css|patrick-hand\.woff2')->name('forms.style');
    Route::get('companies', 'companies')->middleware('throttle:40,1')->name('forms.companies');
    Route::get('address', 'address')->middleware('throttle:60,1')->name('forms.address');
    Route::get('postcode', 'postcode')->middleware('throttle:40,1')->name('forms.postcode');
    Route::get('premises', 'premises')->middleware('throttle:40,1')->name('forms.premises');
    Route::post('{token}/code', 'code')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1')->name('forms.code');
    Route::get('{token}/times', 'times')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:20,1')->name('forms.times');
    Route::get('{token}/paid', 'paid')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:20,1')->name('forms.paid');
    Route::get('{token}', 'show')->where('token', '[A-Za-z0-9]{40}')->name('forms.show');
    Route::get('{token}/report.pdf', 'reportPdf')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1')->name('forms.report_pdf');
    Route::post('{token}/save', 'save')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1')->name('forms.save');
    Route::post('{token}/upload', 'upload')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:15,1')->name('forms.upload');
    Route::post('{token}/recall', 'recall')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:20,1')->name('forms.recall');
    Route::post('{token}/forget', 'forget')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:20,1')->name('forms.forget');
    Route::post('{token}/complete', 'complete')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1')->name('forms.complete');
    Route::match(['get', 'post'], '{token}/unsubscribe', 'unsubscribe')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1')->name('forms.unsubscribe');
});

// The form builder's script files and preview, under /admin so they reach this app wherever the admin does.
Route::get('admin/builder-assets/{name}', [FormBuilderController::class, 'asset'])->where('name', '[a-z0-9.\-]+')->name('admin.builder.asset');

Route::middleware('auth')->group(function () {
    Route::get('admin/form-preview/{form}', [FormBuilderController::class, 'preview'])->name('admin.forms.preview');
    Route::get('admin/page-preview/{page}', [FormBuilderController::class, 'pagePreview'])->name('admin.pages.preview');
    Route::get('admin-files/{file}', [EntryFilesController::class, 'file'])->name('admin.files.file');
    Route::get('admin-files/entry/{entry}/pack', [EntryFilesController::class, 'pack'])->name('admin.files.pack');
});
