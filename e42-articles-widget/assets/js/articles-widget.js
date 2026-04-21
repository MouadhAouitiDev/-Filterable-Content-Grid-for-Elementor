/**
 * E42 Articles Widget — Frontend JS
 * AJAX filtering by category + date (custom dropdown, no native select).
 */
(function ($) {
    'use strict';

    function initWidget($widget) {
        if (!$widget.length || $widget.data('e42-initialized')) return;
        $widget.data('e42-initialized', true);

        var $grid        = $widget.find('.e42-articles-grid');
        var $filterMenu  = $widget.find('.e42-filter-menu');
        var $activePill  = $widget.find('.e42-filter-active');
        var $activeText  = $widget.find('.e42-filter-active-text');

        var state = {
            category: 'all',
            date: '',
            dateLabel: ''
        };

        var payloadBase = {
            action:         'e42_filter_articles',
            nonce:          (window.e42Articles && e42Articles.nonce) || '',
            posts_per_page: parseInt($widget.attr('data-per-page'), 10) || 6,
            post_type:      $widget.attr('data-post-type') || 'post',
            taxonomy:       $widget.attr('data-taxonomy')  || '',
            orderby:        $widget.attr('data-orderby') || 'date',
            order:          $widget.attr('data-order')   || 'DESC',
            allowed_cats:   $widget.attr('data-allowed-cats') || '',
            show_category:  $widget.attr('data-show-category') || 'yes',
            show_date:      $widget.attr('data-show-date')     || 'yes',
            show_button:    $widget.attr('data-show-button')   || 'yes',
            show_arrow:     $widget.attr('data-show-arrow')    || 'yes',
            date_format:    $widget.attr('data-date-format')   || 'd.m.Y',
            button_text:    $widget.attr('data-button-text')   || 'Learn More',
            // ACF source params
            category_source: $widget.attr('data-category-source') || 'taxonomy',
            category_acf:    $widget.attr('data-category-acf')    || '',
            title_source:    $widget.attr('data-title-source')    || 'post_title',
            title_acf:       $widget.attr('data-title-acf')       || '',
            date_source:     $widget.attr('data-date-source')     || 'post_date',
            date_acf:        $widget.attr('data-date-acf')        || '',
            image_source:    $widget.attr('data-image-source')    || 'thumbnail',
            image_acf:       $widget.attr('data-image-acf')       || '',
            link_source:     $widget.attr('data-link-source')     || 'permalink',
            link_acf:        $widget.attr('data-link-acf')        || '',
            link_custom_url:      $widget.attr('data-link-custom-url')      || '',
            link_custom_ext:      $widget.attr('data-link-custom-ext')      || '',
            link_custom_nofollow: $widget.attr('data-link-custom-nofollow') || '',
            link_target:     $widget.attr('data-link-target')     || '',
            // Button-specific per-card controls
            btn_text_source:          $widget.attr('data-btn-text-source')          || 'static',
            btn_text_acf:             $widget.attr('data-btn-text-acf')             || '',
            btn_text_fallback:        $widget.attr('data-btn-text-fallback')        || 'LEARN MORE',
            btn_link_source:          $widget.attr('data-btn-link-source')          || 'same',
            btn_link_acf:             $widget.attr('data-btn-link-acf')             || '',
            btn_link_custom_url:      $widget.attr('data-btn-link-custom-url')      || '',
            btn_link_custom_ext:      $widget.attr('data-btn-link-custom-ext')      || '',
            btn_link_custom_nofollow: $widget.attr('data-btn-link-custom-nofollow') || '',
            btn_target:               $widget.attr('data-btn-target')               || ''
        };

        function fetchArticles() {
            if (!window.e42Articles || !e42Articles.ajaxUrl) {
                console.error('[E42] e42Articles config missing - script not enqueued?');
                return;
            }
            $grid.addClass('is-loading');

            $.ajax({
                url:  e42Articles.ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: $.extend({}, payloadBase, {
                    category: state.category,
                    date:     state.date
                })
            })
            .done(function (res) {
                if (res && res.success && res.data && typeof res.data.html !== 'undefined') {
                    $grid.html(res.data.html);
                } else {
                    console.warn('[E42] AJAX returned unexpected shape', res);
                    $grid.html('<div class="e42-no-results">' +
                        ((window.e42Articles && e42Articles.i18n && e42Articles.i18n.noResults) || 'No articles found.') +
                        '</div>');
                }
            })
            .fail(function (xhr, status, err) {
                console.error('[E42] AJAX failed:', status, err, xhr && xhr.responseText);
                $grid.html('<div class="e42-no-results">' +
                    ((window.e42Articles && e42Articles.i18n && e42Articles.i18n.error) || 'Something went wrong.') +
                    '</div>');
            })
            .always(function () {
                $grid.removeClass('is-loading');
            });
        }

        function updateActivePill() {
            if (state.date) {
                $activeText.text(state.dateLabel);
                $activePill.prop('hidden', false);
            } else {
                $activeText.text('');
                $activePill.prop('hidden', true);
            }
        }

        function openMenu() {
            $filterMenu.prop('hidden', false);
            $widget.find('.e42-filter-button').attr('aria-expanded', 'true');
        }
        function closeMenu() {
            $filterMenu.prop('hidden', true);
            $widget.find('.e42-filter-button').attr('aria-expanded', 'false');
        }
        function toggleMenu() {
            if ($filterMenu.prop('hidden')) { openMenu(); } else { closeMenu(); }
        }

        // --- Event delegation from widget root (survives DOM re-renders) ---

        // Category tab click
        $widget.on('click', '.e42-tab', function (e) {
            e.preventDefault();
            var $btn = $(this);
            if ($btn.hasClass('is-active')) return;
            $widget.find('.e42-tab').removeClass('is-active').attr('aria-selected', 'false');
            $btn.addClass('is-active').attr('aria-selected', 'true');
            state.category = String($btn.attr('data-category') || 'all');
            fetchArticles();
        });

        // Filter button → toggle menu
        $widget.on('click', '.e42-filter-button', function (e) {
            e.preventDefault();
            e.stopPropagation();
            toggleMenu();
        });

        // Option click → select
        $widget.on('click', '.e42-filter-option', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var $opt = $(this);
            var val   = String($opt.attr('data-value') || '');
            var label = $.trim($opt.text());

            $widget.find('.e42-filter-option').removeClass('is-active').attr('aria-selected', 'false');
            $opt.addClass('is-active').attr('aria-selected', 'true');

            state.date      = val;
            state.dateLabel = val ? label : '';

            closeMenu();
            updateActivePill();
            fetchArticles();
        });

        // Clear pill
        $widget.on('click', '.e42-filter-clear', function (e) {
            e.preventDefault();
            e.stopPropagation();
            state.date      = '';
            state.dateLabel = '';
            var $opts = $widget.find('.e42-filter-option');
            $opts.removeClass('is-active').attr('aria-selected', 'false');
            $opts.filter('[data-value=""]').addClass('is-active').attr('aria-selected', 'true');
            updateActivePill();
            fetchArticles();
        });

        // Click outside to close dropdown
        $(document).on('click.e42dropdown', function (e) {
            if ($filterMenu.length && !$filterMenu.prop('hidden') && !$(e.target).closest($widget.find('.e42-filter-trigger')).length) {
                closeMenu();
            }
        });

        // ESC to close
        $widget.on('keydown', function (e) {
            if (e.key === 'Escape' && $filterMenu.length && !$filterMenu.prop('hidden')) {
                closeMenu();
                $widget.find('.e42-filter-button').trigger('focus');
            }
        });
    }

    // Elementor frontend hook
    $(window).on('elementor/frontend/init', function () {
        if (typeof elementorFrontend === 'undefined') return;
        elementorFrontend.hooks.addAction(
            'frontend/element_ready/e42_articles_widget.default',
            function ($scope) {
                $scope.find('.e42-articles-widget').each(function () {
                    initWidget($(this));
                });
            }
        );
    });

    // Plain page load fallback
    $(function () {
        $('.e42-articles-widget').each(function () {
            initWidget($(this));
        });
    });

})(jQuery);
