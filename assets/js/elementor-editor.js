(function($) {
    'use strict';

    function escHtml(str) {
        return $('<div>').text(String(str == null ? '' : str)).html();
    }

    function getFmConfig() {
        var cfg = window.jzmdocsFmConfig || {};
        var defaultMap = {
            library: 'janzimi-icons',
            cert: 'jzm-icon jzm-icon-cert-st-rib',
            pdf:  'jzm-icon jzm-icon-pdf-st-rib',
            doc:  'jzm-icon jzm-icon-doc-st-rib',
            xls:  'jzm-icon jzm-icon-xls-st-rib',
            ppt:  'jzm-icon jzm-icon-ppt-st-rib',
            zip:  'jzm-icon jzm-icon-zip-st-rib',
            file: 'jzm-icon jzm-icon-file-st-rib'
        };
        return {
            ajaxUrl: cfg.ajaxUrl || window.ajaxurl || '/wp-admin/admin-ajax.php',
            nonce: cfg.nonce || '',
            autoFillText: (cfg.autoFillText || 'yes') !== 'no',
            autoParsePdf: (cfg.autoParsePdf || 'yes') !== 'no',
            titlePattern: (typeof cfg.titlePattern !== 'undefined') ? cfg.titlePattern : 'Document',
            defaultTexts: Array.isArray(cfg.defaultTexts)
                ? cfg.defaultTexts
                : ['', 'list item', 'first item (signed)', 'second item (pdf)'],
            i18n: cfg.i18n || {},
            iconMap: $.extend({}, defaultMap, cfg.iconMap || {})
        };
    }

    function t(cfg, key, fallback) {
        return (cfg.i18n && typeof cfg.i18n[key] === 'string') ? cfg.i18n[key] : fallback;
    }

    function resolveIconForFile(fileData, hasSig, iconMap) {
        if (hasSig) {
            return iconMap.cert;
        }
        var ext = (fileData && fileData.ext ? String(fileData.ext) : '').toLowerCase();
        if (!ext && fileData && (fileData.name || fileData.url)) {
            var src = String(fileData.name || fileData.url).split('?')[0];
            var parts = src.split('.');
            if (parts.length > 1) {
                ext = parts.pop().toLowerCase();
            }
        }

        if (ext === 'pdf') return iconMap.pdf;
        if (['doc', 'docx', 'rtf', 'odt'].indexOf(ext) !== -1) return iconMap.doc;
        if (['xls', 'xlsx', 'csv', 'ods'].indexOf(ext) !== -1) return iconMap.xls;
        if (['ppt', 'pptx', 'odp'].indexOf(ext) !== -1) return iconMap.ppt;
        if (['zip', 'rar', '7z', 'tar', 'gz'].indexOf(ext) !== -1) return iconMap.zip;
        return iconMap.file;
    }

    function updateRepeaterField($repeaterRow, settingName, newValue) {
        var $input = $repeaterRow.find('[data-setting="' + settingName + '"]');
        if ($input.length) {
            $input.val(newValue).trigger('input').trigger('change');
            return true;
        }
        return false;
    }

    function updateRepeaterIcon($repeaterRow, iconValue, iconLibrary) {
        if (!iconValue) return;
        var lib = iconLibrary || 'janzimi-icons';
        var newIconObj = {
            value: iconValue,
            library: lib
        };

        var $rowWrapper = $repeaterRow.closest('.elementor-repeater-fields');
        var rowIndex = $rowWrapper.index();

        try {
            var panel = window.elementor && elementor.getPanelView && elementor.getPanelView();
            var pageView = panel && panel.getCurrentPageView && panel.getCurrentPageView();
            if (pageView) {
                var settingsModel = pageView.model && pageView.model.get && pageView.model.get('settings');
                var itemsCollection = settingsModel && settingsModel.get && settingsModel.get('items');
                var rowModel = (itemsCollection && itemsCollection.at && rowIndex >= 0) ? itemsCollection.at(rowIndex) : null;

                if (rowModel) {
                    rowModel.set('selected_icon', newIconObj);
                    rowModel.trigger('change');
                    if (settingsModel.trigger) {
                        settingsModel.trigger('change', rowModel);
                    }
                }

                if (pageView.children && typeof pageView.children.each === 'function') {
                    pageView.children.each(function(ctrlView) {
                        if (ctrlView.model && ctrlView.model.get('name') === 'items' && ctrlView.children) {
                            ctrlView.children.each(function(rView) {
                                if ((rView.$el && rView.$el.is($rowWrapper)) || (rowModel && rView.model === rowModel)) {
                                    if (!rowModel && rView.model) {
                                        rView.model.set('selected_icon', newIconObj);
                                    }
                                    if (rView.children && typeof rView.children.each === 'function') {
                                        rView.children.each(function(fieldView) {
                                            if (fieldView.model && fieldView.model.get('name') === 'selected_icon' && typeof fieldView.render === 'function') {
                                                fieldView.render();
                                            }
                                        });
                                    }
                                }
                            });
                        }
                    });
                }

                if (elementor.saver && typeof elementor.saver.setFlagEditorChange === 'function') {
                    elementor.saver.setFlagEditorChange(true);
                }
            }
        } catch (err) {}

        var $previewBox = $repeaterRow.find('.elementor-control-selected_icon .elementor-control-media__preview');
        if ($previewBox.length) {
            $previewBox.html('<i class="' + escHtml(iconValue) + '" aria-hidden="true"></i>');
        }
    }

    function showRowStatus($repeaterRow, message, state) {
        var $status = $repeaterRow.find('.jzmdocs-fm-pick-status');
        if (!$status.length) return;

        var mode = typeof state === 'boolean' ? (state ? 'success' : 'warning') : (state || 'info');

        $status
            .removeClass('is-success is-warning is-error is-loading is-info')
            .addClass('is-' + mode)
            .html(message)
            .stop(true, true)
            .fadeIn(150);
    }

    function applySelectedFileToRow($repeaterRow, fileData, forceParseSig) {
        if (!fileData) return;

        var config = getFmConfig();
        var cleanName = fileData.nameWithoutExt || fileData.name_no_ext || '';
        var rowIndex = Math.max(0, $repeaterRow.closest('.elementor-repeater-fields').index());
        var defaultTitle = String(config.titlePattern).replace('{number}', rowIndex + 1);

        var $urlInput = $repeaterRow.find('[data-setting="url"]');
        var wasEmptyUrl = !($urlInput.val() || '').trim();

        if (fileData.url) {
            updateRepeaterField($repeaterRow, 'url', fileData.url);

            if (wasEmptyUrl) {
                var $extCheckbox = $repeaterRow.find('[data-setting="is_external"]');
                if ($extCheckbox.length && !$extCheckbox.prop('checked')) {
                    $extCheckbox.prop('checked', true).trigger('change');
                }
            }
        }

        if (!forceParseSig && config.autoFillText && cleanName) {
            var $textInput = $repeaterRow.find('[data-setting="text"]');
            var currentText = ($textInput.val() || '').trim();
            var isDefaultText = config.defaultTexts.indexOf(currentText.toLowerCase()) !== -1;

            if (isDefaultText || !wasEmptyUrl) {
                updateRepeaterField($repeaterRow, 'text', cleanName);
            }
        }

        updateRepeaterField($repeaterRow, 'icon_type', 'icon');

        var hasRealSig = !!(fileData.signature && fileData.signature.has_signature && fileData.signature.formatted);

        if (!forceParseSig && !config.autoParsePdf) {
            var noParseIcon = resolveIconForFile(fileData, false, config.iconMap);
            updateRepeaterIcon($repeaterRow, noParseIcon, config.iconMap.library);
            updateRepeaterField($repeaterRow, 'title', defaultTitle);
            var safeFileName = escHtml(fileData.name || cleanName);
            var noParseHtml = escHtml(t(config, 'edFileSelectedNoParse', 'Selected file %s (automatic PDF signature parsing is disabled).'))
                .replace('%s', '<b>' + safeFileName + '</b>');
            showRowStatus(
                $repeaterRow,
                '<span class="dashicons dashicons-media-document" aria-hidden="true"></span><span>' + noParseHtml + '</span>',
                'info'
            );
        } else if (hasRealSig) {
            var certIcon = resolveIconForFile(fileData, true, config.iconMap);
            updateRepeaterIcon($repeaterRow, certIcon, config.iconMap.library);
            updateRepeaterField($repeaterRow, 'title', fileData.signature.formatted);
            showRowStatus(
                $repeaterRow,
                '<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><span><b>' + escHtml(t(config, 'edSigDetected', 'Digital signature detected:')) + '</b> ' + escHtml(fileData.signature.formatted) + '</span>',
                'success'
            );
        } else {
            var docIcon = resolveIconForFile(fileData, false, config.iconMap);
            updateRepeaterIcon($repeaterRow, docIcon, config.iconMap.library);
            updateRepeaterField($repeaterRow, 'title', defaultTitle);
            showRowStatus(
                $repeaterRow,
                '<span class="dashicons dashicons-media-default" aria-hidden="true"></span><span>' + escHtml(t(config, 'edSigNotFound', 'No digital signature found \u2014 file-type icon applied.')) + '</span>',
                'warning'
            );
        }
    }

    function urlToRelativePath(fileUrl) {
        if (!fileUrl) return '';
        try {
            var parsed = new URL(fileUrl, window.location.origin);
            if (parsed.origin !== window.location.origin) {
                return '';
            }
            var pathname = decodeURIComponent(parsed.pathname);
            return pathname.replace(/^\/+/, '');
        } catch (e) {
            return decodeURIComponent(fileUrl).replace(/^\/+/, '');
        }
    }

    $(document).ready(function() {
        $(document).on('click', '.jzmdocs-open-fm-btn', function(e) {
            e.preventDefault();
            var $btn = $(this);
            var $repeaterRow = $btn.closest('.elementor-repeater-row-controls');
            var config = getFmConfig();

            var fm = window.JZMDocsFileManager;
            if (!fm || typeof fm.openModal !== 'function') {
                window.alert(t(config, 'edFmNotLoaded', 'File Manager module is not loaded yet. Please refresh the editor page.'));
                return;
            }

            fm.openModal({
                mode: 'file',
                startPath: '__DEFAULT__',
                onSelect: function(fileData) {
                    applySelectedFileToRow($repeaterRow, fileData);
                }
            });
        });

        $(document).on('click', '.jzmdocs-reparse-sig-btn', function(e) {
            e.preventDefault();
            var $btn = $(this);
            if ($btn.prop('disabled')) return;

            var $repeaterRow = $btn.closest('.elementor-repeater-row-controls');
            var currentUrl = $repeaterRow.find('[data-setting="url"]').val();
            var config = getFmConfig();

            if (!currentUrl) {
                showRowStatus($repeaterRow, '<span class="dashicons dashicons-warning" aria-hidden="true"></span><span>' + escHtml(t(config, 'edSelectFileFirst', 'Please select a file or enter a URL first.')) + '</span>', 'warning');
                return;
            }

            var relPath = urlToRelativePath(currentUrl);
            if (!relPath) {
                showRowStatus($repeaterRow, '<span class="dashicons dashicons-warning" aria-hidden="true"></span><span>' + escHtml(t(config, 'edExternalUrl', 'External URL detected. Digital signature reading is only available for local site files.')) + '</span>', 'warning');
                return;
            }

            $btn.prop('disabled', true).addClass('is-loading');
            showRowStatus($repeaterRow, '<span class="dashicons dashicons-update jzmdocs-spin" aria-hidden="true"></span><span>' + escHtml(t(config, 'edReadingSig', 'Reading digital signature from file...')) + '</span>', 'loading');

            $.post(config.ajaxUrl, {
                action: 'jzmdocs_fm_get_meta',
                nonce: config.nonce,
                path: relPath
            }, function(res) {
                if (res && res.success) {
                    applySelectedFileToRow($repeaterRow, res.data, true);
                } else {
                    var errMsg = (res && res.data && res.data.message) ? res.data.message : t(config, 'edSigReadError', 'Could not read the local file at this URL.');
                    showRowStatus($repeaterRow, '<span class="dashicons dashicons-dismiss" aria-hidden="true"></span><span>' + escHtml(errMsg) + '</span>', 'error');
                }
            }).fail(function() {
                showRowStatus($repeaterRow, '<span class="dashicons dashicons-dismiss" aria-hidden="true"></span><span>' + escHtml(t(config, 'edSigConnectionError', 'Server connection error while checking digital signature.')) + '</span>', 'error');
            }).always(function() {
                $btn.prop('disabled', false).removeClass('is-loading');
            });
        });
    });

})(jQuery);