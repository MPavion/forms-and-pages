<?php

use App\Http\Controllers\EntryFilesController;
use App\Http\Controllers\FormBuilderController;
use App\Http\Controllers\FormController;
use App\Http\Controllers\PageController;
use Illuminate\Support\Facades\Route;

// A plain page so the domain looks credible to anyone who checks it.
Route::view('/', 'home')->name('home');
// Stripe's message that an order was paid (under /f/ so it reaches this app on the form domain; CSRF-exempt there).
Route::post('f/stripe/webhook', [FormController::class, 'stripeWebhook'])->middleware('throttle:120,1,stripe')->name('stripe.webhook');

// The quiz pictures (public/forms/pictures), under /f/ so they load on formsandpages.com, where only /f/ and /admin reach this app.
Route::get('f/pictures/{name}.webp', [FormController::class, 'picture'])->where('name', '[a-z0-9\-]+')->name('forms.picture');

// Pages made in the page builder. Under /f/p/ too, because formsandpages.com's web server only sends /f/ and /admin here until /p/ is added.
// Not throttled: showing a page only reads, while counting visitors would write to the database on every visit.
Route::where(['page' => '[a-z0-9]+(?:-[a-z0-9]+)*'])->group(function () {
    Route::get('f/p/{page}', [PageController::class, 'show'])->name('pages.show');
    Route::get('p/{page}', [PageController::class, 'show'])->name('pages.short');
});
Route::get('f/page-pictures/{name}.webp', [PageController::class, 'picture'])->where('name', '[a-z0-9\-]+')->name('pages.picture');

// Public forms. Private per-person links; throttled because they are public.
// The word after each limit gives that address its own counter. Without it every address shares one per visitor, and
// the saves made while answering use up the few tries allowed for finishing.
Route::prefix('f/{slug}')->where(['slug' => '[a-z0-9]+(?:-[a-z0-9]+)*'])->controller(FormController::class)->group(function () {
    Route::get('/', 'start')->middleware('throttle:20,1,start')->name('forms.start');
    Route::get('about', 'about')->middleware('throttle:120,1,about')->name('forms.about');
    Route::get('embed.js', 'embed')->name('forms.embed');
    Route::get('privacy', 'privacy')->name('forms.privacy');
    Route::get('style/{name}', 'style')->where('name', 'sketch\.css|patrick-hand\.woff2')->name('forms.style');
    Route::get('companies', 'companies')->middleware('throttle:40,1,companies')->name('forms.companies');
    Route::get('address', 'address')->middleware('throttle:60,1,address')->name('forms.address');
    Route::get('postcode', 'postcode')->middleware('throttle:40,1,postcode')->name('forms.postcode');
    Route::get('premises', 'premises')->middleware('throttle:40,1,premises')->name('forms.premises');
    Route::post('{token}/code', 'code')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1,code')->name('forms.code');
    Route::get('{token}/times', 'times')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:20,1,times')->name('forms.times');
    Route::get('{token}/paid', 'paid')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:20,1,paid')->name('forms.paid');
    Route::get('{token}', 'show')->where('token', '[A-Za-z0-9]{40}')->name('forms.show');
    Route::get('{token}/report.pdf', 'reportPdf')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1,report_pdf')->name('forms.report_pdf');
    Route::post('{token}/save', 'save')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1,save')->name('forms.save');
    Route::post('{token}/later', 'later')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:5,1,later')->name('forms.later');
    Route::post('{token}/upload', 'upload')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:15,1,upload')->name('forms.upload');
    Route::post('{token}/recall', 'recall')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:20,1,recall')->name('forms.recall');
    Route::post('{token}/forget', 'forget')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:20,1,forget')->name('forms.forget');
    Route::post('{token}/complete', 'complete')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1,complete')->name('forms.complete');
    Route::match(['get', 'post'], '{token}/unsubscribe', 'unsubscribe')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1,unsubscribe')->name('forms.unsubscribe');
});

// The form builder's script files and preview, under /admin so they reach this app wherever the admin does.
Route::get('admin/builder-assets/{name}', [FormBuilderController::class, 'asset'])->where('name', '[a-z0-9.\-]+')->name('admin.builder.asset');
Route::get('admin/page-assets/{name}', [PageController::class, 'asset'])->where('name', '[a-z0-9.\-]+')->name('admin.pages.asset');

Route::middleware('auth')->group(function () {
    Route::get('admin/form-emails/{form}', [FormBuilderController::class, 'emails'])->name('admin.forms.emails');
    Route::get('admin/built-page-preview/{page}', [PageController::class, 'preview'])->name('admin.built-pages.preview');
    Route::post('admin/page-pictures', [PageController::class, 'upload'])->middleware('throttle:60,1,page-pictures')->name('admin.pages.upload');
    Route::get('admin/form-preview/{form}', [FormBuilderController::class, 'preview'])->name('admin.forms.preview');
    Route::get('admin/page-preview/{page}', [FormBuilderController::class, 'pagePreview'])->name('admin.pages.preview');
    Route::get('admin-files/{file}', [EntryFilesController::class, 'file'])->name('admin.files.file');
    Route::get('admin-files/entry/{entry}/pack', [EntryFilesController::class, 'pack'])->name('admin.files.pack');
});
