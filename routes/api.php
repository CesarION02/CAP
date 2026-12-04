<?php

use Illuminate\Http\Request;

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

Route::post('login', 'api\\AuthController@login');

Route::middleware('auth:api')->get('/user', function (Request $request) {
    return $request->user();
});

/*
* Prenómina
**/
Route::get('prepayroll', [
    'uses' => 'prePayrollController@getPrePayroll'
]);
/*
* Faltas y retardos
**/
Route::get('absdelays', [
    'uses' => 'externalSrcsController@getAbsDelays'
]);

Route::group(['middleware' => 'auth:api'], function() {

    /**
     * API Control Access CAP
    */

    /*
    * get employees
    **/
    Route::get('employees', [
        'uses' => 'AccessControlController@getEmployees'
    ]);
    /*
    * get id employee by ID
    **/
    Route::get('infobynum', [
        'uses' => 'AccessControlController@getInfoByEmployeeNumber'
    ]);
    /*
    * get id employee by ID
    **/
    Route::get('infobyid', [
        'uses' => 'AccessControlController@getAllInfoById'
    ]);

    Route::post('updateGlobal',[
        'uses' => 'api\\apiGlobalUsersController@updateGlobalUser'
    ]);
    Route::get('getUserById/{id}', [
        'uses' => 'api\\apiGlobalUsersController@getUserById'
    ]);

    /*
    * get fechas de corte semanales y quincenales
    **/
    Route::get('payrollcuts', [
        'uses' => 'api\\PayrollCutsController@getCuts'
    ]);
});

Route::group(['middleware' => 'auth:api'], function() {

    /**
     * API External Incidents
    */

    /*
    * save incidents
    **/
    Route::post('saveincident', [
        'uses' => 'api\\ExternalIncidentsController@saveIncident'
    ]);

    /*
    * save adjust
    **/
    Route::post('saveadjust', [
        'uses' => 'api\\ExternalAdjustsController@saveAdjust'
    ]);

    /*
    * cancel incidents
    **/
    Route::post('cancelincident', [
        'uses' => 'api\\ExternalIncidentsController@cancelIncidents'
    ]);

    /**
     * Check incidence
     */
    Route::post('checkincidence', [
        'uses' => 'api\\ExternalIncidentsController@checkIncidence'
    ]);

    /*
    * cancel adjust
    **/
    Route::post('canceladjust', [
        'uses' => 'api\\ExternalAdjustsController@cancelAdjust'
    ]);

    /**
     * Check adjust
     */
    Route::post('checkadjust', [
        'uses' => 'api\\ExternalAdjustsController@checkAdjust'
    ]);

    Route::post('getListUsers', [
        'uses' => 'api\\apiGlobalUsersController@getListUsersToGlobalUsers'
    ]);
    
    Route::post('checkVoboIsOpen', [
        'uses' => 'api\\ExternalIncidentsController@checkVoboIsOpen'
    ]);
});

