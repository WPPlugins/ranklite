/* global rankliteAdminL10n, wp */
(function () {
    'use strict';

    function onReady(fn) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', fn);
        } else {
            fn();
        }
    }

    function getL10n(key, fallback) {
        if (window.rankliteAdminL10n && typeof window.rankliteAdminL10n[key] === 'string') {
            return window.rankliteAdminL10n[key];
        }
        return fallback;
    }

    /* ----------------------------------------
     * helper: copy text + show "Copied!"
     * ---------------------------------------- */
    function copyTextWithFeedback(btn, text) {
        if (!text) return;

        var original = btn.textContent;
        var doneText = getL10n('copied', 'Copied!');

        function markDone() {
            btn.textContent = doneText;
            setTimeout(function () {
                btn.textContent = original || doneText;
            }, 900);
        }

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(markDone, markDone);
        } else {
            // Fallback for older browsers
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            try {
                document.execCommand('copy');
            } catch (e) {}
            document.body.removeChild(ta);
            markDone();
        }
    }

    /* ----------------------------------------
     * 1) Homepage Title & Description counters
     * ---------------------------------------- */
    function setupHomeCounters() {
        var titleInput   = document.querySelector('input[name="ranklite_options[home_override][title]"]');
        var descTextarea = document.querySelector('textarea[name="ranklite_options[home_override][desc]"]');
        var titleCounter = document.getElementById('rlc-home-title');
        var descCounter  = document.getElementById('rlc-home-desc');

        if (!titleCounter && !descCounter) {
            return;
        }

        function setState(el, isGood, isWarn) {
            if (!el) return;
            el.classList.remove('good', 'warn', 'bad');
            if (isGood) {
                el.classList.add('good');
            } else if (isWarn) {
                el.classList.add('warn');
            } else {
                el.classList.add('bad');
            }
        }

        function update() {
            if (titleInput && titleCounter) {
                var n = titleInput.value.length;
                titleCounter.textContent = n + ' chars';
                var good = n >= 45 && n <= 65;
                var warn = (n >= 35 && n < 45) || (n > 65 && n <= 75);
                setState(titleCounter, good, warn);
            }

            if (descTextarea && descCounter) {
                var m = descTextarea.value.length;
                descCounter.textContent = m + ' chars';
                var goodD = m >= 110 && m <= 170;
                var warnD = (m >= 95 && m < 110) || (m > 170 && m <= 185);
                setState(descCounter, goodD, warnD);
            }
        }

        ['keyup', 'change'].forEach(function (ev) {
            if (titleInput) {
                titleInput.addEventListener(ev, update);
            }
            if (descTextarea) {
                descTextarea.addEventListener(ev, update);
            }
        });

        update();
    }

    /* ----------------------------------------
     * 2) Indexing risky options confirmations
     * ---------------------------------------- */
    function setupIndexingWarnings() {
        var riskyMessages = {
            'ranklite_options[indexing_rules][home_index]':
                getL10n(
                    'confirm_home_index_off',
                    'Turning OFF "Index homepage" can remove your homepage from search results. Continue?'
                ),
            'ranklite_options[indexing_rules][search_index]':
                getL10n(
                    'confirm_search_index_on',
                    'Indexing "Search results pages" is usually not recommended. Continue?'
                ),
            'ranklite_options[indexing_rules][notfound_index]':
                getL10n(
                    'confirm_notfound_index_on',
                    'Indexing 404 pages is not recommended. Continue?'
                )
        };

        var checkboxes = document.querySelectorAll('input[type=checkbox]');
        if (!checkboxes.length) return;

        Array.prototype.forEach.call(checkboxes, function (cb) {
            var name = cb.getAttribute('name');
            if (!name || !riskyMessages[name]) {
                return;
            }

            cb.addEventListener('change', function () {
                var warn;
                // home_index: warn when turning OFF (unchecked)
                if (name.indexOf('[home_index]') !== -1) {
                    warn = !cb.checked;
                } else {
                    // search_index / notfound_index: warn when turning ON
                    warn = cb.checked;
                }

                if (warn && !window.confirm(riskyMessages[name])) {
                    cb.checked = !cb.checked;
                }
            });
        });
    }

    /* ----------------------------------------
     * 3) Dashboard: copy sitemap URL button
     * ---------------------------------------- */
    function setupSitemapCopyButton() {
        var btn = document.getElementById('ranklite-copy-sitemap');
        if (!btn) return;

        btn.addEventListener('click', function () {
            var container = btn.closest('.ranklite-note') || btn.parentNode;
            if (!container) return;

            var code = container.querySelector('code');
            var text = '';
            if (code) {
                text = code.innerText || code.textContent || '';
            }

            copyTextWithFeedback(btn, text);
        });
    }

    /* ----------------------------------------
     * 4) Help screen: generic copy buttons (.rl-copy)
     * ---------------------------------------- */
    function setupHelpCopyButtons() {
        var container = document.getElementById('ranklite-help');
        if (!container) return;

        var buttons = container.querySelectorAll('.rl-copy');
        if (!buttons.length) return;

        Array.prototype.forEach.call(buttons, function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                var text = btn.getAttribute('data-clip') || '';
                if (!text) return;
                copyTextWithFeedback(btn, text);
            });
        });
    }

    /* ----------------------------------------
     * 5) Schema: sameAs social profiles repeater
     * ---------------------------------------- */
    function setupSchemaSameAsRepeater() {
        var wrap  = document.getElementById('ranklite-sameas-wrap');
        var addBtn = document.getElementById('ranklite-sameas-add');
        if (!wrap || !addBtn) return;

        addBtn.addEventListener('click', function (e) {
            e.preventDefault();

            var row = document.createElement('div');
            row.style.display = 'flex';
            row.style.gap = '8px';
            row.style.alignItems = 'center';
            row.style.marginBottom = '6px';

            var input = document.createElement('input');
            input.type = 'url';
            input.className = 'regular-text';
            input.name = 'ranklite_options[schema][sameas][]';
            input.placeholder = getL10n('sameas_placeholder', 'https://example.com/your');

            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'button ranklite-sameas-remove';
            btn.textContent = getL10n('label_remove', 'Remove');

            row.appendChild(input);
            row.appendChild(btn);

            wrap.appendChild(row);
        });

        wrap.addEventListener('click', function (e) {
            var btn = e.target && e.target.closest('.ranklite-sameas-remove');
            if (!btn) return;

            e.preventDefault();
            var row = btn.parentNode;
            if (!row) return;

            if (wrap.children.length > 1) {
                row.remove();
            } else {
                var input = row.querySelector('input');
                if (input) input.value = '';
            }
        });
    }

    /* ----------------------------------------
     * 6) Schema: logo media picker
     * ---------------------------------------- */
    function setupSchemaLogoPicker() {
        var choose  = document.getElementById('ranklite-logo-choose');
        var remove  = document.getElementById('ranklite-logo-remove');
        var hidden  = document.getElementById('ranklite-logo-id');
        var preview = document.getElementById('ranklite-logo-preview');

        if (!choose || !hidden || !preview || typeof wp === 'undefined' || !wp.media) {
            return;
        }

        var frame;

        function setPreview(id, url) {
            hidden.value = id || 0;
            if (url) {
                preview.innerHTML = '<img src="' + url + '" alt="" style="max-width:100%;height:auto" />';
            } else {
                preview.innerHTML = '<span style="opacity:.6">' +
                    getL10n('logo_none', 'No logo selected') +
                '</span>';
            }
            if (remove) {
                remove.disabled = !id;
            }
        }

        choose.addEventListener('click', function (e) {
            e.preventDefault();

            if (frame) {
                frame.open();
                return;
            }

            frame = wp.media({
                title: getL10n('media_logo_title', 'Select a logo'),
                library: { type: 'image' },
                button: { text: getL10n('media_logo_button', 'Use this logo') },
                multiple: false
            });

            frame.on('select', function () {
                var att = frame.state().get('selection').first().toJSON();
                var url = (att.sizes && att.sizes.medium) ? att.sizes.medium.url : att.url;
                setPreview(att.id, url);
            });

            frame.open();
        });

        if (remove) {
            remove.addEventListener('click', function (e) {
                e.preventDefault();
                var msg = getL10n('confirm_logo_remove', 'Remove logo?');
                if (!window.confirm(msg)) {
                    return;
                }
                setPreview(0, '');
            });
        }
    }

    /* ----------------------------------------
     * 7) Schema: master enable toggle confirm
     * ---------------------------------------- */
    function setupSchemaMasterToggleConfirm() {
        var master = document.querySelector('input[name="ranklite_options[schema][enabled]"]');
        if (!master) return;

        master.addEventListener('change', function () {
            if (!master.checked) {
                var msg = getL10n(
                    'confirm_schema_disable',
                    'Disable all RankLite JSON-LD schema output?'
                );
                var ok = window.confirm(msg);
                if (!ok) {
                    master.checked = true;
                }
            }
        });
    }

    // Kick everything off
    onReady(function () {
        setupHomeCounters();
        setupIndexingWarnings();
        setupSitemapCopyButton();
        setupHelpCopyButtons();
        setupSchemaSameAsRepeater();
        setupSchemaLogoPicker();
        setupSchemaMasterToggleConfirm();
    });

})();
