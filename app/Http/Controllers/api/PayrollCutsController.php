<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Carbon\Carbon;
use DB;

/**
 * CAP - API de fechas de corte de prenómina.
 * GET /api/payrollcuts?year=YYYY  (si no se manda year, se usa el año actual)
 * Regresa todos los cortes semanales y quincenales capturados del año (pasados y futuros).
 */
class PayrollCutsController extends Controller
{
    public function getCuts(Request $request)
    {
        $validator = \Validator::make($request->all(), [
            'year' => 'nullable|integer|min:2000|max:2100',
        ]);

        if($validator->fails()){
            return response()->json([
                'status' => 'error',
                'message' => 'El año debe ser un número de 4 dígitos',
                'data' => null
            ], 422);
        }

        try {
            $year = $request->year;
            if(is_null($year)){
                $year = Carbon::today()->year;
            }

            $lWeek = PayrollCutsController::getWeekCuts($year);
            $lBiWeek = PayrollCutsController::getBiWeekCuts($year);

            return response()->json([
                'status' => 'success',
                'message' => 'Fechas de corte obtenidas correctamente',
                'data' => [
                    'year' => (int) $year,
                    'week' => $lWeek,
                    'biweek' => $lBiWeek,
                ]
            ], 200);
        } catch (\Throwable $th) {
            \Log::error($th);
            return response()->json([
                'status' => 'error',
                'message' => 'Error al obtener las fechas de corte',
                'data' => null
            ], 500);
        }
    }

    /**
     * Semanas: todos los cortes del año. La tabla week_cut ya tiene ini y fin.
     */
    public static function getWeekCuts($year)
    {
        $lWeekCuts = \DB::table('week_cut')
                        ->where('year', $year)
                        ->orderBy('num')
                        ->get();

        $lCuts = [];
        foreach($lWeekCuts as $cut){
            $lCuts[] = PayrollCutsController::formatCut($cut->num, $cut->year, $cut->ini, $cut->fin);
        }

        return $lCuts;
    }

    /**
     * Quincenas: todos los cortes del año. La tabla hrs_prepay_cut solo tiene dt_cut (fecha fin),
     * el inicio es el corte anterior + 1 día.
     */
    public static function getBiWeekCuts($year)
    {
        $lBiWeekCuts = \DB::table('hrs_prepay_cut')
                        ->where('is_delete', 0)
                        ->where('year', $year)
                        ->orderBy('dt_cut')
                        ->get();

        if(count($lBiWeekCuts) == 0){
            return [];
        }

        //corte anterior al primero del año (normalmente el ultimo del año pasado)
        $prevDtCut = \DB::table('hrs_prepay_cut')
                        ->where('is_delete', 0)
                        ->where('dt_cut', '<', $lBiWeekCuts[0]->dt_cut)
                        ->max('dt_cut');

        $lCuts = [];
        foreach($lBiWeekCuts as $cut){
            $lCuts[] = PayrollCutsController::formatCut($cut->num, $cut->year, PayrollCutsController::nextDay($prevDtCut), $cut->dt_cut);
            $prevDtCut = $cut->dt_cut;
        }

        return $lCuts;
    }

    public static function formatCut($num, $year, $startDate, $endDate)
    {
        return [
            'num' => (int) $num,
            'year' => (int) $year,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ];
    }

    public static function nextDay($date)
    {
        if(is_null($date)){
            return null;
        }

        return Carbon::parse($date)->addDay()->toDateString();
    }
}