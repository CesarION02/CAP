<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PayrollCutsController extends Controller
{
    public function getCuts(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'date' => 'nullable|date_format:Y-m-d',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => 'error',
                'message' => 'La fecha debe tener formato Y-m-d',
            ], 422);
        }

        try {
            $date = $request->input('date', Carbon::today()->toDateString());

            return response()->json([
                'status' => 'success',
                'data'   => [
                    'date'   => $date,
                    'week'   => $this->buildWeekCuts($date),
                    'biweek' => $this->buildBiWeekCuts($date),
                ],
            ]);
        } catch (\Throwable $th) {
            \Log::error($th);
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al obtener las fechas de corte',
            ], 500);
        }
    }

    /**
     * Semanas: periodo que contiene la fecha + semanas ya terminadas del mismo año.
     */
    private function buildWeekCuts($date)
    {
        $current = DB::table('week_cut')
            ->where('ini', '<=', $date)
            ->where('fin', '>=', $date)
            ->first();

        $year = $current ? $current->year : Carbon::parse($date)->year;

        $cuts = DB::table('week_cut')
            ->where('year', $year)
            ->where('fin', '<', $date)
            ->orderBy('num')
            ->get()
            ->map(function ($c) {
                return $this->formatCut($c->num, $c->year, $c->ini, $c->fin);
            })
            ->values();

        return [
            'current' => $current ? $this->formatCut($current->num, $current->year, $current->ini, $current->fin) : null,
            'cuts'    => $cuts,
        ];
    }

    /**
     * Quincenas: solo existe dt_cut (fin); el inicio es el corte anterior + 1 día.
     */
    private function buildBiWeekCuts($date)
    {
        $current = DB::table('hrs_prepay_cut')
            ->where('is_delete', 0)
            ->where('dt_cut', '>=', $date)
            ->orderBy('dt_cut')
            ->first();

        $year = $current ? $current->year : Carbon::parse($date)->year;

        $closed = DB::table('hrs_prepay_cut')
            ->where('is_delete', 0)
            ->where('year', $year)
            ->where('dt_cut', '<', $date)
            ->orderBy('dt_cut')
            ->get();

        // Corte anterior al primero del año (normalmente el último del año pasado)
        $firstDtCut = $closed->isNotEmpty() ? $closed->first()->dt_cut : ($current->dt_cut ?? null);
        $prevDtCut = $firstDtCut
            ? DB::table('hrs_prepay_cut')
                ->where('is_delete', 0)
                ->where('dt_cut', '<', $firstDtCut)
                ->max('dt_cut')
            : null;

        $cuts = [];
        foreach ($closed as $c) {
            $cuts[] = $this->formatCut($c->num, $c->year, $this->nextDay($prevDtCut), $c->dt_cut);
            $prevDtCut = $c->dt_cut;
        }

        return [
            'current' => $current
                ? $this->formatCut($current->num, $current->year, $this->nextDay($prevDtCut), $current->dt_cut)
                : null,
            'cuts'    => $cuts,
        ];
    }

    private function formatCut($num, $year, $start, $end)
    {
        return [
            'num'        => (int) $num,
            'year'       => (int) $year,
            'start_date' => $start,
            'end_date'   => $end,
        ];
    }

    private function nextDay($date)
    {
        return $date ? Carbon::parse($date)->addDay()->toDateString() : null;
    }
}