<?php
/**
 * Plugin Name: E42 Filterable Content Grid for Elementor
 * Description: Elementor widget that displays any post type in a filterable grid with taxonomy tabs, date picker, and ACF field support.
 * Version:     1.4.0
 * Author:      Mouadh Aouiti - E42 Agency
 * Text Domain: e42-articles
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Elementor tested up to: 4.0.3
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'E42_ARTICLES_VERSION', '1.4.0' );
define( 'E42_ARTICLES_PATH', plugin_dir_path( __FILE__ ) );
define( 'E42_ARTICLES_URL',  plugin_dir_url( __FILE__ ) );

final class E42_Articles_Plugin {

    private static $instance = null;

    public static function instance() {
        if ( is_null( self::$instance ) ) { self::$instance = new self(); }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'plugins_loaded', [ $this, 'init' ] );
    }

    public function init() {
        if ( ! did_action( 'elementor/loaded' ) ) {
            add_action( 'admin_notices', [ $this, 'notice_missing_elementor' ] );
            return;
        }

        add_action( 'elementor/widgets/register', [ $this, 'register_widgets' ] );

        // Enqueue assets on every front-end page — reliable, no Elementor-specific hook fragility
        add_action( 'wp_enqueue_scripts',          [ $this, 'enqueue_assets' ] );
        add_action( 'elementor/editor/after_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        add_action( 'elementor/preview/enqueue_scripts',       [ $this, 'enqueue_assets' ] );

        // AJAX for filtering
        add_action( 'wp_ajax_e42_filter_articles',        [ $this, 'ajax_filter_articles' ] );
        add_action( 'wp_ajax_nopriv_e42_filter_articles', [ $this, 'ajax_filter_articles' ] );
    }

    public function register_widgets( $widgets_manager ) {
        require_once E42_ARTICLES_PATH . 'widgets/class-articles-widget.php';
        $widgets_manager->register( new \E42_Articles_Widget() );
    }

    public function enqueue_assets() {
        wp_enqueue_style(
            'e42-articles-widget',
            E42_ARTICLES_URL . 'assets/css/articles-widget.css',
            [],
            E42_ARTICLES_VERSION
        );

        wp_enqueue_script(
            'e42-articles-widget',
            E42_ARTICLES_URL . 'assets/js/articles-widget.js',
            [ 'jquery' ],
            E42_ARTICLES_VERSION,
            true
        );

        wp_localize_script( 'e42-articles-widget', 'e42Articles', [
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'e42_articles_nonce' ),
            'i18n'    => [
                'noResults' => esc_html__( 'No articles found.', 'e42-articles' ),
                'error'     => esc_html__( 'Something went wrong. Please try again.', 'e42-articles' ),
            ],
        ] );
    }

    public function ajax_filter_articles() {
        check_ajax_referer( 'e42_articles_nonce', 'nonce' );

        // Ensure the widget class (with its static resolver methods) is loaded during AJAX
        if ( ! class_exists( 'E42_Articles_Widget' ) ) {
            require_once E42_ARTICLES_PATH . 'widgets/class-articles-widget.php';
        }

        $category      = isset( $_POST['category'] )       ? sanitize_text_field( wp_unslash( $_POST['category'] ) )       : 'all';
        $date          = isset( $_POST['date'] )           ? sanitize_text_field( wp_unslash( $_POST['date'] ) )           : '';
        $per_page      = isset( $_POST['posts_per_page'] ) ? intval( $_POST['posts_per_page'] )                            : 6;
        $paged         = isset( $_POST['paged'] )          ? max( 1, intval( $_POST['paged'] ) )                           : 1;
        $orderby       = isset( $_POST['orderby'] )        ? sanitize_key( wp_unslash( $_POST['orderby'] ) )               : 'date';
        $order         = isset( $_POST['order'] )          ? sanitize_key( wp_unslash( $_POST['order'] ) )                 : 'DESC';
        $allowed_cats  = isset( $_POST['allowed_cats'] )   ? sanitize_text_field( wp_unslash( $_POST['allowed_cats'] ) )   : '';
        $show_category = isset( $_POST['show_category'] )  ? sanitize_key( wp_unslash( $_POST['show_category'] ) )         : 'yes';
        $show_date     = isset( $_POST['show_date'] )      ? sanitize_key( wp_unslash( $_POST['show_date'] ) )             : 'yes';
        $show_button   = isset( $_POST['show_button'] )    ? sanitize_key( wp_unslash( $_POST['show_button'] ) )           : 'yes';
        $show_arrow    = isset( $_POST['show_arrow'] )     ? sanitize_key( wp_unslash( $_POST['show_arrow'] ) )            : 'yes';
        $date_format   = isset( $_POST['date_format'] )    ? sanitize_text_field( wp_unslash( $_POST['date_format'] ) )    : 'd.m.Y';
        $button_text   = isset( $_POST['button_text'] )    ? sanitize_text_field( wp_unslash( $_POST['button_text'] ) )    : 'Learn More';
        $post_type     = isset( $_POST['post_type'] )      ? sanitize_key( wp_unslash( $_POST['post_type'] ) )             : 'post';
        $taxonomy      = isset( $_POST['taxonomy'] )       ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) )              : '';

        // ACF source params
        $category_source    = isset( $_POST['category_source'] )    ? sanitize_key( wp_unslash( $_POST['category_source'] ) )         : 'taxonomy';
        $category_acf_field = isset( $_POST['category_acf'] )       ? sanitize_key( wp_unslash( $_POST['category_acf'] ) )            : '';
        $title_source       = isset( $_POST['title_source'] )       ? sanitize_key( wp_unslash( $_POST['title_source'] ) )            : 'post_title';
        $title_acf_field    = isset( $_POST['title_acf'] )          ? sanitize_key( wp_unslash( $_POST['title_acf'] ) )               : '';
        $date_source        = isset( $_POST['date_source'] )        ? sanitize_key( wp_unslash( $_POST['date_source'] ) )             : 'post_date';
        $date_acf_field     = isset( $_POST['date_acf'] )           ? sanitize_key( wp_unslash( $_POST['date_acf'] ) )                : '';
        $image_source       = isset( $_POST['image_source'] )       ? sanitize_key( wp_unslash( $_POST['image_source'] ) )            : 'thumbnail';
        $image_acf_field    = isset( $_POST['image_acf'] )          ? sanitize_key( wp_unslash( $_POST['image_acf'] ) )               : '';
        $link_source        = isset( $_POST['link_source'] )        ? sanitize_key( wp_unslash( $_POST['link_source'] ) )             : 'permalink';
        $link_acf_field     = isset( $_POST['link_acf'] )           ? sanitize_key( wp_unslash( $_POST['link_acf'] ) )                : '';
        $link_custom_url    = isset( $_POST['link_custom_url'] )    ? esc_url_raw( wp_unslash( $_POST['link_custom_url'] ) )          : '';
        $link_custom_ext    = isset( $_POST['link_custom_ext'] )    ? (bool) intval( $_POST['link_custom_ext'] )                      : false;
        $link_custom_nofol  = isset( $_POST['link_custom_nofollow'] ) ? (bool) intval( $_POST['link_custom_nofollow'] )               : false;
        $link_target        = isset( $_POST['link_target'] )        ? sanitize_text_field( wp_unslash( $_POST['link_target'] ) )      : '';

        // Button-specific per-card controls
        $btn_text_source    = isset( $_POST['btn_text_source'] )    ? sanitize_key( wp_unslash( $_POST['btn_text_source'] ) )         : 'static';
        $btn_text_acf       = isset( $_POST['btn_text_acf'] )       ? sanitize_key( wp_unslash( $_POST['btn_text_acf'] ) )            : '';
        $btn_text_fallback  = isset( $_POST['btn_text_fallback'] )  ? sanitize_text_field( wp_unslash( $_POST['btn_text_fallback'] ) ): 'LEARN MORE';
        $btn_link_source    = isset( $_POST['btn_link_source'] )    ? sanitize_key( wp_unslash( $_POST['btn_link_source'] ) )         : 'same';
        $btn_link_acf       = isset( $_POST['btn_link_acf'] )       ? sanitize_key( wp_unslash( $_POST['btn_link_acf'] ) )            : '';
        $btn_link_custom_url = isset( $_POST['btn_link_custom_url'] ) ? esc_url_raw( wp_unslash( $_POST['btn_link_custom_url'] ) )    : '';
        $btn_link_custom_ext = isset( $_POST['btn_link_custom_ext'] ) ? (bool) intval( $_POST['btn_link_custom_ext'] )                : false;
        $btn_link_custom_nof = isset( $_POST['btn_link_custom_nofollow'] ) ? (bool) intval( $_POST['btn_link_custom_nofollow'] )      : false;
        $btn_target          = isset( $_POST['btn_target'] )        ? sanitize_text_field( wp_unslash( $_POST['btn_target'] ) )       : '';

        // Validate post type and taxonomy
        if ( ! post_type_exists( $post_type ) ) { $post_type = 'post'; }
        if ( $taxonomy && ! taxonomy_exists( $taxonomy ) ) { $taxonomy = ''; }
        if ( $taxonomy && ! in_array( $taxonomy, get_object_taxonomies( $post_type ), true ) ) { $taxonomy = ''; }

        $args = [
            'post_type'      => $post_type,
            'post_status'    => 'publish',
            'posts_per_page' => $per_page,
            'paged'          => $paged,
            'orderby'        => in_array( $orderby, [ 'date', 'title', 'rand', 'menu_order' ], true ) ? $orderby : 'date',
            'order'          => ( 'ASC' === strtoupper( $order ) ) ? 'ASC' : 'DESC',
        ];

        // Build tax_query: allowed cats + selected category (tab)
        $tax_terms = [];
        if ( $taxonomy ) {
            if ( ! empty( $category ) && 'all' !== $category ) {
                $tax_terms = [ $category ];
            } elseif ( ! empty( $allowed_cats ) ) {
                $tax_terms = array_filter( array_map( 'sanitize_title', explode( ',', $allowed_cats ) ) );
            }

            if ( ! empty( $tax_terms ) ) {
                $args['tax_query'] = [ [
                    'taxonomy' => $taxonomy,
                    'field'    => 'slug',
                    'terms'    => $tax_terms,
                ] ];
            }
        }

        if ( ! empty( $date ) && preg_match( '/^(\d{4})-(\d{2})$/', $date, $m ) ) {
            $args['date_query'] = [ [ 'year' => intval( $m[1] ), 'month' => intval( $m[2] ) ] ];
        }

        $query = new WP_Query( $args );

        ob_start();
        if ( $query->have_posts() ) {
            while ( $query->have_posts() ) {
                $query->the_post();
                $post_id = get_the_ID();

                $cat_name = \E42_Articles_Widget::resolve_category( $post_id, $category_source, $category_acf_field, $taxonomy );
                $title    = \E42_Articles_Widget::resolve_title( $post_id, $title_source, $title_acf_field );
                $date_str = \E42_Articles_Widget::resolve_date( $post_id, $date_source, $date_acf_field, $date_format );
                $image    = \E42_Articles_Widget::resolve_image( $post_id, $image_source, $image_acf_field );

                $custom_link_config = [
                    'url'         => $link_custom_url,
                    'is_external' => $link_custom_ext ? 'on' : '',
                    'nofollow'    => $link_custom_nofol ? 'on' : '',
                ];
                $link_info = \E42_Articles_Widget::resolve_link( $post_id, $link_source, $link_acf_field, $custom_link_config );
                $link      = $link_info['url'];
                $target    = ! empty( $link_target ) ? $link_target : $link_info['target'];
                $rel       = ( '_blank' === $target ) ? trim( 'noopener noreferrer ' . $link_info['rel'] ) : $link_info['rel'];
                $target_attr = $target ? ' target="' . esc_attr( $target ) . '" rel="' . esc_attr( $rel ) . '"' : ( $rel ? ' rel="' . esc_attr( $rel ) . '"' : '' );

                // Button-specific link + text
                $btn_custom_config = [
                    'url'         => $btn_link_custom_url,
                    'is_external' => $btn_link_custom_ext ? 'on' : '',
                    'nofollow'    => $btn_link_custom_nof ? 'on' : '',
                ];
                $btn_link_info = \E42_Articles_Widget::resolve_button_link( $post_id, $btn_link_source, $btn_link_acf, $btn_custom_config, $link_info );
                $btn_link      = $btn_link_info['url'];
                $btn_tgt       = ! empty( $btn_target ) ? $btn_target : $btn_link_info['target'];
                $btn_rel       = ( '_blank' === $btn_tgt ) ? trim( 'noopener noreferrer ' . $btn_link_info['rel'] ) : $btn_link_info['rel'];
                $btn_target_attr = $btn_tgt ? ' target="' . esc_attr( $btn_tgt ) . '" rel="' . esc_attr( $btn_rel ) . '"' : ( $btn_rel ? ' rel="' . esc_attr( $btn_rel ) . '"' : '' );
                $btn_text      = \E42_Articles_Widget::resolve_button_text( $post_id, $btn_text_source, $button_text, $btn_text_acf, $btn_text_fallback );
                ?>
                <article class="e42-article-card">
                    <a href="<?php echo esc_url( $link ); ?>" class="e42-article-image" aria-label="<?php echo esc_attr( $title ); ?>"<?php echo $target_attr; ?>>
                        <?php if ( $image && ! empty( $image['url'] ) ) : ?>
                            <img src="<?php echo esc_url( $image['url'] ); ?>" alt="<?php echo esc_attr( $image['alt'] ); ?>" loading="lazy" />
                        <?php else : ?>
                            <div class="e42-image-placeholder" aria-hidden="true"></div>
                        <?php endif; ?>
                    </a>
                    <div class="e42-article-content">
                        <?php if ( 'yes' === $show_category && $cat_name ) : ?>
                            <span class="e42-article-category"><?php echo esc_html( strtoupper( $cat_name ) ); ?></span>
                        <?php endif; ?>
                        <h3 class="e42-article-title">
                            <a href="<?php echo esc_url( $link ); ?>"<?php echo $target_attr; ?>><?php echo esc_html( $title ); ?></a>
                        </h3>
                        <?php if ( 'yes' === $show_date && $date_str ) : ?>
                            <span class="e42-article-date"><?php echo esc_html( $date_str ); ?></span>
                        <?php endif; ?>
                        <?php if ( 'yes' === $show_button && $btn_link ) : ?>
                            <a href="<?php echo esc_url( $btn_link ); ?>" class="e42-article-button"<?php echo $btn_target_attr; ?>>
                                <?php echo esc_html( $btn_text ); ?>
                                <?php if ( 'yes' === $show_arrow ) : ?>
                                    <svg class="e42-arrow" xmlns="http://www.w3.org/2000/svg" width="5" height="9" viewBox="0 0 5 9" fill="none" aria-hidden="true"><path d="M4.76172 4.01244L0.000498383 8.02182L0.000498301 0.00306565L4.76172 4.01244Z" fill="currentColor"/></svg>
                                <?php endif; ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </article>
                <?php
            }
            wp_reset_postdata();
            $html = ob_get_clean();
            wp_send_json_success( [
                'html'        => $html,
                'found_posts' => intval( $query->found_posts ),
                'max_pages'   => intval( $query->max_num_pages ),
            ] );
        } else {
            ob_end_clean();
            wp_send_json_success( [
                'html'        => '<div class="e42-no-results">' . esc_html__( 'No articles found.', 'e42-articles' ) . '</div>',
                'found_posts' => 0,
                'max_pages'   => 0,
            ] );
        }
    }

    public function notice_missing_elementor() {
        ?>
        <div class="notice notice-warning is-dismissible">
            <p><?php esc_html_e( 'E42 Articles Widget requires Elementor to be installed and activated.', 'e42-articles' ); ?></p>
        </div>
        <?php
    }
}

E42_Articles_Plugin::instance();
