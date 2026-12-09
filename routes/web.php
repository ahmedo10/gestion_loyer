<?php

use App\Http\Controllers\PreviewContractController;
use App\Http\Controllers\ShowAmendmentController;
use App\Http\Controllers\ShowCashReportController;
use App\Http\Controllers\ShowContractController;
use App\Http\Controllers\ShowHomePageController;
use App\Http\Controllers\ShowLeaseEntryReceiptController;
use App\Http\Controllers\ShowLeaseExitSheetController;
use App\Http\Controllers\ShowReceiptController;
use App\Http\Controllers\ShowRentReceiptController;
use App\Http\Controllers\ShowSiteMediaController;
use Illuminate\Support\Facades\Route;

Route::get('/', ShowHomePageController::class)->name('home');

Route::get('/media/{path}', ShowSiteMediaController::class)->where('path', 'site/[A-Za-z0-9._\-/]+')->name('site.media');

Route::get('/recus/{payment}', ShowReceiptController::class)->name('receipts.show');

Route::get('/quittances/{invoice}', ShowRentReceiptController::class)->whereNumber('invoice')->name('invoices.rent-receipt');

Route::get('/caisse/rapport', ShowCashReportController::class)->name('cash.report');

Route::get('/contrats/apercu', PreviewContractController::class)->name('contracts.preview');
Route::get('/contrats/{contract}', ShowContractController::class)->whereNumber('contract')->name('contracts.show');
Route::get('/contrats/{contract}/avenants/{amendment}', ShowAmendmentController::class)->whereNumber(['contract', 'amendment'])->scopeBindings()->name('contracts.amendments.show');

Route::get('/locations/{lease}/recu-d-entree', ShowLeaseEntryReceiptController::class)->whereNumber('lease')->name('leases.entry-receipt');
Route::get('/locations/{lease}/fiche-de-sortie', ShowLeaseExitSheetController::class)->whereNumber('lease')->name('leases.exit-sheet');
