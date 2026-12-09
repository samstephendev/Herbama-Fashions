/**
 * Heramba Fashion — Password field helpers
 * =========================================
 * Loaded on every storefront, admin and setup page. For each
 * <input type="password"> it:
 *   1. adds a show/hide button with an open/closed eye icon;
 *   2. on "new password" fields (autocomplete="new-password" or a minlength
 *      attribute) shows a clear inline error while the password is shorter
 *      than the minimum (minlength, default 8) and blocks the form submit.
 * The server checks the same rules, so this is only for quicker feedback.
 */
(function () {
    'use strict';

    var DEFAULT_MIN = 8;

    var EYE_OPEN =
        '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" ' +
        'stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' +
        '<path d="M1 12s4-7.5 11-7.5S23 12 23 12s-4 7.5-11 7.5S1 12 1 12z"/>' +
        '<circle cx="12" cy="12" r="3"/></svg>';

    var EYE_CLOSED =
        '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" ' +
        'stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' +
        '<path d="M2 12s3.6-6 10-6c1.6 0 3 .37 4.2.95"/>' +
        '<path d="M22 12s-3.6 6-10 6c-1.6 0-3-.37-4.2-.95"/>' +
        '<path d="M9.5 14.5a3 3 0 0 0 4.9-3.3"/>' +
        '<line x1="3" y1="21" x2="21" y2="3"/></svg>';

    var CSS =
        '.pw-field{position:relative;display:block;width:100%;}' +
        '.pw-field>input{width:100%;padding-right:2.9rem !important;box-sizing:border-box;}' +
        '.pw-field>input::-ms-reveal,.pw-field>input::-ms-clear{display:none;}' +
        '.pw-toggle{position:absolute;top:50%;right:0.35rem;transform:translateY(-50%);' +
        'display:inline-flex;align-items:center;justify-content:center;width:2.25rem;height:2.25rem;' +
        'padding:0;margin:0;border:0;border-radius:6px;background:transparent;cursor:pointer;' +
        'color:var(--color-dark-light,#888);transition:color .2s,background-color .2s;line-height:0;}' +
        '.pw-toggle:hover,.pw-toggle[aria-pressed="true"]{color:var(--color-maroon,#7A1F3D);}' +
        '.pw-toggle:focus-visible{outline:2px solid var(--color-maroon,#7A1F3D);outline-offset:1px;}' +
        '.pw-error{display:block;margin-top:0.35rem;font-size:0.82rem;line-height:1.35;color:#b3261e;}' +
        '.pw-error[hidden]{display:none;}' +
        'input.pw-invalid{border-color:#b3261e !important;}';

    function injectCss() {
        if (document.getElementById('pw-field-styles')) return;
        var style = document.createElement('style');
        style.id = 'pw-field-styles';
        style.textContent = CSS;
        document.head.appendChild(style);
    }

    var uid = 0;

    function addToggle(input) {
        var wrap = document.createElement('span');
        wrap.className = 'pw-field';
        input.parentNode.insertBefore(wrap, input);
        wrap.appendChild(input);

        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'pw-toggle';
        btn.setAttribute('aria-pressed', 'false');
        btn.setAttribute('aria-label', 'Show password');
        btn.title = 'Show password';
        btn.innerHTML = EYE_CLOSED;
        if (input.id) btn.setAttribute('aria-controls', input.id);

        btn.addEventListener('click', function () {
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.innerHTML = show ? EYE_OPEN : EYE_CLOSED;
            btn.setAttribute('aria-pressed', show ? 'true' : 'false');
            var label = show ? 'Hide password' : 'Show password';
            btn.setAttribute('aria-label', label);
            btn.title = label;
            // keep the caret where the user was typing
            try {
                var pos = input.value.length;
                input.focus();
                input.setSelectionRange(pos, pos);
            } catch (e) { /* some browsers disallow on type switch */ }
        });

        wrap.appendChild(btn);
        return wrap;
    }

    function needsLengthRule(input) {
        return input.hasAttribute('minlength') ||
            (input.getAttribute('autocomplete') || '').toLowerCase() === 'new-password';
    }

    function charCount(value) {
        // count characters, not UTF-16 code units, to match PHP mb_strlen
        return Array.from ? Array.from(value).length : value.length;
    }

    function addLengthRule(input, wrap) {
        var min = parseInt(input.getAttribute('minlength'), 10);
        if (!min || min < DEFAULT_MIN) min = DEFAULT_MIN;
        input.setAttribute('minlength', String(min));

        var msg = document.createElement('span');
        msg.className = 'pw-error';
        msg.id = 'pw-error-' + (++uid);
        msg.setAttribute('role', 'alert');
        msg.hidden = true;
        wrap.parentNode.insertBefore(msg, wrap.nextSibling);

        var describedBy = input.getAttribute('aria-describedby');
        input.setAttribute('aria-describedby', (describedBy ? describedBy + ' ' : '') + msg.id);

        var touched = false;

        function check() {
            var len = charCount(input.value);
            var tooShort = len > 0 && len < min;
            var text = tooShort
                ? 'Password must be at least ' + min + ' characters (' + len + ' entered).'
                : '';
            input.setCustomValidity(text);
            var showIt = tooShort && touched;
            msg.textContent = showIt ? text : '';
            msg.hidden = !showIt;
            input.classList.toggle('pw-invalid', showIt);
            input.setAttribute('aria-invalid', showIt ? 'true' : 'false');
            return !tooShort;
        }

        input.addEventListener('input', check);
        input.addEventListener('blur', function () {
            if (input.value !== '') touched = true;
            check();
        });
        input.addEventListener('invalid', function () {
            touched = true;
            check();
        });
        input._pwCheck = function () { touched = true; return check(); };
        check();
    }

    function guardForms() {
        document.addEventListener('submit', function (e) {
            var form = e.target;
            if (!form || !form.querySelectorAll) return;
            var fields = form.querySelectorAll('input[data-pw-enhanced]');
            for (var i = 0; i < fields.length; i++) {
                var f = fields[i];
                if (f._pwCheck && !f._pwCheck()) {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    f.focus();
                    return;
                }
            }
        }, true);
    }

    function enhance(root) {
        var inputs = (root || document).querySelectorAll('input[type="password"]:not([data-pw-enhanced])');
        for (var i = 0; i < inputs.length; i++) {
            var input = inputs[i];
            input.setAttribute('data-pw-enhanced', '1');
            var wrap = addToggle(input);
            if (needsLengthRule(input)) addLengthRule(input, wrap);
        }
    }

    function init() {
        injectCss();
        enhance(document);
        guardForms();
    }

    window.HerambaPasswordFields = { enhance: enhance };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
