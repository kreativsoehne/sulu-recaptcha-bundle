# Changelog

## 1.0.0 – 15.08.2026

- Erste Fassung: reCAPTCHA v3 mit Rückfall auf die v2-Checkbox im Grenzbereich, statt einer harten Ablehnung.
- Symfony Form Type `RecaptchaType` und Constraint `Recaptcha`, damit die Einbindung deklarativ ist und nicht in jedem Controller wiederholt wird.
- Ein Schwellwert je Formular, konfigurierbar über `thresholds` oder direkt am Feld.
- Zustandsloser Rückfall über zwei eigene Fehlercodes der Constraint; der Form Type erkennt sie und rendert das Checkbox-Widget beim erneuten Anzeigen mit.
- Abhängigkeitsfreies Ladeskript als Bundle-Asset: lädt reCAPTCHA erst bei der ersten Interaktion mit dem Formular und holt abgelaufene Token vor dem Absenden nach.
- Ladeverhalten konfigurierbar zwischen `on_interaction` (berechtigtes Interesse) und `on_consent` (Einwilligung über ein DOM-Ereignis).
- Graceful Degradation an allen Stellen: blockiertes Skript, fehlende Einwilligung oder ein nicht erreichbarer `siteverify`-Endpunkt lassen die Einsendung durch.
- Betriebslog im eigenen Kanal `sulu_recaptcha` mit Ausgang, Action, Score und Schwellwert, ohne IP und ohne Nutzerkennungen.
- Form-Theme und Log-Kanal registrieren sich selbst über `prepend`.
- Die Besucher-IP wird nicht an Google mitgesendet.
- Kompatibel mit Sulu 2.6 und Sulu 3.0; keine Sulu-spezifischen Klassen, deshalb nur eine Bundle-Fassung für beide.
