/* global wp, RankLiteAIProducts */
(function (window, document) {
    'use strict';

    // If no config or AI not enabled, do nothing (keeps Free build clean).
    if (!window.RankLiteAIProducts || Number(window.RankLiteAIProducts.enabled) !== 1) {
        return;
    }

    if (window.RankLiteAIProductsWired) {
        return;
    }
    window.RankLiteAIProductsWired = true;

    var cfg  = window.RankLiteAIProducts || {};
    var root = (cfg.restRoot || (window.wpApiSettings && window.wpApiSettings.root) || '/wp-json/');
    var nonce = cfg.nonce || (window.wpApiSettings && window.wpApiSettings.nonce) || '';

    function getI18n() {
        // Optional; Pro can inject: i18n: { lockedMessage: '...', updatedImages: '...', noImages: '...' }
        return cfg.i18n || {};
    }

    function q(sel) {
        return document.querySelector(sel);
    }

    function isLocked(btn) {
        var localFlag  = (btn && btn.getAttribute('data-locked')) === '1';
        var globalFlag = Number(cfg.enabled) !== 1;
        return localFlag || globalFlag;
    }

    function upsell() {
        var i18n = getI18n();
        var msg  = i18n.lockedMessage || 'RankLite Pro AI is locked. Enable it in RankLite Pro settings.';

        if (window.wp && wp.data && wp.data.dispatch) {
            try {
                wp.data.dispatch('core/notices').createNotice(
                    'warning',
                    msg,
                    { isDismissible: true }
                );
                return;
            } catch (e) {}
        }

        // Fallback if core notices are not available.
        window.alert(msg);
    }

    function applyMeta(key, val) {
        var el;
        if (key === '_ranklite_title') {
            el = q('.ranklite-meta-product input[name="_ranklite_title"]');
        } else if (key === '_ranklite_description') {
            el = q('.ranklite-meta-product textarea[name="_ranklite_description"]');
        }
        if (el) {
            el.value = val || '';
            try {
                el.dispatchEvent(new Event('input', { bubbles: true }));
                el.dispatchEvent(new Event('change', { bubbles: true }));
            } catch (e) {}
        }
        try {
            if (window.wp && wp.data && wp.data.dispatch) {
                var meta = {};
                meta[key] = val || '';
                wp.data.dispatch('core/editor').editPost({ meta: meta });
            }
        } catch (e) {}
    }

    async function callAI(postId, capability) {
        // Prefer wp.apiFetch if available (takes care of root/nonce).
        if (window.wp && wp.apiFetch) {
            return wp.apiFetch({
                path: '/ranklite-pro/v1/ai',
                method: 'POST',
                data: { post_id: Number(postId), capability: capability }
            });
        }

        var base = String(root || '/wp-json/').replace(/\/$/, '');
        var url  = base + '/ranklite-pro/v1/ai';

        var res = await window.fetch(url, {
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
        });

        return res.json();
    }

    function findPostId(btn) {
        var id = Number((btn && btn.dataset && btn.dataset.postId) || 0);
        if (!id) {
            var pidEl = document.getElementById('post_ID');
            if (pidEl && pidEl.value) {
                id = Number(pidEl.value);
            }
        }
        return id || 0;
    }

    async function handleClick(btn, capability, onSuccess) {
        if (isLocked(btn)) {
            upsell();
            return;
        }

        var postId = findPostId(btn);
        if (!postId) {
            return;
        }

        var orig = btn.textContent;
        var i18n = getI18n();
        var generatingLabel = i18n.generating || 'Generating…';
        var generatedLabel  = i18n.generated  || 'Generated ✓';
        var failedLabel     = i18n.failed     || 'Failed ✕';
        var errorLabel      = i18n.error      || 'Error ✕';

        btn.disabled = true;
        btn.textContent = generatingLabel;

        try {
            var res = await callAI(postId, capability);
            if (res && res.ok) {
                if (onSuccess) {
                    onSuccess(res);
                }
                btn.textContent = generatedLabel;
            } else {
                btn.textContent = failedLabel;
                if (window.console && console.error) {
                    console.error('[RankLite Pro][products]', capability, res);
                }
            }
        } catch (e) {
            btn.textContent = errorLabel;
            if (window.console && console.error) {
                console.error('[RankLite Pro][products] exception', e);
            }
        } finally {
            window.setTimeout(function () {
                btn.textContent = orig;
                btn.disabled = false;
            }, 900);
        }
    }

    // Delegated clicks (works even if metabox mounts after script)
    document.addEventListener('click', function (e) {
        var t = e.target;

        var b1 = t.closest('.ranklite-pro-ai-btn--product-title');
        if (b1) {
            e.preventDefault();
            e.stopPropagation();
            handleClick(b1, 'rewrite_title', function (res) {
                if (res.values && res.values.title) {
                    applyMeta('_ranklite_title', res.values.title);
                }
            });
            return;
        }

        var b2 = t.closest('.ranklite-pro-ai-btn--product-desc');
        if (b2) {
            e.preventDefault();
            e.stopPropagation();
            handleClick(b2, 'rewrite_description', function (res) {
                if (res.values && res.values.meta_description) {
                    applyMeta('_ranklite_description', res.values.meta_description);
                }
            });
            return;
        }

        var b3 = t.closest('.ranklite-pro-ai-btn--product-alts');
        if (b3) {
            e.preventDefault();
            e.stopPropagation();
            handleClick(b3, 'image_alts', function (res) {
                try {
                    var count = (Array.isArray(res.updated) ? res.updated.length : (res.count || 0)) || 0;
                    var i18n  = getI18n();
                    var msg   = count
                        ? (i18n.updatedImages || 'Updated %d image alts').replace('%d', String(count))
                        : (i18n.noImages || 'No images found');

                    if (window.wp && wp.data && wp.data.dispatch) {
                        wp.data.dispatch('core/notices').createNotice(
                            'info',
                            msg,
                            { isDismissible: true }
                        );
                    } else {
                        window.alert(msg);
                    }
                } catch (e) {}
            });
            return;
        }
    }, { capture: true });

})(window, document);
