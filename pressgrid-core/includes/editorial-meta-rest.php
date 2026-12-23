<?php
/**
 * Datos editoriales y visibilidad en portada vía REST API.
 *
 * Registra los metadatos _pgp_* de las cajas «Datos editoriales» y
 * «Visibilidad en portada» para que puedan enviarse en el campo `meta`
 * al crear una nota por REST (p. ej. la automatización de madrugada):
 *
 * - _pgp_kicker          Kicker o antetítulo (string)
 * - _pgp_subtitle        Bajada o subtítulo (string)
 * - _pgp_audio_url       URL del audio (string)
 * - _pgp_photo_caption   Pie de foto (string)
 * - _pgp_photo_credit    Crédito de imagen (string)
 * - _pgp_is_featured     Nota principal de portada ('1' o '0')
 * - _pgp_is_secondary    Nota secundaria de portada ('1' o '0')
 * - _pgp_is_breaking     Mostrar en Al Momento ('1' o '0')
 *
 * Solo puede escribirlos quien puede editar entradas. Al marcar una nota
 * como principal o secundaria por REST se desmarcan las demás con esa
 * marca, para que solo haya una principal y una secundaria activas.
 *
 * @package PressGrid_Core
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registra los metadatos editoriales para la REST API.
 */
function pressgrid_core_register_editorial_meta_rest() {
    $string_meta = array(
        '_pgp_kicker',
        '_pgp_subtitle',
        '_pgp_audio_url',
        '_pgp_photo_caption',
        '_pgp_photo_credit',
    );
    foreach ($string_meta as $key) {
        register_post_meta('post', $key, array(
            'type'              => 'string',
            'single'            => true,
            'show_in_rest'      => true,
            'sanitize_callback' => 'sanitize_text_field',
            'auth_callback'     => 'pressgrid_core_editorial_meta_auth',
        ));
    }

    $flag_meta = array(
        '_pgp_is_featured',
        '_pgp_is_secondary',
        '_pgp_is_breaking',
    );
    foreach ($flag_meta as $key) {
        register_post_meta('post', $key, array(
            'type'              => 'string',
            'single'            => true,
            'show_in_rest'      => true,
            'sanitize_callback' => 'pressgrid_core_sanitize_flag_meta',
            'auth_callback'     => 'pressgrid_core_editorial_meta_auth',
        ));
    }
}
add_action('init', 'pressgrid_core_register_editorial_meta_rest');

/**
 * Solo quien puede editar entradas escribe los datos editoriales.
 *
 * @return bool
 */
function pressgrid_core_editorial_meta_auth() {
    return current_user_can('edit_posts');
}

/**
 * Normaliza banderas de portada a '1' o '0'.
 *
 * @param mixed $value Valor recibido.
 * @return string
 */
function pressgrid_core_sanitize_flag_meta($value) {
    return ('1' === (string) $value || true === $value) ? '1' : '0';
}

/**
 * Tras crear/actualizar una nota por REST: espeja las claves _gcm_*
 * que el tema lee como respaldo y garantiza una sola nota principal
 * y una sola secundaria.
 *
 * @param WP_Post         $post     Nota guardada.
 * @param WP_REST_Request $request  Petición REST.
 * @param bool            $creating Si es creación nueva.
 */
function pressgrid_core_editorial_meta_after_rest_insert($post, $request, $creating) {
    $mirror = array(
        '_pgp_kicker'       => '_gcm_kicker',
        '_pgp_subtitle'     => '_gcm_subtitle',
        '_pgp_is_featured'  => '_gcm_is_featured',
        '_pgp_is_secondary' => '_gcm_is_secondary',
    );
    foreach ($mirror as $source => $target) {
        if (metadata_exists('post', $post->ID, $source)) {
            update_post_meta($post->ID, $target, get_post_meta($post->ID, $source, true));
        }
    }

    $unique_flags = array(
        '_pgp_is_featured'  => '_gcm_is_featured',
        '_pgp_is_secondary' => '_gcm_is_secondary',
    );
    foreach ($unique_flags as $source => $target) {
        if ('1' !== (string) get_post_meta($post->ID, $source, true)) {
            continue;
        }
        $others = get_posts(array(
            'post_type'      => 'post',
            'post_status'    => array('publish', 'future', 'draft', 'pending', 'private'),
            'posts_per_page' => -1,
            'post__not_in'   => array($post->ID),
            'fields'         => 'ids',
            'meta_query'     => array(
                'relation' => 'OR',
                array('key' => $source, 'value' => '1'),
                array('key' => $target, 'value' => '1'),
            ),
        ));
        foreach ($others as $other_id) {
            update_post_meta($other_id, $source, '0');
            update_post_meta($other_id, $target, '0');
        }
    }
}
add_action('rest_after_insert_post', 'pressgrid_core_editorial_meta_after_rest_insert', 10, 3);
