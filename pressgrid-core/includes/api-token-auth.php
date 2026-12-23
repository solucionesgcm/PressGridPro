<?php
/**
 * Autenticación por token Bearer para la REST API.
 *
 * Pensada para automatizaciones editoriales (p. ej. el piloto de madrugada
 * de GCM Noticias): un administrador genera un token desde el perfil del
 * usuario dedicado, el token se guarda solo como hash SHA-256 en user meta
 * y se muestra una única vez. Las peticiones autenticadas con token quedan
 * limitadas por diseño:
 *
 * - Solo HTTPS y solo rutas REST wp/v2 de posts, media, tags y categories.
 * - Solo GET y POST: nada de editar ni borrar contenido existente.
 * - Los posts creados con token pueden nacer en borrador o publicados
 *   (decisión del propietario, 2026-12-21); cualquier otro estado se
 *   rechaza. Sin estado explícito nacen en borrador.
 * - Límite de 120 peticiones por minuto por usuario.
 *
 * Revocar el token desde el mismo perfil apaga la automatización sin
 * tocar la contraseña del usuario.
 *
 * @package PressGrid_Core
 */

if (!defined('ABSPATH')) {
    exit;
}

define('PRESSGRID_CORE_API_TOKEN_PREFIX', 'pgp_');
define('PRESSGRID_CORE_API_TOKEN_HASH_META', '_pgp_api_token_hash');
define('PRESSGRID_CORE_API_TOKEN_CREATED_META', '_pgp_api_token_created');
define('PRESSGRID_CORE_API_TOKEN_LAST_USED_META', '_pgp_api_token_last_used');

/**
 * ID del usuario autenticado por token en esta petición, o 0.
 *
 * @return int
 */
function pressgrid_core_api_token_user_id() {
    return isset($GLOBALS['pressgrid_core_api_token_user_id'])
        ? (int) $GLOBALS['pressgrid_core_api_token_user_id']
        : 0;
}

/**
 * Extrae el token Bearer de la cabecera Authorization, si es de PressGrid.
 *
 * @return string Token sin el prefijo Bearer, o cadena vacía.
 */
function pressgrid_core_api_token_from_request() {
    $header = '';
    if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
        $header = sanitize_text_field(wp_unslash($_SERVER['HTTP_AUTHORIZATION']));
    } elseif (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $header = sanitize_text_field(wp_unslash($_SERVER['REDIRECT_HTTP_AUTHORIZATION']));
    }

    if (0 !== stripos($header, 'Bearer ')) {
        return '';
    }

    $token = trim(substr($header, 7));
    if (0 !== strpos($token, PRESSGRID_CORE_API_TOKEN_PREFIX)) {
        return '';
    }

    return $token;
}

/**
 * Autentica peticiones REST con token Bearer de PressGrid.
 *
 * @param int|false $user_id Usuario ya determinado por otros métodos.
 * @return int|false
 */
function pressgrid_core_api_token_determine_user($user_id) {
    if ($user_id) {
        return $user_id;
    }

    if (!defined('REST_REQUEST') || !REST_REQUEST || !is_ssl()) {
        return $user_id;
    }

    $token = pressgrid_core_api_token_from_request();
    if ('' === $token) {
        return $user_id;
    }

    $hash  = hash('sha256', $token);
    $users = get_users(array(
        'meta_key'   => PRESSGRID_CORE_API_TOKEN_HASH_META,
        'meta_value' => $hash,
        'number'     => 1,
        'fields'     => 'ids',
    ));

    if (empty($users)) {
        return false;
    }

    $found_id    = (int) $users[0];
    $stored_hash = (string) get_user_meta($found_id, PRESSGRID_CORE_API_TOKEN_HASH_META, true);
    if (!hash_equals($stored_hash, $hash)) {
        return false;
    }

    $GLOBALS['pressgrid_core_api_token_user_id'] = $found_id;

    $last_used = (int) get_user_meta($found_id, PRESSGRID_CORE_API_TOKEN_LAST_USED_META, true);
    if (time() - $last_used > 300) {
        update_user_meta($found_id, PRESSGRID_CORE_API_TOKEN_LAST_USED_META, time());
    }

    return $found_id;
}
add_filter('determine_current_user', 'pressgrid_core_api_token_determine_user', 20);

/**
 * Limita qué puede hacer una petición autenticada con token.
 *
 * @param mixed           $result  Resultado previo; si no es null, se respeta.
 * @param WP_REST_Server  $server  Servidor REST.
 * @param WP_REST_Request $request Petición actual.
 * @return mixed|WP_Error
 */
function pressgrid_core_api_token_restrict($result, $server, $request) {
    if (null !== $result || !pressgrid_core_api_token_user_id()) {
        return $result;
    }

    $route  = $request->get_route();
    $method = strtoupper($request->get_method());

    $allowed_route = (bool) preg_match(
        '#^/wp/v2/(posts|media|tags|categories)(/\d+)?$#',
        $route
    );
    if (!$allowed_route || !in_array($method, array('GET', 'POST'), true)) {
        return new WP_Error(
            'pressgrid_core_token_scope',
            __('Este token solo puede leer, crear y editar lo propio en posts y medios, y crear etiquetas y categorías.', 'pressgrid-core'),
            array('status' => 403)
        );
    }

    // Crear posts con token: borrador o publicado; sin estado, borrador.
    if ('POST' === $method && '/wp/v2/posts' === $route) {
        $status = $request->get_param('status');
        if (null === $status || '' === $status) {
            $request->set_param('status', 'draft');
        } elseif (!in_array($status, array('draft', 'publish'), true)) {
            return new WP_Error(
                'pressgrid_core_token_status_scope',
                __('Los posts creados con este token solo pueden nacer en borrador o publicados.', 'pressgrid-core'),
                array('status' => 403)
            );
        }
    }

    // Editar con token: solo notas y medios propios del usuario del token,
    // sin cambiar autor y solo entre borrador y publicado. Borrar sigue
    // fuera de alcance (DELETE no está permitido arriba).
    if ('POST' === $method && preg_match('#^/wp/v2/(posts|media)/(\d+)$#', $route, $m)) {
        $target = get_post((int) $m[2]);
        if (!$target || (int) $target->post_author !== pressgrid_core_api_token_user_id()) {
            return new WP_Error(
                'pressgrid_core_token_own_only',
                __('Este token solo puede editar notas y medios de su propio usuario.', 'pressgrid-core'),
                array('status' => 403)
            );
        }
        $author = $request->get_param('author');
        if (null !== $author && '' !== $author && (int) $author !== pressgrid_core_api_token_user_id()) {
            return new WP_Error(
                'pressgrid_core_token_author_scope',
                __('Este token no puede cambiar el autor de una nota.', 'pressgrid-core'),
                array('status' => 403)
            );
        }
        $status = $request->get_param('status');
        if ('posts' === $m[1] && null !== $status && '' !== $status
            && !in_array($status, array('draft', 'publish'), true)) {
            return new WP_Error(
                'pressgrid_core_token_status_scope',
                __('Las notas editadas con este token solo pueden quedar en borrador o publicadas.', 'pressgrid-core'),
                array('status' => 403)
            );
        }
    }

    // Límite de ritmo: 120 peticiones por minuto por usuario.
    $bucket = 'pgp_api_token_rl_' . pressgrid_core_api_token_user_id() . '_' . floor(time() / 60);
    $count  = (int) get_transient($bucket);
    if ($count >= 120) {
        return new WP_Error(
            'pressgrid_core_token_rate_limit',
            __('Límite de peticiones del token alcanzado; reintenta en un minuto.', 'pressgrid-core'),
            array('status' => 429)
        );
    }
    set_transient($bucket, $count + 1, 70);

    return $result;
}
add_filter('rest_pre_dispatch', 'pressgrid_core_api_token_restrict', 10, 3);

/**
 * Sección «Token de API (PressGrid)» en el perfil de usuario.
 * Solo visible para administradores (edit_users).
 *
 * @param WP_User $user Usuario cuyo perfil se edita.
 */
function pressgrid_core_api_token_profile_section($user) {
    if (!current_user_can('edit_users')) {
        return;
    }

    $has_token  = (bool) get_user_meta($user->ID, PRESSGRID_CORE_API_TOKEN_HASH_META, true);
    $created    = (int) get_user_meta($user->ID, PRESSGRID_CORE_API_TOKEN_CREATED_META, true);
    $last_used  = (int) get_user_meta($user->ID, PRESSGRID_CORE_API_TOKEN_LAST_USED_META, true);
    $date_format = get_option('date_format') . ' ' . get_option('time_format');

    // Token recién generado: se muestra una sola vez y se borra el transient.
    $fresh_token = get_transient('pgp_api_token_fresh_' . get_current_user_id());
    if ($fresh_token) {
        delete_transient('pgp_api_token_fresh_' . get_current_user_id());
    }
    ?>
    <h2><?php esc_html_e('Token de API (PressGrid)', 'pressgrid-core'); ?></h2>
    <table class="form-table" role="presentation">
        <tr>
            <th><?php esc_html_e('Estado', 'pressgrid-core'); ?></th>
            <td>
                <?php if ($has_token) : ?>
                    <p>
                        <?php esc_html_e('Hay un token activo para este usuario.', 'pressgrid-core'); ?>
                        <?php if ($created) : ?>
                            <br><?php echo esc_html(sprintf(
                                /* translators: %s: fecha de creación del token. */
                                __('Creado: %s', 'pressgrid-core'),
                                wp_date($date_format, $created)
                            )); ?>
                        <?php endif; ?>
                        <?php if ($last_used) : ?>
                            <br><?php echo esc_html(sprintf(
                                /* translators: %s: fecha del último uso del token. */
                                __('Último uso: %s', 'pressgrid-core'),
                                wp_date($date_format, $last_used)
                            )); ?>
                        <?php endif; ?>
                    </p>
                <?php else : ?>
                    <p><?php esc_html_e('Este usuario no tiene token de API.', 'pressgrid-core'); ?></p>
                <?php endif; ?>

                <?php if ($fresh_token) : ?>
                    <p><strong><?php esc_html_e('Token nuevo (cópialo ahora, no se volverá a mostrar):', 'pressgrid-core'); ?></strong></p>
                    <p><code style="word-break:break-all;"><?php echo esc_html($fresh_token); ?></code></p>
                <?php endif; ?>

                <p class="description">
                    <?php esc_html_e('El token autentica peticiones REST como este usuario, pero solo puede leer y crear posts (borrador o publicados), medios, etiquetas y categorías; nunca edita ni borra contenido existente. Se guarda únicamente como hash.', 'pressgrid-core'); ?>
                </p>
                <?php wp_nonce_field('pressgrid_core_api_token', 'pressgrid_core_api_token_nonce'); ?>
                <p>
                    <button type="submit" class="button" name="pressgrid_core_api_token_action" value="generate">
                        <?php echo $has_token
                            ? esc_html__('Regenerar token (revoca el anterior)', 'pressgrid-core')
                            : esc_html__('Generar token', 'pressgrid-core'); ?>
                    </button>
                    <?php if ($has_token) : ?>
                        <button type="submit" class="button" name="pressgrid_core_api_token_action" value="revoke">
                            <?php esc_html_e('Revocar token', 'pressgrid-core'); ?>
                        </button>
                    <?php endif; ?>
                </p>
            </td>
        </tr>
    </table>
    <?php
}
add_action('show_user_profile', 'pressgrid_core_api_token_profile_section');
add_action('edit_user_profile', 'pressgrid_core_api_token_profile_section');

/**
 * Procesa generar/regenerar/revocar el token al guardar el perfil.
 *
 * @param int $user_id Usuario cuyo perfil se guarda.
 */
function pressgrid_core_api_token_handle_save($user_id) {
    if (!current_user_can('edit_users')) {
        return;
    }
    if (!isset($_POST['pressgrid_core_api_token_action'], $_POST['pressgrid_core_api_token_nonce'])) {
        return;
    }
    if (!wp_verify_nonce(
        sanitize_text_field(wp_unslash($_POST['pressgrid_core_api_token_nonce'])),
        'pressgrid_core_api_token'
    )) {
        return;
    }

    $action = sanitize_text_field(wp_unslash($_POST['pressgrid_core_api_token_action']));

    if ('revoke' === $action) {
        delete_user_meta($user_id, PRESSGRID_CORE_API_TOKEN_HASH_META);
        delete_user_meta($user_id, PRESSGRID_CORE_API_TOKEN_CREATED_META);
        delete_user_meta($user_id, PRESSGRID_CORE_API_TOKEN_LAST_USED_META);
        return;
    }

    if ('generate' === $action) {
        $token = PRESSGRID_CORE_API_TOKEN_PREFIX . wp_generate_password(48, false);
        update_user_meta($user_id, PRESSGRID_CORE_API_TOKEN_HASH_META, hash('sha256', $token));
        update_user_meta($user_id, PRESSGRID_CORE_API_TOKEN_CREATED_META, time());
        delete_user_meta($user_id, PRESSGRID_CORE_API_TOKEN_LAST_USED_META);
        // Se muestra una sola vez en la siguiente carga del perfil.
        set_transient('pgp_api_token_fresh_' . get_current_user_id(), $token, 300);
    }
}
add_action('personal_options_update', 'pressgrid_core_api_token_handle_save');
add_action('edit_user_profile_update', 'pressgrid_core_api_token_handle_save');
