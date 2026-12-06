(function($) {
    'use strict';

    if (typeof window.jzmdocsFmConfig === 'undefined') {
        return;
    }

    var fmI18n = jzmdocsFmConfig.i18n || {};

    function t(key, fallback) {
        return (fmI18n && typeof fmI18n[key] === 'string') ? fmI18n[key] : fallback;
    }

    var instanceCounter = 0;
    var activeModalInstance = null;

    function FileManagerInstance(mountEl, options) {
        this.$mount = $(mountEl);
        this.instanceId = 'jzmdocsFm_' + (++instanceCounter);
        this.toastTimer = null;
        this.options = $.extend({
            mode: 'standalone',
            startPath: jzmdocsFmConfig.defaultFolder || '',
            onSelect: null,
            onClose: null
        }, options);

        if (this.options.startPath === '__DEFAULT__') {
            var savedSessionPath = null;
            try {
                savedSessionPath = sessionStorage.getItem('jzmdocs_fm_last_path');
            } catch (e) {}
            this.options.startPath = (savedSessionPath !== null)
                ? savedSessionPath
                : (jzmdocsFmConfig.defaultFolder || '');
        }

        this.currentPath = this.options.startPath;
        this.items = [];
        this.filteredItems = [];
        this.selectedItem = null;
        this.selectedMeta = null;
        this.selectedItems = [];
        this.lastSelectedIndex = -1;
        this.viewMode = localStorage.getItem('jzmdocs_fm_view') || 'list';
        this.searchQuery = '';

        this.renderShell();
        this.bindEvents();
        this.loadDirectory(this.currentPath, true);
    }

    FileManagerInstance.prototype.destroy = function() {
        $(document).off('.' + this.instanceId);
        if (this.toastTimer) {
            clearTimeout(this.toastTimer);
            this.toastTimer = null;
        }
    };

    FileManagerInstance.prototype.showToast = function(message, type) {
        var $toast = this.$mount.find('.jzmdocs-fm-toast');
        if (!$toast.length || !message) return;

        if (this.toastTimer) {
            clearTimeout(this.toastTimer);
        }

        $toast
            .removeClass('is-error is-success is-info is-visible')
            .addClass('is-' + (type || 'error'))
            .text(String(message));

        setTimeout(function() {
            $toast.addClass('is-visible');
        }, 10);

        this.toastTimer = setTimeout(function() {
            $toast.removeClass('is-visible');
        }, 4500);
    };

    FileManagerInstance.prototype.renderShell = function() {
        var isModal = this.options.mode !== 'standalone';
        var modalTitle = this.options.mode === 'folder'
            ? t('modalTitleFolder', 'Select Default Folder')
            : t('modalTitleFile', 'File Manager — Select Document');

        var html = '<div class="jzmdocs-fm-window">';

        if (isModal) {
            html += '' +
                '<div class="jzmdocs-fm-modal-header">' +
                    '<div class="jzmdocs-fm-modal-title"><span class="dashicons dashicons-open-folder"></span> ' + this.escHtml(modalTitle) + '</div>' +
                    '<button type="button" class="jzmdocs-fm-close-btn" title="' + this.escAttr(t('close', 'Close')) + '">&times;</button>' +
                '</div>';
        }

        html += '' +
            '<div class="jzmdocs-fm-toolbar">' +
                '<div class="jzmdocs-fm-toolbar-left">' +
                    '<button type="button" class="jzmdocs-fm-btn jzmdocs-fm-act-up" title="' + this.escAttr(t('upTitle', 'Go up one level')) + '">' +
                        '<span class="dashicons dashicons-arrow-up-alt2"></span> ' + this.escHtml(t('upLabel', 'Up')) +
                    '</button>' +
                    '<button type="button" class="jzmdocs-fm-btn jzmdocs-fm-act-home" title="' + this.escAttr(t('homeTitle', 'Go to default folder')) + '">' +
                        '<span class="dashicons dashicons-admin-home"></span> ' + this.escHtml(t('homeLabel', 'Default Folder')) +
                    '</button>' +
                    '<button type="button" class="jzmdocs-fm-btn jzmdocs-fm-act-mkdir">' +
                        '<span class="dashicons dashicons-plus-alt2"></span> ' + this.escHtml(t('newFolder', 'New Folder')) +
                    '</button>' +
                    '<button type="button" class="jzmdocs-fm-btn jzmdocs-fm-btn-primary jzmdocs-fm-act-upload">' +
                        '<span class="dashicons dashicons-upload"></span> ' + this.escHtml(t('uploadFromPc', 'Upload Files')) +
                    '</button>' +
                    '<input type="file" class="jzmdocs-fm-file-input" multiple style="display:none;" />' +
                '</div>' +
                '<div class="jzmdocs-fm-toolbar-right">' +
                    '<div class="jzmdocs-fm-search-wrap">' +
                        '<span class="dashicons dashicons-search"></span>' +
                        '<input type="text" class="jzmdocs-fm-search-input" placeholder="' + this.escAttr(t('searchPlaceholder', 'Search in folder...')) + '" />' +
                    '</div>' +
                    '<button type="button" class="jzmdocs-fm-btn jzmdocs-fm-act-view" title="' + this.escAttr(t('toggleView', 'Switch view (Grid / List)')) + '">' +
                        '<span class="dashicons ' + (this.viewMode === 'grid' ? 'dashicons-list-view' : 'dashicons-grid-view') + '"></span>' +
                    '</button>' +
                    '<button type="button" class="jzmdocs-fm-btn jzmdocs-fm-act-refresh" title="' + this.escAttr(t('refresh', 'Refresh')) + '">' +
                        '<span class="dashicons dashicons-update"></span>' +
                    '</button>' +
                '</div>' +
            '</div>' +
            '<div class="jzmdocs-fm-breadcrumbs"></div>' +
            '<div class="jzmdocs-fm-upload-bar">' +
                '<span class="jzmdocs-fm-upload-status">' + this.escHtml(t('uploadingFiles', 'Uploading files...')) + '</span>' +
                '<div class="jzmdocs-fm-progress-track"><div class="jzmdocs-fm-progress-fill"></div></div>' +
            '</div>' +
            '<div class="jzmdocs-fm-body">' +
                '<div class="jzmdocs-fm-dropzone-overlay">' +
                    '<span class="dashicons dashicons-cloud-upload" style="font-size:42px;width:42px;height:42px;"></span>' +
                    '<span>' + this.escHtml(t('dropFilesHere', 'Drop files here to upload to the current folder')) + '</span>' +
                '</div>' +
                '<div class="jzmdocs-fm-main"></div>' +
                '<div class="jzmdocs-fm-sidebar"></div>' +
            '</div>' +
            '<div class="jzmdocs-fm-toast" role="alert" aria-live="polite"></div>' +
            '<div class="jzmdocs-fm-footer">' +
                '<span class="jzmdocs-fm-status-count">' + this.escHtml(t('loading', 'Loading...')) + '</span>' +
                '<span class="jzmdocs-fm-status-hint">' + this.escHtml(t('statusHint', 'Tip: Enter — select, F2 — rename, Del — delete')) + '</span>' +
            '</div>' +
        '</div>';

        this.$mount.html(html);
        this.renderSidebar();
    };

    FileManagerInstance.prototype.promptRename = function(item) {
        if (!item || item.protected) return;
        var currentDisplay = this.getDisplayName(item);
        var newName = window.prompt(t('promptRename', 'New name:'), currentDisplay);
        if (!newName || $.trim(newName) === '' || $.trim(newName) === currentDisplay) return;
        this.renameItem(item, $.trim(newName));
    };

    FileManagerInstance.prototype.promptDeleteSingle = function(item) {
        if (!item || item.protected) return;
        var tpl = item.type === 'dir'
            ? t('confirmDeleteFolder', 'Are you sure you want to delete the folder "%s" and all of its contents?')
            : t('confirmDeleteFile', 'Are you sure you want to delete the file "%s"?');
        if (!window.confirm(tpl.replace('%s', this.getDisplayName(item)))) {
            return;
        }
        this.deleteItem(item);
    };

    FileManagerInstance.prototype.promptDeleteMultiple = function(itemsArray) {
        var deletable = itemsArray.filter(function(it) { return !it.protected; });
        if (!deletable.length) return;
        var msg = t('confirmDeleteMultiple', 'Are you sure you want to delete the selected items (%d)?')
            .replace('%d', deletable.length);
        if (!window.confirm(msg)) {
            return;
        }
        this.deleteMultipleItems(deletable);
    };

    FileManagerInstance.prototype.bindEvents = function() {
        var self = this;
        var $win = this.$mount.find('.jzmdocs-fm-window');
        var ns = '.' + this.instanceId;

        $win.on('click', '.jzmdocs-fm-close-btn', function() {
            if (typeof self.options.onClose === 'function') {
                self.options.onClose();
            }
        });

        $win.on('click', '.jzmdocs-fm-act-up', function() {
            if (!self.currentPath) return;
            var parts = self.currentPath.split('/');
            parts.pop();
            self.loadDirectory(parts.join('/'), false);
        });

        $win.on('click', '.jzmdocs-fm-act-home', function() {
            self.loadDirectory(jzmdocsFmConfig.defaultFolder || '', true);
        });

        $win.on('click', '.jzmdocs-fm-act-refresh', function() {
            self.loadDirectory(self.currentPath, false);
        });

        $win.on('click', '.jzmdocs-fm-crumb:not(.active)', function() {
            var path = $(this).attr('data-path') || '';
            self.loadDirectory(path, false);
        });

        $win.on('click', '.jzmdocs-fm-act-view', function() {
            self.viewMode = self.viewMode === 'grid' ? 'list' : 'grid';
            localStorage.setItem('jzmdocs_fm_view', self.viewMode);
            $(this).find('.dashicons')
                .removeClass('dashicons-list-view dashicons-grid-view')
                .addClass(self.viewMode === 'grid' ? 'dashicons-list-view' : 'dashicons-grid-view');
            self.renderItems();
        });

        $win.on('input', '.jzmdocs-fm-search-input', function() {
            self.searchQuery = $.trim($(this).val()).toLowerCase();
            self.renderItems();
        });

        $win.on('click', '.jzmdocs-fm-act-mkdir', function() {
            var name = window.prompt(t('promptNewFolder', 'Enter the new folder name:'));
            if (!name || !$.trim(name)) return;
            self.createFolder($.trim(name));
        });

        $win.on('click', '.jzmdocs-fm-act-upload', function() {
            $win.find('.jzmdocs-fm-file-input').trigger('click');
        });

        $win.on('change', '.jzmdocs-fm-file-input', function() {
            if (this.files && this.files.length > 0) {
                self.uploadFiles(this.files);
                $(this).val('');
            }
        });

        var dragCounter = 0;
        var $body = $win.find('.jzmdocs-fm-body');

        $body.on('dragenter', function(e) {
            var dt = e.originalEvent.dataTransfer;
            if (!dt || !dt.types || Array.prototype.indexOf.call(dt.types, 'Files') === -1) {
                return;
            }
            e.preventDefault();
            e.stopPropagation();
            dragCounter++;
            $body.addClass('drag-over');
        });

        $body.on('dragover', function(e) {
            e.preventDefault();
            e.stopPropagation();
        });

        $body.on('dragleave', function(e) {
            e.preventDefault();
            e.stopPropagation();
            dragCounter--;
            if (dragCounter <= 0) {
                dragCounter = 0;
                $body.removeClass('drag-over');
            }
        });

        $body.on('drop', function(e) {
            e.preventDefault();
            e.stopPropagation();
            dragCounter = 0;
            $body.removeClass('drag-over');
            var dt = e.originalEvent.dataTransfer;
            if (dt && dt.files && dt.files.length > 0) {
                self.uploadFiles(dt.files);
            }
        });

        $win.on('click', '.jzmdocs-fm-entry', function(e) {
            e.stopPropagation();
            var idx = parseInt($(this).attr('data-idx'), 10);
            var item = self.filteredItems[idx];
            if (!item) return;

            if (e.shiftKey && self.lastSelectedIndex !== -1) {
                var start = Math.min(self.lastSelectedIndex, idx);
                var end = Math.max(self.lastSelectedIndex, idx);
                self.selectedItems = self.filteredItems.slice(start, end + 1);
                self.selectedItem = self.selectedItems.length === 1 ? self.selectedItems[0] : null;
                self.selectedMeta = null;
                self.syncSelectionUI();
            } else if (e.ctrlKey || e.metaKey) {
                var existsIdx = -1;
                for (var i = 0; i < self.selectedItems.length; i++) {
                    if (self.selectedItems[i].path === item.path) {
                        existsIdx = i;
                        break;
                    }
                }
                if (existsIdx !== -1) {
                    self.selectedItems.splice(existsIdx, 1);
                } else {
                    self.selectedItems.push(item);
                }
                self.lastSelectedIndex = idx;
                if (self.selectedItems.length === 1) {
                    self.selectItem(self.selectedItems[0]);
                } else {
                    self.selectedItem = null;
                    self.selectedMeta = null;
                    self.syncSelectionUI();
                }
            } else {
                self.lastSelectedIndex = idx;
                self.selectItem(item);
            }
        });

        $win.on('dblclick', '.jzmdocs-fm-entry', function() {
            var idx = parseInt($(this).attr('data-idx'), 10);
            var item = self.filteredItems[idx];
            if (!item) return;

            if (item.type === 'dir') {
                self.loadDirectory(item.path, false);
            } else if (self.options.mode === 'file') {
                self.confirmFileSelection(item);
            } else if (self.options.mode === 'standalone') {
                var openUrl = (self.selectedMeta && self.selectedMeta.shortUrl) ? self.selectedMeta.shortUrl : item.url;
                window.open(openUrl, '_blank');
            }
        });

        $(document).on('keydown' + ns, function(e) {
            if (!self.$mount.is(':visible') || !$.contains(document, self.$mount[0])) return;
            if (self.options.mode === 'standalone' && $('.jzmdocs-fm-modal-backdrop').length > 0) return;
            if (e.ctrlKey || e.metaKey || e.altKey) return;

            var target = e.target;
            if (target && ($(target).is('input, textarea, select') || target.isContentEditable)) {
                return;
            }

            if (e.key === 'Enter') {
                if (target && $(target).is('button, a')) return;
                if (self.selectedItems.length === 1 && self.selectedItem) {
                    e.preventDefault();
                    if (self.selectedItem.type === 'dir') {
                        self.loadDirectory(self.selectedItem.path, false);
                    } else if (self.options.mode === 'file') {
                        self.confirmFileSelection(self.selectedItem);
                    } else if (self.options.mode === 'standalone') {
                        var openUrl = (self.selectedMeta && self.selectedMeta.shortUrl) ? self.selectedMeta.shortUrl : self.selectedItem.url;
                        window.open(openUrl, '_blank');
                    }
                }
            } else if (e.key === 'F2') {
                if (self.options.mode !== 'folder' && self.selectedItems.length === 1 && self.selectedItem && !self.selectedItem.protected) {
                    e.preventDefault();
                    self.promptRename(self.selectedItem);
                }
            } else if (e.key === 'Delete') {
                if (self.options.mode !== 'folder' && self.selectedItems.length > 0) {
                    var deletable = self.selectedItems.filter(function(it) { return !it.protected; });
                    if (deletable.length === 1) {
                        e.preventDefault();
                        self.promptDeleteSingle(deletable[0]);
                    } else if (deletable.length > 1) {
                        e.preventDefault();
                        self.promptDeleteMultiple(deletable);
                    }
                }
            }
        });

        var $mainArea = $win.find('.jzmdocs-fm-main');
        $mainArea.on('mousedown', function(e) {
            if (e.which !== 1 || $(e.target).closest('.jzmdocs-fm-entry').length) return;
            e.preventDefault();

            var mainOffset = $mainArea.offset();
            var scrollTop = $mainArea.scrollTop();
            var scrollLeft = $mainArea.scrollLeft();
            var startX = e.pageX - mainOffset.left + scrollLeft;
            var startY = e.pageY - mainOffset.top + scrollTop;
            var isDragging = false;

            if ($mainArea.css('position') === 'static') {
                $mainArea.css('position', 'relative');
            }

            var $lasso = $('<div></div>').css({
                position: 'absolute',
                border: '1px solid #2563eb',
                background: 'rgba(37, 99, 235, 0.14)',
                pointerEvents: 'none',
                zIndex: 50,
                display: 'none'
            }).appendTo($mainArea);

            $(document).on('mousemove.jzmdocsFmLasso' + ns, function(ev) {
                var curX = ev.pageX - mainOffset.left + $mainArea.scrollLeft();
                var curY = ev.pageY - mainOffset.top + $mainArea.scrollTop();

                if (!isDragging && (Math.abs(curX - startX) > 5 || Math.abs(curY - startY) > 5)) {
                    isDragging = true;
                    $lasso.show();
                }
                if (!isDragging) return;

                var boxLeft = Math.min(startX, curX);
                var boxTop = Math.min(startY, curY);
                var boxW = Math.abs(curX - startX);
                var boxH = Math.abs(curY - startY);

                $lasso.css({ left: boxLeft, top: boxTop, width: boxW, height: boxH });

                var lassoRect = $lasso[0].getBoundingClientRect();
                var newSelected = [];

                $mainArea.find('.jzmdocs-fm-entry').each(function() {
                    var r = this.getBoundingClientRect();
                    var overlap = !(r.right < lassoRect.left || r.left > lassoRect.right || r.bottom < lassoRect.top || r.top > lassoRect.bottom);
                    var idx = parseInt($(this).attr('data-idx'), 10);
                    if (overlap && self.filteredItems[idx]) {
                        newSelected.push(self.filteredItems[idx]);
                        $(this).addClass('selected');
                    } else {
                        $(this).removeClass('selected');
                    }
                });

                self.selectedItems = newSelected;
            });

            $(document).on('mouseup.jzmdocsFmLasso' + ns, function() {
                $(document).off('.jzmdocsFmLasso' + ns);
                $lasso.remove();

                if (!isDragging) {
                    self.selectedItems = [];
                    self.selectedItem = null;
                    self.selectedMeta = null;
                    self.syncSelectionUI();
                } else if (self.selectedItems.length === 1) {
                    self.selectItem(self.selectedItems[0]);
                } else {
                    self.selectedItem = null;
                    self.selectedMeta = null;
                    self.syncSelectionUI();
                }
            });
        });

        $win.on('click', '.jzmdocs-fm-act-delete-multi', function() {
            self.promptDeleteMultiple(self.selectedItems);
        });

        $win.on('mousedown', '.jzmdocs-fm-entry', function(e) {
            if (e.which !== 1 || e.ctrlKey || e.metaKey || e.shiftKey) return;

            var $entry = $(this);
            var idx = parseInt($entry.attr('data-idx'), 10);
            var clickedItem = self.filteredItems[idx];
            if (!clickedItem || clickedItem.protected) return;

            var startX = e.pageX;
            var startY = e.pageY;
            var isMoving = false;
            var $ghost = null;
            var $currentDropTarget = null;
            var dragItems = [];

            $(document).on('mousemove.jzmdocsFmMoveDrag' + ns, function(ev) {
                if (!isMoving && (Math.abs(ev.pageX - startX) > 6 || Math.abs(ev.pageY - startY) > 6)) {
                    isMoving = true;

                    var isInSelection = self.selectedItems.some(function(s) { return s.path === clickedItem.path; });
                    if (!isInSelection) {
                        self.lastSelectedIndex = idx;
                        self.selectItem(clickedItem);
                    }
                    dragItems = self.selectedItems.filter(function(it) { return !it.protected; });
                    if (!dragItems.length) {
                        $(document).off('.jzmdocsFmMoveDrag' + ns);
                        return;
                    }

                    var moveLabel = t('moveItemsCount', 'Move (%d)').replace('%d', dragItems.length);
                    $ghost = $('<div></div>').css({
                        position: 'fixed',
                        zIndex: 9999999,
                        pointerEvents: 'none',
                        background: '#1e293b',
                        color: '#fff',
                        padding: '6px 12px',
                        borderRadius: '6px',
                        fontSize: '12px',
                        fontWeight: '600',
                        boxShadow: '0 8px 20px rgba(0,0,0,0.25)',
                        display: 'flex',
                        alignItems: 'center',
                        gap: '6px'
                    }).html('<span class="dashicons dashicons-move" style="font-size:16px;width:16px;height:16px;"></span> ' + self.escHtml(moveLabel)).appendTo('body');
                }

                if (!isMoving || !$ghost) return;

                $ghost.css({
                    left: (ev.clientX + 14) + 'px',
                    top: (ev.clientY + 14) + 'px'
                });

                var elUnder = document.elementFromPoint(ev.clientX, ev.clientY);
                var $target = $(elUnder).closest('.jzmdocs-fm-entry[data-type="dir"], .jzmdocs-fm-crumb:not(.active), .jzmdocs-fm-act-up');

                if ($target.hasClass('jzmdocs-fm-entry')) {
                    var targetPath = $target.attr('data-path');
                    var isSelf = dragItems.some(function(d) { return d.path === targetPath; });
                    if (isSelf) $target = $();
                } else if ($target.hasClass('jzmdocs-fm-act-up') && !self.currentPath) {
                    $target = $();
                }

                if ($currentDropTarget && (!$target.length || $currentDropTarget[0] !== $target[0])) {
                    $currentDropTarget.css({ outline: '', backgroundColor: '' });
                    $currentDropTarget = null;
                }

                if ($target.length && !$currentDropTarget) {
                    $currentDropTarget = $target;
                    $currentDropTarget.css({
                        outline: '2px dashed #2563eb',
                        backgroundColor: '#dbeafe'
                    });
                }
            });

            $(document).on('mouseup.jzmdocsFmMoveDrag' + ns, function() {
                $(document).off('.jzmdocsFmMoveDrag' + ns);
                if ($ghost) $ghost.remove();

                if ($currentDropTarget) {
                    var destDir = null;
                    if ($currentDropTarget.hasClass('jzmdocs-fm-entry')) {
                        destDir = $currentDropTarget.attr('data-path');
                    } else if ($currentDropTarget.hasClass('jzmdocs-fm-crumb')) {
                        destDir = $currentDropTarget.attr('data-path') || '';
                    } else if ($currentDropTarget.hasClass('jzmdocs-fm-act-up')) {
                        var parts = self.currentPath.split('/');
                        parts.pop();
                        destDir = parts.join('/');
                    }
                    $currentDropTarget.css({ outline: '', backgroundColor: '' });
                    $currentDropTarget = null;

                    if (destDir !== null && dragItems.length > 0) {
                        self.moveItems(dragItems, destDir);
                    }
                }
            });
        });

        $win.on('click', '.jzmdocs-fm-act-pick-file', function() {
            if (self.selectedItem && self.selectedItem.type === 'file') {
                self.confirmFileSelection(self.selectedItem);
            }
        });

        $win.on('click', '.jzmdocs-fm-act-pick-folder', function() {
            var targetFolder = (self.selectedItem && self.selectedItem.type === 'dir')
                ? self.selectedItem.path
                : self.currentPath;
            if (typeof self.options.onSelect === 'function') {
                self.options.onSelect({ path: targetFolder });
            }
        });

        $win.on('click', '.jzmdocs-fm-inline-copy-btn', function(e) {
            e.preventDefault();
            var $btn = $(this);
            var textToCopy = $btn.attr('data-copy') || '';
            if (!textToCopy) return;

            self.copyTextToClipboard(textToCopy, function() {
                if ($btn.data('copyTimer')) {
                    clearTimeout($btn.data('copyTimer'));
                } else {
                    $btn.data('origHtml', $btn.html());
                }
                $btn.addClass('is-copied').html('<span class="dashicons dashicons-yes"></span>');
                var timer = setTimeout(function() {
                    $btn.removeClass('is-copied')
                        .html($btn.data('origHtml'))
                        .removeData('copyTimer');
                }, 1400);
                $btn.data('copyTimer', timer);
            });
        });

        $win.on('click', '.jzmdocs-fm-act-copy-url', function() {
            if (!self.selectedItem || !self.selectedItem.url) return;
            var $btn = $(this);
            var fullUrl = (self.selectedMeta && self.selectedMeta.directUrl)
                ? self.selectedMeta.directUrl
                : self.selectedItem.url;

            self.copyTextToClipboard(fullUrl, function() {
                if ($btn.data('copyTimer')) {
                    clearTimeout($btn.data('copyTimer'));
                } else {
                    $btn.data('origHtml', $btn.html());
                    $btn.data('origTooltip', $btn.attr('data-tooltip') || '');
                }
                $btn.addClass('is-copied')
                    .attr('data-tooltip', t('copied', 'Copied!'))
                    .html('<span class="dashicons dashicons-yes"></span>');
                var timer = setTimeout(function() {
                    $btn.removeClass('is-copied')
                        .attr('data-tooltip', $btn.data('origTooltip'))
                        .html($btn.data('origHtml'))
                        .removeData('copyTimer');
                }, 1400);
                $btn.data('copyTimer', timer);
            });
        });

        $win.on('click', '.jzmdocs-fm-act-translit', function() {
            if (!self.selectedItem || self.selectedItem.type !== 'file') return;
            self.translitItem(self.selectedItem);
        });

        $win.on('click', '.jzmdocs-fm-act-rename', function() {
            self.promptRename(self.selectedItem);
        });

        $win.on('click', '.jzmdocs-fm-act-delete', function() {
            self.promptDeleteSingle(self.selectedItem);
        });
    };

    FileManagerInstance.prototype.copyTextToClipboard = function(text, onSuccess) {
        var fallback = function() {
            var $temp = $('<input>');
            $('body').append($temp);
            $temp.val(text).select();
            document.execCommand('copy');
            $temp.remove();
            if (typeof onSuccess === 'function') onSuccess();
        };

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(onSuccess, fallback);
        } else {
            fallback();
        }
    };

    FileManagerInstance.prototype.loadDirectory = function(relPath, isInitial) {
        var self = this;
        var $main = this.$mount.find('.jzmdocs-fm-main');
        $main.css('opacity', '0.5');

        $.post(jzmdocsFmConfig.ajaxUrl, {
            action: 'jzmdocs_fm_list',
            nonce: jzmdocsFmConfig.nonce,
            path: relPath,
            initial: isInitial ? 1 : 0
        }, function(res) {
            $main.css('opacity', '1');
            if (!res || !res.success) {
                self.showToast((res && res.data && res.data.message) ? res.data.message : t('errReadFolder', 'Failed to read folder.'), 'error');
                return;
            }
            self.currentPath = res.data.currentPath;
            try {
                sessionStorage.setItem('jzmdocs_fm_last_path', self.currentPath);
            } catch (e) {}
            self.items = res.data.items || [];
            self.selectedItem = null;
            self.selectedMeta = null;
            self.selectedItems = [];
            self.lastSelectedIndex = -1;
            self.renderBreadcrumbs(res.data.breadcrumbs || []);
            self.renderItems();
            self.renderSidebar();
        }).fail(function() {
            $main.css('opacity', '1');
            self.showToast(t('errConnection', 'Server connection error.'), 'error');
        });
    };

    FileManagerInstance.prototype.renderBreadcrumbs = function(crumbs) {
        var html = '';
        for (var i = 0; i < crumbs.length; i++) {
            var isLast = (i === crumbs.length - 1);
            var icon = i === 0 ? '<span class="dashicons dashicons-admin-site-alt3" style="font-size:15px;width:15px;height:15px;vertical-align:text-bottom;margin-right:3px;"></span>' : '';
            html += '<span class="jzmdocs-fm-crumb' + (isLast ? ' active' : '') + '" data-path="' + this.escAttr(crumbs[i].path) + '">' +
                        icon + this.escHtml(crumbs[i].name) +
                    '</span>';
            if (!isLast) {
                html += '<span class="jzmdocs-fm-crumb-sep">/</span>';
            }
        }
        this.$mount.find('.jzmdocs-fm-breadcrumbs').html(html);
    };

    FileManagerInstance.prototype.renderItems = function() {
        var self = this;
        var $main = this.$mount.find('.jzmdocs-fm-main');

        this.filteredItems = this.items.filter(function(item) {
            if (self.options.mode === 'folder' && item.type !== 'dir') {
                return false;
            }
            if (self.searchQuery) {
                var dispName = self.getDisplayName(item).toLowerCase();
                var diskName = (item.name || '').toLowerCase();
                if (dispName.indexOf(self.searchQuery) === -1 && diskName.indexOf(self.searchQuery) === -1) {
                    return false;
                }
            }
            return true;
        });

        var dirCount = 0, fileCount = 0;
        this.filteredItems.forEach(function(it) {
            if (it.type === 'dir') dirCount++; else fileCount++;
        });
        var countText = t('statusCount', 'Folders: %1$d | Files: %2$d')
            .replace('%1$d', dirCount)
            .replace('%2$d', fileCount);
        this.$mount.find('.jzmdocs-fm-status-count').text(countText);

        if (this.filteredItems.length === 0) {
            $main.html('<div class="jzmdocs-fm-empty-folder">' + this.escHtml(t('emptyFolder', 'This folder is empty. Drag files here or create a new folder.')) + '</div>');
            return;
        }

        var containerClass = this.viewMode === 'grid' ? 'jzmdocs-fm-grid' : 'jzmdocs-fm-list-view';
        var html = '<div class="' + containerClass + '">';

        var thinDownloadSvg = '<svg class="jzmdocs-fm-svg-download" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.35" stroke-linecap="round" stroke-linejoin="round"><path d="M8 2.5v7.5M5 7.25L8 10.25l3-3M3 13h10"/></svg>';
        var unusedTitleAttr = this.escAttr(t('unusedTitle', 'Not used in any widget list on the site'));
        var folderLabelHtml = this.escHtml(t('folder', 'Folder'));

        this.filteredItems.forEach(function(item, idx) {
            var isSelected = self.selectedItems.some(function(s) { return s.path === item.path; });
            var thumbHtml = self.getThumbHtml(item);
            var displayName = self.getDisplayName(item);
            var tooltipTitle = (displayName !== item.name)
                ? (displayName + ' (' + item.name + ')')
                : displayName;

            var badgesHtml = '';
            var gridCornerUnused = '';

            if (item.type === 'file' && item.inDefaultFolder) {
                var clicks = parseInt(item.clicks || 0, 10);
                var clicksTitleAttr = self.escAttr(t('clicksTitle', 'Link clicks: %d').replace('%d', clicks));

                if (item.isUnused) {
                    if (self.viewMode === 'grid') {
                        gridCornerUnused = '<span class="jzmdocs-fm-unused-corner" title="' + unusedTitleAttr + '"><span class="dashicons dashicons-editor-unlink"></span></span>';
                    } else {
                        badgesHtml += '<span class="jzmdocs-fm-badge-unused" title="' + unusedTitleAttr + '"><span class="dashicons dashicons-editor-unlink"></span></span>';
                    }
                }

                badgesHtml += '<span class="jzmdocs-fm-badge-clicks" title="' + clicksTitleAttr + '">' +
                                  thinDownloadSvg + clicks +
                              '</span>';
            }

            var metaHtml = item.type === 'dir'
                ? '<span>' + folderLabelHtml + '</span>'
                : (badgesHtml + '<span>' + self.escHtml(item.sizeFormatted) + '</span>');

            html += '' +
                '<div class="jzmdocs-fm-entry' + (isSelected ? ' selected' : '') + '" data-idx="' + idx + '" data-type="' + item.type + '" data-path="' + self.escAttr(item.path) + '" title="' + self.escAttr(tooltipTitle) + '">' +
                    gridCornerUnused +
                    '<div class="jzmdocs-fm-thumb">' + thumbHtml + '</div>' +
                    '<div class="jzmdocs-fm-entry-name">' + self.escHtml(displayName) + '</div>' +
                    '<div class="jzmdocs-fm-entry-meta">' + metaHtml + '</div>' +
                '</div>';
        });

        html += '</div>';
        $main.html(html);
    };

    FileManagerInstance.prototype.getThumbHtml = function(item) {
        if (item.type === 'dir') {
            return '<span class="dashicons dashicons-category jzmdocs-fm-icon-dir"></span>';
        }
        if (item.isImage) {
            return '<img src="' + this.escAttr(item.url) + '" alt="" loading="lazy" />';
        }
        var ext = item.ext || '';
        if (ext === 'pdf') {
            return '<span class="dashicons dashicons-pdf jzmdocs-fm-icon-pdf"></span>';
        }
        if (['doc', 'docx', 'rtf', 'odt'].indexOf(ext) !== -1) {
            return '<span class="dashicons dashicons-media-document jzmdocs-fm-icon-doc"></span>';
        }
        if (['xls', 'xlsx', 'csv'].indexOf(ext) !== -1) {
            return '<span class="dashicons dashicons-media-spreadsheet jzmdocs-fm-icon-xls"></span>';
        }
        if (['zip', 'rar', '7z'].indexOf(ext) !== -1) {
            return '<span class="dashicons dashicons-media-archive jzmdocs-fm-icon-zip"></span>';
        }
        return '<span class="dashicons dashicons-media-default jzmdocs-fm-icon-file"></span>';
    };

    FileManagerInstance.prototype.getDisplayName = function(item) {
        if (!item || item.type === 'dir') {
            return item ? item.name : '';
        }
        var humanTitle = item.nameWithoutExt || item.name_no_ext || '';
        if (humanTitle) {
            return item.ext ? (humanTitle + '.' + item.ext) : humanTitle;
        }
        return item.name;
    };

    FileManagerInstance.prototype.syncSelectionUI = function() {
        var self = this;
        this.$mount.find('.jzmdocs-fm-entry').each(function() {
            var idx = parseInt($(this).attr('data-idx'), 10);
            var it = self.filteredItems[idx];
            var isSel = it && self.selectedItems.some(function(s) { return s.path === it.path; });
            $(this).toggleClass('selected', !!isSel);
        });
        this.renderSidebar();
    };

    FileManagerInstance.prototype.selectItem = function(item) {
        var self = this;
        this.selectedItems = item ? [item] : [];
        this.selectedItem = item;
        this.selectedMeta = null;
        this.syncSelectionUI();
        if (!item) return;

        if (item.type === 'file') {
            $.post(jzmdocsFmConfig.ajaxUrl, {
                action: 'jzmdocs_fm_get_meta',
                nonce: jzmdocsFmConfig.nonce,
                path: item.path
            }, function(res) {
                if (res && res.success && self.selectedItem && self.selectedItem.path === item.path) {
                    self.selectedMeta = res.data;
                    self.renderSidebarMeta();
                }
            });
        }
    };

    FileManagerInstance.prototype.buildSidebarMetaHtml = function(it, meta) {
        var inDefFolder = !!(it.inDefaultFolder || (meta && meta.inDefaultFolder));
        if (it.type !== 'file' || !inDefFolder) {
            return '';
        }

        var html = '';
        var copySvgIcon = '<svg class="jzmdocs-fm-svg-copy" viewBox="0 0 16 16" fill="currentColor"><path d="M2 6v6.125c0 .582 0 .874.095 1.104.127.306.37.55.676.676.23.095.522.095 1.104.095H10v1.5H3.875c-.27 0-.549 0-.786-.016a3 3 0 0 1-.649-.108l-.243-.085a2.75 2.75 0 0 1-1.37-1.242l-.118-.246a2.8 2.8 0 0 1-.193-.892C.499 12.674.5 12.396.5 12.125V6zM11.75.5c.329 0 .65-.001.923.018.285.02.624.065.975.21l.268.127a3 3 0 0 1 1.229 1.229l.127.268.091.26c.075.257.105.501.12.715.018.272.017.594.017.923v4.5c0 .329.001.65-.018.923a3.3 3.3 0 0 1-.119.715l-.091.26a3 3 0 0 1-1.356 1.497l-.268.127c-.35.145-.69.19-.975.21-.272.019-.594.018-.923.018h-4.5c-.329 0-.65.001-.923-.018a3.3 3.3 0 0 1-.715-.119l-.26-.091a3 3 0 0 1-1.497-1.356l-.126-.268a3 3 0 0 1-.211-.975C3.499 9.4 3.5 9.079 3.5 8.75v-4.5c0-.329-.001-.65.018-.923.02-.285.065-.624.21-.975l.127-.268A3 3 0 0 1 5.352.729l.26-.092c.257-.075.501-.105.715-.12C6.6.5 6.921.5 7.25.5zM7.25 2c-.699 0-1.049 0-1.324.114l-.134.064a1.5 1.5 0 0 0-.678.748l-.038.107C5 3.294 5 3.638 5 4.25v4.5c0 .699 0 1.049.114 1.324a1.5 1.5 0 0 0 .812.812C6.2 11 6.55 11 7.25 11h4.5c.612 0 .956 0 1.217-.076l.107-.038a1.5 1.5 0 0 0 .748-.678l.064-.134C14 9.8 14 9.45 14 8.75v-4.5c0-.699 0-1.049-.114-1.324a1.5 1.5 0 0 0-.678-.748l-.134-.064C12.8 2 12.45 2 11.75 2z"/></svg>';

        if (meta && meta.shortUrl) {
            html += '<div class="jzmdocs-fm-sig-box">' +
                        '<div class="jzmdocs-fm-sig-header">' +
                            '<span><span class="dashicons dashicons-admin-links" style="font-size:15px;width:15px;height:15px;vertical-align:text-bottom;"></span> ' + this.escHtml(t('shortLinkLabel', 'Short link:')) + '</span>' +
                            '<button type="button" class="jzmdocs-fm-inline-copy-btn" data-copy="' + this.escAttr(meta.shortUrl) + '" title="' + this.escAttr(t('copyShortLink', 'Copy short link')) + '">' +
                                copySvgIcon +
                            '</button>' +
                        '</div>' +
                        '<div class="jzmdocs-fm-sig-text">' + this.escHtml(meta.shortUrl) + '</div>' +
                    '</div>';
        }

        if (it.isPdf) {
            if (!meta) {
                html += '<div class="jzmdocs-fm-sig-box"><div class="jzmdocs-fm-sig-header"><span>⏳ ' + this.escHtml(t('checkingSig', 'Checking PDF digital signature...')) + '</span></div></div>';
            } else {
                var sig = meta.signature || {};
                if (sig.has_signature) {
                    html += '<div class="jzmdocs-fm-sig-box has-sig">' +
                                '<div class="jzmdocs-fm-sig-header">' +
                                    '<span>✓ ' + this.escHtml(t('signedPdf', 'Digitally signed (.pfx)')) + '</span>' +
                                    '<button type="button" class="jzmdocs-fm-inline-copy-btn" data-copy="' + this.escAttr(sig.formatted) + '" title="' + this.escAttr(t('copySigData', 'Copy signature details')) + '">' +
                                        copySvgIcon +
                                    '</button>' +
                                '</div>' +
                                '<div class="jzmdocs-fm-sig-text">' + this.escHtml(sig.formatted) + '</div>' +
                            '</div>';
                } else {
                    html += '<div class="jzmdocs-fm-sig-box"><div class="jzmdocs-fm-sig-header"><span>📄 ' + this.escHtml(t('noSigFound', 'No digital signature found')) + '</span></div></div>';
                }
            }
        }

        if (meta) {
            var pages = meta.usedOnPages || [];
            if (pages.length > 0) {
                var usedPagesHeader = t('usedOnPages', 'Used on pages (%d):').replace('%d', pages.length);
                var openPageTitle = this.escAttr(t('openPageNewTab', 'Open page in a new tab'));
                html += '<div class="jzmdocs-fm-sig-box">' +
                            '<div class="jzmdocs-fm-sig-header"><span>' + this.escHtml(usedPagesHeader) + '</span></div>' +
                            '<div class="jzmdocs-fm-pages-list">';
                for (var p = 0; p < pages.length; p++) {
                    html += '<a href="' + this.escAttr(pages[p].url) + '" target="_blank" rel="noopener" class="jzmdocs-fm-page-link" title="' + openPageTitle + '">' +
                                '<span class="dashicons dashicons-external"></span>' +
                                '<span>' + this.escHtml(pages[p].title) + '</span>' +
                            '</a>';
                }
                html +=     '</div>' +
                        '</div>';
            } else {
                html += '<div class="jzmdocs-fm-sig-box is-unused-box">' +
                            '<div class="jzmdocs-fm-sig-header" style="margin-bottom:0; color:#dc2626;">' +
                                '<span><span class="dashicons dashicons-editor-unlink" style="font-size:15px;width:15px;height:15px;vertical-align:text-bottom;"></span> ' + this.escHtml(t('notUsedInLists', 'Not used in lists')) + '</span>' +
                            '</div>' +
                        '</div>';
            }
        }

        return html;
    };

    FileManagerInstance.prototype.renderSidebarMeta = function() {
        var it = this.selectedItem;
        var meta = this.selectedMeta;
        if (!it) return;

        var $sb = this.$mount.find('.jzmdocs-fm-sidebar');
        if (meta && meta.shortUrl) {
            $sb.find('.jzmdocs-fm-act-open-tab').attr('href', meta.shortUrl);
        }
        if (meta && typeof meta.clicks !== 'undefined') {
            $sb.find('.jzmdocs-fm-meta-clicks-val').text(parseInt(meta.clicks, 10));
        }

        $sb.find('.jzmdocs-fm-sidebar-meta').html(this.buildSidebarMetaHtml(it, meta));
    };

    FileManagerInstance.prototype.renderSidebar = function() {
        var $sb = this.$mount.find('.jzmdocs-fm-sidebar');

        if (this.options.mode === 'folder') {
            var targetPath = (this.selectedItem && this.selectedItem.type === 'dir')
                ? this.selectedItem.path
                : this.currentPath;
            $sb.html(
                '<div class="jzmdocs-fm-sidebar-head">' +
                    '<div class="jzmdocs-fm-actions-row">' +
                        '<button type="button" class="jzmdocs-fm-btn jzmdocs-fm-btn-primary jzmdocs-fm-act-pick-folder" style="width:100%; justify-content:center;">✓ ' + this.escHtml(t('selectThisFolder', 'Select This Folder')) + '</button>' +
                    '</div>' +
                '</div>' +
                '<div class="jzmdocs-fm-sidebar-scroll">' +
                    '<div class="jzmdocs-fm-info-title">' + this.escHtml(t('selectFolderTitle', 'Select Folder')) + '</div>' +
                    '<div class="jzmdocs-fm-sig-box">' +
                        '<div class="jzmdocs-fm-sig-header"><span>' + this.escHtml(t('selectedPath', 'Selected path:')) + '</span></div>' +
                        '<div class="jzmdocs-fm-sig-text">/' + this.escHtml(targetPath) + '</div>' +
                    '</div>' +
                '</div>'
            );
            return;
        }

        if (this.selectedItems && this.selectedItems.length > 1) {
            var deletableCount = this.selectedItems.filter(function(it) { return !it.protected; }).length;
            var multiHead = '';
            if (deletableCount > 0) {
                var delSelTooltip = t('deleteSelectedCount', 'Delete selected (%d)').replace('%d', deletableCount);
                multiHead =
                    '<div class="jzmdocs-fm-sidebar-head">' +
                        '<div class="jzmdocs-fm-actions-row">' +
                            '<button type="button" class="jzmdocs-fm-icon-btn jzmdocs-fm-icon-btn-danger jzmdocs-fm-act-delete-multi" data-tooltip="' + this.escAttr(delSelTooltip) + '" aria-label="' + this.escAttr(t('deleteSelected', 'Delete selected')) + '">' +
                                '<span class="dashicons dashicons-trash"></span>' +
                            '</button>' +
                        '</div>' +
                    '</div>';
            }
            var selCountTitle = t('selectedItemsCount', 'Selected items: %d').replace('%d', this.selectedItems.length);
            $sb.html(
                multiHead +
                '<div class="jzmdocs-fm-sidebar-scroll">' +
                    '<div class="jzmdocs-fm-info-title">' + this.escHtml(selCountTitle) + '</div>' +
                    '<div class="jzmdocs-fm-info-row"><span>' + this.escHtml(t('deletableCount', 'Deletable:')) + '</span><strong>' + deletableCount + '</strong></div>' +
                '</div>'
            );
            return;
        }

        if (!this.selectedItem) {
            $sb.html('<div class="jzmdocs-fm-sidebar-empty">' + this.escHtml(t('sidebarEmpty', 'Select a file or folder to view its properties, digital signature details, and available actions.')) + '</div>');
            return;
        }

        var it = this.selectedItem;
        var meta = this.selectedMeta;
        var inDefFolder = !!(it.inDefaultFolder || (meta && meta.inDefaultFolder));
        var displayName = this.getDisplayName(it);

        var actionsHtml = '';
        if (this.options.mode === 'file' && it.type === 'file') {
            actionsHtml += '<button type="button" class="jzmdocs-fm-icon-btn jzmdocs-fm-icon-btn-primary jzmdocs-fm-act-pick-file" data-tooltip="' + this.escAttr(t('pickDocumentTooltip', 'Select document (Enter)')) + '" aria-label="' + this.escAttr(t('pickDocument', 'Select document')) + '"><span class="dashicons dashicons-yes-alt"></span></button>';
        }
        if (it.type === 'file') {
            var previewUrl = (meta && meta.shortUrl) ? meta.shortUrl : it.url;
            var openTabLabel = this.escAttr(t('openInNewTab', 'Open in new tab'));
            var copyUrlLabel = this.escAttr(t('copyFullUrl', 'Copy direct link'));
            actionsHtml += '<a href="' + this.escAttr(previewUrl) + '" target="_blank" rel="noopener" class="jzmdocs-fm-icon-btn jzmdocs-fm-act-open-tab" data-tooltip="' + openTabLabel + '" aria-label="' + openTabLabel + '"><span class="dashicons dashicons-external"></span></a>';
            actionsHtml += '<button type="button" class="jzmdocs-fm-icon-btn jzmdocs-fm-act-copy-url" data-tooltip="' + copyUrlLabel + '" aria-label="' + copyUrlLabel + '"><span class="dashicons dashicons-admin-links"></span></button>';
        }
        if (!it.protected) {
            if (it.type === 'file' && inDefFolder && (it.needsTranslit || (meta && meta.needsTranslit))) {
                var translitLabel = this.escAttr(t('translitName', 'Transliterate filename'));
                actionsHtml += '<button type="button" class="jzmdocs-fm-icon-btn jzmdocs-fm-act-translit" data-tooltip="' + translitLabel + '" aria-label="' + translitLabel + '"><span class="dashicons dashicons-translation"></span></button>';
            }
            actionsHtml += '<button type="button" class="jzmdocs-fm-icon-btn jzmdocs-fm-act-rename" data-tooltip="' + this.escAttr(t('renameTooltip', 'Rename (F2)')) + '" aria-label="' + this.escAttr(t('rename', 'Rename')) + '"><span class="dashicons dashicons-edit"></span></button>';
            actionsHtml += '<button type="button" class="jzmdocs-fm-icon-btn jzmdocs-fm-icon-btn-danger jzmdocs-fm-act-delete" data-tooltip="' + this.escAttr(t('deleteTooltip', 'Delete (Del)')) + '" aria-label="' + this.escAttr(t('delete', 'Delete')) + '"><span class="dashicons dashicons-trash"></span></button>';
        }

        var headHtml = actionsHtml
            ? '<div class="jzmdocs-fm-sidebar-head"><div class="jzmdocs-fm-actions-row">' + actionsHtml + '</div></div>'
            : '';

        var infoHtml = '<div class="jzmdocs-fm-info-title">' + this.escHtml(displayName) + '</div>';

        if (it.type === 'file' && displayName !== it.name) {
            infoHtml += '<div class="jzmdocs-fm-info-row" style="align-items:flex-start; gap:8px;">' +
                            '<span style="flex-shrink:0;">' + this.escHtml(t('diskFilename', 'Filename on disk:')) + '</span>' +
                            '<strong style="word-break:break-all; text-align:right;">' + this.escHtml(it.name) + '</strong>' +
                        '</div>';
        }
        var typeVal = it.type === 'dir'
            ? t('folder', 'Folder')
            : (it.ext ? it.ext.toUpperCase() : t('file', 'File'));
        infoHtml += '<div class="jzmdocs-fm-info-row"><span>' + this.escHtml(t('typeLabel', 'Type:')) + '</span><strong>' + this.escHtml(typeVal) + '</strong></div>';

        if (it.type === 'file') {
            infoHtml += '<div class="jzmdocs-fm-info-row"><span>' + this.escHtml(t('sizeLabel', 'Size:')) + '</span><strong>' + this.escHtml(it.sizeFormatted) + '</strong></div>';
        }
        if (it.date) {
            infoHtml += '<div class="jzmdocs-fm-info-row"><span>' + this.escHtml(t('modifiedLabel', 'Modified:')) + '</span><strong>' + this.escHtml(it.date) + '</strong></div>';
        }
        if (it.type === 'file' && inDefFolder) {
            var clicksCount = (meta && typeof meta.clicks !== 'undefined') ? meta.clicks : (it.clicks || 0);
            infoHtml += '<div class="jzmdocs-fm-info-row">' +
                            '<span>' + this.escHtml(t('clicksLabel', 'Link clicks:')) + '</span>' +
                            '<strong class="jzmdocs-fm-meta-clicks-val">' + parseInt(clicksCount, 10) + '</strong>' +
                        '</div>';
        }

        infoHtml += '<div class="jzmdocs-fm-sidebar-meta">' + this.buildSidebarMetaHtml(it, meta) + '</div>';

        $sb.html(headHtml + '<div class="jzmdocs-fm-sidebar-scroll">' + infoHtml + '</div>');
    };

    FileManagerInstance.prototype.confirmFileSelection = function(item) {
        var self = this;
        if (typeof this.options.onSelect !== 'function') return;

        if (this.selectedMeta && this.selectedMeta.path === item.path) {
            this.options.onSelect(this.selectedMeta);
            return;
        }

        $.post(jzmdocsFmConfig.ajaxUrl, {
            action: 'jzmdocs_fm_get_meta',
            nonce: jzmdocsFmConfig.nonce,
            path: item.path
        }, function(res) {
            if (res && res.success) {
                self.options.onSelect(res.data);
            } else {
                self.options.onSelect(item);
            }
        }).fail(function() {
            self.options.onSelect(item);
        });
    };

    FileManagerInstance.prototype.createFolder = function(name) {
        var self = this;
        var activeCrumbPath = self.$mount.find('.jzmdocs-fm-crumb.active').attr('data-path');
        var targetDir = (typeof self.currentPath === 'string' && self.currentPath !== '')
            ? self.currentPath
            : (activeCrumbPath || '');

        $.post(jzmdocsFmConfig.ajaxUrl, {
            action: 'jzmdocs_fm_mkdir',
            nonce: jzmdocsFmConfig.nonce,
            path: targetDir,
            name: name
        }, function(res) {
            if (!res || !res.success) {
                self.showToast((res && res.data && res.data.message) ? res.data.message : t('errCreateFolder', 'Failed to create folder.'), 'error');
                return;
            }
            var reloadDir = (res.data && typeof res.data.parent_path === 'string')
                ? res.data.parent_path
                : targetDir;
            self.loadDirectory(reloadDir, false);
        }).fail(function() {
            self.showToast(t('errConnection', 'Server connection error.'), 'error');
        });
    };

    FileManagerInstance.prototype.uploadFiles = function(fileList) {
        var self = this;
        var formData = new FormData();
        formData.append('action', 'jzmdocs_fm_upload');
        formData.append('nonce', jzmdocsFmConfig.nonce);
        formData.append('path', this.currentPath);

        for (var i = 0; i < fileList.length; i++) {
            formData.append('files[]', fileList[i]);
        }

        var $bar = this.$mount.find('.jzmdocs-fm-upload-bar').addClass('active');
        var $fill = $bar.find('.jzmdocs-fm-progress-fill').css('width', '0%');
        var $status = $bar.find('.jzmdocs-fm-upload-status').text(
            t('uploadingCount', 'Uploading (%d)...').replace('%d', fileList.length)
        );

        $.ajax({
            url: jzmdocsFmConfig.ajaxUrl,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            xhr: function() {
                var xhr = new window.XMLHttpRequest();
                xhr.upload.addEventListener('progress', function(e) {
                    if (e.lengthComputable) {
                        var pct = Math.round((e.loaded / e.total) * 100);
                        $fill.css('width', pct + '%');
                        $status.text(t('uploadingPct', 'Uploading: %s').replace('%s', pct + '%'));
                    }
                }, false);
                return xhr;
            },
            success: function(res) {
                $bar.removeClass('active');
                if (!res || !res.success) {
                    self.showToast((res && res.data && res.data.message) ? res.data.message : t('errUpload', 'Upload failed.'), 'error');
                    return;
                }
                if (res.data.errors && res.data.errors.length) {
                    self.showToast(res.data.errors.join(' | '), 'error');
                }

                var uploaded = res.data.uploaded || [];
                $.post(jzmdocsFmConfig.ajaxUrl, {
                    action: 'jzmdocs_fm_list',
                    nonce: jzmdocsFmConfig.nonce,
                    path: self.currentPath
                }, function(listRes) {
                    if (listRes && listRes.success) {
                        self.items = listRes.data.items || [];
                        self.renderItems();
                        if (uploaded.length === 1) {
                            var match = self.items.filter(function(it) { return it.path === uploaded[0].path; })[0];
                            if (match) {
                                self.selectedItems = [match];
                                self.selectedItem = match;
                                self.selectedMeta = uploaded[0];
                                self.renderItems();
                                self.renderSidebar();
                            }
                        }
                    }
                });
            },
            error: function() {
                $bar.removeClass('active');
                self.showToast(t('errUploadConnection', 'Connection error while uploading file.'), 'error');
            }
        });
    };

    FileManagerInstance.prototype.translitItem = function(item) {
        var self = this;
        $.post(jzmdocsFmConfig.ajaxUrl, {
            action: 'jzmdocs_fm_translit',
            nonce: jzmdocsFmConfig.nonce,
            path: item.path
        }, function(res) {
            if (!res || !res.success) {
                self.showToast((res && res.data && res.data.message) ? res.data.message : t('errTranslit', 'Transliteration failed.'), 'error');
                return;
            }
            self.loadDirectory(self.currentPath, false);
        }).fail(function() {
            self.showToast(t('errConnection', 'Server connection error.'), 'error');
        });
    };

    FileManagerInstance.prototype.renameItem = function(item, newName) {
        var self = this;
        $.post(jzmdocsFmConfig.ajaxUrl, {
            action: 'jzmdocs_fm_rename',
            nonce: jzmdocsFmConfig.nonce,
            path: item.path,
            new_name: newName
        }, function(res) {
            if (!res || !res.success) {
                self.showToast((res && res.data && res.data.message) ? res.data.message : t('errRename', 'Rename failed.'), 'error');
                return;
            }
            self.loadDirectory(self.currentPath, false);
        }).fail(function() {
            self.showToast(t('errConnection', 'Server connection error.'), 'error');
        });
    };

    FileManagerInstance.prototype.deleteItem = function(item) {
        var self = this;
        $.post(jzmdocsFmConfig.ajaxUrl, {
            action: 'jzmdocs_fm_delete',
            nonce: jzmdocsFmConfig.nonce,
            path: item.path
        }, function(res) {
            if (!res || !res.success) {
                self.showToast((res && res.data && res.data.message) ? res.data.message : t('errDelete', 'Delete failed.'), 'error');
                return;
            }
            self.loadDirectory(self.currentPath, false);
        }).fail(function() {
            self.showToast(t('errConnection', 'Server connection error.'), 'error');
        });
    };

    FileManagerInstance.prototype.deleteMultipleItems = function(itemsArray) {
        var self = this;
        var paths = itemsArray.map(function(it) { return it.path; });

        $.post(jzmdocsFmConfig.ajaxUrl, {
            action: 'jzmdocs_fm_delete',
            nonce: jzmdocsFmConfig.nonce,
            paths: paths
        }, function(res) {
            if (!res || !res.success) {
                self.showToast((res && res.data && res.data.message) ? res.data.message : t('errBatchDelete', 'Batch delete failed.'), 'error');
                return;
            }
            if (res.data && res.data.errors && res.data.errors.length) {
                self.showToast(res.data.errors.join(' | '), 'error');
            }
            self.loadDirectory(self.currentPath, false);
        }).fail(function() {
            self.showToast(t('errConnection', 'Server connection error.'), 'error');
        });
    };

    FileManagerInstance.prototype.moveItems = function(itemsArray, targetDir) {
        var self = this;
        var paths = itemsArray.map(function(it) { return it.path; });

        $.post(jzmdocsFmConfig.ajaxUrl, {
            action: 'jzmdocs_fm_move',
            nonce: jzmdocsFmConfig.nonce,
            paths: paths,
            target_dir: targetDir
        }, function(res) {
            if (!res || !res.success) {
                self.showToast((res && res.data && res.data.message) ? res.data.message : t('errMove', 'Move failed.'), 'error');
                return;
            }
            if (res.data && res.data.errors && res.data.errors.length) {
                self.showToast(res.data.errors.join(' | '), 'error');
            }
            self.loadDirectory(self.currentPath, false);
        }).fail(function() {
            self.showToast(t('errConnection', 'Server connection error.'), 'error');
        });
    };

    FileManagerInstance.prototype.escHtml = function(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    };

    FileManagerInstance.prototype.escAttr = function(str) {
        return this.escHtml(str).replace(/'/g, '&#39;');
    };

    window.JZMDocsFileManager = {
        openModal: function(opts) {
            opts = opts || {};
            if (activeModalInstance) {
                activeModalInstance.destroy();
                activeModalInstance = null;
            }
            $(document).off('keydown.jzmdocsFmEsc');
            $('.jzmdocs-fm-modal-backdrop').remove();

            var $backdrop = $('<div class="jzmdocs-fm-modal-backdrop"></div>').appendTo('body');

            var closeModal = function() {
                if (activeModalInstance) {
                    activeModalInstance.destroy();
                    activeModalInstance = null;
                }
                $(document).off('keydown.jzmdocsFmEsc');
                $backdrop.remove();
            };

            $(document).on('keydown.jzmdocsFmEsc', function(e) {
                if (e.key === 'Escape') {
                    closeModal();
                }
            });

            $backdrop.on('click', function(e) {
                if (e.target === $backdrop[0]) {
                    closeModal();
                }
            });

            var savedPath = null;
            try {
                savedPath = sessionStorage.getItem('jzmdocs_fm_last_path');
            } catch (e) {}

            var startFolder = (typeof opts.startPath === 'string' && opts.startPath !== '__DEFAULT__')
                ? opts.startPath
                : (savedPath !== null ? savedPath : (jzmdocsFmConfig.defaultFolder || ''));

            activeModalInstance = new FileManagerInstance($backdrop[0], {
                mode: opts.mode || 'file',
                startPath: startFolder,
                onSelect: function(result) {
                    closeModal();
                    if (typeof opts.onSelect === 'function') {
                        opts.onSelect(result);
                    }
                },
                onClose: closeModal
            });
        }
    };

    $(function() {
        var $standalone = $('#jzmdocs-fm-standalone-root');
        if ($standalone.length) {
            new FileManagerInstance($standalone[0], {
                mode: 'standalone',
                startPath: jzmdocsFmConfig.defaultFolder || ''
            });
        }
    });

})(jQuery);