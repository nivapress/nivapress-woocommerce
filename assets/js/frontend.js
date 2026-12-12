(function () {
    if (typeof NivaPressWC === 'undefined') return;
    var ajaxUrl = NivaPressWC.ajaxUrl;

    function postForm(action, data) {
        var f = new FormData();
        f.append('action', action);
        for (var k in data) {
            if (Object.prototype.hasOwnProperty.call(data, k)) f.append(k, data[k]);
        }
        return fetch(ajaxUrl, { method: 'POST', body: f }).then(function (r) { return r.json(); });
    }

    if (NivaPressWC.isCheckout) {
        function captureCart() {
            var p = (document.getElementById('billing_phone') || {}).value || '';
            var e = (document.getElementById('billing_email') || {}).value || '';
            if (!p && !e) return;
            var f = new FormData();
            f.append('action', 'wcwa_capture');
            f.append('phone', p);
            f.append('email', e);
            if (navigator.sendBeacon) navigator.sendBeacon(ajaxUrl, f);
            else fetch(ajaxUrl, { method: 'POST', body: f, keepalive: true });
        }
        ['billing_phone', 'billing_email'].forEach(function (id) {
            var el = document.getElementById(id);
            if (el) el.addEventListener('change', captureCart);
        });
    }

    var box = document.getElementById('wcwa-checkout-otp-box');
    var statusEl = document.getElementById('wcwa-otp-status');
    var mode = NivaPressWC.otpCheckout || 'off';

    function toggleCodBox() {
        if (mode !== 'cod' || !box) return;
        var sel = document.querySelector('input[name="payment_method"]:checked');
        box.style.display = sel && sel.value === 'cod' ? 'block' : 'none';
    }
    if (box) {
        document.addEventListener('change', function (e) {
            if (e.target && e.target.name === 'payment_method') toggleCodBox();
        });
        if (window.jQuery) window.jQuery(document.body).on('updated_checkout', toggleCodBox);
        toggleCodBox();
    }

    var sendBtn = document.getElementById('wcwa-send-otp-btn');
    if (sendBtn) {
        sendBtn.addEventListener('click', function () {
            var phone = (document.getElementById('billing_phone') || {}).value || '';
            statusEl.textContent = 'Sending...';
            statusEl.style.color = '#333';
            postForm('wcwa_otp_send', { phone: phone, purpose: mode === 'cod' ? 'cod' : 'checkout' })
                .then(function (d) {
                    statusEl.textContent = (d.data && d.data.message) || (d.success ? 'Sent' : 'Failed');
                    statusEl.style.color = d.success ? '#0f5132' : '#b02a37';
                });
        });
    }

    var verifyBtn = document.getElementById('wcwa-verify-otp-btn');
    if (verifyBtn) {
        verifyBtn.addEventListener('click', function () {
            var phone = (document.getElementById('billing_phone') || {}).value || '';
            var code = (document.getElementById('wcwa_otp_code') || {}).value || '';
            statusEl.textContent = 'Verifying...';
            postForm('wcwa_otp_verify', { phone: phone, code: code, purpose: 'checkout' })
                .then(function (d) {
                    statusEl.textContent = (d.data && d.data.message) || '';
                    statusEl.style.color = d.success ? '#0f5132' : '#b02a37';
                });
        });
    }

    var loginSend = document.getElementById('wcwa-login-send');
    var loginVerify = document.getElementById('wcwa-login-verify');
    var loginStatus = document.getElementById('wcwa-login-status');

    if (loginSend) {
        loginSend.addEventListener('click', function () {
            var phone = (document.getElementById('wcwa_login_phone') || {}).value || '';
            loginStatus.textContent = 'Sending...';
            postForm('wcwa_otp_send', { phone: phone, purpose: 'login' }).then(function (d) {
                loginStatus.textContent = (d.data && d.data.message) || '';
                loginStatus.style.color = d.success ? '#0f5132' : '#b02a37';
            });
        });
    }

    if (loginVerify) {
        loginVerify.addEventListener('click', function () {
            var phone = (document.getElementById('wcwa_login_phone') || {}).value || '';
            var code = (document.getElementById('wcwa_login_code') || {}).value || '';
            loginStatus.textContent = 'Checking...';
            postForm('wcwa_otp_verify', { phone: phone, code: code, purpose: 'login' }).then(function (d) {
                loginStatus.textContent = (d.data && d.data.message) || '';
                loginStatus.style.color = d.success ? '#0f5132' : '#b02a37';
                if (d.success && d.data && d.data.redirect) window.location.href = d.data.redirect;
            });
        });
    }
})();

