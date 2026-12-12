(function () {
    var sel = document.getElementById('wcwa_sender_mode');
    var box = document.getElementById('wcwa-mode-number');
    if (!sel || !box) return;

    var baileysNum = sel.getAttribute('data-baileys') || '';
    var wabaNum = sel.getAttribute('data-waba') || '';
    var brand = sel.getAttribute('data-brand') || 'NivaPress';

    function renderModeNumber() {
        var v = sel.value;
        box.classList.remove('is-ok', 'is-err');
        if (v === 'baileys') {
            box.style.display = 'block';
            if (baileysNum) {
                box.classList.add('is-ok');
                box.textContent = 'Connected WhatsApp QR Number: ' + baileysNum;
            } else {
                box.classList.add('is-err');
                box.textContent = 'WhatsApp QR: Not connected in ' + brand;
            }
        } else if (v === 'waba') {
            box.style.display = 'block';
            if (wabaNum) {
                box.classList.add('is-ok');
                box.textContent = 'Connected Cloud API Number: ' + wabaNum;
            } else {
                box.classList.add('is-err');
                box.textContent = 'Meta Cloud API: Not connected in ' + brand;
            }
        } else {
            box.style.display = 'none';
            box.textContent = '';
        }
    }

    sel.addEventListener('change', renderModeNumber);
    renderModeNumber();
})();

(function () {
    var pickBtn = document.getElementById('np_pick_logo');
    var logoIn  = document.getElementById('np_widget_logo');
    if (!pickBtn || !logoIn || typeof wp === 'undefined' || !wp.media) return;
    pickBtn.addEventListener('click', function (e) {
        e.preventDefault();
        var frame = wp.media({ title: 'Select Company Logo', button: { text: 'Use Logo' }, multiple: false });
        frame.on('select', function () {
            var att = frame.state().get('selection').first().toJSON();
            if (att && att.url) logoIn.value = att.url;
        });
        frame.open();
    });
})();

