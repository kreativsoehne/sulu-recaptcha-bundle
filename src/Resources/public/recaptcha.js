/*!
 * kreativsoehne/sulu-recaptcha-bundle
 *
 * Lädt reCAPTCHA erst bei der ersten Interaktion mit einem geschützten
 * Formular, im Modus "on_consent" zusätzlich erst nach der Einwilligung.
 * Geht dabei etwas schief, bleibt das Formular benutzbar: Der Server lässt
 * eine Einsendung ohne Token durch, dort trägt die Ratenbegrenzung.
 */
(function () {
    'use strict';

    var API_URL = 'https://www.google.com/recaptcha/api.js';
    // Google-Token leben 120 Sekunden. Vor Ablauf wird nachgeholt.
    var TOKEN_MAX_AGE = 100000;
    var API_TIMEOUT = 5000;
    var INTERACTION_EVENTS = ['focusin', 'input', 'change', 'pointerdown'];
    var BADGE_STYLE_ID = 'sulu-recaptcha-badge-style';

    var apiPromise = null;

    function hideBadge() {
        if (document.getElementById(BADGE_STYLE_ID)) {
            return;
        }

        var style = document.createElement('style');

        style.id = BADGE_STYLE_ID;
        style.textContent = '.grecaptcha-badge{visibility:hidden!important}';
        document.head.appendChild(style);
    }

    function loadApi(siteKey, locale) {
        if (apiPromise) {
            return apiPromise;
        }

        apiPromise = new Promise(function (resolve, reject) {
            var script = document.createElement('script');
            var timer = window.setTimeout(function () {
                reject(new Error('reCAPTCHA konnte nicht rechtzeitig geladen werden.'));
            }, API_TIMEOUT);

            script.src = API_URL + '?render=' + encodeURIComponent(siteKey || 'explicit')
                + (locale ? '&hl=' + encodeURIComponent(locale) : '');
            script.async = true;
            script.defer = true;

            script.onerror = function () {
                window.clearTimeout(timer);
                reject(new Error('reCAPTCHA ist nicht erreichbar.'));
            };

            script.onload = function () {
                window.clearTimeout(timer);

                if (!window.grecaptcha || typeof window.grecaptcha.ready !== 'function') {
                    reject(new Error('Unerwartete reCAPTCHA-Schnittstelle.'));

                    return;
                }

                window.grecaptcha.ready(function () {
                    resolve(window.grecaptcha);
                });
            };

            document.head.appendChild(script);
        });

        // Ein Fehlschlag darf die Seite nicht dauerhaft blockieren: Beim
        // nächsten Anlauf wird neu geladen.
        apiPromise['catch'](function () {
            apiPromise = null;
        });

        return apiPromise;
    }

    function withTimeout(promise) {
        return Promise.race([
            promise,
            new Promise(function (resolve) {
                window.setTimeout(resolve, API_TIMEOUT);
            })
        ]);
    }

    function submitForm(form, submitter) {
        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit(submitter || undefined);

            return;
        }

        form.submit();
    }

    function setup(container) {
        var form = container.closest('form');

        if (!form) {
            return;
        }

        var siteKey = container.getAttribute('data-v3-site-key') || '';
        var action = container.getAttribute('data-action') || 'form';
        var mode = container.getAttribute('data-loading') || 'on_interaction';
        var consentEvent = container.getAttribute('data-consent-event') || 'sulu-recaptcha:consent';
        var locale = container.getAttribute('data-locale') || '';
        var scoreInput = container.querySelector('[data-recaptcha-token="v3"]');
        var challengeInput = container.querySelector('[data-recaptcha-token="v2"]');
        var challenge = container.querySelector('[data-recaptcha-challenge]');
        var consentHint = container.querySelector('[data-recaptcha-hint="consent"]');
        var unavailableHint = container.querySelector('[data-recaptcha-hint="unavailable"]');

        var allowed = mode !== 'on_consent' || window.suluRecaptchaConsent === true;
        var interacted = false;
        var challengeRendered = false;
        var resubmitting = false;
        var tokenTime = 0;

        if (container.getAttribute('data-badge') === 'hidden') {
            hideBadge();
        }

        function show(element, visible) {
            if (element) {
                element.hidden = !visible;
            }
        }

        function renderChallenge() {
            if (!challenge || challengeRendered || !allowed) {
                return;
            }

            var challengeKey = challenge.getAttribute('data-v2-site-key') || '';

            if (!challengeKey) {
                return;
            }

            challengeRendered = true;

            loadApi(siteKey, locale).then(function (grecaptcha) {
                grecaptcha.render(challenge, {
                    sitekey: challengeKey,
                    callback: function (token) {
                        if (challengeInput) {
                            challengeInput.value = token;
                        }
                    },
                    'expired-callback': function () {
                        if (challengeInput) {
                            challengeInput.value = '';
                        }
                    },
                    'error-callback': function () {
                        if (challengeInput) {
                            challengeInput.value = '';
                        }
                    }
                });

                focusChallenge();
            })['catch'](function () {
                challengeRendered = false;

                // Sonst stünde die Aufforderung da, ohne dass es etwas zu
                // bestätigen gäbe. Eine Sackgasse ohne Erklärung.
                show(unavailableHint, true);
                focusChallenge();
            });
        }

        function focusChallenge() {
            if (!challenge || typeof challenge.focus !== 'function') {
                return;
            }

            challenge.focus({ preventScroll: true });

            if (typeof challenge.scrollIntoView === 'function') {
                challenge.scrollIntoView({ block: 'center', behavior: 'smooth' });
            }
        }

        function refreshToken() {
            if (!allowed || !siteKey || !scoreInput) {
                return Promise.resolve();
            }

            return loadApi(siteKey, locale).then(function (grecaptcha) {
                return grecaptcha.execute(siteKey, { action: action });
            }).then(function (token) {
                scoreInput.value = token;
                tokenTime = Date.now();
            })['catch'](function () {
                // Absichtlich still: ohne Token entscheidet der Server.
            });
        }

        function onInteraction() {
            if (interacted) {
                return;
            }

            interacted = true;

            INTERACTION_EVENTS.forEach(function (name) {
                form.removeEventListener(name, onInteraction, true);
            });

            refreshToken();
        }

        function onConsent() {
            document.removeEventListener(consentEvent, onConsent);

            if (allowed) {
                return;
            }

            allowed = true;
            show(consentHint, false);
            renderChallenge();

            if (interacted) {
                refreshToken();
            }
        }

        if (!allowed) {
            document.addEventListener(consentEvent, onConsent);

            // Ohne Einwilligung lässt sich die Checkbox nicht anzeigen. Wer
            // hier steht, braucht den Hinweis, warum nichts erscheint.
            if (challenge) {
                show(consentHint, true);
                focusChallenge();
            }
        }

        INTERACTION_EVENTS.forEach(function (name) {
            form.addEventListener(name, onInteraction, true);
        });

        form.addEventListener('submit', function (event) {
            if (resubmitting || event.defaultPrevented || !allowed || !siteKey || !scoreInput) {
                return;
            }

            if (scoreInput.value && (Date.now() - tokenTime) < TOKEN_MAX_AGE) {
                return;
            }

            var submitter = event.submitter || null;

            event.preventDefault();
            resubmitting = true;

            withTimeout(refreshToken()).then(function () {
                submitForm(form, submitter);
            });
        });

        renderChallenge();
    }

    function init() {
        var containers = document.querySelectorAll('[data-sulu-recaptcha]');

        for (var i = 0; i < containers.length; i++) {
            if (!containers[i].hasAttribute('data-recaptcha-ready')) {
                containers[i].setAttribute('data-recaptcha-ready', '');
                setup(containers[i]);
            }
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    // Für Formulare, die nachträglich in die Seite kommen.
    document.addEventListener('sulu-recaptcha:refresh', init);
})();
