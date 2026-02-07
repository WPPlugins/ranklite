/* global wp, tinymce, rankliteMetaL10n */
(function (window, document) {
    'use strict';

    function $(sel, root) {
        if (!root) {
            root = document;
        }
        return root.querySelector(sel);
    }

    function dispatchEvent(el, type) {
        if (!el) {
            return;
        }
        try {
            var ev;
            if (typeof Event === 'function') {
                ev = new Event(type, { bubbles: true });
            } else {
                ev = document.createEvent('Event');
                ev.initEvent(type, true, true);
            }
            el.dispatchEvent(ev);
        } catch (e) {}
    }

    function getL10n() {
        return window.rankliteMetaL10n || {};
    }

    // --- META setters (META ONLY, do not touch WP post title) -----------------

    function applySEOTitle(box, val) {
        var el = $('input[name="_ranklite_title"]', box) ||
            $('input[name*="ranklite"][name*="title"]', box);
        if (el) {
            el.value = val;
            el.setAttribute('value', val);
            dispatchEvent(el, 'input');
            dispatchEvent(el, 'change');
        }
        try {
            if (window.wp && wp.data) {
                wp.data.dispatch('core/editor').editPost({ meta: { _ranklite_title: val } });
            }
        } catch (e) {}
    }

    function applyDesc(box, val) {
        var el = $('textarea[name="_ranklite_description"]', box) ||
            $('input[name="_ranklite_description"]', box) ||
            $('textarea[name*="description"]', box) ||
            $('input[name*="description"]', box);
        if (el) {
            el.value = val;
            el.setAttribute('value', val);
            dispatchEvent(el, 'input');
            dispatchEvent(el, 'change');
        }
        try {
            if (window.wp && wp.data) {
                wp.data.dispatch('core/editor').editPost({ meta: { _ranklite_description: val } });
            }
        } catch (e) {}
    }

    // --- AI endpoint ----------------------------------------------------------

    function callAI(postId, capability) {
        if (window.wp && wp.apiFetch) {
            return wp.apiFetch({
                path: 'ranklite-pro/v1/ai',
                method: 'POST',
                data: {
                    post_id: Number(postId),
                    capability: capability
                }
            });
        }

        var root = '/wp-json';
        var nonce = '';

        try {
            if (window.wpApiSettings && window.wpApiSettings.root) {
                root = window.wpApiSettings.root;
            } else if (window._wpAPISettings && window._wpAPISettings.root) {
                root = window._wpAPISettings.root;
            }
            if (window.wpApiSettings && window.wpApiSettings.nonce) {
                nonce = window.wpApiSettings.nonce;
            } else if (window._wpAPISettings && window._wpAPISettings.nonce) {
                nonce = window._wpAPISettings.nonce;
            }
        } catch (e) {}

        root = root.replace(/\/$/, '');
        var url = root + '/ranklite-pro/v1/ai';

        return window.fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': nonce
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                post_id: Number(postId),
                capability: capability
            })
        }).then(function (r) {
            return r.json();
        });
    }

    function wireAIButtons(box, contextLabel) {
        var btnTitle = $('#ranklite-pro-ai-title', box);
        var btnDesc  = $('#ranklite-pro-ai-desc', box);
        var btnAlts  = $('#ranklite-pro-ai-image-alts', box);

        function attach(btn, capability) {
            if (!btn) {
                return;
            }

            btn.addEventListener('click', function (ev) {
                ev.preventDefault();
                ev.stopPropagation();

                var postField = $('#post_ID');
                var postId = btn.getAttribute('data-post-id') || (postField && postField.value) || 0;
                if (!postId) {
                    return;
                }

                var l10n   = getL10n();
                var labels = l10n.labels || {};
                var orig   = btn.textContent;

                var generatingLabel = labels.generating || 'Generating…';
                var generatedLabel  = labels.generated || 'Generated ✓';
                var failedLabel     = labels.failed || 'Failed ✕';
                var noImagesLabel   = labels.noImages || 'No images found';
                var updatedTpl      = labels.updatedImages || 'Updated %d ✓';

                btn.disabled = true;
                btn.textContent = generatingLabel;

                callAI(postId, capability).then(function (res) {
                    if (!res || !res.ok) {
                        throw new Error((res && (res.message || res.error)) || 'AI error');
                    }

                    if (capability === 'rewrite_title') {
                        var valTitle = res.values && (res.values.title || res.values.seo_title) || '';
                        if (valTitle) {
                            applySEOTitle(box, valTitle);
                        }
                    } else if (capability === 'rewrite_description') {
                        var valDesc = res.values && (res.values.meta_description || res.values.description) || '';
                        if (valDesc) {
                            applyDesc(box, valDesc);
                        }
                    } else if (capability === 'image_alts') {
                        var updated = 0;
                        if (res.updated && typeof res.updated.length === 'number') {
                            updated = res.updated.length;
                        } else if (typeof res.count === 'number') {
                            updated = res.count;
                        }

                        if (!res.ok) {
                            btn.textContent = failedLabel;
                        } else if (updated > 0) {
                            btn.textContent = updatedTpl.replace('%d', updated);
                        } else {
                            btn.textContent = noImagesLabel;
                        }

                        window.setTimeout(function () {
                            btn.textContent = orig;
                            btn.disabled = false;
                        }, 900);

                        return;
                    }

                    btn.textContent = generatedLabel;
                    window.setTimeout(function () {
                        btn.textContent = orig;
                        btn.disabled = false;
                    }, 900);
                }).catch(function (err) {
                    if (window.console && console.error) {
                        console.error('[RankLite Pro][' + (contextLabel || 'Metabox') + '] error:', err);
                    }
                    btn.textContent = failedLabel;
                    window.setTimeout(function () {
                        btn.textContent = orig;
                        btn.disabled = false;
                    }, 900);
                });
            });
        }

        attach(btnTitle, 'rewrite_title');
        attach(btnDesc,  'rewrite_description');
        attach(btnAlts,  'image_alts');
    }

    // --- Counters ------------------------------------------------------------

    function setCounterState(el, good, warn) {
        if (!el || !el.classList) {
            return;
        }
        el.classList.remove('good');
        el.classList.remove('warn');
        el.classList.remove('bad');

        if (good) {
            el.classList.add('good');
        } else if (warn) {
            el.classList.add('warn');
        } else {
            el.classList.add('bad');
        }
    }

    function initCounters() {
        var t  = document.querySelector('input[name="_ranklite_title"]');
        var d  = document.querySelector('textarea[name="_ranklite_description"]');
        var ct = document.getElementById('rlc-title');
        var cd = document.getElementById('rlc-desc');

        if (!t && !d) {
            return;
        }

        var l10n = getL10n();
        var i18n = l10n.i18n || {};
        var charsLabel = i18n.chars || 'chars';

        function update() {
            if (t && ct) {
                var n = t.value ? t.value.length : 0;
                ct.textContent = n + ' ' + charsLabel;
                setCounterState(
                    ct,
                    n >= 40 && n <= 60,
                    (n >= 30 && n < 40) || (n > 60 && n <= 70)
                );
            }
            if (d && cd) {
                var m = d.value ? d.value.length : 0;
                cd.textContent = m + ' ' + charsLabel;
                setCounterState(
                    cd,
                    m >= 120 && m <= 160,
                    (m >= 90 && m < 120) || (m > 160 && m <= 180)
                );
            }
        }

        ['keyup', 'change', 'input'].forEach(function (ev) {
            if (t) {
                t.addEventListener(ev, update);
            }
            if (d) {
                d.addEventListener(ev, update);
            }
        });

        update();
    }

    // --- Hygiene helpers -----------------------------------------------------

    function getClassicContent() {
        var ta = document.getElementById('content') || document.querySelector('textarea#content');
        if (ta && typeof ta.value === 'string') {
            return ta.value;
        }
        try {
            if (window.tinymce && tinymce.activeEditor) {
                return tinymce.activeEditor.getContent({ format: 'raw' }) || '';
            }
        } catch (e) {}
        return '';
    }

    function getGutenbergContent() {
        try {
            if (window.wp && wp.data) {
                var sel = wp.data.select('core/editor');
                if (sel) {
                    if (typeof sel.getEditedPostContent === 'function') {
                        return sel.getEditedPostContent() || '';
                    }
                    if (typeof sel.getEditedPostAttribute === 'function') {
                        return sel.getEditedPostAttribute('content') || '';
                    }
                }
            }
        } catch (e) {}
        return '';
    }

    function countH1(html) {
        if (!html) {
            return 0;
        }
        var matches = html.match(/<h1\b[^>]*>/gi);
        return matches ? matches.length : 0;
    }

    function stripTags(str) {
        var el = document.createElement('div');
        el.innerHTML = str || '';
        return (el.textContent || el.innerText || '').trim();
    }

    function stateFromDom() {
        var tInp = document.querySelector('input[name="_ranklite_title"]');
        var dInp = document.querySelector('textarea[name="_ranklite_description"]');

        var tVal = tInp ? tInp.value : '';

        if (!tVal) {
            try {
                if (window.wp && wp.data) {
                    var sel = wp.data.select('core/editor');
                    if (sel && typeof sel.getEditedPostAttribute === 'function') {
                        tVal = sel.getEditedPostAttribute('title') || '';
                    }
                }
            } catch (e) {}
        }

        if (!tVal) {
            var titleFld = document.getElementById('title') ||
                document.querySelector('input.editor-post-title__input');
            if (titleFld) {
                tVal = titleFld.value || titleFld.textContent || '';
            }
        }

        var dVal = dInp ? dInp.value : '';
        var html = getGutenbergContent() || getClassicContent();
        var h1   = countH1(html);

        return {
            tLen: stripTags(tVal).length,
            dLen: stripTags(dVal).length,
            h1:   h1
        };
    }

    function chipsHtml(state, i18n) {
        var arr = [];
        i18n = i18n || {};

        if (state.tLen === 0) {
            arr.push(['error', i18n.missingTitle || 'Missing title.']);
        }
        if (state.tLen > 60) {
            arr.push(['warn', i18n.titleTooLong || 'Title may be too long (60+).']);
        }
        if (state.dLen === 0) {
            arr.push(['warn', i18n.missingDesc || 'Missing meta description.']);
        }
        if (state.dLen > 160) {
            arr.push(['warn', i18n.descTooLong || 'Description may be too long (160+).']);
        }
        if (state.h1 === 0) {
            arr.push(['info', i18n.noH1 || 'No H1 found in content.']);
        }
        if (state.h1 > 1) {
            var multi = i18n.multiH1 || 'Multiple H1s found (%d).';
            multi = multi.replace('%d', state.h1);
            arr.push(['warn', multi]);
        }

        if (!arr.length) {
            return '<p class="rl-chip ok">' + (i18n.looksGood || 'Looks good!') + '</p>';
        }

        return arr.map(function (c) {
            return '<p class="rl-chip ' + c[0] + '">' + c[1] + '</p>';
        }).join('');
    }

    function renderHygiene(prefix, chipsId) {
        var elTitle = document.getElementById(prefix + 'title');
        var elDesc  = document.getElementById(prefix + 'desc');
        var elH1    = document.getElementById(prefix + 'h1');
        var elChips = document.getElementById(chipsId);

        if (!elTitle && !elDesc && !elH1 && !elChips) {
            return;
        }

        var state = stateFromDom();
        var l10n  = getL10n();
        var i18n  = l10n.i18n || {};

        if (elTitle) {
            elTitle.textContent = state.tLen;
        }
        if (elDesc) {
            elDesc.textContent = state.dLen;
        }
        if (elH1) {
            elH1.textContent = state.h1;
        }
        if (elChips) {
            elChips.innerHTML = chipsHtml(state, i18n);
        }
    }

    function initHygiene() {
        function rerender() {
            // Main post/page metabox.
            renderHygiene('rl-hyg-', 'rl-hyg-chips');
            // Woo product metabox.
            renderHygiene('rlp-hyg-', 'rlp-hyg-chips');
        }

        document.addEventListener('input', function (e) {
            var name = e.target && e.target.getAttribute && e.target.getAttribute('name');
            if (name === '_ranklite_title' || name === '_ranklite_description') {
                rerender();
            }
        });

        var classic = document.getElementById('content');
        if (classic) {
            classic.addEventListener('input', rerender);
        }

        try {
            if (window.wp && wp.data && typeof wp.data.subscribe === 'function') {
                wp.data.subscribe(rerender);
            }
        } catch (e) {}

        document.addEventListener('keyup', function () {
            if (window.requestAnimationFrame) {
                window.requestAnimationFrame(rerender);
            } else {
                rerender();
            }
        });

        rerender();
    }

    // --- Noindex confirm -----------------------------------------------------

    function setupNoindexConfirm() {
        var l10n = getL10n();
        var i18n = l10n.i18n || {};

        var msgPage    = i18n.confirmNoindex || 'Set this page to noindex? It may be removed from search results. Continue?';
        var msgProduct = i18n.confirmNoindexProduct || 'Set this product to noindex? It may be removed from search results. Continue?';

        function attach(checkbox, message) {
            if (!checkbox) {
                return;
            }
            checkbox.addEventListener('change', function () {
                if (checkbox.checked && !window.confirm(message)) {
                    checkbox.checked = false;
                }
            });
        }

        var pageBox = document.querySelector('.ranklite-meta-left');
        if (pageBox) {
            attach(
                pageBox.querySelector('input[name="_ranklite_robots[]"][value="noindex"]'),
                msgPage
            );
        }

        var productBox = document.querySelector('.ranklite-meta-product');
        if (productBox) {
            attach(
                productBox.querySelector('input[name="_ranklite_robots[]"][value="noindex"]'),
                msgProduct
            );
        }
    }

    // --- Bootstrap on DOM ready ---------------------------------------------

    document.addEventListener('DOMContentLoaded', function () {
        var postBox    = document.querySelector('.ranklite-meta-left');
        var productBox = document.querySelector('.ranklite-meta-product');

        var l10n      = getL10n();
        var aiEnabled = !!(l10n && l10n.aiEnabled);

        // Only wire AI buttons if AI is actually enabled (Pro add-on active).
        if (aiEnabled && postBox) {
            wireAIButtons(postBox, 'Metabox');
        }
        if (aiEnabled && productBox) {
            wireAIButtons(productBox, 'Woo Metabox');
        }

        initCounters();
        initHygiene();
        setupNoindexConfirm();
    });

})(window, document);
