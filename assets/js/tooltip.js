jQuery(document).ready(function($) {
    var tooltipEnabled = !window.jzmdocsFrontendConfig || window.jzmdocsFrontendConfig.tooltipEnable !== 'no';

    if (tooltipEnabled) {
        var $tooltip = $('.jzmdocs-tooltip');
        if (!$tooltip.length) {
            $tooltip = $('<div class="jzmdocs-tooltip" role="tooltip"></div>').appendTo('body');
        }

        var tooltipSelector = '.jzmdocs-icon[data-jzmdocs-tooltip], .jzmdocs-image img[data-jzmdocs-tooltip]';
    var currentTarget = null;
    var isPinned = false;
    var lastTouchTime = 0;

    function isRecentTouch() {
        return (Date.now() - lastTouchTime) < 700;
    }

    function showTooltip(targetEl) {
        var $el = $(targetEl);
        var text = $el.attr('data-jzmdocs-tooltip');
        if (!text || !$.trim(text)) return false;

        if ($el.attr('title')) {
            $el.attr('data-orig-title', $el.attr('title')).removeAttr('title');
        }

        currentTarget = targetEl;
        $tooltip.text(text).addClass('visible');
        return true;
    }

    function hideTooltip() {
        $tooltip.removeClass('visible jzmdocs-tooltip-bottom');
        currentTarget = null;
        isPinned = false;
    }

    function positionAtPoint(anchorX, topRefY, bottomRefY) {
        var tooltipWidth = $tooltip.outerWidth();
        var tooltipHeight = $tooltip.outerHeight();
        var windowWidth = $(window).width();
        var scrollTop = $(window).scrollTop();
        var scrollLeft = $(window).scrollLeft();
        var margin = 12;

        var left = anchorX - (tooltipWidth / 2);
        var top = topRefY - tooltipHeight;
        var arrowOffset = tooltipWidth / 2;

        if (left < scrollLeft + margin) {
            arrowOffset = Math.max(14, anchorX - (scrollLeft + margin));
            left = scrollLeft + margin;
        } else if (left + tooltipWidth > scrollLeft + windowWidth - margin) {
            var newLeft = scrollLeft + windowWidth - tooltipWidth - margin;
            if (newLeft < scrollLeft + margin) {
                newLeft = scrollLeft + margin;
            }
            arrowOffset = Math.min(tooltipWidth - 14, Math.max(14, anchorX - newLeft));
            left = newLeft;
        }

        if (top < scrollTop + margin) {
            top = bottomRefY;
            $tooltip.addClass('jzmdocs-tooltip-bottom');
        } else {
            $tooltip.removeClass('jzmdocs-tooltip-bottom');
        }

        $tooltip[0].style.setProperty('--jzmdocs-arrow-left', arrowOffset + 'px');
        $tooltip.css({
            top: top + 'px',
            left: left + 'px'
        });
    }

    function positionToMouse(e) {
        positionAtPoint(e.pageX, e.pageY - 14, e.pageY + 18);
    }

    function positionToElement(el) {
        var rect = el.getBoundingClientRect();
        var scrollLeft = $(window).scrollLeft();
        var scrollTop = $(window).scrollTop();
        var anchorX = rect.left + scrollLeft + (rect.width / 2);
        positionAtPoint(anchorX, rect.top + scrollTop - 10, rect.bottom + scrollTop + 10);
    }

    $(document).on('touchstart', function(e) {
        lastTouchTime = Date.now();
        if (isPinned && !$(e.target).closest(tooltipSelector).length) {
            hideTooltip();
        }
    });

    $(document).on('mouseenter', tooltipSelector, function(e) {
        if (isRecentTouch() || isPinned) return;
        if (showTooltip(this)) {
            positionToMouse(e);
        }
    });

    $(document).on('mousemove', tooltipSelector, function(e) {
        if (isRecentTouch() || isPinned) return;
        if (currentTarget === this) {
            positionToMouse(e);
        }
    });

    $(document).on('mouseleave', tooltipSelector, function() {
        if (isRecentTouch() || isPinned) return;
        if (currentTarget === this) {
            hideTooltip();
        }
    });

    $(document).on('click', tooltipSelector, function(e) {
        e.preventDefault();
        e.stopPropagation();

        if (isPinned && currentTarget === this) {
            hideTooltip();
            return;
        }

        if (showTooltip(this)) {
            isPinned = true;
            positionToElement(this);
        }
    });

    $(document).on('click', function(e) {
        if (isPinned && !$(e.target).closest(tooltipSelector).length) {
            hideTooltip();
        }
    });

    $(document).on('keydown', function(e) {
        if (e.key === 'Escape' && isPinned) {
            hideTooltip();
        }
    });

    $(window).on('scroll resize', function() {
            if (isPinned && currentTarget) {
                var rect = currentTarget.getBoundingClientRect();
                if (rect.bottom < 0 || rect.top > window.innerHeight) {
                    hideTooltip();
                } else {
                    positionToElement(currentTarget);
                }
            }
        });
    }

    $(document).on('click auxclick', '.jzmdocs-item a[href]', function(e) {
        if (e.type === 'auxclick' && e.which !== 2) return;
        if ($('body').hasClass('elementor-editor-active')) return;

        var href = $(this).attr('href');
        if (!href || href.indexOf('#') === 0 || href.indexOf('javascript:') === 0) return;

        var cfg = window.jzmdocsFrontendConfig || {};
        var ajaxUrl = cfg.ajaxUrl || '';
        var nonce = cfg.nonce || '';
        if (!ajaxUrl || !nonce) return;

        try {
            var seenKey = 'jzmdocs_clicked_' + href;
            if (sessionStorage.getItem(seenKey)) return;
            sessionStorage.setItem(seenKey, '1');
        } catch (err) {}

        if (navigator.sendBeacon && window.FormData) {
            var fd = new FormData();
            fd.append('action', 'jzmdocs_track_click');
            fd.append('nonce', nonce);
            fd.append('url', href);
            navigator.sendBeacon(ajaxUrl, fd);
        } else {
            $.post(ajaxUrl, {
                action: 'jzmdocs_track_click',
                nonce: nonce,
                url: href
            });
        }
    });
});