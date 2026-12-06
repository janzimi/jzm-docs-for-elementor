(function() {
    'use strict';

    var cfg = window.jzmdocsMediaGuardConfig || {};
    var allowedExts = Array.isArray(cfg.allowedExts)
        ? cfg.allowedExts
        : ['jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'avif', 'ico', 'bmp'];
    var warnTitle = cfg.warnTitle || 'Document uploads to the Media Library are disabled';
    var warnText = cfg.warnText || 'Documents can only be uploaded via the File Manager (button in the widget or the File Manager menu). Only images are allowed in the standard Media Library.';
    var rejectedPrefix = cfg.rejectedPrefix || 'Rejected: ';
    var toastTimer = null;

    function isAllowedImage(filename) {
        if (!filename) return true;
        var parts = String(filename).split('.');
        if (parts.length < 2) return false;
        var ext = parts.pop().toLowerCase();
        return allowedExts.indexOf(ext) !== -1;
    }

    function showMediaGuardToast(rejectedFiles) {
        var existing = document.getElementById('jzmdocs-media-guard-toast');
        if (existing && existing.parentNode) {
            existing.parentNode.removeChild(existing);
        }
        if (toastTimer) {
            clearTimeout(toastTimer);
        }

        var toast = document.createElement('div');
        toast.id = 'jzmdocs-media-guard-toast';
        toast.setAttribute('role', 'alert');
        toast.style.cssText = 'position:fixed;top:46px;left:50%;transform:translateX(-50%);z-index:2147483647;max-width:560px;width:calc(100% - 32px);background:#1e293b;color:#fff;padding:14px 18px;border-radius:10px;border-left:5px solid #f59e0b;box-shadow:0 12px 32px rgba(0,0,0,0.35);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;font-size:13px;line-height:1.45;display:flex;align-items:flex-start;gap:12px;pointer-events:auto;';

        var content = document.createElement('div');
        content.style.cssText = 'flex:1;min-width:0;';

        var titleEl = document.createElement('div');
        titleEl.style.cssText = 'font-weight:600;font-size:14px;color:#fbbf24;margin-bottom:4px;';
        titleEl.textContent = warnTitle;

        var bodyEl = document.createElement('div');
        bodyEl.textContent = warnText;

        var filesEl = document.createElement('div');
        filesEl.style.cssText = 'margin-top:6px;font-size:12px;color:#cbd5e1;word-break:break-all;';
        filesEl.textContent = rejectedPrefix + rejectedFiles.join(', ');

        var closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.textContent = '\u00d7';
        closeBtn.setAttribute('aria-label', 'Close');
        closeBtn.style.cssText = 'background:transparent;border:none;color:#94a3b8;font-size:20px;line-height:1;cursor:pointer;padding:0 2px;';
        closeBtn.onclick = function() {
            if (toast.parentNode) toast.parentNode.removeChild(toast);
        };

        content.appendChild(titleEl);
        content.appendChild(bodyEl);
        content.appendChild(filesEl);
        toast.appendChild(content);
        toast.appendChild(closeBtn);
        document.body.appendChild(toast);

        toastTimer = setTimeout(function() {
            if (toast.parentNode) {
                toast.parentNode.removeChild(toast);
            }
        }, 6500);
    }

    function hookWpUploader() {
        if (!window.wp || !wp.Uploader || !wp.Uploader.prototype || wp.Uploader.prototype._jzmdocsMediaGuarded) {
            return;
        }
        wp.Uploader.prototype._jzmdocsMediaGuarded = true;
        var origInit = wp.Uploader.prototype.init;

        wp.Uploader.prototype.init = function() {
            if (typeof origInit === 'function') {
                origInit.apply(this, arguments);
            }
            if (!this.uploader || typeof this.uploader.bind !== 'function') {
                return;
            }

            this.uploader.bind('FilesAdded', function(up, files) {
                var rejected = [];
                for (var i = files.length - 1; i >= 0; i--) {
                    if (!isAllowedImage(files[i].name)) {
                        rejected.push(files[i].name);
                        up.removeFile(files[i]);
                    }
                }
                if (rejected.length > 0) {
                    setTimeout(function() {
                        if (up.files.length === 0) {
                            up.stop();
                            if (wp.Uploader.queue && typeof wp.Uploader.queue.reset === 'function') {
                                wp.Uploader.queue.reset();
                            }
                        }
                        showMediaGuardToast(rejected);
                    }, 10);
                }
            });
        };
    }

    hookWpUploader();
    document.addEventListener('DOMContentLoaded', hookWpUploader);
    window.addEventListener('load', hookWpUploader);

    document.addEventListener('change', function(e) {
        var input = e.target;
        if (!input || input.tagName !== 'INPUT' || input.type !== 'file') return;
        if (input.name !== 'async-upload') return;

        var htmlUploadUi = input.closest('#html-upload-ui');
        if (!htmlUploadUi || !input.files || !input.files.length) return;

        var badFiles = [];
        for (var i = 0; i < input.files.length; i++) {
            if (!isAllowedImage(input.files[i].name)) {
                badFiles.push(input.files[i].name);
            }
        }
        if (badFiles.length > 0) {
            input.value = '';
            setTimeout(function() {
                showMediaGuardToast(badFiles);
            }, 10);
        }
    }, false);
})();