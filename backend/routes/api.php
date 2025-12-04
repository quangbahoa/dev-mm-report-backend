<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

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

Route::group(['namespace' => 'Api'], function () {
//    Route::get('/test/test', 'TestController@test');
});

Route::group(['namespace' => 'Admin', 'prefix' => 'admin'], function () {
    Route::post('admin/login', 'AdminController@login');
    Route::get('admin/authFail', 'AdminController@authFail')->name('login');
    Route::group(['middleware' => 'auth:admin'], function () {
        Route::get('stats/dashboard', 'StatsController@dashboard');
    });
});
