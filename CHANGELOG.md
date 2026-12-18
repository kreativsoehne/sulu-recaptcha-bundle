# Changelog

## 1.3.0 – 18.12.2026

Neue Option `form_action`: Woher die Feldart `recaptcha` der dynamischen
Formulare ihre Action nimmt.

- `field_key` (Standard): der Schlüssel des Feldes, wie bisher.
- `form_id`: `form_<ID>` je Formular.
- `form_title`: der Titel des Formulars in der Sprache der Seite als Slug.

`form_id` und `form_title` bilden die beiden Adapter nach, die Projekte bis 1.2
selbst geschrieben haben. Diese Adapter können jetzt ohne Änderung im Verhalten
wegfallen: Klasse und Eintrag in `config/services.yaml` löschen, `form_action`
setzen. Wer die Action noch anders bestimmt, überschreibt seit dieser Fassung
nur `RecaptchaFieldType::action()` statt `build()`.

Ohne die Option ändert sich nichts.

## 1.2.1 – 13.12.2026

Für die Nutzung des Pakets ändert sich nichts. Die Fassung sorgt allein dafür,
dass ein Tag auf einem Stand mit grüner CI sitzt; bei 1.2.0 war sie rot.

- Das Logger-Double in `tests/` trug getypte Parameter. `psr/log` 1.x schreibt
  die Signatur ungetypt vor, und das Bundle lässt 1.x bis 3.x zu — im Lauf mit
  den niedrigsten Abhängigkeiten war die Klasse damit nicht ladbar. `tests/`
  liegt unter `export-ignore` und steckt in keinem Dist-Paket.
- Rector 2.9 verlangt in `SuluRecaptchaExtension` die Schreibweise
  `__DIR__ . '/../…'` statt `dirname(__DIR__) . '/…'`. Beide lösen auf denselben
  Pfad auf, der Befund bestand schon vorher und blieb nur unbemerkt, weil der
  lokale Rector-Zwischenspeicher die Datei übersprungen hatte.

## 1.2.0 – 13.12.2026

Diese Fassung behebt eine stille Fehlfunktion: **Das Captcha konnte vollständig
wirkungslos sein, obwohl es eingerichtet, aktiv und im Formular sichtbar
ausgeliefert war.** Auf www.sn-plus.de war es das von September bis Dezember
2026. Rund dreißig Spam-Einsendungen liefen über das Widerrufsformular durch,
jede davon wurde als Ticket im Kundenportal angelegt. Es gab keine Meldung,
keinen Fehler und keinen Protokolleintrag.

**Die Ursache.** `RecaptchaType` hängte seine Validator-Einschränkung über einen
Vorgabewert für die Option `constraints` an. Ein Vorgabewert greift nur, wenn der
Schlüssel fehlt. `DynamicFormType` aus `sulu/form-bundle` setzt aber für jedes
Feld `$options['constraints'] = []`, und ein Projektadapter, der dieses Array
unverändert weiterreichte, löschte damit die Einschränkung. Der Validator wurde
nie aufgerufen.

**Die Härtung.** Die Einschränkung hängt jetzt über einen Normalizer am Feld. Der
läuft immer, gleich was übergeben wurde, und erhält dabei fremde Einschränkungen
wie ein `NotBlank` aus einem Pflichtfeld. Wer die Einschränkung selbst mitgibt,
bekommt sie nicht doppelt. Ein Adapter kann `constraints` seitdem unangetastet
lassen.

Dazu kommt, was den Fall drei Monate lang unsichtbar hielt:

- **Der stille Durchlass bei `on_missing_token: challenge` ohne v2-Schlüssel**
  steht nicht mehr auf `info`, sondern als eigener Ausgang
  `missing_token_passed_without_challenge_configured` auf `error`. Eine
  Standardkonfiguration in `prod` puffert mit `fingers_crossed` und liefert erst
  ab `error` aus, vorher verschwand die Zeile also spurlos. Der Schalter verlangt
  dann eine Checkbox, die es nicht gibt, und bewirkt das Gegenteil des Gewollten.
- **Derselbe Widerspruch fällt schon beim Bauen des Containers auf.** Ein neuer
  Compiler-Pass schreibt eine Zeile ins Compiler-Log. Kein Abbruch: Die Schlüssel
  können auch je Webspace aus der Datenbank kommen.
- **`sulu:recaptcha:check` meldet ihn ebenfalls**, und zwar vollständig, weil der
  Befehl die aufgelösten Werte und die Datenbank sieht. Ist nirgends ein v2-Paar
  hinterlegt, endet er mit einem Fehlercode.
- **Ein Handler für den Kanal `sulu_recaptcha` auf `info` ist jetzt ein
  dokumentierter Pflichtschritt der Installation**, mit Beispielblock für
  `monolog.yaml`. Ohne ihn merkt niemand, wenn nicht geprüft wird.

**Die Anbindung an `sulu/form-bundle` liegt jetzt im Bundle.** Bis 1.1.2 sagte
die README, sie sei bewusst nicht gebaut. Daraufhin schrieben neun Projekte neun
Adapter, von denen einer die Einschränkung verlor. Ist `sulu/form-bundle`
installiert und `excelwebzone/recaptcha-bundle` nicht, registriert das Bundle die
Feldart `recaptcha` selbst. Die Action ist der Schlüssel des Feldes. Ein Projekt,
das sie anders bestimmen will, überschreibt den Dienst
`sulu_form.dynamic.type_recaptcha` und erbt dabei die Anbindung ans
Backend-Formular.

Bestehende Projektadapter laufen unverändert weiter: Ihre Dienstdefinition
überschreibt die des Bundles, und `constraints` selbst anzuhängen schadet nicht,
weil der Normalizer nicht doppelt anhängt.

## 1.1.2 – 15.08.2026

Erste Fassung, die im Browser wirklich gelaufen ist. Dabei kam heraus:

- **Das Zeitlimit beim Laden griff zu kurz.** Es bewachte nur das Laden der Datei, nicht die Initialisierung. Bei einem ungültigen Site-Key lädt Googles `api.js` zwar, ruft `grecaptcha.ready` aber nie auf — das Versprechen blieb dann für immer offen, und jedes Absenden zahlte die vollen fünf Sekunden. Das Limit umschließt jetzt auch die Initialisierung.
- Das Absenden wartet höchstens noch drei statt fünf Sekunden. Ein Knopf, der länger nichts tut, wirkt kaputt.
- Ist ein Versuch schon gescheitert, wartet ein zweites Absenden gar nicht mehr.

Gemessen mit blockiertem Google: Klick bei 783 ms, tatsächliches Absenden bei 1052 ms. Das Formular bleibt benutzbar.

## 1.1.1 – 15.08.2026

- **Rechteprüfung im Backend-Endpunkt korrigiert.** Der Security Context kam aus dem Query-Parameter `webspace`, geschrieben wurde aber der Webspace aus der Adresse. Wer einen Zweig bearbeiten durfte, konnte damit die Schlüssel eines anderen ändern. Maßgeblich ist jetzt die Adresse.
- Eine untergeschobene v2-Antwort wird ignoriert, solange keine v2-Schlüssel hinterlegt sind. Vorher führte sie an der Score-Prüfung vorbei in eine Sackgasse, die kein Widget auflösen konnte.
- Abschnitt „Sicherheit" im README: warum die Domainprüfung bei Google eingeschaltet bleiben muss, was Fail-open voraussetzt und wo die Secrets liegen.

## 1.1.0 – 15.08.2026

Geprüft in je einer frischen Installation von Sulu 2.6.25 (Symfony 6.4) und Sulu 3.0.8 (Symfony 7.4): Reiter, Speichern, Platzhalter für das Secret, Auflösung auf der Website und der Prüfbefehl.


- **Schlüssel je Website-Zweig im Backend**: eigener Reiter am Webspace, an derselben Stelle wie die Analytics von Sulu, mit eigenem Security Context je Webspace. Gelesen wird Backend vor Konfigurationsdatei; jedes Feld wirkt für sich, leere Felder erben.
- Secrets verlassen den Server auch dann nicht: Das Backend liefert nur einen Platzhalter fester Länge zurück. Platzhalter stehen lassen behält das Secret, Feld leeren löscht es.
- Antwortet die Datenbank nicht, greifen die Konfigurationsdateien und die Seite bleibt online. Der Fehler steht im Log.
- Neue Option `badge`. Mit `hidden` verschwindet das schwebende Google-Badge, und `sulu_recaptcha_notice()` liefert den Hinweis, den Google dann verlangt, samt Verweisen auf Datenschutzerklärung und Nutzungsbedingungen.
- Neuer Befehl `sulu:recaptcha:check`. Zeigt, was in Konfiguration und Backend hinterlegt ist, erkennt halb gepflegte Schlüsselpaare und prüft die Erreichbarkeit von Google. Ein Secret lässt sich damit ausdrücklich nicht bestätigen, das sagt der Befehl auch: Ohne echtes Token antwortet Google immer mit `invalid-input-response`.
- Frontend: Lässt sich die Checkbox nicht laden, erscheint statt einer stummen Sackgasse ein Hinweis. Nach dem Grenzfall springt der Fokus auf die Checkbox, und beide Hinweise tragen `role="alert"`.
- Die Checkbox erscheint in der Sprache der Seite statt in der, die Google rät.
- Der Reiter ist eine Liste mit Overlay-Formular, kein reines Formular: Unter den Webspace-Reitern trägt Sulu keinen ResourceStore. Die einzige Zeile zeigt zugleich den Stand. Adressiert wird über den Webspace-Schlüssel, damit beim ersten Öffnen kein leerer Datensatz entsteht.
- Der Kern liest die Einstellungen jetzt über `RecaptchaConfigurationProviderInterface`, weil sie je nach Website-Zweig unterschiedlich ausfallen. Projekte ohne Sulu oder ohne Doctrine bekommen den Backend-Teil gar nicht erst und laufen unverändert weiter.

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
