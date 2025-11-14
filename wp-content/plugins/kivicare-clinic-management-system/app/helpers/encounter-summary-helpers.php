<?php
/**
 * Encounter Summary Helpers
 * -----------------------------------------
 * Funciones utilitarias para armar el resumen:
 * - Diagnósticos  (problem)
 * - Órdenes       (observation / clinical_observations)
 * - Indicaciones  (note / notes)
 * - Recetas       (JSON en la tabla de encuentros)
 *
 * Robusto a instalaciones con tablas legacy y sin columna `status`.
 */

if (!function_exists('kc__db_table_exists')) {
    function kc__db_table_exists($table) {
        global $wpdb;
        $like = $wpdb->esc_like($table);
        return (bool) $wpdb->get_var( $wpdb->prepare("SHOW TABLES LIKE %s", $like) );
    }
}

if (!function_exists('kc__db_columns')) {
    function kc__db_columns($table) {
        global $wpdb;
        $cols = $wpdb->get_col("SHOW COLUMNS FROM {$table}", 0);
        return is_array($cols) ? $cols : [];
    }
}

/* =========================
 * Entidades base por ID
 * ========================= */
if (!function_exists('kc_get_encounter_by_id')) {
    function kc_get_encounter_by_id($id){
        global $wpdb;
        $table = $wpdb->prefix . 'kc_patient_encounters';
        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", (int)$id),
            ARRAY_A
        );
        return $row ?: [];
    }
}

/* ============================================================ 
 * NUEVO: resolver C.I. (dni) desde varias claves/meta/fallback
 * ============================================================ */
if (!function_exists('kc_get_patient_document')) {
    function kc_get_patient_document($user_id) {
        $user_id = (int)$user_id;

        // 1) Intentar desde basic_data (JSON)
        $basic = json_decode(get_user_meta($user_id, 'basic_data', true), true);
        $candidates = [];
        if (is_array($basic)) {
            $candidates[] = $basic['dni']      ?? null;
            $candidates[] = $basic['ci']       ?? null;
            $candidates[] = $basic['cedula']   ?? null;
            $candidates[] = $basic['document'] ?? null;
        }

        // 2) Metadatos sueltos
        $candidates[] = get_user_meta($user_id, 'dni', true);
        $candidates[] = get_user_meta($user_id, 'ci', true);
        $candidates[] = get_user_meta($user_id, 'cedula', true);
        $candidates[] = get_user_meta($user_id, 'document', true);

        foreach ($candidates as $v) {
            $v = is_string($v) ? trim($v) : '';
            if ($v !== '') return $v;
        }

        // 3) Fallback final: user_login (opcional)
        $u = get_userdata($user_id);
        if ($u && !empty($u->user_login)) {
            return (string)$u->user_login;
        }
        return '';
    }
}

if (!function_exists('kc_get_patient_by_id')) {
    function kc_get_patient_by_id($id){
        $id   = (int)$id;
        $user = get_userdata($id);
        if(!$user){ return []; }

        $basic = json_decode(get_user_meta($id, 'basic_data', true), true) ?: [];

        // C.I. resuelta con helper (dni/ci/cedula/document -> meta suelto -> user_login)
        $dni = kc_get_patient_document($id);

        return [
            'id'     => $id,
            'name'   => $user->display_name,
            'email'  => $user->user_email,
            'gender' => $basic['gender'] ?? '',
            'dob'    => $basic['dob'] ?? '',
            'dni'    => $dni,
        ];
    }
}

if (!function_exists('kc_get_doctor_by_id')) {
    function kc_get_doctor_by_id($id){
        // Para nuestro caso, estructura igual que paciente (display_name, email, basic_data)
        return kc_get_patient_by_id($id);
    }
}

if (!function_exists('kc_get_clinic_by_id')) {
    function kc_get_clinic_by_id($id){
        global $wpdb;
        $table = $wpdb->prefix . 'kc_clinics';
        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", (int)$id),
            ARRAY_A
        );
        return $row ?: [];
    }
}

/* ============================================ 
 * Lector genérico de medical history / problems
 * ============================================ */
if (!function_exists('kc__get_encounter_items')) {
    /**
     * Devuelve filas normalizadas ["title"=>..., "note"=>...]
     * Buscando en kc_medical_history (si existe) y, si no, en kc_medical_problems (legacy).
     * @param int   $encounter_id
     * @param array $types lista de tipos a incluir (e.g. ['observation','clinical_observations'])
     * @return array
     */
    function kc__get_encounter_items($encounter_id, array $types){
        global $wpdb;

        $tbl_history  = $wpdb->prefix . 'kc_medical_history';
        $tbl_problems = $wpdb->prefix . 'kc_medical_problems';

        $table = kc__db_table_exists($tbl_history) ? $tbl_history : $tbl_problems;

        $cols      = kc__db_columns($table);
        $hasStatus = in_array('status', $cols, true);
        $hasNote   = in_array('note',   $cols, true);

        if (empty($types)) { $types = ['observation', 'clinical_observations']; }

        // SELECT dinámico
        $select = 'title';
        if ($hasNote) { $select .= ', note'; }

        // placeholders para el IN(...)
        $ph = implode(',', array_fill(0, count($types), '%s'));

        $where = "encounter_id = %d AND type IN ($ph)";
        if ($hasStatus) {
            $where .= " AND (status = 1 OR status = '1' OR status = 'Active' OR status IS NULL)";
        }

        $sql     = "SELECT {$select} FROM {$table} WHERE {$where} ORDER BY id ASC";
        $params  = array_merge([(int)$encounter_id], $types);
        $prepared = call_user_func_array([$wpdb,'prepare'], array_merge([$sql], $params));

        $rows = $wpdb->get_results($prepared, ARRAY_A) ?: [];

        // Normalizar
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'title' => (string)($r['title'] ?? ''),
                'note'  => $hasNote ? (string)($r['note'] ?? '') : '',
            ];
        }
        return $out;
    }
}

/* =========================
 * Wrappers semánticos
 * ========================= */
if (!function_exists('kc_get_encounter_problems')) {
    // Diagnósticos (en tu BD están como type='problem')
    function kc_get_encounter_problems($encounter_id){
        return kc__get_encounter_items((int)$encounter_id, ['problem','clinical_problems']);
    }
}

if (!function_exists('kc_get_encounter_orders')) {
    // ÓRDENES CLÍNICAS = Observations
    function kc_get_encounter_orders($encounter_id){
        $list = kc__get_encounter_items((int)$encounter_id, ['observation','clinical_observations']);

        // Fallback a la columna antigua del encuentro si no hay filas
        if (empty($list)) {
            $enc = kc_get_encounter_by_id($encounter_id);
            $legacy = $enc['observations'] ?? $enc['observation'] ?? ($enc['clinical_observations'] ?? '');
            if (!empty($legacy)) {
                $list = [[ 'title' => (string)$legacy, 'note' => '' ]];
            }
        }
        return $list;
    }
}

if (!function_exists('kc_get_encounter_indications')) {
    // INDICACIONES = Notes
    function kc_get_encounter_indications($encounter_id){
        $list = kc__get_encounter_items((int)$encounter_id, ['note','notes']);

        // Fallback a la columna antigua del encuentro si no hay filas
        if (empty($list)) {
            $enc = kc_get_encounter_by_id($encounter_id);
            $legacy = $enc['notes'] ?? $enc['note'] ?? '';
            if (!empty($legacy)) {
                $list = [[ 'title' => (string)$legacy, 'note' => '' ]];
            }
        }
        return $list;
    }
}

/* =============
 * Prescripciones
 * =============
 */
if (!function_exists('kc_get_encounter_prescriptions')) {
    function kc_get_encounter_prescriptions($encounter_id){
        $encounter_id = (int)$encounter_id;
        $out = [];

        // 1) JSON en la fila del encuentro (campo 'prescription')
        $enc = kc_get_encounter_by_id($encounter_id);
        if (!empty($enc['prescription'])) {
            $decoded = json_decode($enc['prescription'], true);
            if (is_array($decoded)) {
                foreach ($decoded as $p) {
                    $name = trim((string)($p['name'] ?? $p['medicine'] ?? $p['medicine_name'] ?? ''));
                    $freq = trim((string)($p['frequency'] ?? $p['dose_frequency'] ?? $p['dosage'] ?? ''));
                    $dur  = trim((string)($p['duration'] ?? $p['days'] ?? $p['period'] ?? ''));
                    $inst = trim((string)($p['instruction'] ?? $p['instructions'] ?? $p['indicacion'] ?? $p['indicaciones'] ?? $p['note'] ?? $p['notes'] ?? ''));
                    if ($name !== '' || $freq !== '' || $dur !== '' || $inst !== '') {
                        $out[] = ['name' => $name, 'frequency' => $freq, 'duration' => $dur, 'instruction' => $inst];
                    }
                }
            }
        }

        if (!empty($out)) {
            return $out;
        }

        // 2) Fallback a tablas típicas de recetas
        global $wpdb;
        $prefix = $wpdb->prefix;

        $tryTables = [
            $prefix . 'kc_prescription_medicine',
            $prefix . 'kc_prescription_medicines',
            $prefix . 'kc_prescriptions',
            $prefix . 'kc_prescription',
        ];

        // posibles nombres de columnas
        $idCols    = ['encounter_id','patient_encounter_id','appointment_id','visit_id'];
        $nameCols  = ['name','medicine','medicine_name','title'];
        $freqCols  = ['frequency','dose_frequency','dosage','dose'];
        $durCols   = ['duration','days','period'];
        $instCols  = ['instruction','instructions','indicacion','indicaciones','note','notes'];

        foreach ($tryTables as $tbl) {
            if (!kc__db_table_exists($tbl)) { continue; }

            $cols = kc__db_columns($tbl);
            if (empty($cols)) { continue; }

            // columna del encuentro
            $encCol = '';
            foreach ($idCols as $c) { if (in_array($c, $cols, true)) { $encCol = $c; break; } }
            if ($encCol === '') { continue; }

            // columnas de datos
            $selName = '';
            foreach ($nameCols as $c) { if (in_array($c, $cols, true)) { $selName = $c; break; } }
            $selFreq = '';
            foreach ($freqCols as $c) { if (in_array($c, $cols, true)) { $selFreq = $c; break; } }
            $selDur  = '';
            foreach ($durCols as $c) { if (in_array($c, $cols, true)) { $selDur  = $c; break; } }
            $selInst = '';
            foreach ($instCols as $c) { if (in_array($c, $cols, true)) { $selInst = $c; break; } }

            $selectParts = [];
            if ($selName) { $selectParts[] = $selName; }
            if ($selFreq) { $selectParts[] = $selFreq; }
            if ($selDur)  { $selectParts[] = $selDur;  }
            if ($selInst) { $selectParts[] = $selInst; }
            if (empty($selectParts)) { continue; }

            $sql  = "SELECT " . implode(',', $selectParts) . " FROM {$tbl} WHERE {$encCol} = %d ORDER BY id ASC";
            $rows = $wpdb->get_results($wpdb->prepare($sql, $encounter_id), ARRAY_A) ?: [];

            foreach ($rows as $r) {
                $out[] = [
                    'name'        => $selName && isset($r[$selName]) ? (string)$r[$selName] : '',
                    'frequency'   => $selFreq && isset($r[$selFreq]) ? (string)$r[$selFreq] : '',
                    'duration'    => $selDur  && isset($r[$selDur])  ? (string)$r[$selDur]  : '',
                    'instruction' => $selInst && isset($r[$selInst]) ? (string)$r[$selInst] : '',
                ];
            }

            if (!empty($out)) {
                break; // ya encontramos recetas en esta tabla
            }
        }

        return $out;
    }
}


/* =================================
 * Texto plano para enviar por email
 * ================================= */
if (!function_exists('kc_build_encounter_summary_text')) {
    function kc_build_encounter_summary_text($encounter_id){
        $e = kc_get_encounter_by_id($encounter_id);
        $p = kc_get_patient_by_id($e['patient_id'] ?? 0);
        $lines = [];
        $lines[] = 'Resumen de atención';
        $lines[] = 'Paciente: ' . ($p['name'] ?? '');
        $lines[] = 'Fecha: ' . ($e['encounter_date'] ?? $e['date'] ?? '');

        $diagnoses = kc_get_encounter_problems($encounter_id);
        if ($diagnoses) {
            $lines[] = 'Diagnósticos:';
            foreach ($diagnoses as $d) { $lines[] = '- ' . ($d['title'] ?? ''); }
        }

        $indications = kc_get_encounter_indications($encounter_id);
        if ($indications) {
            $lines[] = 'Indicaciones:';
            foreach ($indications as $i) { $lines[] = '- ' . ($i['title'] ?? ''); }
        }

        $orders = kc_get_encounter_orders($encounter_id);
        if ($orders) {
            $lines[] = 'Órdenes clínicas:';
            foreach ($orders as $o) {
                $line = '- ' . ($o['title'] ?? '');
                if (!empty($o['note'])) { $line .= ' — ' . $o['note']; }
                $lines[] = $line;
            }
        }

        $prescriptions = kc_get_encounter_prescriptions($encounter_id);
        if ($prescriptions) {
            $lines[] = 'Receta:';
            foreach ($prescriptions as $pr) {
                $lines[] = '- ' . trim(($pr['name'] ?? '') . ' ' . ($pr['frequency'] ?? '') . ' ' . ($pr['duration'] ?? ''));
            }
        }
        return implode("\n", $lines);
    }
}

/* ========================== 
 * HTML del modal (si lo usas) 
 * ========================== */
if (!function_exists('kc_render_encounter_summary_html')) {
    function kc_render_encounter_summary_html($encounter_id){
        $encounter     = kc_get_encounter_by_id($encounter_id);
        $patient       = kc_get_patient_by_id($encounter['patient_id'] ?? 0);
        $doctor        = kc_get_doctor_by_id($encounter['doctor_id'] ?? 0);
        $clinic        = kc_get_clinic_by_id($encounter['clinic_id'] ?? 0);
        $diagnoses     = kc_get_encounter_problems($encounter_id);
        $orders        = kc_get_encounter_orders($encounter_id);       // ÓRDENES CLÍNICAS
        $indications   = kc_get_encounter_indications($encounter_id);  // INDICACIONES
        $prescriptions = kc_get_encounter_prescriptions($encounter_id);

        ob_start();
        $base = defined('KIVI_CARE_DIR') ? KIVI_CARE_DIR : plugin_dir_path(__FILE__);
        include trailingslashit($base) . 'templates/encounter-summary-modal.php';
        return ob_get_clean();
    }
}

// Nueva función para obtener todos los datos del resumen en un array
if (!function_exists('kc_get_encounter_summary_data')) {
    function kc_get_encounter_summary_data($encounter_id) {
        $encounter_id = (int)$encounter_id;

        $encounter     = kc_get_encounter_by_id($encounter_id);
        $patient       = kc_get_patient_by_id($encounter['patient_id'] ?? 0);
        $doctor        = kc_get_doctor_by_id($encounter['doctor_id'] ?? 0);
        $clinic        = kc_get_clinic_by_id($encounter['clinic_id'] ?? 0);
        $diagnoses     = kc_get_encounter_problems($encounter_id);
        $orders        = kc_get_encounter_orders($encounter_id);
        $indications   = kc_get_encounter_indications($encounter_id);
        $prescriptions = kc_get_encounter_prescriptions($encounter_id);

        // Procesamiento adicional para el doctor
        $doctor_id = intval($doctor['id'] ?? 0);
        $doc_meta = json_decode(get_user_meta($doctor_id, 'basic_data', true), true) ?: [];

        // Obtener especialidad
        $doc_specialty = '';
        if (!empty($doc_meta['specialties']) && is_array($doc_meta['specialties'])) {
            $firstSpec = $doc_meta['specialties'][0];
            if (is_array($firstSpec) && !empty($firstSpec['label'])) {
                $doc_specialty = (string) $firstSpec['label'];
            } elseif (is_string($firstSpec)) {
                $doc_specialty = $firstSpec;
            }
        } elseif (!empty($doc_meta['specialization'])) {
            $doc_specialty = $doc_meta['specialization'];
        } elseif (!empty($doc_meta['speciality'])) {
            $doc_specialty = $doc_meta['speciality'];
        }

        // --- NUEVA LÓGICA PARA MPPS y CM ---
        $mpps = '';
        $cm = '';
        if ($doctor_id > 0) {
            $customFieldDataModel = new \App\models\KCCustomFieldData();
            $module_type = 'doctor_module'; // Hipótesis: este es el module_type para doctores

            // Obtener MPPS (field_id = 1)
            $mpps = $customFieldDataModel->get_var(
                [
                    'module_type' => $module_type,
                    'module_id'   => $doctor_id,
                    'field_id'    => 1 // ID para MPPS
                ],
                'fields_data'
            );

            // Obtener CM (field_id = 2)
            $cm = $customFieldDataModel->get_var(
                [
                    'module_type' => $module_type,
                    'module_id'   => $doctor_id,
                    'field_id'    => 2 // ID para CM
                ],
                'fields_data'
            );
        }
        // --- FIN NUEVA LÓGICA ---

        $doc_ci = (string) get_user_meta($doctor_id, 'nickname', true);

        // Lógica de la firma: obtener la URL directamente
        $signature_id = get_user_meta($doctor_id, 'doctor_signature', true);
        $signature_url = '';
        if (!empty($signature_id)) {
            if (is_numeric($signature_id)) {
                $signature_url = wp_get_attachment_url((int)$signature_id);
            } elseif (filter_var($signature_id, FILTER_VALIDATE_URL)) {
                $signature_url = $signature_id;
            }
        }

        // Asignar todo al array del doctor
        $doctor['specialty'] = $doc_specialty;
        $doctor['mpps'] = $mpps;
        $doctor['cm'] = $cm;
        $doctor['ci'] = $doc_ci;
        $doctor['signature'] = $signature_url;

        return [
            'encounter'     => $encounter,
            'patient'       => $patient,
            'doctor'        => $doctor,
            'clinic'        => $clinic,
            'diagnoses'     => $diagnoses,
            'orders'        => $orders,
            'indications'   => $indications,
            'prescriptions' => $prescriptions,
        ];
    }
}

use Dompdf\Dompdf;
use Dompdf\Options;

if (!function_exists('kc_generate_encounter_pdf')) {
    function kc_generate_encounter_pdf($encounter_id) {
        // 1. Obtener los datos
        $data = kc_get_encounter_summary_data($encounter_id);
        if (empty($data['encounter'])) {
            wp_die('No se encontraron datos para este encuentro.');
        }

        // Extraer variables para que estén disponibles en la plantilla
        extract($data);

        // 2. Renderizar la plantilla HTML en una variable
        ob_start();
        $template_path = KIVI_CARE_DIR . 'templates/encounter-summary-pdf.php';
        if (file_exists($template_path)) {
            include $template_path;
        } else {
            wp_die('No se encontró la plantilla del PDF.');
        }
        $html = ob_get_clean();

        try {
            // 3. Configurar y usar Dompdf
            $options = new Options();
            $options->set('isHtml5ParserEnabled', true);
            $options->set('isRemoteEnabled', true); // Para imágenes externas si las hubiera
            $options->set('defaultFont', 'Helvetica');

            $dompdf = new Dompdf($options);
            $dompdf->loadHtml($html);
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();

            // 4. Enviar el PDF al navegador
            $patient_name = sanitize_title($patient['name'] ?? 'paciente');
            $filename = "Resumen-Atencion-{$encounter_id}-{$patient_name}.pdf";
            $dompdf->stream($filename, ["Attachment" => false]); // false para mostrar en navegador, true para descargar
            exit;

        } catch (Exception $e) {
            wp_die('Error al generar el PDF: ' . $e->getMessage());
        }
    }
}