<?php

use App\Http\Controllers\SmartPssController;
use App\Http\Controllers\ZkAdmsController;
use Illuminate\Support\Facades\Route;

/*
| Protocole ADMS des pointeuses ZKTeco et passerelle Smart PSS Access.
| Ces routes sont chargées hors du groupe « web » : pas de session ni de jeton CSRF.
*/

Route::prefix('iclock')->name('adms.')->group(function (): void {
    Route::get('cdata', [ZkAdmsController::class, 'handshake'])->name('handshake');
    Route::post('cdata', [ZkAdmsController::class, 'receive'])->name('receive');
    Route::get('getrequest', [ZkAdmsController::class, 'commands'])->name('commands');
    Route::post('devicecmd', [ZkAdmsController::class, 'results'])->name('results');
});

Route::prefix('smartpss')->name('smartpss.')->group(function (): void {
    Route::get('sync', [SmartPssController::class, 'sync'])->name('sync');
    Route::post('ack', [SmartPssController::class, 'ack'])->name('ack');
    Route::post('logs', [SmartPssController::class, 'logs'])->name('logs');
    Route::post('report', [SmartPssController::class, 'report'])->name('report');
});
