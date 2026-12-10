/**
 * keepalive.js - Session offen halten und Ablauf sichtbar machen.
 * Pingt keepalive.php alle 5 Minuten und beim Zurückkehren in den Tab.
 * Ist die Session abgelaufen: Warnbanner, und das Speichern-Formular wird nicht
 * mehr abgeschickt (der POST würde sonst auf login.php landen und verloren gehen).
 * Einbinden: <script src="keepalive.js" data-form="form-selector" data-antrnr="A..."></script>
 */
(function () {
    'use strict';
    var INTERVAL = 5 * 60 * 1000;
    var expired = false;
    var banner = null;
    var me = document.currentScript;
    var formSelector = me && me.getAttribute('data-form');
    var antrnr = me && me.getAttribute('data-antrnr');   // optional: Entwurf als in Bearbeitung markieren

    function showBanner() {
        if (banner) return;
        banner = document.createElement('div');
        banner.setAttribute('role', 'alert');
        banner.style.cssText = 'position:fixed;top:0;left:0;right:0;z-index:10000;background:#b71c1c;color:#fff;' +
            'padding:10px 16px;font-size:14px;text-align:center;box-shadow:0 2px 6px rgba(0,0,0,.3);';
        banner.innerHTML = 'Deine Sitzung ist abgelaufen. Dein Text bleibt im Browser gesichert. ' +
            '<a href="login.php" target="_blank" rel="noopener" style="color:#fff;font-weight:bold;text-decoration:underline;">' +
            'Jetzt in neuem Tab anmelden</a>, dann hier auf „Speichern“ klicken.';
        document.body.appendChild(banner);
    }

    function hideBanner() {
        if (banner) { banner.remove(); banner = null; }
    }

    function ping() {
        return fetch('keepalive.php' + (antrnr ? '?antrnr=' + encodeURIComponent(antrnr) : ''), { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) {
                expired = (r.status === 401);
                if (expired) showBanner(); else hideBanner();
                return !expired;
            })
            .catch(function () { return true; }); // Netzwerkfehler: nicht als Ablauf werten
    }

    ping();   // sofort einmal (hält auch einen frisch angelegten leeren Entwurf am Leben)
    setInterval(ping, INTERVAL);
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible') ping();
    });

    // Speichern erst abschicken, wenn die Session bestätigt gültig ist
    if (formSelector) {
        document.addEventListener('submit', function (e) {
            var f = e.target;
            if (!f.matches || !f.matches(formSelector) || f.dataset.kaChecked === '1') return;
            e.preventDefault();
            var submitter = e.submitter;
            ping().then(function (ok) {
                if (!ok) return;
                f.dataset.kaChecked = '1';
                if (submitter) { var h = document.createElement('input'); h.type = 'hidden';
                    h.name = submitter.name; h.value = submitter.value; f.appendChild(h); }
                f.submit();
            });
        }, true);
    }
})();
