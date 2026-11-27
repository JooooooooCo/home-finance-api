<?php

use Illuminate\Support\Facades\Route;

Route::middleware('auth:api')->group(function () {
    Route::middleware('verify.tenant.header')->group(function () {
        Route::get('/cashflow/transaction', 'App\Http\Controllers\CashFlow\TransactionController@list');
        Route::get('/cashflow/transaction/general-balance', 'App\Http\Controllers\CashFlow\TransactionController@getGeneralBalance');
        Route::get('/cashflow/transaction/per-payment-type-balance', 'App\Http\Controllers\CashFlow\TransactionController@getPerPaymentTypeBalance');
        Route::get('/cashflow/transaction/total-summary', 'App\Http\Controllers\CashFlow\TransactionController@getTotalSummary');
        Route::get('/cashflow/transaction/export', 'App\Http\Controllers\CashFlow\TransactionController@export');
        Route::post('/cashflow/transaction', 'App\Http\Controllers\CashFlow\TransactionController@create');
        Route::post('/cashflow/transaction/ai-suggest', 'App\Http\Controllers\CashFlow\TransactionController@aiSuggest');
        Route::post('/cashflow/transaction/batch', 'App\Http\Controllers\CashFlow\TransactionController@createBatch');
        Route::get('/cashflow/transaction/{id}', 'App\Http\Controllers\CashFlow\TransactionController@get');
        Route::put('/cashflow/transaction/{id}', 'App\Http\Controllers\CashFlow\TransactionController@update');
        Route::delete('/cashflow/transaction/{id}', 'App\Http\Controllers\CashFlow\TransactionController@delete');

        // Notification management for web app
        Route::get('/cashflow/notifications', 'App\Http\Controllers\CashFlow\NotificationController@list');
        Route::get('/cashflow/notifications/{id}', 'App\Http\Controllers\CashFlow\NotificationController@get');
        Route::patch('/cashflow/notifications/{id}/status', 'App\Http\Controllers\CashFlow\NotificationController@updateStatus');
        Route::delete('/cashflow/notifications/{id}', 'App\Http\Controllers\CashFlow\NotificationController@delete');
    });
});

// Incoming notification receiver endpoint from Android companion app
Route::middleware('auth.notification_token')->group(function () {
    Route::post('/cashflow/notifications', 'App\Http\Controllers\CashFlow\NotificationController@store');
});
