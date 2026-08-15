# Machbarkeit: ein Captcha-Bundle für mehrere Anbieter

Stand 15.08.2026. Prüfung, nicht Umsetzung. Auslöser ist die Frage, ob sich
Google reCAPTCHA, Friendly Captcha und weitere Anbieter hinter einer gemeinsamen
Einbindung zusammenfassen lassen, weil sie „doch eh recht ähnlich funktionieren".

**Kurzantwort:** Auf der Leitung ja, im Verhalten nein. Rund zwei Drittel des
gebauten Bundles sind anbieterunabhängig und ließen sich teilen. Das dritte
Drittel — genau das Herzstück, der Rückfall im Grenzbereich — existiert nur bei
Anbietern mit Score und lässt sich nicht sinnvoll verallgemeinern. Machbar ist
es, lohnend erst ab dem zweiten Anbieter, den ein Projekt wirklich braucht.

> Die Angaben zu den einzelnen Anbietern stammen aus dem Kenntnisstand von Mai
> 2026. Endpunkte, Preismodelle und Feldnamen ändern sich; vor einem Bau gehört
> jeder Eintrag der Tabelle gegen die aktuelle Dokumentation geprüft.

## Was tatsächlich gleich ist

Alle betrachteten Anbieter folgen demselben Dreischritt:

1. Im Browser entsteht ein undurchsichtiger Token (Score-Messung, gelöste
   Aufgabe oder Rechenarbeit).
2. Der Token reist als verstecktes Formularfeld mit der Einsendung.
3. Der Server schickt Token plus Geheimnis an einen Endpunkt und bekommt JSON
   mit einem `success`-Feld zurück.

Auf dieser Ebene ist ein Adapter trivial. Genau deshalb wirkt die Idee auf den
ersten Blick so naheliegend.

## Was nicht gleich ist

### 1. Score gegen Ja/Nein — der entscheidende Unterschied

reCAPTCHA v3 liefert einen Wert zwischen 0 und 1. Darauf ruht die ganze
Konstruktion dieses Bundles: Schwellwert je Formular, Grenzbereich, Rückfall auf
die Checkbox statt Ablehnung.

Turnstile, hCaptcha (außerhalb der Enterprise-Tarife), Friendly Captcha und die
Proof-of-Work-Lösungen liefern nur bestanden oder nicht bestanden. Dort gibt es
keinen Grenzbereich, also auch nichts, worauf man zurückfallen könnte. `threshold`,
`thresholds` und beide Fehlercodes der Constraint wären für diese Anbieter tote
Konfiguration.

Das ist der Grund, warum eine gemeinsame Fassade schnell unehrlich wird: Die
Hälfte der Optionen wirkt je nach Anbieter oder eben nicht.

### 2. Wer den Grenzfall entscheidet

Bei reCAPTCHA entscheidet der Server: Score zu niedrig, also Formular erneut
rendern, diesmal mit Checkbox. Das ist die Mechanik, die dieses Bundle baut.

Turnstile im Modus „managed" entscheidet das selbst, im Browser, bevor der Server
überhaupt etwas sieht. Der Server bekommt am Ende nur ein Ja oder Nein. Die
serverseitige Eskalationslogik hat dort keine Aufgabe.

Das ist kein Konfigurationsunterschied, sondern ein anderer Kontrollfluss. Zwei
Kontrollflüsse hinter einer Schnittstelle zu verstecken geht, macht die
Schnittstelle aber zur Ansammlung von Sonderfällen.

### 3. Ladeverhalten und Token-Haltbarkeit

| Anbieter | Wie der Token entsteht | Haltbarkeit |
| --- | --- | --- |
| reCAPTCHA v3 | unsichtbar per `grecaptcha.execute()`, muss vor dem Absenden aufgefrischt werden | rund 2 Minuten |
| reCAPTCHA v2 | Klick auf die Checkbox, Callback füllt das Feld | rund 2 Minuten |
| Turnstile | Widget füllt sein Feld selbst und frischt selbst nach | länger |
| Friendly Captcha | Rechenarbeit startet beim Fokus, füllt das Feld nach Abschluss | eigene Regeln |
| Altcha / mCaptcha | Rechenarbeit im Browser, Prüfung lokal per HMAC | eigene Regeln |

Das Nachfassen kurz vor dem Absenden, das im Ladeskript steckt, ist eine
reCAPTCHA-Eigenheit. Bei Anbietern, die ihr Feld selbst pflegen, wäre derselbe
Code schädlich.

### 4. Feldnamen

Turnstile, hCaptcha und Friendly Captcha erzeugen ihr verstecktes Feld selbst,
mit festem Namen (`cf-turnstile-response`, `h-captcha-response`,
`frc-captcha-solution`). Ein Symfony Form Type will seine Feldnamen dagegen
selbst bestimmen, weil sie unter dem Formularnamen verschachtelt sind. Jeder
Adapter braucht deshalb entweder ein Umkopieren im Skript oder ein eigenes
Widget-Template. Lösbar, aber es widerlegt die Annahme „ein Template für alle".

### 5. Prüfung am Server

| Anbieter | Aufruf |
| --- | --- |
| reCAPTCHA, hCaptcha, Turnstile | POST, Formularfelder `secret` und `response` |
| Friendly Captcha v2 | POST mit JSON-Rumpf und `X-API-Key`-Kopfzeile |
| Altcha, mCaptcha | gar kein Aufruf, Prüfung läuft lokal |

Die letzte Zeile ist die interessante: Bei einer selbst gehosteten Lösung gibt es
keinen Endpunkt, kein Timeout und damit auch nichts, was ausfallen könnte. Die
gesamte Graceful Degradation dieses Bundles wäre dort gegenstandslos — und mit
ihr die Lücke, die sie aufreißt.

### 6. Rechtslage — der eigentliche Grund für das Vorhaben

| Anbieter | Datenschutzlage | Kosten |
| --- | --- | --- |
| Google reCAPTCHA | umstritten, CNIL sieht Einwilligungspflicht | kostenlos bis Kontingent |
| Cloudflare Turnstile | deutlich entspannter, keine Werbeverwertung, aber weiterhin US-Anbieter | kostenlos |
| hCaptcha | ähnlich Turnstile, US-Anbieter | Freikontingent |
| Friendly Captcha | EU-Anbieter, sehr gute Position | kommerziell, kein dauerhaft freier Tarif für gewerbliche Nutzung |
| Altcha, mCaptcha | quelloffen, selbst gehostet, kein Dritter beteiligt | kostenlos |

Genau hier liegt der echte Nutzen mehrerer Anbieter: nicht in der Technik,
sondern darin, je Kundenprojekt die Einwilligungsfrage anders beantworten zu
können. Wer keinen Dritten einbindet, braucht auch keinen Consent-Hook.

## Wie ein gemeinsames Bundle aussehen müsste

Drei Schichten, sauber getrennt:

**Schicht A, anbieterunabhängig.** Das, was heute schon nichts mit Google zu tun
hat und rund zwei Drittel des Bundles ausmacht:

- Form Type als unmapped, zusammengesetztes Feld
- Constraint und Validator als Gerüst
- Politik bei Ausfall (durchlassen statt ablehnen)
- Betriebslog ohne Personenbezug
- Consent-Gatter und „laden erst bei Interaktion"
- Form-Theme, Skript-Einbindung genau einmal je Request

**Schicht B, je Anbieter ein Adapter.** Etwa:

```php
interface CaptchaProviderInterface
{
    public function name(): string;

    /** Was der Form Type ins Markup schreiben muss. */
    public function widget(): WidgetDefinition;

    /** Prüfung am Server; wirft nie, meldet „nicht erreichbar" als eigenen Zustand. */
    public function verify(SubmittedAnswer $answer): CaptchaResult;

    /** Ob dieser Anbieter einen Grenzbereich kennt und eskalieren kann. */
    public function supportsEscalation(): bool;
}
```

**Schicht C, die Eskalation.** Bleibt eine Fähigkeit einzelner Adapter, keine
Kernfunktion. Der Validator fragt `supportsEscalation()` und verhält sich sonst
binär.

Das ist eine ehrliche Aufteilung. Sie kostet aber eine Indirektion mehr an jeder
Stelle, an der heute direkt `RecaptchaConfiguration` steht.

## Aufwand

| Schritt | Schätzung |
| --- | --- |
| Vorhandenes Bundle in Schicht A und einen Google-Adapter zerlegen | 1–2 Tage, weitgehend mechanisch, die Tests überleben den Umbau |
| Turnstile ergänzen | rund 1 Tag mit Tests und Dokumentation |
| Altcha ergänzen (selbst gehostet, lokale Prüfung) | 1–2 Tage, weil Schicht A eine Prüfung ohne HTTP-Aufruf vorsehen muss |
| Friendly Captcha ergänzen | rund 1 Tag, plus Klärung der Lizenzkosten |
| Laufende Pflege je Anbieter | jede fremde API ändert sich, und das Bundle verspricht ihre Unterstützung |

Der letzte Punkt wiegt am schwersten. Ein Bundle mit vier Anbietern verspricht
vier Integrationen, die getestet und nachgezogen werden wollen, in aller Regel
ohne dass ein Kundenprojekt drei davon je benutzt.

## Empfehlung

**Jetzt nichts umbauen.** Die Verifikation sitzt bereits hinter
`RecaptchaVerifierInterface`, die Constraint kennt ihre Fehlercodes selbst, und
das Ladeskript hängt an `data`-Attributen statt an fest verdrahteten Werten. Die
Naht ist da, sie muss nur nicht heute aufgeschnitten werden.

**Der Auslöser für einen zweiten Anbieter sollte ein Projekt sein, kein Gefühl.**
Sobald ein Kunde reCAPTCHA aus Datenschutzgründen ablehnt, ist der Fall da.

**Der erste zusätzliche Anbieter wäre dann Cloudflare Turnstile:** kostenlos ohne
Mengenbegrenzung, im Datenschutzgespräch deutlich einfacher als Google, und von
allen Kandidaten der, dessen Leitungsformat reCAPTCHA am nächsten kommt. Altcha
ist der stärkere Kandidat, wenn gar kein Dritter beteiligt sein darf — dann aber
eher als eigenes, viel kleineres Bundle, weil dort weder Endpunkt noch Ausfall
noch Consent-Hook vorkommen.

**Eine Entscheidung ist heute billig und später teuer: der Paketname.** Ein
späteres allgemeines Bundle hieße `kreativsoehne/sulu-captcha-bundle`, mit
eigenem Konfigurationsschlüssel und eigenen Twig-Funktionen. Projekte müssten
dann umziehen. Das spricht aber nicht dafür, jetzt vorsorglich umzubenennen: Ein
Mehr-Anbieter-Bundle unterscheidet sich in mehr als seinem Namen, und eine
Abstraktion, die aus einem einzigen Anbieter abgeleitet wird, greift
erfahrungsgemäß daneben. Der Umzug beträfe eine Handvoll Projekte und eine
Handvoll Konfigurationszeilen.

## Was aus dieser Prüfung ins Bundle zurückfließt

Nichts, was zusätzlich zu bauen wäre. Zwei Dinge sind aber festzuhalten, damit
ein späterer Umbau nicht gegen den bestehenden Code arbeitet:

- Der Validator entscheidet nur über Score und Eskalation. Alles, was mit dem
  Wortlaut der Google-Antwort zu tun hat, steckt in `VerificationResult`. Diese
  Trennung bleibt bestehen.
- Das Ladeskript liest ausschließlich `data`-Attribute vom Container. Ein zweiter
  Anbieter braucht ein eigenes Skript, aber kein anderes Markup-Konzept.
