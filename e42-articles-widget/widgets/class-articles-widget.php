<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class E42_Articles_Widget extends \Elementor\Widget_Base {

    public function get_name()        { return 'e42_articles_widget'; }
    public function get_title()       { return esc_html__( 'E42 Filterable Grid', 'e42-articles' ); }
    public function get_icon()        { return 'eicon-posts-grid'; }
    public function get_categories()  { return [ 'general' ]; }
    public function get_keywords()    { return [ 'e42', 'filterable', 'grid', 'posts', 'news', 'events', 'articles', 'acf', 'cpt', 'tabs', 'filter' ]; }
    public function get_script_depends() { return [ 'e42-articles-widget' ]; }

    private function get_categories_list() {
        $terms = get_categories( [ 'hide_empty' => false ] );
        $out   = [];
        foreach ( $terms as $t ) { $out[ $t->slug ] = $t->name; }
        return $out;
    }

    /**
     * Get list of public post types (excluding attachment, elementor, and other system types)
     */
    private function get_post_types_list() {
        $post_types = get_post_types( [ 'public' => true ], 'objects' );
        $excluded   = [ 'attachment', 'elementor_library', 'e-landing-page', 'elementor_font', 'elementor_icons', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation' ];
        $out        = [];
        foreach ( $post_types as $pt ) {
            if ( in_array( $pt->name, $excluded, true ) ) { continue; }
            $out[ $pt->name ] = $pt->labels->singular_name ? $pt->labels->singular_name : $pt->name;
        }
        return $out;
    }

    /**
     * Get taxonomies associated with a given post type
     */
    private function get_taxonomies_for_post_type( $post_type = 'post' ) {
        $taxonomies = get_object_taxonomies( $post_type, 'objects' );
        $out        = [];
        foreach ( $taxonomies as $tax ) {
            if ( ! $tax->public ) { continue; }
            $out[ $tax->name ] = $tax->labels->singular_name ? $tax->labels->singular_name : $tax->name;
        }
        return $out;
    }

    /**
     * Get terms of a taxonomy as slug => name pairs
     */
    private function get_terms_list( $taxonomy = 'category' ) {
        if ( ! taxonomy_exists( $taxonomy ) ) { return []; }
        $terms = get_terms( [ 'taxonomy' => $taxonomy, 'hide_empty' => false ] );
        $out   = [];
        if ( ! is_wp_error( $terms ) ) {
            foreach ( $terms as $t ) { $out[ $t->slug ] = $t->name; }
        }
        return $out;
    }

    /* =====================================================
     * Static resolvers (shared by render_card and AJAX)
     * ===================================================== */

    /**
     * Resolve category/label value from taxonomy or ACF field
     */
    public static function resolve_category( $post_id, $source, $acf_field, $taxonomy ) {
        if ( 'acf' === $source && ! empty( $acf_field ) && function_exists( 'get_field' ) ) {
            $val = get_field( $acf_field, $post_id );
            if ( is_array( $val ) ) { $val = isset( $val['label'] ) ? $val['label'] : implode( ', ', $val ); }
            return is_scalar( $val ) ? (string) $val : '';
        }
        if ( $taxonomy && taxonomy_exists( $taxonomy ) ) {
            $terms = get_the_terms( $post_id, $taxonomy );
            if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) { return $terms[0]->name; }
        }
        return '';
    }

    /**
     * Resolve title from post title or ACF field
     */
    public static function resolve_title( $post_id, $source, $acf_field ) {
        if ( 'acf' === $source && ! empty( $acf_field ) && function_exists( 'get_field' ) ) {
            $val = get_field( $acf_field, $post_id );
            if ( is_scalar( $val ) && ! empty( $val ) ) { return (string) $val; }
        }
        return get_the_title( $post_id );
    }

    /**
     * Resolve date from post date or ACF date field
     */
    public static function resolve_date( $post_id, $source, $acf_field, $format ) {
        if ( 'acf' === $source && ! empty( $acf_field ) && function_exists( 'get_field' ) ) {
            $val = get_field( $acf_field, $post_id );
            if ( is_scalar( $val ) && ! empty( $val ) ) {
                $ts = strtotime( (string) $val );
                if ( $ts ) { return date_i18n( $format, $ts ); }
                return (string) $val;
            }
        }
        return get_the_date( $format, $post_id );
    }

    /**
     * Resolve image URL from featured image or ACF image field
     * Returns [ 'url' => ..., 'alt' => ..., 'id' => ... ] or null
     */
    public static function resolve_image( $post_id, $source, $acf_field, $size = 'medium_large' ) {
        if ( 'acf' === $source && ! empty( $acf_field ) && function_exists( 'get_field' ) ) {
            $val = get_field( $acf_field, $post_id );
            if ( is_array( $val ) ) {
                // Image Array return format
                $sizes = isset( $val['sizes'] ) ? $val['sizes'] : [];
                $url   = isset( $sizes[ $size ] ) ? $sizes[ $size ] : ( isset( $val['url'] ) ? $val['url'] : '' );
                return [
                    'url' => $url,
                    'alt' => isset( $val['alt'] ) ? $val['alt'] : '',
                    'id'  => isset( $val['ID'] ) ? (int) $val['ID'] : 0,
                ];
            }
            if ( is_numeric( $val ) ) {
                // Image ID
                $src = wp_get_attachment_image_src( (int) $val, $size );
                if ( $src ) {
                    return [
                        'url' => $src[0],
                        'alt' => get_post_meta( (int) $val, '_wp_attachment_image_alt', true ),
                        'id'  => (int) $val,
                    ];
                }
            }
            if ( is_string( $val ) && ! empty( $val ) ) {
                // Image URL
                return [ 'url' => $val, 'alt' => '', 'id' => 0 ];
            }
        }
        if ( has_post_thumbnail( $post_id ) ) {
            $id  = get_post_thumbnail_id( $post_id );
            $src = wp_get_attachment_image_src( $id, $size );
            if ( $src ) {
                return [
                    'url' => $src[0],
                    'alt' => get_post_meta( $id, '_wp_attachment_image_alt', true ),
                    'id'  => $id,
                ];
            }
        }
        return null;
    }

    /**
     * Resolve button text from static or ACF field
     */
    public static function resolve_button_text( $post_id, $source, $static_text, $acf_field, $fallback ) {
        if ( 'acf' === $source && ! empty( $acf_field ) && function_exists( 'get_field' ) ) {
            $val = get_field( $acf_field, $post_id );
            if ( is_scalar( $val ) && ! empty( $val ) ) { return (string) $val; }
            return $fallback;
        }
        return $static_text;
    }

    /**
     * Resolve button link — supports 'same' (use card link), 'permalink', 'acf', 'custom'
     */
    public static function resolve_button_link( $post_id, $source, $acf_field, $custom, $card_link_info ) {
        if ( 'same' === $source ) {
            return $card_link_info;
        }
        if ( 'permalink' === $source ) {
            return [ 'url' => get_permalink( $post_id ), 'target' => '', 'rel' => '' ];
        }
        if ( 'custom' === $source ) {
            return self::resolve_link( $post_id, 'custom', '', $custom );
        }
        if ( 'acf' === $source ) {
            return self::resolve_link( $post_id, 'acf', $acf_field, [] );
        }
        return $card_link_info;
    }

    /**
     * Resolve link URL from permalink, ACF field, or custom URL
     *
     * @param int    $post_id
     * @param string $source     'permalink' | 'acf' | 'custom'
     * @param string $acf_field  ACF field slug (when source = acf)
     * @param array  $custom     Elementor URL control output [ 'url', 'is_external', 'nofollow' ] (when source = custom)
     * @return array [ 'url' => string, 'target' => '_blank'|'', 'rel' => string ]
     */
    public static function resolve_link( $post_id, $source, $acf_field, $custom = [] ) {
        // Default return
        $result = [ 'url' => get_permalink( $post_id ), 'target' => '', 'rel' => '' ];

        if ( 'custom' === $source && ! empty( $custom['url'] ) ) {
            $raw_url = (string) $custom['url'];
            // Dynamic tag replacement per post
            $post_obj = get_post( $post_id );
            $replacements = [
                '{post_id}'    => (string) $post_id,
                '{post_slug}'  => $post_obj ? $post_obj->post_name : '',
                '{post_title}' => $post_obj ? rawurlencode( $post_obj->post_title ) : '',
            ];
            $url = strtr( $raw_url, $replacements );

            $result['url']    = $url;
            $result['target'] = ! empty( $custom['is_external'] ) ? '_blank' : '';
            $rel_parts        = [];
            if ( ! empty( $custom['nofollow'] ) )    { $rel_parts[] = 'nofollow'; }
            if ( '_blank' === $result['target'] )    { $rel_parts[] = 'noopener'; $rel_parts[] = 'noreferrer'; }
            $result['rel']    = implode( ' ', array_unique( $rel_parts ) );
            return $result;
        }

        if ( 'acf' === $source && ! empty( $acf_field ) && function_exists( 'get_field' ) ) {
            $val = get_field( $acf_field, $post_id );
            $resolved = '';
            if ( is_array( $val ) ) {
                if ( isset( $val['url'] ) && ! empty( $val['url'] ) ) {
                    $resolved = (string) $val['url'];
                    if ( ! empty( $val['target'] ) ) { $result['target'] = $val['target']; }
                } elseif ( isset( $val['ID'] ) ) {
                    $resolved = get_permalink( $val['ID'] );
                }
            } elseif ( is_numeric( $val ) ) {
                $resolved = get_permalink( (int) $val );
            } elseif ( is_object( $val ) && isset( $val->ID ) ) {
                $resolved = get_permalink( $val->ID );
            } elseif ( is_string( $val ) && ! empty( $val ) ) {
                $resolved = esc_url_raw( $val );
            }
            if ( $resolved ) {
                $result['url'] = $resolved;
                if ( '_blank' === $result['target'] ) { $result['rel'] = 'noopener noreferrer'; }
                return $result;
            }
        }

        // Default = permalink (already set)
        return $result;
    }

    protected function register_controls() {

        /* =========================================================
         *  CONTENT :: HEADER
         * ========================================================= */
        $this->start_controls_section( 'section_header', [
            'label' => esc_html__( 'Header', 'e42-articles' ),
        ] );

        $this->add_control( 'show_header', [
            'label'        => esc_html__( 'Show header', 'e42-articles' ),
            'type'         => \Elementor\Controls_Manager::SWITCHER,
            'default'      => 'yes',
            'return_value' => 'yes',
        ] );

        $this->add_control( 'eyebrow_text', [
            'label'     => esc_html__( 'Eyebrow', 'e42-articles' ),
            'type'      => \Elementor\Controls_Manager::TEXT,
            'default'   => 'OUR LATEST NEWS',
            'condition' => [ 'show_header' => 'yes' ],
        ] );

        $this->add_control( 'title_text', [
            'label'     => esc_html__( 'Title', 'e42-articles' ),
            'type'      => \Elementor\Controls_Manager::TEXT,
            'default'   => 'WHISPERS AND WONDERS',
            'condition' => [ 'show_header' => 'yes' ],
        ] );

        $this->add_control( 'title_tag', [
            'label'     => esc_html__( 'Title HTML tag', 'e42-articles' ),
            'type'      => \Elementor\Controls_Manager::SELECT,
            'default'   => 'h2',
            'options'   => [
                'h1' => 'H1', 'h2' => 'H2', 'h3' => 'H3', 'h4' => 'H4', 'div' => 'div',
            ],
            'condition' => [ 'show_header' => 'yes' ],
        ] );

        $this->end_controls_section();

        /* =========================================================
         *  CONTENT :: QUERY
         * ========================================================= */
        $this->start_controls_section( 'section_query', [
            'label' => esc_html__( 'Query', 'e42-articles' ),
        ] );

        $this->add_control( 'post_type', [
            'label'       => esc_html__( 'Post type', 'e42-articles' ),
            'type'        => \Elementor\Controls_Manager::SELECT,
            'default'     => 'post',
            'options'     => $this->get_post_types_list(),
            'description' => esc_html__( 'Select the content type to display. Works with custom post types.', 'e42-articles' ),
        ] );

        // Build taxonomy options grouped by post type
        $all_post_types = $this->get_post_types_list();
        $tax_options    = [ '' => esc_html__( '— None —', 'e42-articles' ) ];
        $tax_conditions = [];
        foreach ( array_keys( $all_post_types ) as $pt_slug ) {
            $taxes = $this->get_taxonomies_for_post_type( $pt_slug );
            foreach ( $taxes as $tax_slug => $tax_label ) {
                $key = $tax_slug;
                if ( ! isset( $tax_options[ $key ] ) ) {
                    $tax_options[ $key ] = $tax_label . ' (' . $all_post_types[ $pt_slug ] . ')';
                }
            }
        }

        $this->add_control( 'taxonomy', [
            'label'       => esc_html__( 'Filter taxonomy', 'e42-articles' ),
            'type'        => \Elementor\Controls_Manager::SELECT,
            'default'     => 'category',
            'options'     => $tax_options,
            'description' => esc_html__( 'Taxonomy used for the category tabs and the "Restrict to terms" filter.', 'e42-articles' ),
        ] );

        $this->add_control( 'posts_per_page', [
            'label'   => esc_html__( 'Posts per page', 'e42-articles' ),
            'type'    => \Elementor\Controls_Manager::NUMBER,
            'default' => 6, 'min' => 1, 'max' => 50,
        ] );

        $this->add_responsive_control( 'columns', [
            'label'   => esc_html__( 'Columns', 'e42-articles' ),
            'type'    => \Elementor\Controls_Manager::SELECT,
            'default' => '3',
            'tablet_default' => '2',
            'mobile_default' => '1',
            'options' => [ '1' => '1', '2' => '2', '3' => '3', '4' => '4' ],
            'selectors' => [
                '{{WRAPPER}} .e42-articles-grid' => 'grid-template-columns: repeat({{VALUE}}, 1fr);',
            ],
        ] );

        $this->add_control( 'orderby', [
            'label'   => esc_html__( 'Order by', 'e42-articles' ),
            'type'    => \Elementor\Controls_Manager::SELECT,
            'default' => 'date',
            'options' => [
                'date'       => esc_html__( 'Date', 'e42-articles' ),
                'title'      => esc_html__( 'Title', 'e42-articles' ),
                'menu_order' => esc_html__( 'Menu order', 'e42-articles' ),
                'rand'       => esc_html__( 'Random', 'e42-articles' ),
            ],
        ] );

        $this->add_control( 'order', [
            'label'   => esc_html__( 'Order', 'e42-articles' ),
            'type'    => \Elementor\Controls_Manager::SELECT,
            'default' => 'DESC',
            'options' => [
                'ASC'  => esc_html__( 'Ascending',  'e42-articles' ),
                'DESC' => esc_html__( 'Descending', 'e42-articles' ),
            ],
        ] );

        // Build combined terms list from all taxonomies (grouped by taxonomy in label)
        $all_terms = [];
        foreach ( array_keys( $tax_options ) as $tax_slug ) {
            if ( empty( $tax_slug ) ) { continue; }
            $terms = $this->get_terms_list( $tax_slug );
            foreach ( $terms as $slug => $name ) {
                $all_terms[ $slug ] = $name;
            }
        }

        $this->add_control( 'categories_filter', [
            'label'       => esc_html__( 'Restrict to terms', 'e42-articles' ),
            'type'        => \Elementor\Controls_Manager::SELECT2,
            'multiple'    => true,
            'options'     => $all_terms,
            'description' => esc_html__( 'Leave empty to show all terms. These terms also populate the tabs below. Use slugs from the selected taxonomy.', 'e42-articles' ),
        ] );

        $this->end_controls_section();

        /* =========================================================
         *  CONTENT :: FILTERS (tabs + date)
         * ========================================================= */
        $this->start_controls_section( 'section_filters', [
            'label' => esc_html__( 'Filters', 'e42-articles' ),
        ] );

        $this->add_control( 'show_category_tabs', [
            'label'        => esc_html__( 'Category tabs', 'e42-articles' ),
            'type'         => \Elementor\Controls_Manager::SWITCHER,
            'default'      => 'yes',
            'return_value' => 'yes',
        ] );

        $this->add_control( 'all_label', [
            'label'     => esc_html__( '"All" tab label', 'e42-articles' ),
            'type'      => \Elementor\Controls_Manager::TEXT,
            'default'   => 'ALL NEWS',
            'condition' => [ 'show_category_tabs' => 'yes' ],
        ] );

        $this->add_control( 'show_date_filter', [
            'label'        => esc_html__( 'Date filter', 'e42-articles' ),
            'type'         => \Elementor\Controls_Manager::SWITCHER,
            'default'      => 'yes',
            'return_value' => 'yes',
        ] );

        $this->add_control( 'date_filter_label', [
            'label'     => esc_html__( 'Date filter label', 'e42-articles' ),
            'type'      => \Elementor\Controls_Manager::TEXT,
            'default'   => 'FILTER BY DATE',
            'condition' => [ 'show_date_filter' => 'yes' ],
        ] );

        $this->end_controls_section();

        /* =========================================================
         *  CONTENT :: CARD
         * ========================================================= */
        $this->start_controls_section( 'section_card', [
            'label' => esc_html__( 'Card Content', 'e42-articles' ),
        ] );

        $acf_active = class_exists( 'ACF' ) || function_exists( 'get_field' );

        if ( $acf_active ) {
            $this->add_control( 'acf_notice', [
                'type'      => \Elementor\Controls_Manager::RAW_HTML,
                'raw'       => '<em style="color:#8cc63f;">' . esc_html__( '✓ ACF detected — you can replace any card field with a custom ACF field by entering its name below.', 'e42-articles' ) . '</em>',
                'content_classes' => 'elementor-panel-alert elementor-panel-alert-info',
            ] );
        }

        /* --- CATEGORY -------------------------------------- */
        $this->add_control( 'show_category', [
            'label'        => esc_html__( 'Show category', 'e42-articles' ),
            'type'         => \Elementor\Controls_Manager::SWITCHER,
            'default'      => 'yes',
            'return_value' => 'yes',
        ] );

        $this->add_control( 'category_source', [
            'label'     => esc_html__( 'Category source', 'e42-articles' ),
            'type'      => \Elementor\Controls_Manager::SELECT,
            'default'   => 'taxonomy',
            'options'   => [
                'taxonomy' => esc_html__( 'Taxonomy (default)', 'e42-articles' ),
                'acf'      => esc_html__( 'ACF field', 'e42-articles' ),
            ],
            'condition' => [ 'show_category' => 'yes' ],
        ] );

        $this->add_control( 'category_acf_field', [
            'label'       => esc_html__( 'ACF field name', 'e42-articles' ),
            'type'        => \Elementor\Controls_Manager::TEXT,
            'placeholder' => 'e.g. custom_label',
            'description' => esc_html__( 'Enter the ACF field name (slug), not the label.', 'e42-articles' ),
            'condition'   => [
                'show_category'   => 'yes',
                'category_source' => 'acf',
            ],
        ] );

        /* --- TITLE ----------------------------------------- */
        $this->add_control( 'title_heading', [
            'type'      => \Elementor\Controls_Manager::HEADING,
            'label'     => esc_html__( 'Title', 'e42-articles' ),
            'separator' => 'before',
        ] );

        $this->add_control( 'title_source', [
            'label'   => esc_html__( 'Title source', 'e42-articles' ),
            'type'    => \Elementor\Controls_Manager::SELECT,
            'default' => 'post_title',
            'options' => [
                'post_title' => esc_html__( 'Post title (default)', 'e42-articles' ),
                'acf'        => esc_html__( 'ACF field', 'e42-articles' ),
            ],
        ] );

        $this->add_control( 'title_acf_field', [
            'label'       => esc_html__( 'ACF field name', 'e42-articles' ),
            'type'        => \Elementor\Controls_Manager::TEXT,
            'placeholder' => 'e.g. custom_title',
            'condition'   => [ 'title_source' => 'acf' ],
        ] );

        /* --- DATE ------------------------------------------ */
        $this->add_control( 'date_heading', [
            'type'      => \Elementor\Controls_Manager::HEADING,
            'label'     => esc_html__( 'Date', 'e42-articles' ),
            'separator' => 'before',
        ] );

        $this->add_control( 'show_date', [
            'label'        => esc_html__( 'Show date', 'e42-articles' ),
            'type'         => \Elementor\Controls_Manager::SWITCHER,
            'default'      => 'yes',
            'return_value' => 'yes',
        ] );

        $this->add_control( 'date_source', [
            'label'     => esc_html__( 'Date source', 'e42-articles' ),
            'type'      => \Elementor\Controls_Manager::SELECT,
            'default'   => 'post_date',
            'options'   => [
                'post_date' => esc_html__( 'Publish date (default)', 'e42-articles' ),
                'acf'       => esc_html__( 'ACF date field', 'e42-articles' ),
            ],
            'condition' => [ 'show_date' => 'yes' ],
        ] );

        $this->add_control( 'date_acf_field', [
            'label'       => esc_html__( 'ACF field name', 'e42-articles' ),
            'type'        => \Elementor\Controls_Manager::TEXT,
            'placeholder' => 'e.g. event_date',
            'description' => esc_html__( 'Works with ACF Date Picker or Date Time Picker. Returned value must be a parseable date.', 'e42-articles' ),
            'condition'   => [
                'show_date'   => 'yes',
                'date_source' => 'acf',
            ],
        ] );

        $this->add_control( 'date_format', [
            'label'       => esc_html__( 'Date format', 'e42-articles' ),
            'type'        => \Elementor\Controls_Manager::TEXT,
            'default'     => 'd.m.Y',
            'description' => esc_html__( 'PHP date format. Example: d.m.Y = 10.12.2025', 'e42-articles' ),
            'condition'   => [ 'show_date' => 'yes' ],
        ] );

        /* --- IMAGE ----------------------------------------- */
        $this->add_control( 'image_heading', [
            'type'      => \Elementor\Controls_Manager::HEADING,
            'label'     => esc_html__( 'Image', 'e42-articles' ),
            'separator' => 'before',
        ] );

        $this->add_control( 'image_source', [
            'label'   => esc_html__( 'Image source', 'e42-articles' ),
            'type'    => \Elementor\Controls_Manager::SELECT,
            'default' => 'thumbnail',
            'options' => [
                'thumbnail' => esc_html__( 'Featured image (default)', 'e42-articles' ),
                'acf'       => esc_html__( 'ACF image field', 'e42-articles' ),
            ],
        ] );

        $this->add_control( 'image_acf_field', [
            'label'       => esc_html__( 'ACF field name', 'e42-articles' ),
            'type'        => \Elementor\Controls_Manager::TEXT,
            'placeholder' => 'e.g. hero_image',
            'description' => esc_html__( 'ACF Image field. Return format supported: Image Array, Image URL, or Image ID.', 'e42-articles' ),
            'condition'   => [ 'image_source' => 'acf' ],
        ] );

        /* --- LINK ------------------------------------------ */
        $this->add_control( 'link_heading', [
            'type'      => \Elementor\Controls_Manager::HEADING,
            'label'     => esc_html__( 'Link', 'e42-articles' ),
            'separator' => 'before',
        ] );

        $this->add_control( 'link_source', [
            'label'   => esc_html__( 'Link source', 'e42-articles' ),
            'type'    => \Elementor\Controls_Manager::SELECT,
            'default' => 'permalink',
            'options' => [
                'permalink' => esc_html__( 'Permalink (default)', 'e42-articles' ),
                'acf'       => esc_html__( 'ACF link/URL field', 'e42-articles' ),
                'custom'    => esc_html__( 'Custom URL (same for all cards)', 'e42-articles' ),
            ],
        ] );

        $this->add_control( 'link_acf_field', [
            'label'       => esc_html__( 'ACF field name', 'e42-articles' ),
            'type'        => \Elementor\Controls_Manager::TEXT,
            'placeholder' => 'e.g. external_url',
            'description' => esc_html__( 'Works with ACF URL, Link, Page Link, or Post Object fields.', 'e42-articles' ),
            'condition'   => [ 'link_source' => 'acf' ],
        ] );

        $this->add_control( 'link_custom_url', [
            'label'       => esc_html__( 'Custom URL', 'e42-articles' ),
            'type'        => \Elementor\Controls_Manager::URL,
            'placeholder' => 'https://example.com/contact',
            'description' => esc_html__( 'All cards will link to this URL. You can use dynamic tags {post_id}, {post_slug}, {post_title} which are replaced per post.', 'e42-articles' ),
            'default'     => [ 'url' => '', 'is_external' => '', 'nofollow' => '' ],
            'show_external' => true,
            'condition'   => [ 'link_source' => 'custom' ],
        ] );

        $this->add_control( 'link_target', [
            'label'        => esc_html__( 'Open in new tab', 'e42-articles' ),
            'type'         => \Elementor\Controls_Manager::SWITCHER,
            'default'      => '',
            'return_value' => '_blank',
            'description'  => esc_html__( 'Note: for Custom URL, also toggle the "Open in new tab" icon in the URL field itself.', 'e42-articles' ),
        ] );

        /* --- BUTTON ---------------------------------------- */
        $this->add_control( 'button_heading', [
            'type'      => \Elementor\Controls_Manager::HEADING,
            'label'     => esc_html__( 'Button', 'e42-articles' ),
            'separator' => 'before',
        ] );

        $this->add_control( 'show_button', [
            'label'        => esc_html__( 'Show button', 'e42-articles' ),
            'type'         => \Elementor\Controls_Manager::SWITCHER,
            'default'      => 'yes',
            'return_value' => 'yes',
        ] );

        /* Button TEXT source */
        $this->add_control( 'button_text_source', [
            'label'     => esc_html__( 'Button text source', 'e42-articles' ),
            'type'      => \Elementor\Controls_Manager::SELECT,
            'default'   => 'static',
            'options'   => [
                'static' => esc_html__( 'Same text for all buttons', 'e42-articles' ),
                'acf'    => esc_html__( 'ACF field (per post)', 'e42-articles' ),
            ],
            'condition' => [ 'show_button' => 'yes' ],
        ] );

        $this->add_control( 'button_text', [
            'label'     => esc_html__( 'Button text', 'e42-articles' ),
            'type'      => \Elementor\Controls_Manager::TEXT,
            'default'   => 'LEARN MORE',
            'condition' => [ 'show_button' => 'yes', 'button_text_source' => 'static' ],
        ] );

        $this->add_control( 'button_text_acf', [
            'label'       => esc_html__( 'ACF field name (text)', 'e42-articles' ),
            'type'        => \Elementor\Controls_Manager::TEXT,
            'placeholder' => 'e.g. cta_label',
            'description' => esc_html__( 'Each post can have its own button label. Falls back to "LEARN MORE" if empty.', 'e42-articles' ),
            'condition'   => [ 'show_button' => 'yes', 'button_text_source' => 'acf' ],
        ] );

        $this->add_control( 'button_text_fallback', [
            'label'     => esc_html__( 'Fallback text (if ACF empty)', 'e42-articles' ),
            'type'      => \Elementor\Controls_Manager::TEXT,
            'default'   => 'LEARN MORE',
            'condition' => [ 'show_button' => 'yes', 'button_text_source' => 'acf' ],
        ] );

        /* Button LINK source */
        $this->add_control( 'button_link_source', [
            'label'     => esc_html__( 'Button link source', 'e42-articles' ),
            'type'      => \Elementor\Controls_Manager::SELECT,
            'default'   => 'same',
            'options'   => [
                'same'      => esc_html__( 'Same as card link (default)', 'e42-articles' ),
                'permalink' => esc_html__( 'Post permalink', 'e42-articles' ),
                'acf'       => esc_html__( 'ACF field (per post)', 'e42-articles' ),
                'custom'    => esc_html__( 'Custom URL (same for all)', 'e42-articles' ),
            ],
            'description' => esc_html__( 'Choose "ACF field" for a per-post button URL (e.g. each event has its own booking link).', 'e42-articles' ),
            'condition' => [ 'show_button' => 'yes' ],
        ] );

        $this->add_control( 'button_link_acf', [
            'label'       => esc_html__( 'ACF field name (URL)', 'e42-articles' ),
            'type'        => \Elementor\Controls_Manager::TEXT,
            'placeholder' => 'e.g. booking_url',
            'description' => esc_html__( 'Works with ACF URL, Link, Page Link, or Post Object fields.', 'e42-articles' ),
            'condition'   => [ 'show_button' => 'yes', 'button_link_source' => 'acf' ],
        ] );

        $this->add_control( 'button_link_custom_url', [
            'label'       => esc_html__( 'Button custom URL', 'e42-articles' ),
            'type'        => \Elementor\Controls_Manager::URL,
            'placeholder' => 'https://example.com/book',
            'description' => esc_html__( 'All buttons use this URL. Dynamic tags supported: {post_id}, {post_slug}, {post_title}.', 'e42-articles' ),
            'default'     => [ 'url' => '', 'is_external' => '', 'nofollow' => '' ],
            'show_external' => true,
            'condition'   => [ 'show_button' => 'yes', 'button_link_source' => 'custom' ],
        ] );

        $this->add_control( 'button_target', [
            'label'        => esc_html__( 'Button open in new tab', 'e42-articles' ),
            'type'         => \Elementor\Controls_Manager::SWITCHER,
            'default'      => '',
            'return_value' => '_blank',
            'condition'    => [ 'show_button' => 'yes' ],
        ] );

        $this->add_control( 'show_button_arrow', [
            'label'        => esc_html__( 'Show button arrow', 'e42-articles' ),
            'type'         => \Elementor\Controls_Manager::SWITCHER,
            'default'      => 'yes',
            'return_value' => 'yes',
            'condition'    => [ 'show_button' => 'yes' ],
        ] );

        $this->add_responsive_control( 'button_full_width', [
            'label'        => esc_html__( 'Full-width button', 'e42-articles' ),
            'type'         => \Elementor\Controls_Manager::SWITCHER,
            'default'      => '',
            'mobile_default' => '',
            'return_value' => 'yes',
            'condition'    => [ 'show_button' => 'yes' ],
            'selectors_dictionary' => [
                ''    => 'auto',
                'yes' => '100%',
            ],
            'selectors' => [
                '{{WRAPPER}} .e42-article-button' => 'width: {{VALUE}}; justify-content: center;',
            ],
        ] );

        $this->end_controls_section();

        /* =========================================================
         *  STYLE :: LAYOUT
         * ========================================================= */
        $this->start_controls_section( 'section_style_layout', [
            'label' => esc_html__( 'Layout', 'e42-articles' ),
            'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
        ] );

        $this->add_responsive_control( 'columns_gap', [
            'label'      => esc_html__( 'Column gap', 'e42-articles' ),
            'type'       => \Elementor\Controls_Manager::SLIDER,
            'size_units' => [ 'px' ],
            'range'      => [ 'px' => [ 'min' => 0, 'max' => 100 ] ],
            'default'    => [ 'size' => 24 ],
            'selectors'  => [ '{{WRAPPER}} .e42-articles-grid' => 'column-gap: {{SIZE}}{{UNIT}};' ],
        ] );

        $this->add_responsive_control( 'row_gap', [
            'label'      => esc_html__( 'Row gap', 'e42-articles' ),
            'type'       => \Elementor\Controls_Manager::SLIDER,
            'size_units' => [ 'px' ],
            'range'      => [ 'px' => [ 'min' => 0, 'max' => 120 ] ],
            'default'    => [ 'size' => 40 ],
            'selectors'  => [ '{{WRAPPER}} .e42-articles-grid' => 'row-gap: {{SIZE}}{{UNIT}};' ],
        ] );

        $this->add_responsive_control( 'image_aspect_ratio', [
            'label'   => esc_html__( 'Image aspect ratio', 'e42-articles' ),
            'type'    => \Elementor\Controls_Manager::SELECT,
            'default' => '4-3',
            'options' => [
                '4-3'  => '4:3',
                '1-1'  => '1:1',
                '3-2'  => '3:2',
                '16-9' => '16:9',
                '3-4'  => '3:4 (portrait)',
            ],
            'selectors_dictionary' => [
                '4-3'  => '4 / 3',
                '1-1'  => '1 / 1',
                '3-2'  => '3 / 2',
                '16-9' => '16 / 9',
                '3-4'  => '3 / 4',
            ],
            'selectors' => [
                '{{WRAPPER}} .e42-article-image' => 'aspect-ratio: {{VALUE}};',
            ],
        ] );

        $this->add_responsive_control( 'image_border_radius', [
            'label'      => esc_html__( 'Image border radius', 'e42-articles' ),
            'type'       => \Elementor\Controls_Manager::SLIDER,
            'size_units' => [ 'px' ],
            'range'      => [ 'px' => [ 'min' => 0, 'max' => 50 ] ],
            'default'    => [ 'size' => 0 ],
            'selectors'  => [
                '{{WRAPPER}} .e42-article-image, {{WRAPPER}} .e42-article-image img' => 'border-radius: {{SIZE}}{{UNIT}};',
            ],
        ] );

        $this->end_controls_section();

        /* =========================================================
         *  STYLE :: HEADER
         * ========================================================= */
        $this->start_controls_section( 'section_style_header', [
            'label'     => esc_html__( 'Header', 'e42-articles' ),
            'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
            'condition' => [ 'show_header' => 'yes' ],
        ] );

        $this->add_responsive_control( 'header_align', [
            'label'   => esc_html__( 'Alignment', 'e42-articles' ),
            'type'    => \Elementor\Controls_Manager::CHOOSE,
            'default' => 'center',
            'options' => [
                'left'   => [ 'title' => esc_html__( 'Left',   'e42-articles' ), 'icon' => 'eicon-text-align-left' ],
                'center' => [ 'title' => esc_html__( 'Center', 'e42-articles' ), 'icon' => 'eicon-text-align-center' ],
                'right'  => [ 'title' => esc_html__( 'Right',  'e42-articles' ), 'icon' => 'eicon-text-align-right' ],
            ],
            'selectors' => [ '{{WRAPPER}} .e42-header' => 'text-align: {{VALUE}};' ],
        ] );

        $this->add_responsive_control( 'header_margin', [
            'label'      => esc_html__( 'Header bottom spacing', 'e42-articles' ),
            'type'       => \Elementor\Controls_Manager::SLIDER,
            'size_units' => [ 'px' ],
            'range'      => [ 'px' => [ 'min' => 0, 'max' => 120 ] ],
            'default'    => [ 'size' => 40 ],
            'selectors'  => [ '{{WRAPPER}} .e42-header' => 'margin-bottom: {{SIZE}}{{UNIT}};' ],
        ] );

        $this->add_group_control( \Elementor\Group_Control_Typography::get_type(), [
            'name'     => 'eyebrow_typography',
            'label'    => esc_html__( 'Eyebrow typography', 'e42-articles' ),
            'selector' => '{{WRAPPER}} .e42-header-eyebrow',
        ] );

        $this->add_control( 'eyebrow_color', [
            'label'     => esc_html__( 'Eyebrow color', 'e42-articles' ),
            'type'      => \Elementor\Controls_Manager::COLOR,
            'default'   => '#000000',
            'selectors' => [ '{{WRAPPER}} .e42-header-eyebrow' => 'color: {{VALUE}};' ],
        ] );

        $this->add_responsive_control( 'eyebrow_margin', [
            'label'      => esc_html__( 'Space between eyebrow & title', 'e42-articles' ),
            'type'       => \Elementor\Controls_Manager::SLIDER,
            'size_units' => [ 'px' ],
            'range'      => [ 'px' => [ 'min' => 0, 'max' => 60 ] ],
            'default'    => [ 'size' => 14 ],
            'selectors'  => [ '{{WRAPPER}} .e42-header-eyebrow' => 'margin-bottom: {{SIZE}}{{UNIT}};' ],
        ] );

        $this->add_group_control( \Elementor\Group_Control_Typography::get_type(), [
            'name'     => 'header_title_typography',
            'label'    => esc_html__( 'Title typography', 'e42-articles' ),
            'selector' => '{{WRAPPER}} .e42-header-title',
        ] );

        $this->add_control( 'header_title_color', [
            'label'     => esc_html__( 'Title color', 'e42-articles' ),
            'type'      => \Elementor\Controls_Manager::COLOR,
            'default'   => '#000000',
            'selectors' => [ '{{WRAPPER}} .e42-header-title' => 'color: {{VALUE}};' ],
        ] );

        $this->end_controls_section();

        /* =========================================================
         *  STYLE :: TABS
         * ========================================================= */
        $this->start_controls_section( 'section_style_tabs', [
            'label'     => esc_html__( 'Tabs', 'e42-articles' ),
            'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
            'condition' => [ 'show_category_tabs' => 'yes' ],
        ] );

        $this->add_group_control( \Elementor\Group_Control_Typography::get_type(), [
            'name'     => 'tabs_typography',
            'selector' => '{{WRAPPER}} .e42-tab',
        ] );

        $this->add_control( 'tab_color', [
            'label'     => esc_html__( 'Color', 'e42-articles' ),
            'type'      => \Elementor\Controls_Manager::COLOR,
            'default'   => '#999999',
            'selectors' => [ '{{WRAPPER}} .e42-tab' => 'color: {{VALUE}};' ],
        ] );

        $this->add_control( 'tab_active_color', [
            'label'     => esc_html__( 'Active color', 'e42-articles' ),
            'type'      => \Elementor\Controls_Manager::COLOR,
            'default'   => '#000000',
            'selectors' => [
                '{{WRAPPER}} .e42-tab.is-active' => 'color: {{VALUE}};',
                '{{WRAPPER}} .e42-tab.is-active::after' => 'background: {{VALUE}};',
            ],
        ] );

        $this->add_responsive_control( 'tabs_gap', [
            'label'      => esc_html__( 'Gap between tabs', 'e42-articles' ),
            'type'       => \Elementor\Controls_Manager::SLIDER,
            'size_units' => [ 'px' ],
            'range'      => [ 'px' => [ 'min' => 0, 'max' => 100 ] ],
            'default'    => [ 'size' => 40 ],
            'selectors'  => [ '{{WRAPPER}} .e42-tabs' => 'gap: {{SIZE}}{{UNIT}};' ],
        ] );

        $this->add_responsive_control( 'tabs_margin', [
            'label'      => esc_html__( 'Tabs bottom spacing', 'e42-articles' ),
            'type'       => \Elementor\Controls_Manager::SLIDER,
            'size_units' => [ 'px' ],
            'range'      => [ 'px' => [ 'min' => 0, 'max' => 120 ] ],
            'default'    => [ 'size' => 40 ],
            'selectors'  => [ '{{WRAPPER}} .e42-tabs' => 'margin-bottom: {{SIZE}}{{UNIT}};' ],
        ] );

        $this->add_responsive_control( 'tabs_align', [
            'label'   => esc_html__( 'Alignment', 'e42-articles' ),
            'type'    => \Elementor\Controls_Manager::CHOOSE,
            'default' => 'center',
            'options' => [
                'flex-start' => [ 'title' => esc_html__( 'Left',   'e42-articles' ), 'icon' => 'eicon-text-align-left' ],
                'center'     => [ 'title' => esc_html__( 'Center', 'e42-articles' ), 'icon' => 'eicon-text-align-center' ],
                'flex-end'   => [ 'title' => esc_html__( 'Right',  'e42-articles' ), 'icon' => 'eicon-text-align-right' ],
            ],
            'selectors' => [ '{{WRAPPER}} .e42-tabs' => 'justify-content: {{VALUE}};' ],
        ] );

        $this->end_controls_section();

        /* =========================================================
         *  STYLE :: DATE FILTER
         * ========================================================= */
        $this->start_controls_section( 'section_style_date_filter', [
            'label'     => esc_html__( 'Date Filter', 'e42-articles' ),
            'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
            'condition' => [ 'show_date_filter' => 'yes' ],
        ] );

        $this->add_group_control( \Elementor\Group_Control_Typography::get_type(), [
            'name'     => 'date_filter_typography',
            'selector' => '{{WRAPPER}} .e42-filter-button',
        ] );

        $this->add_control( 'date_filter_color', [
            'label'     => esc_html__( 'Color', 'e42-articles' ),
            'type'      => \Elementor\Controls_Manager::COLOR,
            'default'   => '#000000',
            'selectors' => [
                '{{WRAPPER}} .e42-filter-button, {{WRAPPER}} .e42-filter-icon' => 'color: {{VALUE}};',
            ],
        ] );

        $this->end_controls_section();

        /* =========================================================
         *  STYLE :: CATEGORY (card)
         * ========================================================= */
        $this->start_controls_section( 'section_style_category', [
            'label'     => esc_html__( 'Card · Category', 'e42-articles' ),
            'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
            'condition' => [ 'show_category' => 'yes' ],
        ] );

        $this->add_group_control( \Elementor\Group_Control_Typography::get_type(), [
            'name'     => 'category_typography',
            'selector' => '{{WRAPPER}} .e42-article-category',
        ] );

        $this->add_control( 'category_color', [
            'label'     => esc_html__( 'Color', 'e42-articles' ),
            'type'      => \Elementor\Controls_Manager::COLOR,
            'default'   => '#888888',
            'selectors' => [ '{{WRAPPER}} .e42-article-category' => 'color: {{VALUE}};' ],
        ] );

        $this->end_controls_section();

        /* =========================================================
         *  STYLE :: TITLE (card)
         * ========================================================= */
        $this->start_controls_section( 'section_style_title', [
            'label' => esc_html__( 'Card · Title', 'e42-articles' ),
            'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
        ] );

        $this->add_group_control( \Elementor\Group_Control_Typography::get_type(), [
            'name'     => 'title_typography',
            'selector' => '{{WRAPPER}} .e42-article-title',
        ] );

        $this->add_control( 'title_color', [
            'label'     => esc_html__( 'Color', 'e42-articles' ),
            'type'      => \Elementor\Controls_Manager::COLOR,
            'default'   => '#000000',
            'selectors' => [ '{{WRAPPER}} .e42-article-title, {{WRAPPER}} .e42-article-title a' => 'color: {{VALUE}};' ],
        ] );

        $this->end_controls_section();

        /* =========================================================
         *  STYLE :: DATE (card)
         * ========================================================= */
        $this->start_controls_section( 'section_style_date', [
            'label'     => esc_html__( 'Card · Date', 'e42-articles' ),
            'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
            'condition' => [ 'show_date' => 'yes' ],
        ] );

        $this->add_group_control( \Elementor\Group_Control_Typography::get_type(), [
            'name'     => 'date_typography',
            'selector' => '{{WRAPPER}} .e42-article-date',
        ] );

        $this->add_control( 'date_color', [
            'label'     => esc_html__( 'Color', 'e42-articles' ),
            'type'      => \Elementor\Controls_Manager::COLOR,
            'default'   => '#333333',
            'selectors' => [ '{{WRAPPER}} .e42-article-date' => 'color: {{VALUE}};' ],
        ] );

        $this->end_controls_section();

        /* =========================================================
         *  STYLE :: BUTTON
         * ========================================================= */
        $this->start_controls_section( 'section_style_button', [
            'label'     => esc_html__( 'Card · Button', 'e42-articles' ),
            'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
            'condition' => [ 'show_button' => 'yes' ],
        ] );

        $this->add_group_control( \Elementor\Group_Control_Typography::get_type(), [
            'name'     => 'button_typography',
            'selector' => '{{WRAPPER}} .e42-article-button',
        ] );

        $this->start_controls_tabs( 'button_tabs' );

        $this->start_controls_tab( 'button_normal', [ 'label' => esc_html__( 'Normal', 'e42-articles' ) ] );

        $this->add_control( 'button_color', [
            'label'     => esc_html__( 'Text color', 'e42-articles' ),
            'type'      => \Elementor\Controls_Manager::COLOR,
            'default'   => '#000000',
            'selectors' => [ '{{WRAPPER}} .e42-article-button' => 'color: {{VALUE}};' ],
        ] );

        $this->add_control( 'button_bg', [
            'label'     => esc_html__( 'Background', 'e42-articles' ),
            'type'      => \Elementor\Controls_Manager::COLOR,
            'default'   => '',
            'selectors' => [ '{{WRAPPER}} .e42-article-button' => 'background-color: {{VALUE}};' ],
        ] );

        $this->add_control( 'button_border_color', [
            'label'     => esc_html__( 'Border color', 'e42-articles' ),
            'type'      => \Elementor\Controls_Manager::COLOR,
            'default'   => '#000000',
            'selectors' => [ '{{WRAPPER}} .e42-article-button' => 'border-color: {{VALUE}} !important;' ],
        ] );

        $this->end_controls_tab();

        $this->start_controls_tab( 'button_hover', [ 'label' => esc_html__( 'Hover', 'e42-articles' ) ] );

        $this->add_control( 'button_color_hover', [
            'label'     => esc_html__( 'Text color', 'e42-articles' ),
            'type'      => \Elementor\Controls_Manager::COLOR,
            'default'   => '#ffffff',
            'selectors' => [ '{{WRAPPER}} .e42-article-button:hover' => 'color: {{VALUE}};' ],
        ] );

        $this->add_control( 'button_bg_hover', [
            'label'     => esc_html__( 'Background', 'e42-articles' ),
            'type'      => \Elementor\Controls_Manager::COLOR,
            'default'   => '#000000',
            'selectors' => [ '{{WRAPPER}} .e42-article-button:hover' => 'background-color: {{VALUE}};' ],
        ] );

        $this->add_control( 'button_border_color_hover', [
            'label'     => esc_html__( 'Border color', 'e42-articles' ),
            'type'      => \Elementor\Controls_Manager::COLOR,
            'default'   => '#000000',
            'selectors' => [ '{{WRAPPER}} .e42-article-button:hover' => 'border-color: {{VALUE}} !important;' ],
        ] );

        $this->end_controls_tab();

        $this->end_controls_tabs();

        $this->add_control( 'button_border_width', [
            'label'      => esc_html__( 'Border width', 'e42-articles' ),
            'type'       => \Elementor\Controls_Manager::SLIDER,
            'size_units' => [ 'px' ],
            'range'      => [ 'px' => [ 'min' => 0, 'max' => 10 ] ],
            'default'    => [ 'size' => 1 ],
            'selectors'  => [
                '{{WRAPPER}} .e42-article-button' => 'border-width: {{SIZE}}{{UNIT}} !important; border-style: solid !important;',
            ],
        ] );

        $this->add_responsive_control( 'button_padding', [
            'label'      => esc_html__( 'Padding', 'e42-articles' ),
            'type'       => \Elementor\Controls_Manager::DIMENSIONS,
            'size_units' => [ 'px', 'em' ],
            'default'    => [ 'top' => '10', 'right' => '16', 'bottom' => '10', 'left' => '16', 'unit' => 'px', 'isLinked' => false ],
            'selectors'  => [
                '{{WRAPPER}} .e42-article-button' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ] );

        $this->add_control( 'button_border_radius', [
            'label'      => esc_html__( 'Border radius', 'e42-articles' ),
            'type'       => \Elementor\Controls_Manager::SLIDER,
            'size_units' => [ 'px' ],
            'default'    => [ 'size' => 2 ],
            'selectors'  => [ '{{WRAPPER}} .e42-article-button' => 'border-radius: {{SIZE}}{{UNIT}};' ],
        ] );

        $this->end_controls_section();
    }

    protected function render() {
        $s = $this->get_settings_for_display();

        // Resolve post type + taxonomy with safe fallbacks
        $post_type = ! empty( $s['post_type'] ) && post_type_exists( $s['post_type'] ) ? $s['post_type'] : 'post';
        $taxonomy  = ! empty( $s['taxonomy'] ) && taxonomy_exists( $s['taxonomy'] )    ? $s['taxonomy']  : '';

        // If the chosen taxonomy is not attached to the chosen post type, disable it
        if ( $taxonomy && ! in_array( $taxonomy, get_object_taxonomies( $post_type ), true ) ) {
            $taxonomy = '';
        }

        // Resolve terms that populate the tabs
        $tab_categories = [];
        if ( $taxonomy ) {
            $term_args = [ 'taxonomy' => $taxonomy, 'hide_empty' => true ];
            if ( ! empty( $s['categories_filter'] ) ) {
                $term_args['slug'] = (array) $s['categories_filter'];
            }
            $found_terms = get_terms( $term_args );
            if ( ! is_wp_error( $found_terms ) ) { $tab_categories = $found_terms; }
        }

        // Initial query
        $query_args = [
            'post_type'      => $post_type,
            'post_status'    => 'publish',
            'posts_per_page' => intval( $s['posts_per_page'] ),
            'orderby'        => $s['orderby'],
            'order'          => $s['order'],
        ];
        if ( $taxonomy && ! empty( $s['categories_filter'] ) ) {
            $query_args['tax_query'] = [ [
                'taxonomy' => $taxonomy,
                'field'    => 'slug',
                'terms'    => (array) $s['categories_filter'],
            ] ];
        }
        $query = new WP_Query( $query_args );

        // Build unique months list for date filter
        $months = [];
        if ( 'yes' === $s['show_date_filter'] ) {
            global $wpdb;
            $extra_where = '';
            if ( $taxonomy && ! empty( $s['categories_filter'] ) ) {
                $slugs        = array_map( 'sanitize_title', (array) $s['categories_filter'] );
                $placeholders = implode( ',', array_fill( 0, count( $slugs ), '%s' ) );
                $params       = array_merge( [ $taxonomy ], $slugs );
                $extra_where  = $wpdb->prepare(
                    " AND ID IN (
                        SELECT tr.object_id FROM {$wpdb->term_relationships} tr
                        INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
                        INNER JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
                        WHERE tt.taxonomy = %s AND t.slug IN ($placeholders)
                    )",
                    $params
                );
            }
            $sql = $wpdb->prepare(
                "SELECT DISTINCT YEAR(post_date) AS y, MONTH(post_date) AS m
                 FROM {$wpdb->posts}
                 WHERE post_status = 'publish' AND post_type = %s
                 {$extra_where}
                 ORDER BY y DESC, m DESC",
                $post_type
            );
            $rows = $wpdb->get_results( $sql ); // @phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- safe: composed with placeholders above

            foreach ( $rows as $r ) {
                $val  = sprintf( '%04d-%02d', $r->y, $r->m );
                $label = date_i18n( 'F Y', mktime( 0, 0, 0, (int) $r->m, 1, (int) $r->y ) );
                $months[ $val ] = $label;
            }
        }

        $allowed_cats = ! empty( $s['categories_filter'] ) ? implode( ',', (array) $s['categories_filter'] ) : '';
        ?>
        <div class="e42-articles-widget"
             data-per-page="<?php echo esc_attr( $s['posts_per_page'] ); ?>"
             data-post-type="<?php echo esc_attr( $post_type ); ?>"
             data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"
             data-orderby="<?php echo esc_attr( $s['orderby'] ); ?>"
             data-order="<?php echo esc_attr( $s['order'] ); ?>"
             data-allowed-cats="<?php echo esc_attr( $allowed_cats ); ?>"
             data-show-category="<?php echo esc_attr( $s['show_category'] ); ?>"
             data-show-date="<?php echo esc_attr( $s['show_date'] ); ?>"
             data-show-button="<?php echo esc_attr( $s['show_button'] ); ?>"
             data-show-arrow="<?php echo esc_attr( $s['show_button_arrow'] ); ?>"
             data-date-format="<?php echo esc_attr( $s['date_format'] ); ?>"
             data-button-text="<?php echo esc_attr( $s['button_text'] ); ?>"
             data-category-source="<?php echo esc_attr( ( isset( $s['category_source'] ) ? $s['category_source'] : 'taxonomy' ) ); ?>"
             data-category-acf="<?php echo esc_attr( ( isset( $s['category_acf_field'] ) ? $s['category_acf_field'] : '' ) ); ?>"
             data-title-source="<?php echo esc_attr( ( isset( $s['title_source'] ) ? $s['title_source'] : 'post_title' ) ); ?>"
             data-title-acf="<?php echo esc_attr( ( isset( $s['title_acf_field'] ) ? $s['title_acf_field'] : '' ) ); ?>"
             data-date-source="<?php echo esc_attr( ( isset( $s['date_source'] ) ? $s['date_source'] : 'post_date' ) ); ?>"
             data-date-acf="<?php echo esc_attr( ( isset( $s['date_acf_field'] ) ? $s['date_acf_field'] : '' ) ); ?>"
             data-image-source="<?php echo esc_attr( ( isset( $s['image_source'] ) ? $s['image_source'] : 'thumbnail' ) ); ?>"
             data-image-acf="<?php echo esc_attr( ( isset( $s['image_acf_field'] ) ? $s['image_acf_field'] : '' ) ); ?>"
             data-link-source="<?php echo esc_attr( ( isset( $s['link_source'] ) ? $s['link_source'] : 'permalink' ) ); ?>"
             data-link-acf="<?php echo esc_attr( ( isset( $s['link_acf_field'] ) ? $s['link_acf_field'] : '' ) ); ?>"
             data-link-custom-url="<?php echo esc_attr( ( isset( $s['link_custom_url']['url'] ) ? $s['link_custom_url']['url'] : '' ) ); ?>"
             data-link-custom-ext="<?php echo esc_attr( ( ! empty( $s['link_custom_url']['is_external'] ) ? '1' : '' ) ); ?>"
             data-link-custom-nofollow="<?php echo esc_attr( ( ! empty( $s['link_custom_url']['nofollow'] ) ? '1' : '' ) ); ?>"
             data-link-target="<?php echo esc_attr( ( isset( $s['link_target'] ) ? $s['link_target'] : '' ) ); ?>"
             data-btn-text-source="<?php echo esc_attr( ( isset( $s['button_text_source'] ) ? $s['button_text_source'] : 'static' ) ); ?>"
             data-btn-text-acf="<?php echo esc_attr( ( isset( $s['button_text_acf'] ) ? $s['button_text_acf'] : '' ) ); ?>"
             data-btn-text-fallback="<?php echo esc_attr( ( isset( $s['button_text_fallback'] ) ? $s['button_text_fallback'] : 'LEARN MORE' ) ); ?>"
             data-btn-link-source="<?php echo esc_attr( ( isset( $s['button_link_source'] ) ? $s['button_link_source'] : 'same' ) ); ?>"
             data-btn-link-acf="<?php echo esc_attr( ( isset( $s['button_link_acf'] ) ? $s['button_link_acf'] : '' ) ); ?>"
             data-btn-link-custom-url="<?php echo esc_attr( ( isset( $s['button_link_custom_url']['url'] ) ? $s['button_link_custom_url']['url'] : '' ) ); ?>"
             data-btn-link-custom-ext="<?php echo esc_attr( ( ! empty( $s['button_link_custom_url']['is_external'] ) ? '1' : '' ) ); ?>"
             data-btn-link-custom-nofollow="<?php echo esc_attr( ( ! empty( $s['button_link_custom_url']['nofollow'] ) ? '1' : '' ) ); ?>"
             data-btn-target="<?php echo esc_attr( ( isset( $s['button_target'] ) ? $s['button_target'] : '' ) ); ?>">

            <?php if ( 'yes' === $s['show_header'] && ( ! empty( $s['eyebrow_text'] ) || ! empty( $s['title_text'] ) ) ) :
                $title_tag = in_array( $s['title_tag'], [ 'h1','h2','h3','h4','div' ], true ) ? $s['title_tag'] : 'h2';
                ?>
                <header class="e42-header">
                    <?php if ( ! empty( $s['eyebrow_text'] ) ) : ?>
                        <span class="e42-header-eyebrow"><?php echo esc_html( $s['eyebrow_text'] ); ?></span>
                    <?php endif; ?>
                    <?php if ( ! empty( $s['title_text'] ) ) : ?>
                        <<?php echo esc_html( $title_tag ); ?> class="e42-header-title"><?php echo esc_html( $s['title_text'] ); ?></<?php echo esc_html( $title_tag ); ?>>
                    <?php endif; ?>
                </header>
            <?php endif; ?>

            <?php if ( 'yes' === $s['show_category_tabs'] && ! empty( $tab_categories ) ) : ?>
                <nav class="e42-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Filter by category', 'e42-articles' ); ?>">
                    <button type="button" class="e42-tab is-active" data-category="all" role="tab" aria-selected="true">
                        <?php echo esc_html( $s['all_label'] ); ?>
                    </button>
                    <?php foreach ( $tab_categories as $c ) : ?>
                        <button type="button" class="e42-tab" data-category="<?php echo esc_attr( $c->slug ); ?>" role="tab" aria-selected="false">
                            <?php echo esc_html( strtoupper( $c->name ) ); ?>
                        </button>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>

            <?php if ( 'yes' === $s['show_date_filter'] && ! empty( $months ) ) : ?>
                <div class="e42-filter-bar">
                    <div class="e42-filter-trigger">
                        <button type="button" class="e42-filter-button" aria-haspopup="listbox" aria-expanded="false">
                            <span class="e42-filter-text"><?php echo esc_html( $s['date_filter_label'] ); ?></span>
                            <svg class="e42-filter-icon" xmlns="http://www.w3.org/2000/svg" width="19" height="19" viewBox="0 0 19 19" fill="none" aria-hidden="true">
                                <path d="M0.5 9.04375C0.5 5.64985 0.5 3.95245 1.5548 2.89855C2.6096 1.84465 4.3061 1.84375 7.7 1.84375H11.3C14.6939 1.84375 16.3913 1.84375 17.4452 2.89855C18.4991 3.95335 18.5 5.64985 18.5 9.04375V10.8438C18.5 14.2377 18.5 15.935 17.4452 16.9889C16.3904 18.0428 14.6939 18.0438 11.3 18.0438H7.7C4.3061 18.0438 2.6087 18.0437 1.5548 16.9889C0.5009 15.9341 0.5 14.2377 0.5 10.8438V9.04375Z" stroke="currentColor"/>
                                <path d="M5.00117 1.85V0.5M14.0012 1.85V0.5M0.951172 6.35H18.0512" stroke="currentColor" stroke-linecap="round"/>
                                <path d="M14.8996 13.5469C14.8996 13.7856 14.8048 14.0145 14.636 14.1833C14.4672 14.3521 14.2383 14.4469 13.9996 14.4469C13.7609 14.4469 13.532 14.3521 13.3632 14.1833C13.1944 14.0145 13.0996 13.7856 13.0996 13.5469C13.0996 13.3082 13.1944 13.0793 13.3632 12.9105C13.532 12.7417 13.7609 12.6469 13.9996 12.6469C14.2383 12.6469 14.4672 12.7417 14.636 12.9105C14.8048 13.0793 14.8996 13.3082 14.8996 13.5469ZM14.8996 9.94688C14.8996 10.1856 14.8048 10.4145 14.636 10.5833C14.4672 10.7521 14.2383 10.8469 13.9996 10.8469C13.7609 10.8469 13.532 10.7521 13.3632 10.5833C13.1944 10.4145 13.0996 10.1856 13.0996 9.94688C13.0996 9.70818 13.1944 9.47926 13.3632 9.31048C13.532 9.1417 13.7609 9.04688 13.9996 9.04688C14.2383 9.04688 14.4672 9.1417 14.636 9.31048C14.8048 9.47926 14.8996 9.70818 14.8996 9.94688ZM10.3996 13.5469C10.3996 13.7856 10.3048 14.0145 10.136 14.1833C9.96722 14.3521 9.7383 14.4469 9.49961 14.4469C9.26091 14.4469 9.032 14.3521 8.86321 14.1833C8.69443 14.0145 8.59961 13.7856 8.59961 13.5469C8.59961 13.3082 8.69443 13.0793 8.86321 12.9105C9.032 12.7417 9.26091 12.6469 9.49961 12.6469C9.7383 12.6469 9.96722 12.7417 10.136 12.9105C10.3048 13.0793 10.3996 13.3082 10.3996 13.5469ZM10.3996 9.94688C10.3996 10.1856 10.3048 10.4145 10.136 10.5833C9.96722 10.7521 9.7383 10.8469 9.49961 10.8469C9.26091 10.8469 9.032 10.7521 8.86321 10.5833C8.69443 10.4145 8.59961 10.1856 8.59961 9.94688C8.59961 9.70818 8.69443 9.47926 8.86321 9.31048C9.032 9.1417 9.26091 9.04688 9.49961 9.04688C9.7383 9.04688 9.96722 9.1417 10.136 9.31048C10.3048 9.47926 10.3996 9.70818 10.3996 9.94688ZM5.89961 13.5469C5.89961 13.7856 5.80479 14.0145 5.63601 14.1833C5.46722 14.3521 5.2383 14.4469 4.99961 14.4469C4.76091 14.4469 4.532 14.3521 4.36321 14.1833C4.19443 14.0145 4.09961 13.7856 4.09961 13.5469C4.09961 13.3082 4.19443 13.0793 4.36321 12.9105C4.532 12.7417 4.76091 12.6469 4.99961 12.6469C5.2383 12.6469 5.46722 12.7417 5.63601 12.9105C5.80479 13.0793 5.89961 13.3082 5.89961 13.5469ZM5.89961 9.94688C5.89961 10.1856 5.80479 10.4145 5.63601 10.5833C5.46722 10.7521 5.2383 10.8469 4.99961 10.8469C4.76091 10.8469 4.532 10.7521 4.36321 10.5833C4.19443 10.4145 4.09961 10.1856 4.09961 9.94688C4.09961 9.70818 4.19443 9.47926 4.36321 9.31048C4.532 9.1417 4.76091 9.04688 4.99961 9.04688C5.2383 9.04688 5.46722 9.1417 5.63601 9.31048C5.80479 9.47926 5.89961 9.70818 5.89961 9.94688Z" fill="currentColor"/>
                            </svg>
                        </button>
                        <ul class="e42-filter-menu" role="listbox" hidden>
                            <li class="e42-filter-option is-active" role="option" data-value="" aria-selected="true"><?php esc_html_e( 'All dates', 'e42-articles' ); ?></li>
                            <?php foreach ( $months as $val => $label ) : ?>
                                <li class="e42-filter-option" role="option" data-value="<?php echo esc_attr( $val ); ?>" aria-selected="false"><?php echo esc_html( $label ); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <span class="e42-filter-active" hidden>
                        <span class="e42-filter-active-text"></span>
                        <button type="button" class="e42-filter-clear" aria-label="<?php esc_attr_e( 'Clear date filter', 'e42-articles' ); ?>">&times;</button>
                    </span>
                </div>
            <?php endif; ?>

            <div class="e42-articles-grid">
                <?php if ( $query->have_posts() ) : ?>
                    <?php while ( $query->have_posts() ) : $query->the_post(); ?>
                        <?php $this->render_card( $s ); ?>
                    <?php endwhile; wp_reset_postdata(); ?>
                <?php else : ?>
                    <div class="e42-no-results"><?php esc_html_e( 'No articles found.', 'e42-articles' ); ?></div>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    private function render_card( $s ) {
        $post_id  = get_the_ID();
        $taxonomy = ! empty( $s['taxonomy'] ) && taxonomy_exists( $s['taxonomy'] ) ? $s['taxonomy'] : '';

        $cat_name   = self::resolve_category( $post_id, ( isset( $s['category_source'] ) ? $s['category_source'] : 'taxonomy' ), ( isset( $s['category_acf_field'] ) ? $s['category_acf_field'] : '' ), $taxonomy );
        $title      = self::resolve_title( $post_id, ( isset( $s['title_source'] ) ? $s['title_source'] : 'post_title' ), ( isset( $s['title_acf_field'] ) ? $s['title_acf_field'] : '' ) );
        $date_str   = self::resolve_date( $post_id, ( isset( $s['date_source'] ) ? $s['date_source'] : 'post_date' ), ( isset( $s['date_acf_field'] ) ? $s['date_acf_field'] : '' ), ( isset( $s['date_format'] ) ? $s['date_format'] : 'd.m.Y' ) );
        $image      = self::resolve_image( $post_id, ( isset( $s['image_source'] ) ? $s['image_source'] : 'thumbnail' ), ( isset( $s['image_acf_field'] ) ? $s['image_acf_field'] : '' ) );

        /* --- Card-level link --- */
        $link_info  = self::resolve_link(
            $post_id,
            ( isset( $s['link_source'] ) ? $s['link_source'] : 'permalink' ),
            ( isset( $s['link_acf_field'] ) ? $s['link_acf_field'] : '' ),
            ( isset( $s['link_custom_url'] ) && is_array( $s['link_custom_url'] ) ) ? $s['link_custom_url'] : []
        );
        $link    = $link_info['url'];
        $target  = ! empty( $s['link_target'] ) ? $s['link_target'] : $link_info['target'];
        $rel     = ( '_blank' === $target ) ? trim( 'noopener noreferrer ' . $link_info['rel'] ) : $link_info['rel'];
        $target_attr = $target ? ' target="' . esc_attr( $target ) . '" rel="' . esc_attr( $rel ) . '"' : ( $rel ? ' rel="' . esc_attr( $rel ) . '"' : '' );

        /* --- Button-specific link + text --- */
        $btn_link_info = self::resolve_button_link(
            $post_id,
            ( isset( $s['button_link_source'] ) ? $s['button_link_source'] : 'same' ),
            ( isset( $s['button_link_acf'] ) ? $s['button_link_acf'] : '' ),
            ( isset( $s['button_link_custom_url'] ) && is_array( $s['button_link_custom_url'] ) ) ? $s['button_link_custom_url'] : [],
            $link_info
        );
        $btn_link   = $btn_link_info['url'];
        $btn_target = ! empty( $s['button_target'] ) ? $s['button_target'] : $btn_link_info['target'];
        $btn_rel    = ( '_blank' === $btn_target ) ? trim( 'noopener noreferrer ' . $btn_link_info['rel'] ) : $btn_link_info['rel'];
        $btn_target_attr = $btn_target ? ' target="' . esc_attr( $btn_target ) . '" rel="' . esc_attr( $btn_rel ) . '"' : ( $btn_rel ? ' rel="' . esc_attr( $btn_rel ) . '"' : '' );

        $btn_text = self::resolve_button_text(
            $post_id,
            ( isset( $s['button_text_source'] ) ? $s['button_text_source'] : 'static' ),
            ( isset( $s['button_text'] ) ? $s['button_text'] : 'LEARN MORE' ),
            ( isset( $s['button_text_acf'] ) ? $s['button_text_acf'] : '' ),
            ( isset( $s['button_text_fallback'] ) ? $s['button_text_fallback'] : 'LEARN MORE' )
        );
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
                <?php if ( 'yes' === $s['show_category'] && $cat_name ) : ?>
                    <span class="e42-article-category"><?php echo esc_html( strtoupper( $cat_name ) ); ?></span>
                <?php endif; ?>
                <h3 class="e42-article-title">
                    <a href="<?php echo esc_url( $link ); ?>"<?php echo $target_attr; ?>><?php echo esc_html( $title ); ?></a>
                </h3>
                <?php if ( 'yes' === $s['show_date'] && $date_str ) : ?>
                    <span class="e42-article-date"><?php echo esc_html( $date_str ); ?></span>
                <?php endif; ?>
                <?php if ( 'yes' === $s['show_button'] && $btn_link ) : ?>
                    <a href="<?php echo esc_url( $btn_link ); ?>" class="e42-article-button"<?php echo $btn_target_attr; ?>>
                        <?php echo esc_html( $btn_text ); ?>
                        <?php if ( 'yes' === $s['show_button_arrow'] ) : ?>
                            <svg class="e42-arrow" xmlns="http://www.w3.org/2000/svg" width="5" height="9" viewBox="0 0 5 9" fill="none" aria-hidden="true"><path d="M4.76172 4.01244L0.000498383 8.02182L0.000498301 0.00306565L4.76172 4.01244Z" fill="currentColor"/></svg>
                        <?php endif; ?>
                    </a>
                <?php endif; ?>
            </div>
        </article>
        <?php
    }
}
