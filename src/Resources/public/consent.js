/*!
 * kreativsoehne/sulu-recaptcha-bundle
 *
 * Der Zustimmungsblock am Formular. Dieses Skript laeuft immer, auch ohne
 * Einwilligung: Es holt nichts von aussen, setzt nichts und kennt keine
 * Besucherdaten. Es erklaert nur, warum sich noch nichts absenden laesst, und
 * oeffnet auf Klick den Dialog von consentmanager.
 *
 * Sobald das eigentliche Ladeskript laeuft, liegt die Einwilligung vor. Der
 * Block verschwindet dann, und reCAPTCHA uebernimmt.
 */
(function () {
    'use strict';

    // So lange wird auf das Ladeskript gewartet, bevor der Block erscheint.
    // Wer schon zugestimmt hat, soll ihn gar nicht erst aufblitzen sehen.
    var GRACE = 600;

    function recaptchaRunning() {
        return null !== document.querySelector('[data-sulu-recaptcha][data-recaptcha-ready]');
    }

    function openDialog() {
        // Die dokumentierte Schnittstelle von consentmanager. Fehlt sie, ist
        // der Dialog selbst blockiert; dann bleibt nur der Hinweistext.
        if (typeof window.__cmp === 'function') {
            window.__cmp('displayConsentUi');
        }
    }

    function setup(block) {
        var form = block.closest('form');
        var button = block.querySelector('[data-recaptcha-consent-open]');

        function show(visible) {
            block.hidden = !visible;
        }

        function settle() {
            if (recaptchaRunning()) {
                show(false);

                return true;
            }

            return false;
        }

        if (button) {
            button.addEventListener('click', openDialog);
        }

        document.addEventListener('sulu-recaptcha:ready', settle);

        if (!settle()) {
            window.setTimeout(function () {
                settle();

                if (block.hidden) {
                    show(true);
                }
            }, GRACE);
        }

        if (!form) {
            return;
        }

        // Die verbindliche Entscheidung faellt auf dem Server. Das hier erspart
        // dem Besucher nur den Umweg ueber eine abgelehnte Einsendung.
        form.addEventListener('submit', function (event) {
            if (event.defaultPrevented || recaptchaRunning()) {
                return;
            }

            event.preventDefault();
            show(true);

            if (typeof block.scrollIntoView === 'function') {
                block.scrollIntoView({ block: 'center', behavior: 'smooth' });
            }

            if (button && typeof button.focus === 'function') {
                button.focus({ preventScroll: true });
            }
        });
    }

    function init() {
        var blocks = document.querySelectorAll('[data-recaptcha-consent]');

        for (var i = 0; i < blocks.length; i++) {
            if (!blocks[i].hasAttribute('data-recaptcha-consent-ready')) {
                blocks[i].setAttribute('data-recaptcha-consent-ready', '');
                setup(blocks[i]);
            }
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    document.addEventListener('sulu-recaptcha:refresh', init);
})();
