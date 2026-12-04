<?php
namespace App\STasks;

use App\Mail\rememberIncidentsMail;
use App\Mail\rememberVoboMail;
use App\Models\User;
use App\SUtils\SDateUtils;
use App\SUtils\SDateFormatUtils;
use App\Http\Controllers\PrepayrollReportController;
use Carbon\Carbon;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SRememberVobo
{
    private const TEST_EMAIL = 'cesar.orozco.swaplicado@gmail.com';

    /** true = todos los correos (VoBo e incidencias) se mandan a TEST_EMAIL */
    private const TEST_MODE = true;

    public static function rememberVobo()
    {
        $usersNotified = [];
        $config = \App\SUtils\SConfiguration::getConfigurations();
        $oToday = Carbon::today();
        $today = $oToday->toDateString();

        $weekId = DB::table('way_pay')->where('name', 'Semana')->value('id');
        $biWeekId = DB::table('way_pay')->where('name', 'Quincena')->value('id');

        $arrNumberWeek = SDateUtils::getNumberOfDate($today, $weekId);
        $arrNumberBiWeek = SDateUtils::getNumberOfDate($today, $biWeekId);

        $arrDatesWeek = SDateUtils::getDatesOfPayrollNumber($arrNumberWeek[0], $arrNumberWeek[1], $weekId);
        $arrDatesBiWeek = SDateUtils::getDatesOfPayrollNumber($arrNumberBiWeek[0], $arrNumberBiWeek[1], $biWeekId);

        // ---------------- Antes del cierre (preClose) ----------------
        if ($config->withNotificationToWeekVobo) {
            self::processPreClose($oToday, $config->notifyDaysToCloseWeekVobo, true,
                $arrNumberWeek, $arrDatesWeek, $config, $usersNotified);
        }

        if ($config->withNotificationToBiWeekVobo) {
            self::processPreClose($oToday, $config->notifyDaysToCloseBiWeekVobo, false,
                $arrNumberBiWeek, $arrDatesBiWeek, $config, $usersNotified);
        }

        // ---------------- Después del cierre (afterClose) ----------------
        if ($config->withNotificationToWeekVobo) {
            $arrDatesLastWeek = self::getLastPeriodDates(true, $arrNumberWeek, $weekId);
            if ($arrDatesLastWeek) {
                self::processAfterClose($oToday, true, $arrDatesLastWeek, $weekId,
                    $config->daysToNotifyAfterCloseWeekVobo, $config, $usersNotified);
            }
        }

        if ($config->withNotificationToBiWeekVobo) {
            $arrDatesLastBiWeek = self::getLastPeriodDates(false, $arrNumberBiWeek, $biWeekId);
            if ($arrDatesLastBiWeek) {
                self::processAfterClose($oToday, false, $arrDatesLastBiWeek, $biWeekId,
                    $config->daysToNotifyAfterCloseBiWeekVobo, $config, $usersNotified);
            }
        }
    }

    /**
     * Recordatorio "faltan X días para el cierre".
     */
    private static function processPreClose(Carbon $oToday, $notifyDays, bool $isWeek, array $arrNumber,
                                            array $arrDates, $config, array &$usersNotified)
    {
        $oEndDate = Carbon::parse($arrDates[1]);

        foreach ((array) $notifyDays as $days) {
            if (!$oToday->equalTo($oEndDate->copy()->subDays($days))) {
                continue;
            }

            $lUsers = self::getPendingVoboUsers($isWeek, $arrNumber[0], $arrNumber[1]);

            self::notifyUsers($lUsers, $isWeek ? 'semanal' : 'quincenal', 'preClose',
                $arrNumber[0], $days, $oEndDate, $arrDates, $config, $usersNotified);

            break; // solo un valor de la config puede coincidir con hoy
        }
    }

    /**
     * Recordatorio "falta tu VoBo, han transcurrido X días del cierre".
     */
    private static function processAfterClose(Carbon $oToday, bool $isWeek, array $arrDatesLast, $wayPayId,
                                              $daysInterval, $config, array &$usersNotified)
    {
        if (empty($daysInterval)) {
            return;
        }

        if (PrepayrollReportController::prepayrollIsClosed($arrDatesLast[0], $arrDatesLast[1], $wayPayId)) {
            return;
        }

        $oLastCut = Carbon::parse($arrDatesLast[1]);
        if ($oToday->lt($oLastCut)) {
            return;
        }

        $diffInDays = (int) $oLastCut->diffInDays($oToday);

        // Antes se enviaba también el mismo día del corte ("Han transcurrido 0 día").
        if ($diffInDays == 0 || $diffInDays % $daysInterval != 0) {
            return;
        }

        $numLast = SDateUtils::getNumberOfDate($arrDatesLast[1], $wayPayId);
        $lUsers = self::getPendingVoboUsers($isWeek, $numLast[0], $numLast[1]);

        self::notifyUsers($lUsers, $isWeek ? 'semanal' : 'quincenal', 'afterClose',
            $numLast[0], $diffInDays, $oLastCut, $arrDatesLast, $config, $usersNotified);
    }

    /**
     * Un solo recorrido por usuario: primero VoBo, luego incidencias.
     */
    private static function notifyUsers($lUsers, $wayPay, $type, $num, $days, Carbon $oEndDate,
                                        array $arrDates, $config, array &$usersNotified)
    {
        $sEndDate = $oEndDate->toDateString();
        $sDate = SDateFormatUtils::formatDate($sEndDate, 'ddd D-m-Y');
        $sDateToSubjectMail = SDateFormatUtils::formatDate($sEndDate, 'D-m-Y');

        foreach ($lUsers as $userId) {
            $oUser = User::find($userId);
            if (!$oUser) {
                continue;
            }

            // 1) Recordatorio de VoBo
            try {
                Mail::to(self::recipient($oUser->email))
                    ->send(new rememberVoboMail($wayPay, $sDate, $type, $num, $days, $sDateToSubjectMail));

                self::writeRememberVoboLog($oUser, $type, $wayPay, $num, $sDate, $days);
            } catch (\Throwable $th) {
                Log::channel('rememberVobo_log')
                    ->error('Error VoBo usuario ' . $oUser->id . ' (' . $oUser->email . '): ' . $th->getMessage());
                Log::error($th);
            }

            // 2) Recordatorio de incidencias (tiene su propio try/catch)
            self::sendIncidentReminder($usersNotified, $oUser, $arrDates[0], $arrDates[1]);
        }

        // 3) Usuarios extra que solo reciben incidencias
        self::processExtraUsersForIncidents($usersNotified, $arrDates[0], $arrDates[1],
            $config->extraIncidentsUsers ?? []);
    }

    private static function getPendingVoboUsers(bool $isWeek, $num, $year)
    {
        return DB::table('prepayroll_report_auth_controls as c')
            ->join('users as u', 'u.id', '=', 'c.user_vobo_id')
            ->where($isWeek ? 'c.is_week' : 'c.is_biweek', 1)
            ->where($isWeek ? 'c.num_week' : 'c.num_biweek', $num)
            ->where('c.year', $year)
            ->where('c.is_delete', 0)
            ->where('c.is_vobo', 0)
            ->where('c.is_rejected', 0)
            ->where('u.is_delete', 0)
            ->distinct()
            ->pluck('c.user_vobo_id');
    }

    /**
     * Fechas [inicio, fin] del periodo anterior al actual.
     */
    private static function getLastPeriodDates(bool $isWeek, array $arrNumber, $wayPayId)
    {
        if ($arrNumber[0] > 1) {
            return SDateUtils::getDatesOfPayrollNumber($arrNumber[0] - 1, $arrNumber[1], $wayPayId);
        }

        // Periodo #1: el anterior es el último corte del año pasado
        $prevYear = $arrNumber[1] - 1;

        $oLastCut = $isWeek
            ? DB::table('week_cut')->where('year', $prevYear)->orderByDesc('num')->first()
            : DB::table('hrs_prepay_cut')->where('year', $prevYear)->where('is_delete', 0)->orderByDesc('num')->first();

        if (!$oLastCut) {
            return null;
        }

        // Orden (num, year), igual que en el resto de las llamadas
        return SDateUtils::getDatesOfPayrollNumber($oLastCut->num, $oLastCut->year, $wayPayId);
    }

    private static function sendIncidentReminder(array &$usersNotified, User $user, $startDate, $endDate)
    {
        // Clave por usuario + periodo: un jefe con semanal y quincenal recibe ambos
        $key = $user->id . '|' . $startDate . '|' . $endDate;
        if (isset($usersNotified[$key])) {
            return;
        }

        try {
            $dashboard = self::getIncidentsDashboard($user, $startDate, $endDate);
            if (!$dashboard) {
                return;
            }

            $pending = $dashboard['pending_authorization']['total'];
            $payroll = $dashboard['payroll_period']['total'];

            if (($pending + $payroll) == 0) {
                return;
            }

            $employeeName = $user->name;
            if ($user->employee) {
                $fullName = trim(trim($user->employee->names ?? '') . ' ' . trim($user->employee->first_name ?? ''));
                if ($fullName !== '') {
                    $employeeName = $fullName;
                }
            }

            Mail::to(self::recipient($user->email))
                ->send(new rememberIncidentsMail($employeeName, $startDate, $endDate, $pending, $payroll));

            $usersNotified[$key] = true;

            Log::channel('rememberVobo_log')->info(
                'Incidencias -> usuario: ' . $user->name . ', email: ' . $user->email .
                ", periodo {$startDate} a {$endDate}, pendientes: {$pending}, en periodo: {$payroll}"
            );
        } catch (\Throwable $th) {
            Log::channel('rememberVobo_log')
                ->error('Error incidencias usuario ' . $user->id . ': ' . $th->getMessage());
            Log::error($th);
        }
    }

    private static function processExtraUsersForIncidents(array &$usersNotified, $startDate, $endDate, $extraUserIds = [])
    {
        if (!is_array($extraUserIds) || empty($extraUserIds)) {
            return;
        }

        foreach ($extraUserIds as $userId) {
            $oUser = User::find($userId);

            if (!$oUser || $oUser->is_delete) {
                continue;
            }

            self::sendIncidentReminder($usersNotified, $oUser, $startDate, $endDate);
        }
    }

    private static function getIncidentsDashboard(User $user, $startDate, $endDate)
    {
        try {
            $user->loadMissing('employee');

            if (!$user->employee || !$user->employee->external_id) {
                return null;
            }

            $config = \App\SUtils\SConfiguration::getConfigurations();
            $client = new GuzzleClient([
                'base_uri' => $config->urlPgh,
                'timeout'  => 30,
            ]);

            // Ojo: body JSON en un GET. Si PGH no lo lee, cambiar 'json' por 'query'.
            $response = $client->get('dashboard-summary', [
                'json' => [
                    'external_user_boss' => $user->employee->external_id,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                ],
            ]);

            $body = json_decode($response->getBody()->getContents(), true);

            if (($body['status'] ?? null) !== 'success') {
                return null;
            }

            return [
                'pending_authorization' => [
                    'incidents'   => $body['data']['pending_authorization']['incidents'] ?? 0,
                    'permissions' => $body['data']['pending_authorization']['permissions'] ?? 0,
                    'total'       => $body['data']['pending_authorization']['total'] ?? 0,
                ],
                'payroll_period' => [
                    'incidents'   => $body['data']['payroll_period']['incidents'] ?? 0,
                    'permissions' => $body['data']['payroll_period']['permissions'] ?? 0,
                    'total'       => $body['data']['payroll_period']['total'] ?? 0,
                ],
            ];
        } catch (\Throwable $e) {
            Log::error('Error consultando dashboard PGH: ' . $e->getMessage());
            return null;
        }
    }

    private static function recipient($email)
    {
        return self::TEST_MODE ? self::TEST_EMAIL : $email;
    }

    private static function writeRememberVoboLog(User $user, $type, $wayPay, $num, $sDate, $days)
    {
        $log = 'usuario: ' . $user->name . ', email: ' . $user->email;

        if ($type === 'preClose') {
            $log .= ', La prenómina ' . $wayPay . ' #' . $num .
                ' cierra el ' . $sDate .
                '. Quedan ' . $days . ($days > 1 ? ' días' : ' día') .
                ' para el cierre.';
        } else {
            $log .= ', Falta tu VoBo de la prenómina ' . $wayPay . ' #' . $num .
                ' que cerró el ' . $sDate .
                '. Han transcurrido ' . $days . ($days > 1 ? ' días' : ' día') .
                ' del cierre.';
        }

        Log::channel('rememberVobo_log')->info($log);
    }
}