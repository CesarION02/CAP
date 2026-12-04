<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Contracts\Queue\ShouldQueue;

class rememberIncidentsMail extends Mailable
{
    use Queueable, SerializesModels;

    public $employeeName;
    public $startDate;
    public $endDate;
    public $pendingIncidents;
    public $pendingPayroll;

    /**
     * Create a new message instance.
     *
     * @return void
     */

    public function __construct($employeeName,$startDate,$endDate,$pendingIncidents,$pendingPayroll) {
        $this->employeeName = $employeeName;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->pendingIncidents = $pendingIncidents;
        $this->pendingPayroll = $pendingPayroll;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        return $this->from('cap@aeth.mx')
            ->subject('[CAP] Tienes incidencias pendientes por revisar')
            ->view('mails.rememberIncidents')
            ->with([
                'employeeName' => $this->employeeName,
                'startDate' => $this->startDate,
                'endDate' => $this->endDate,
                'pendingIncidents' => $this->pendingIncidents,
                'pendingPayroll' => $this->pendingPayroll,
            ]);
    }
}