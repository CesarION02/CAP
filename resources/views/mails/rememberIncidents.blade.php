<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
</head>
<body>

<h2>Hola {{ $employeeName }}.</h2>

<p>
Se detectaron incidencias pendientes de revisión dentro del sistema.
</p>

<table border="1" cellpadding="8" cellspacing="0">
    <tr>
        <td><b>Periodo</b></td>
        <td>{{ $startDate }} al {{ $endDate }}</td>
    </tr>

    <tr>
        <td><b>Incidencias pendientes</b></td>
        <td>{{ $pendingIncidents }}</td>
    </tr>

    <tr>
        <td><b>Incidencias que afectan la nómina actual</b></td>
        <td>{{ $pendingPayroll }}</td>
    </tr>
</table>

@if($pendingPayroll > 0)
    <p>
        Existen incidencias pendientes que impactan la nómina actual.
        Se recomienda revisarlas y autorizarlas lo antes posible.
    </p>
@endif

<div style="border:1px solid gray;width:100%;margin-top:20px"></div>

<p style="font-size:75%">
Favor de no responder este correo.<br>
CAP © Software Aplicado SA de CV
</p>

</body>
</html>