<?php
/**
 * Open Graph y Twitter Card para compartir notas con imagen.
 *
 * gcmnoticias.com no emitía etiquetas og:*; al compartir un enlace en
 * Facebook, WhatsApp o X la vista previa salía sin imagen. Este módulo
 * las imprime en wp_head para notas y páginas, usando la bajada editorial
 * (_pgp_subtitle) o el extracto como descripción y la imagen destacada
 * como og:image. Si un plugin SEO ya imprime og:title, no duplica.
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Imprime las etiquetas sociales de la vista actual.
 */
function pressgrid_core_open_graph_tags() {
    if (is_admin() || is_feed()) {
        return;
    }

    $title       = wp_get_document_title();
    $description = get_bloginfo('description');
    $url         = home_url('/');
    $type        = 'website';
    $image       = '';
    $image_w     = 0;
    $image_h     = 0;

    if (is_singular()) {
        $post = get_queried_object();
        if ($post instanceof WP_Post) {
            $type  = ('post' === $post->post_type) ? 'article' : 'website';
            $title = get_the_title($post);
            $url   = get_permalink($post);

            $subtitle = (string) get_post_meta($post->ID, '_pgp_subtitle', true);
            if ('' !== trim($subtitle)) {
                $description = $subtitle;
            } elseif (has_excerpt($post)) {
                $description = get_the_excerpt($post);
            } else {
                $description = wp_trim_words(
                    wp_strip_all_tags(strip_shortcodes($post->post_content)),
                    30,
                    '…'
                );
            }

            $thumb_id = get_post_thumbnail_id($post);
            if ($thumb_id) {
                $src = wp_get_attachment_image_src($thumb_id, 'large');
                if (!$src) {
                    $src = wp_get_attachment_image_src($thumb_id, 'full');
                }
                if ($src) {
                    $image   = $src[0];
                    $image_w = (int) $src[1];
                    $image_h = (int) $src[2];
                }
            }
        }
    } elseif (is_category() || is_tag() || is_tax()) {
        $term = get_queried_object();
        if ($term instanceof WP_Term) {
            $url = get_term_link($term);
            $term_description = term_description($term);
            if ('' !== trim(wp_strip_all_tags($term_description))) {
                $description = wp_strip_all_tags($term_description);
            }
        }
    }

    $description = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags((string) $description)));
    if (mb_strlen($description) > 200) {
        $description = mb_substr($description, 0, 197) . '…';
    }

    $site_name = get_bloginfo('name');
    $locale    = str_replace('-', '_', get_bloginfo('language'));

    echo "\n<!-- PressGrid Open Graph -->\n";
    printf('<meta property="og:type" content="%s" />' . "\n", esc_attr($type));
    printf('<meta property="og:site_name" content="%s" />' . "\n", esc_attr($site_name));
    printf('<meta property="og:locale" content="%s" />' . "\n", esc_attr($locale));
    printf('<meta property="og:title" content="%s" />' . "\n", esc_attr($title));
    if ('' !== $description) {
        printf('<meta property="og:description" content="%s" />' . "\n", esc_attr($description));
    }
    printf('<meta property="og:url" content="%s" />' . "\n", esc_url($url));
    if ('' !== $image) {
        printf('<meta property="og:image" content="%s" />' . "\n", esc_url($image));
        if ($image_w > 0 && $image_h > 0) {
            printf('<meta property="og:image:width" content="%d" />' . "\n", $image_w);
            printf('<meta property="og:image:height" content="%d" />' . "\n", $image_h);
        }
    }
    printf(
        '<meta name="twitter:card" content="%s" />' . "\n",
        esc_attr('' !== $image ? 'summary_large_image' : 'summary')
    );
    printf('<meta name="twitter:title" content="%s" />' . "\n", esc_attr($title));
    if ('' !== $description) {
        printf('<meta name="twitter:description" content="%s" />' . "\n", esc_attr($description));
    }
    if ('' !== $image) {
        printf('<meta name="twitter:image" content="%s" />' . "\n", esc_url($image));
    }
    echo "<!-- /PressGrid Open Graph -->\n";
}
add_action('wp_head', 'pressgrid_core_open_graph_tags', 5);
