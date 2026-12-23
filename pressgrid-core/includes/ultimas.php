<?php
/**
 * Página /ultimas/: enlace fijo para la bio de Instagram y redes.
 *
 * Lista las notas recientes con su imagen, sección y titular, en una
 * página ligera pensada para móvil. No depende del tema ni de crear una
 * página en el panel: la ruta la sirve el plugin.
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('template_redirect', function () {
    // Sin rewrite rules: funciona al subir el plugin, sin tocar permalinks.
    $path = isset($_SERVER['REQUEST_URI'])
        ? trim((string) parse_url(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])), PHP_URL_PATH), '/')
        : '';
    if ('ultimas' !== $path) {
        return;
    }

    $posts = get_posts([
        'post_type'      => 'post',
        'post_status'    => 'publish',
        'posts_per_page' => 12,
        'orderby'        => 'date',
        'order'          => 'DESC',
    ]);

    $site_name = get_bloginfo('name');
    $logo_id   = get_theme_mod('custom_logo');
    $logo_url  = $logo_id ? wp_get_attachment_image_url($logo_id, 'medium') : '';

    status_header(200);
    header('Content-Type: text/html; charset=UTF-8');
    ?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Últimas notas | <?php echo esc_html($site_name); ?></title>
<meta name="description" content="Las notas más recientes de <?php echo esc_attr($site_name); ?>: inteligencia financiera y tecnológica.">
<meta name="robots" content="noindex, follow">
<style>
  * { box-sizing: border-box; margin: 0; }
  body { background: #0a192f; color: #fff; font-family: "DM Sans", system-ui, -apple-system, "Segoe UI", sans-serif; }
  .wrap { max-width: 560px; margin: 0 auto; padding: 28px 18px 40px; }
  header { text-align: center; padding: 10px 0 22px; border-bottom: 3px solid #dc2626; margin-bottom: 22px; }
  header img { max-width: 240px; height: auto; }
  header .site { font-size: 30px; font-weight: 800; }
  header p { color: #b4c3d7; margin-top: 8px; font-size: 15px; }
  a.nota { display: flex; gap: 14px; align-items: center; background: #10233f; border-radius: 14px;
           padding: 12px; margin-bottom: 14px; color: #fff; text-decoration: none; }
  a.nota:active, a.nota:hover { background: #16304f; }
  a.nota img { width: 92px; height: 92px; object-fit: cover; border-radius: 10px; flex: none; }
  .seccion { color: #f87171; font-size: 12px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
  .titular { font-size: 17px; font-weight: 700; line-height: 1.3; margin-top: 4px; }
  .fecha { color: #b4c3d7; font-size: 13px; margin-top: 6px; }
  footer { text-align: center; color: #b4c3d7; font-size: 14px; padding-top: 14px; }
  footer a { color: #fff; }
</style>
</head>
<body>
<div class="wrap">
  <header>
    <?php if ($logo_url) : ?>
      <img src="<?php echo esc_url($logo_url); ?>" alt="<?php echo esc_attr($site_name); ?>">
    <?php else : ?>
      <div class="site"><?php echo esc_html($site_name); ?></div>
    <?php endif; ?>
    <p>Inteligencia financiera y tecnológica</p>
  </header>
  <?php foreach ($posts as $post) :
      $cats = get_the_category($post->ID);
      $seccion = $cats ? $cats[0]->name : '';
      $thumb = get_the_post_thumbnail_url($post, 'medium');
  ?>
  <a class="nota" href="<?php echo esc_url(get_permalink($post)); ?>">
    <?php if ($thumb) : ?><img src="<?php echo esc_url($thumb); ?>" alt=""><?php endif; ?>
    <span>
      <?php if ($seccion) : ?><span class="seccion"><?php echo esc_html($seccion); ?></span><?php endif; ?>
      <span class="titular" style="display:block"><?php echo esc_html(get_the_title($post)); ?></span>
      <span class="fecha" style="display:block"><?php echo esc_html(get_the_date('j \d\e F, g:i a', $post)); ?></span>
    </span>
  </a>
  <?php endforeach; ?>
  <footer><a href="<?php echo esc_url(home_url('/')); ?>">Ir a gcmnoticias.com</a></footer>
</div>
</body>
</html>
    <?php
    exit;
});
