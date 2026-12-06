(function($) {
    'use strict';

    var adminI18n = (window.JZMDocsAdminConfig && window.JZMDocsAdminConfig.i18n) ? window.JZMDocsAdminConfig.i18n : {};

    function t(key, fallback) {
        return (adminI18n && typeof adminI18n[key] === 'string') ? adminI18n[key] : fallback;
    }

    function escHtml(str) {
        return $('<div>').text(String(str == null ? '' : str)).html();
    }

    function stripTogglePrefix(str) {
        var idx = str.indexOf(' \u2014 ');
        if (idx !== -1 && idx < 18) {
            return $.trim(str.slice(idx + 3));
        }
        return str;
    }

    var customTestedSigText = '';
    var sampleSigParts = {
        '{date}': '2026.03.10 16:00:18',
        '{cn}':   t('sampleCn', 'John Doe'),
        '{ou}':   t('sampleOu', 'Director'),
        '{o}':    t('sampleO', 'Example School No. 1'),
        '{cert}': '01d9f8a4b200'
    };
    var iconTypes = ['cert', 'pdf', 'doc', 'xls', 'ppt', 'zip', 'file'];

    function buildPreviewSigText(pattern) {
        if (customTestedSigText) {
            return customTestedSigText;
        }
        var raw = String(pattern || t('defaultSigPattern', '{date}; {cn} {ou} {o}; certificate {cert}'));
        $.each(sampleSigParts, function(macro, val) {
            raw = raw.split(macro).join(val);
        });
        return $.trim(raw.replace(/\s{2,}/g, ' '));
    }

    $(document).ready(function() {
        var savedTab = sessionStorage.getItem('jzmdocs_active_settings_tab');
        if (savedTab && $('#jzmdocs-tab-' + savedTab).length) {
            switchTab(savedTab);
        }

        $('.jzmdocs-tab-btn').on('click', function() {
            var tab = $(this).attr('data-tab');
            switchTab(tab);
            sessionStorage.setItem('jzmdocs_active_settings_tab', tab);
        });

        function switchTab(tab) {
            $('.jzmdocs-tab-btn').removeClass('is-active');
            $('.jzmdocs-tab-btn[data-tab="' + tab + '"]').addClass('is-active');
            $('.jzmdocs-tab-panel').removeClass('is-active');
            $('#jzmdocs-tab-' + tab).addClass('is-active');
        }

        $('.jzmdocs-macro-chip[data-macro]').on('click', function() {
            var macro = $(this).attr('data-macro');
            if (!macro) return;
            var $input = $('#sig_pattern');
            var curVal = $input.val();
            $input.val(curVal + (curVal.slice(-1) === ' ' || !curVal ? '' : ' ') + macro).trigger('input').focus();
        });

        $('.jzmdocs-style-preset-btn').on('click', function(e) {
            e.preventDefault();
            var preset = $(this).attr('data-preset');
            if (!preset) return;

            $('.jzmdocs-style-preset-btn').removeClass('is-active');
            $(this).addClass('is-active');
            $('#icon_style_preset').val(preset);

            iconTypes.forEach(function(type) {
                var newVal = 'jzm-icon jzm-icon-' + type + '-st-' + preset;
                $('#icon_' + type).val(newVal);
                $('#jzmdocs-preview-icon-' + type).attr('class', newVal);
            });

            updateLivePreview();
        });

        $('.jzmdocs-type-icon-select').on('change', function() {
            var type = $(this).attr('data-type');
            var val = $(this).val();
            if (type && val) {
                $('#jzmdocs-preview-icon-' + type).attr('class', val);
            }
            updateLivePreview();
        });

        $('#jzmdocs-pick-default-folder-btn').on('click', function(e) {
            e.preventDefault();
            var fm = window.JZMDocsFileManager;
            if (!fm || typeof fm.openModal !== 'function') {
                window.alert(t('fmNotLoaded', 'File Manager is not loaded.'));
                return;
            }
            fm.openModal({
                mode: 'folder',
                startPath: $('#default_folder').val() || '__DEFAULT__',
                onSelect: function(data) {
                    if (data && typeof data.path !== 'undefined') {
                        $('#default_folder').val(data.path);
                    }
                }
            });
        });

        $('#jzmdocs-test-pdf-parser-btn').on('click', function(e) {
            e.preventDefault();
            var fm = window.JZMDocsFileManager;
            if (!fm || typeof fm.openModal !== 'function') {
                window.alert(t('fmNotLoaded', 'File Manager is not loaded.'));
                return;
            }
            fm.openModal({
                mode: 'file',
                startPath: $('#default_folder').val() || '__DEFAULT__',
                onSelect: function(fileData) {
                    var $res = $('#jzmdocs-test-pdf-result');
                    if (fileData && fileData.signature && fileData.signature.formatted) {
                        customTestedSigText = fileData.signature.formatted;
                        updateLivePreview();
                        var resHeading = t('pdfTestResult', 'Result for "%s":').replace('%s', fileData.name || '');
                        $res.css({
                            background: '#f0fdf4',
                            border: '1px solid #bbf7d0',
                            color: '#15803d'
                        }).html(
                            '<strong>✅ ' + escHtml(resHeading) + '</strong><br>' +
                            '<code>' + escHtml(fileData.signature.formatted) + '</code>'
                        ).fadeIn(150);
                    } else {
                        var safeFileName = escHtml((fileData && fileData.name) || '');
                        var noSigHtml = escHtml(t('pdfTestNoSig', 'No embedded digital signature was found in %s.'))
                            .replace('%s', '<b>' + safeFileName + '</b>');
                        $res.css({
                            background: '#fffbeb',
                            border: '1px solid #fde68a',
                            color: '#b45309'
                        }).html('⚠️ ' + noSigHtml).fadeIn(150);
                    }
                }
            });
        });

        $('#jzmdocs-reset-defaults-btn').on('click', function(e) {
            e.preventDefault();
            if (!window.confirm(t('confirmReset', 'Reset all global plugin settings to their default values?'))) {
                return;
            }
            $.post(JZMDocsAdminConfig.ajax_url, {
                action: 'jzmdocs_reset_settings',
                nonce: JZMDocsAdminConfig.nonce
            }, function(res) {
                if (res && res.success) {
                    window.location.reload();
                }
            });
        });

        $('#jzmdocs-sync-shortlinks-btn').on('click', function(e) {
            e.preventDefault();
            var $btn = $(this);
            var $res = $('#jzmdocs-sync-shortlinks-result');
            var origText = $btn.html();

            $btn.prop('disabled', true).text('⏳ ' + t('syncing', 'Syncing...'));
            $res.hide();

            $.post(JZMDocsAdminConfig.ajax_url, {
                action: 'jzmdocs_sync_short_links',
                nonce: JZMDocsAdminConfig.nonce
            }, function(res) {
                $btn.prop('disabled', false).html(origText);
                if (res && res.success) {
                    $res.removeClass('is-error').addClass('is-success')
                        .html('✅ ' + escHtml(res.data.message))
                        .fadeIn(150);
                } else {
                    var msg = (res && res.data && res.data.message) ? res.data.message : t('syncError', 'Synchronization error.');
                    $res.removeClass('is-success').addClass('is-error')
                        .html('❌ ' + escHtml(msg))
                        .fadeIn(150);
                }
            }).fail(function() {
                $btn.prop('disabled', false).html(origText);
                $res.removeClass('is-success').addClass('is-error')
                    .text('❌ ' + t('connectionError', 'Server connection error.'))
                    .fadeIn(150);
            });
        });

        var toggleSelectIds = [
            '#auto_translit',
            '#use_short_links',
            '#auto_fill_text',
            '#restrict_wp_media',
            '#auto_parse_pdf',
            '#use_type_colors',
            '#separator_enable',
            '#tooltip_enable',
            '#tooltip_word_wrap',
            '#tooltip_shadow',
            '#tooltip_arrow'
        ];

        $(toggleSelectIds.join(', ')).each(function() {
            var $select = $(this);
            var $optYes = $select.find('option[value="yes"]');
            var $optNo  = $select.find('option').not('[value="yes"]').first();
            if (!$optYes.length || !$optNo.length) return;

            var noVal   = $optNo.attr('value') || '';
            var textYes = $.trim($optYes.text());
            var textNo  = $.trim($optNo.text());

            $select.hide();

            var isChecked = ($select.val() === 'yes');
            var $wrap = $(
                '<div class="jzmdocs-toggle-wrap">' +
                    '<label class="jzmdocs-switch">' +
                        '<input type="checkbox" class="jzmdocs-switch-input" ' + (isChecked ? 'checked' : '') + ' />' +
                        '<span class="jzmdocs-switch-slider"></span>' +
                    '</label>' +
                    '<div class="jzmdocs-toggle-info">' +
                        '<span class="jzmdocs-toggle-current"></span>' +
                        '<span class="jzmdocs-toggle-legend"></span>' +
                    '</div>' +
                '</div>'
            );

            var $checkbox = $wrap.find('.jzmdocs-switch-input');
            var $curLabel = $wrap.find('.jzmdocs-toggle-current');
            var $legend   = $wrap.find('.jzmdocs-toggle-legend');

            if (textYes.length > 4 || textNo.length > 4) {
                $legend.text(
                    t('toggleOnPrefix', 'On: ') + stripTogglePrefix(textYes) +
                    ' | ' +
                    t('toggleOffPrefix', 'Off: ') + stripTogglePrefix(textNo)
                );
            } else {
                $legend.remove();
            }

            function syncToggleText() {
                var active = ($select.val() === 'yes');
                $checkbox.prop('checked', active);
                $curLabel.toggleClass('is-off', !active).text(active ? textYes : textNo);
            }

            $checkbox.on('change', function() {
                $select.val(this.checked ? 'yes' : noVal).trigger('change');
                syncToggleText();
            });

            $curLabel.css('cursor', 'pointer').on('click', function() {
                $checkbox.prop('checked', !$checkbox.prop('checked')).trigger('change');
            });

            syncToggleText();
            $select.after($wrap);
        });

        $('.jzmdocs-color-picker').wpColorPicker({
            change: function() {
                setTimeout(updateLivePreview, 20);
            },
            clear: function() {
                setTimeout(updateLivePreview, 20);
            }
        });

        $('#sig_pattern').on('input', function() {
            customTestedSigText = '';
        });

        $('#jzmdocs-live-list').on('click', '.jzmdocs-live-link', function(e) {
            e.preventDefault();
        });

        $('#jzmdocs-live-list').on('mouseenter', '.jzmdocs-live-icon-wrap', function() {
            if ($('#tooltip_enable').val() !== 'yes') return;
            var type = $(this).attr('data-type');
            var idx = $(this).attr('data-index') || '2';
            var targetKind = (type === 'cert') ? 'cert' : 'doc';

            if (targetKind === 'doc') {
                var rawDocPattern = $('#title_pattern').val();
                var docStr = String(rawDocPattern !== undefined ? rawDocPattern : t('defaultTitlePattern', 'Document')).replace('{number}', idx);
                $('#jzmdocs-live-tooltip-doc-text').text(docStr);
            }

            $('.jzmdocs-preview-tooltip-item').each(function() {
                var isMatch = ($(this).attr('data-tooltip-kind') === targetKind);
                $(this).toggleClass('is-highlighted', isMatch).toggleClass('is-dimmed', !isMatch);
            });
        }).on('mouseleave', '.jzmdocs-live-icon-wrap', function() {
            $('.jzmdocs-preview-tooltip-item').removeClass('is-highlighted is-dimmed');
            var rawDocPattern = $('#title_pattern').val();
            var docStr = String(rawDocPattern !== undefined ? rawDocPattern : t('defaultTitlePattern', 'Document')).replace('{number}', '2');
            $('#jzmdocs-live-tooltip-doc-text').text(docStr);
        });

        $('#jzmdocs-settings-form').on('input change', 'input, select', updateLivePreview);

        function updateLivePreview() {
            var imgPos = $('#image_position').val() || 'left';
            var textColor = $('#text_color').val() || '#2C3E50';
            var textHover = $('#text_color_hover').val() || '#2C9EE9';
            var iconSize = $('#icon_size').val() || 24;
            var iconGap = $('#icon_gap').val() !== '' ? $('#icon_gap').val() : 15;
            var fallbackIconColor = $('#icon_color').val() || '#0284c7';
            var useTypeColors = $('#use_type_colors').val() === 'yes';

            $('#jzmdocs-fallback-color-row').toggle(!useTypeColors);

            iconTypes.forEach(function(type) {
                var iconClass = $('#icon_' + type).val() || ('jzm-icon jzm-icon-' + type + '-st-rib');
                var typeColor = $('#color_' + type).val() || fallbackIconColor;
                var effectiveColor = useTypeColors ? typeColor : fallbackIconColor;

                $('#jzmdocs-preview-icon-' + type).attr('class', iconClass);
                $('#jzmdocs-preview-box-' + type).css('color', typeColor);

                var $liveIcon = $('#jzmdocs-live-icon-' + type);
                if ($liveIcon.length) {
                    $liveIcon.attr('class', iconClass);
                    $liveIcon.closest('.jzmdocs-live-icon-wrap').css({
                        fontSize: iconSize + 'px',
                        color: effectiveColor,
                        cursor: 'pointer',
                        lineHeight: 1
                    });
                }
            });

            $('.jzmdocs-live-link').css('color', textColor);

            $('.jzmdocs-live-item').off('mouseenter mouseleave').on('mouseenter', function() {
                $(this).find('.jzmdocs-live-link').css('color', textHover);
            }).on('mouseleave', function() {
                $(this).find('.jzmdocs-live-link').css('color', textColor);
            });

            var align = $('#list_alignment').val() || 'left';
            var justifyMap = { left: 'flex-start', center: 'center', right: 'flex-end' };
            var flexDir = imgPos === 'right' ? 'row-reverse' : (imgPos === 'center' ? 'column' : 'row');
            var justifyVal = justifyMap[align] || 'flex-start';
            if (imgPos === 'right') {
                justifyVal = align === 'left' ? 'flex-end' : (align === 'right' ? 'flex-start' : 'center');
            }
            var alignItemsVal = imgPos === 'center' ? (justifyMap[align] || 'center') : 'center';

            var spacing = $('#items_spacing').val() || 3;
            var spacingUnit = $('#items_spacing_unit').val() || 'px';
            var sepEnable = $('#separator_enable').val() === 'yes';
            var sepStyle = $('#separator_style').val() || 'dotted';
            var sepWidth = $('#separator_width').val() || 1;
            var sepColor = $('#separator_color').val() || '#CCCCCC';
            var sepSpacing = $('#separator_spacing').val() || 3;

            $('.jzmdocs-live-item').each(function() {
                var isLast = $(this).hasClass('is-last');
                $(this).css({
                    display: 'flex',
                    alignItems: alignItemsVal,
                    gap: iconGap + 'px',
                    flexDirection: flexDir,
                    justifyContent: justifyVal,
                    textAlign: align,
                    marginBottom: isLast ? '0' : (spacing + spacingUnit),
                    paddingBottom: (!isLast && sepEnable) ? (sepSpacing + 'px') : '0',
                    borderBottom: (!isLast && sepEnable) ? (sepWidth + 'px ' + sepStyle + ' ' + sepColor) : 'none'
                });
            });

            var cleanPrefix = $.trim($('#short_link_prefix').val() || '').replace(/^\/+|\/+$/g, '') || 'docs';
            $('#jzmdocs-live-short-prefix').text(cleanPrefix);

            var ttEnable = $('#tooltip_enable').val() === 'yes';
            var $ttWrap = $('.jzmdocs-preview-tooltip-wrap');
            var $ttBoxes = $('.jzmdocs-live-tooltip-box');

            if (!ttEnable) {
                $ttWrap.hide();
            } else {
                $ttWrap.show();

                var sigPreviewStr = buildPreviewSigText($('#sig_pattern').val());
                var rawDocPattern = $('#title_pattern').val();
                var docPreviewStr = String(rawDocPattern !== undefined ? rawDocPattern : t('defaultTitlePattern', 'Document')).replace('{number}', '2');

                $('#jzmdocs-live-tooltip-text').text(sigPreviewStr);
                if ($.trim(docPreviewStr) === '') {
                    $('#jzmdocs-live-tooltip-doc').closest('.jzmdocs-preview-tooltip-item').hide();
                } else {
                    $('#jzmdocs-live-tooltip-doc').closest('.jzmdocs-preview-tooltip-item').show();
                    $('#jzmdocs-live-tooltip-doc-text').text(docPreviewStr);
                }

                var ttBg = $('#tooltip_bg_color').val() || '#0284c7';
                var ttText = $('#tooltip_text_color').val() || '#ffffff';
                var ttFont = ($('#tooltip_font_size').val() || 12) + ($('#tooltip_font_size_unit').val() || 'px');
                var ttRadius = ($('#tooltip_border_radius').val() || 6) + ($('#tooltip_border_radius_unit').val() || 'px');
                var ttMaxW = ($('#tooltip_max_width').val() || 260) + ($('#tooltip_max_width_unit').val() || 'px');
                var ttWrap = $('#tooltip_word_wrap').val() === 'yes' ? 'normal' : 'nowrap';
                var pUnit = $('#tooltip_padding_unit').val() || 'px';
                var pad = [
                    ($('#tooltip_padding_top').val() || 8) + pUnit,
                    ($('#tooltip_padding_right').val() || 12) + pUnit,
                    ($('#tooltip_padding_bottom').val() || 8) + pUnit,
                    ($('#tooltip_padding_left').val() || 12) + pUnit
                ].join(' ');

                $ttBoxes.css({
                    background: ttBg,
                    color: ttText,
                    fontSize: ttFont,
                    borderRadius: ttRadius,
                    maxWidth: ttMaxW,
                    whiteSpace: ttWrap,
                    padding: pad,
                    boxShadow: $('#tooltip_shadow').val() === 'yes' ? '0 4px 14px rgba(0,0,0,0.2)' : 'none'
                });

                var $arrows = $('.jzmdocs-live-tooltip-arrow');
                if ($('#tooltip_arrow').val() === 'yes') {
                    $arrows.show().css({
                        borderTopColor: ttBg
                    });
                } else {
                    $arrows.hide();
                }
            }
        }

        updateLivePreview();
    });

})(jQuery);