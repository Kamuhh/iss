<?php
/**
 * Plantilla HTML para la generación del PDF del Resumen de Atención.
 *
 * Variables disponibles:
 * @var array $encounter
 * @var array $patient
 * @var array $doctor
 * @var array $clinic
 * @var array $diagnoses
 * @var array $orders
 * @var array $indications
 * @var array $prescriptions
 */

// Helpers para sanitizar la salida en HTML
function kc_pdf_esc_html($text) {
    return htmlspecialchars($text ?? '', ENT_QUOTES, 'UTF-8');
}

// Normalización de datos para la plantilla
$genderMap = [
    'male' => 'Masculino', 'm' => 'Masculino', 'h' => 'Masculino', '1' => 'Masculino',
    'female' => 'Femenino', 'f' => 'Femenino', 'mujer' => 'Femenino', '2' => 'Femenino',
    'other' => 'Otro', 'o' => 'Otro', '3' => 'Otro',
];
$rawGender = strtolower(trim((string) ($patient['gender'] ?? '')));
$genderEs = $genderMap[$rawGender] ?? (in_array($rawGender, ['masculino','femenino','otro']) ? ucfirst($rawGender) : '');

$dobOut = '';
if (!empty($patient['dob'])) {
    try {
        $dob = new DateTime($patient['dob']);
        $ref = !empty($encounter['encounter_date']) ? new DateTime($encounter['encounter_date']) : new DateTime();
        $age = $dob->diff($ref)->y;
        $dobOut = $dob->format('d/m/Y') . ' (' . $age . ' años)';
    } catch (Exception $e) {
        $dobOut = kc_pdf_esc_html($patient['dob']);
    }
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Resumen de Atención</title>
    <style>
        @page {
            margin: 25px;
        }
        body {
            font-family: 'Helvetica', 'Arial', sans-serif;
            font-size: 10pt;
            color: #333;
            line-height: 1.4;
        }
        .header, .footer {
            width: 100%;
            text-align: center;
            position: fixed;
        }
        .header {
            top: -20px;
            font-size: 8pt;
            color: #888;
        }
        .footer {
            bottom: 0;
            font-size: 8pt;
            color: #888;
        }
        .footer .page-number:before {
            content: "Página " counter(page);
        }
        h1 {
            text-align: center;
            font-size: 16pt;
            margin-bottom: 20px;
            border-bottom: 2px solid #007bff;
            padding-bottom: 10px;
            color: #007bff;
        }
        .card {
            border: 1px solid #ddd;
            border-radius: 5px;
            margin-bottom: 15px;
            page-break-inside: avoid;
        }
        .card-header {
            background-color: #f5f5f5;
            padding: 8px 12px;
            font-weight: bold;
            font-size: 11pt;
            border-bottom: 1px solid #ddd;
            border-radius: 5px 5px 0 0;
        }
        .card-body {
            padding: 12px;
        }
        .grid {
            display: table;
            width: 100%;
            border-spacing: 0;
        }
        .grid-row {
            display: table-row;
        }
        .grid-col {
            display: table-cell;
            padding: 4px 0;
        }
        .grid-col strong {
            display: inline-block;
            width: 150px;
        }
        ul {
            list-style: disc;
            padding-left: 20px;
            margin: 0;
        }
        li {
            margin-bottom: 5px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th, td {
            border: 1px solid #ddd;
            padding: 8px;
            text-align: left;
        }
        th {
            background-color: #f5f5f5;
        }
        .doctor-signature {
            margin-top: 50px;
            text-align: center;
        }
        .signature-line {
            border-top: 1px solid #333;
            width: 250px;
            margin: 0 auto;
            padding-top: 5px;
        }
        .signature-image {
            margin-bottom: 10px;
            height: 60px;
        }
        .signature-image img {
            max-height: 100%;
            max-width: 250px;
            width: auto;
            height: auto;
        }
    </style>
</head>
<body>

    <div class="header">
        Resumen de Atención Médica
    </div>

    <div class="footer">
        <div class="page-number"></div>
    </div>

    <h1>Resumen de Atención</h1>

    <div class="card">
        <div class="card-header">Detalles del Paciente</div>
        <div class="card-body grid">
            <div class="grid-row">
                <div class="grid-col"><strong>Nombre:</strong> <?php echo kc_pdf_esc_html($patient['name']); ?></div>
                <div class="grid-col"><strong>C.I.:</strong> <?php echo kc_pdf_esc_html($patient['dni']); ?></div>
            </div>
            <div class="grid-row">
                <div class="grid-col"><strong>Fecha de Nacimiento:</strong> <?php echo $dobOut; ?></div>
                <div class="grid-col"><strong>Género:</strong> <?php echo $genderEs; ?></div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">Detalles de la Consulta</div>
        <div class="card-body grid">
             <div class="grid-row">
                <div class="grid-col"><strong>Fecha:</strong> <?php echo kc_pdf_esc_html($encounter['encounter_date'] ?? $encounter['date']); ?></div>
                <div class="grid-col"><strong>Clínica:</strong> <?php echo kc_pdf_esc_html($clinic['name']); ?></div>
            </div>
             <div class="grid-row">
                <div class="grid-col" colspan="2"><strong>Doctor:</strong> <?php echo kc_pdf_esc_html($doctor['name']); ?></div>
            </div>
        </div>
    </div>

    <?php if (!empty($diagnoses)): ?>
    <div class="card">
        <div class="card-header">Diagnóstico(s)</div>
        <div class="card-body">
            <ul>
                <?php foreach ($diagnoses as $d): ?>
                    <li><?php echo kc_pdf_esc_html($d['title']); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!empty($indications)): ?>
    <div class="card">
        <div class="card-header">Indicaciones</div>
        <div class="card-body">
            <ul>
                <?php foreach ($indications as $i): ?>
                    <li><?php echo kc_pdf_esc_html($i['title']); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!empty($orders)): ?>
    <div class="card">
        <div class="card-header">Órdenes Clínicas</div>
        <div class="card-body">
            <ul>
                <?php foreach ($orders as $o): ?>
                    <li><?php echo kc_pdf_esc_html($o['title']); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!empty($prescriptions)): ?>
    <div class="card">
        <div class="card-header">Receta Médica</div>
        <div class="card-body">
            <table>
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Frecuencia</th>
                        <th>Duración</th>
                        <th>Indicación</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($prescriptions as $p): ?>
                        <tr>
                            <td><?php echo kc_pdf_esc_html($p['name']); ?></td>
                            <td><?php echo kc_pdf_esc_html($p['frequency']); ?></td>
                            <td><?php echo kc_pdf_esc_html($p['duration']); ?></td>
                            <td><?php echo kc_pdf_esc_html($p['instruction']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <div class="doctor-signature">
        <?php if (!empty($doctor['signature'])) { ?>
            <div style="display: inline-block; padding: 10px;">
                <img src="<?php echo esc_url($doctor['signature']); ?>" alt="signature" style="max-height: 80px;">
            </div>
        <?php } ?>
        <br><b><?php echo strtoupper(esc_html($doctor['name'])); ?></b><br>
        <?php echo esc_html($doctor['specialty']); ?><br>
        MPPS: <?php echo esc_html($doctor['mpps']); ?> &nbsp;-&nbsp; CM: <?php echo esc_html($doctor['cm']); ?><br>
        C.I. <?php echo esc_html($doctor['ci']); ?><br>
    </div>

</body>
</html>
