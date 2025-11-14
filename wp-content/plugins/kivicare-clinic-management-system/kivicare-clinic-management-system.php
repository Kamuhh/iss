<?php
/**
 * Plugin Name: KiviCare - Clinic & Patient Management System (EHR)
 * Plugin URI: https://iqonic.design
 * Description: KiviCare is an impressive clinic and patient management plugin (EHR).
 * Version:3.6.13
 * Author: iqonic
 * Text Domain: kc-lang
 * Domain Path: /languages
 * Author URI: http://iqonic.design/
 **/
use App\baseClasses\KCActivate;
use App\baseClasses\KCDeactivate;
defined( 'ABSPATH' ) or die( 'Something went wrong' );

// Require once the Composer Autoload
if ( file_exists( dirname( __FILE__ ) . '/vendor/autoload.php' ) ) {
	require_once dirname( __FILE__ ) . '/vendor/autoload.php';
} else {
	die( 'Something went wrong' );
}

if (!defined('KIVI_CARE_DIR'))
{
	define('KIVI_CARE_DIR', plugin_dir_path(__FILE__));
}

if (!defined('KIVI_CARE_DIR_URI'))
{
	define('KIVI_CARE_DIR_URI', plugin_dir_url(__FILE__));
}

if (!defined('KIVI_CARE_BASE_NAME'))
{
    define('KIVI_CARE_BASE_NAME', plugin_basename(__FILE__));
}

if (!defined('KIVI_CARE_NAMESPACE'))
{
	define('KIVI_CARE_NAMESPACE', "kivi-care");
}

if (!defined('KIVI_CARE_PREFIX'))
{
	define('KIVI_CARE_PREFIX', "kiviCare_");
}

if (!defined('KIVI_CARE_VERSION'))
{
    define('KIVI_CARE_VERSION', "3.6.13");
}

/**
 * The code that runs during plugin activation
 */
register_activation_hook( __FILE__, [ KCActivate::class, 'activate'] );

/**
 * The code that runs during plugin deactivation
 */
register_deactivation_hook( __FILE__, [KCDeactivate::class, 'deActivate'] );

( new KCActivate )->init();

( new KCDeactivate() );

// --- INICIO DE LOG GLOBAL DE DEPURACIÓN AJAX ---
add_action('wp_ajax_nopriv_test_ajax_log', function() {
    error_log('AJAX NOPRIV: Petición AJAX recibida (test_ajax_log).');
    wp_die();
});
add_action('wp_ajax_test_ajax_log', function() {
    error_log('AJAX PRIV: Petición AJAX recibida (test_ajax_log).');
    wp_die();
});
add_action('wp_ajax_nopriv_kc_test_log', function() {
    error_log('AJAX NOPRIV: Petición AJAX recibida (kc_test_log).');
    wp_die();
});
add_action('wp_ajax_kc_test_log', function() {
    error_log('AJAX PRIV: Petición AJAX recibida (kc_test_log).');
    wp_die();
});
// --- FIN DE LOG GLOBAL DE DEPURACIÓN AJAX ---

do_action('kivicare_activate_init');

// =================================================================
// === INICIO: CÓDIGO PARA RESUMEN DE ATENCIÓN MODAL ===
// =================================================================

// Incluir las funciones auxiliares para obtener los datos del resumen
require_once KIVI_CARE_DIR . 'app/helpers/encounter-summary-helpers.php';

// Función para encolar los scripts y estilos de la modal
function kc_enqueue_summary_modal_assets() {
    $js_path = KIVI_CARE_DIR . 'assets/js/encounter-summary.js';
    $css_path = KIVI_CARE_DIR . 'assets/css/encounter-summary.css';

    if (file_exists($js_path)) {
        wp_enqueue_script(
            'kc-encounter-summary',
            KIVI_CARE_DIR_URI . 'assets/js/encounter-summary.js',
            [],
            filemtime($js_path),
            true
        );

        // Pasar variables de PHP a JavaScript
        wp_localize_script('kc-encounter-summary', 'kcGlobals', [
            'apiBase' => rest_get_url_prefix(),
            'nonce'   => wp_create_nonce('wp_rest'),
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'debug'   => defined('WP_DEBUG') && WP_DEBUG,
        ]);
    }

    if (file_exists($css_path)) {
        wp_enqueue_style(
            'kc-encounter-summary',
            KIVI_CARE_DIR_URI . 'assets/css/encounter-summary.css',
            [],
            filemtime($css_path)
        );
    }
}

// Encolar en el área de administración y en el frontend para usuarios logueados
add_action('admin_enqueue_scripts', 'kc_enqueue_summary_modal_assets', 999);
add_action('wp_enqueue_scripts', function() {
    if (is_user_logged_in()) {
        kc_enqueue_summary_modal_assets();
    }
}, 999);


// Manejador AJAX para obtener el HTML del resumen de la modal
add_action('wp_ajax_kc_encounter_summary', function () {
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'No autorizado'], 401);
    }

    $user = wp_get_current_user();
    
    // Check for specific roles that should have access
    $user_roles = (array) $user->roles;
    $is_admin = in_array('administrator', $user_roles, true);
    $is_doctor = in_array(KIVI_CARE_PREFIX . 'doctor', $user_roles, true);
    $is_receptionist = in_array(KIVI_CARE_PREFIX . 'receptionist', $user_roles, true);
    $is_clinic_admin = in_array(KIVI_CARE_PREFIX . 'clinic_admin', $user_roles, true);
    
    // Check capability first, but also allow specific roles
    $has_capability = user_can($user, KIVI_CARE_PREFIX . 'view_encounter_summary');
    $has_role_access = $is_admin || $is_doctor || $is_receptionist || $is_clinic_admin;
    
    $can = $has_capability || $has_role_access;

    if (!$can) {
        wp_send_json_error(['message' => 'Permisos insuficientes'], 403);
    }

    $encounter_id = isset($_REQUEST['encounter_id']) ? intval($_REQUEST['encounter_id']) : 0;
    if ($encounter_id <= 0) {
        wp_send_json_error(['message' => 'encounter_id inválido'], 400);
    }

    // Usar la función de renderizado del helper
    if (function_exists('kc_render_encounter_summary_html')) {
        $html = kc_render_encounter_summary_html($encounter_id);
        wp_send_json_success(['html' => $html]);
    } else {
        wp_send_json_error(['message' => 'La función de renderizado no está disponible.'], 500);
    }
});

// NUEVO: Manejador AJAX para obtener los DATOS (JSON) del resumen
add_action('wp_ajax_kc_get_summary_data', function () {
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'No autorizado'], 401);
    }

    $user = wp_get_current_user();
    
    // Reutilizar la misma lógica de permisos
    $user_roles = (array) $user->roles;
    $is_admin = in_array('administrator', $user_roles, true);
    $is_doctor = in_array(KIVI_CARE_PREFIX . 'doctor', $user_roles, true);
    $is_receptionist = in_array(KIVI_CARE_PREFIX . 'receptionist', $user_roles, true);
    $is_clinic_admin = in_array(KIVI_CARE_PREFIX . 'clinic_admin', $user_roles, true);
    
    $has_capability = user_can($user, KIVI_CARE_PREFIX . 'view_encounter_summary');
    $has_role_access = $is_admin || $is_doctor || $is_receptionist || $is_clinic_admin;
    
    if (!$has_capability && !$has_role_access) {
        wp_send_json_error(['message' => 'Permisos insuficientes'], 403);
    }

    $encounter_id = isset($_REQUEST['encounter_id']) ? intval($_REQUEST['encounter_id']) : 0;
    if ($encounter_id <= 0) {
        wp_send_json_error(['message' => 'encounter_id inválido'], 400);
    }

    // Usar la nueva función que devuelve un array/JSON
    if (function_exists('kc_get_encounter_summary_data')) {
        $data = kc_get_encounter_summary_data($encounter_id);
        wp_send_json_success($data);
    } else {
        wp_send_json_error(['message' => 'La función de datos no está disponible.'], 500);
    }
});

// Manejador AJAX para generar y mostrar el PDF
add_action('wp_ajax_kc_generate_summary_pdf', function () {
    if (!is_user_logged_in()) {
        echo 'No autorizado';
        wp_die();
    }

    // Se podrían añadir más validaciones de permisos aquí si es necesario

    $encounter_id = isset($_REQUEST['encounter_id']) ? intval($_REQUEST['encounter_id']) : 0;
    if ($encounter_id <= 0) {
        wp_die('encounter_id inválido');
    }

    if (function_exists('kc_generate_encounter_pdf')) {
        kc_generate_encounter_pdf($encounter_id);
    } else {
        wp_die('La función de generación de PDF no está disponible.');
    }
});

// =================================================================
// === FIN: CÓDIGO PARA RESUMEN DE ATENCIÓN MODAL ===
// =================================================================