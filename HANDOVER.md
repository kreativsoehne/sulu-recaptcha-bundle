# Übergabe: SuluRecaptchaBundle

Stand 15.08.2026. Diese Übergabe ist vollständig; der Chat, in dem sie entstand,
wird nicht mehr gebraucht.

## Auftrag

Ein eigenständiges, wiederverwendbares Bundle, das Formulare in Sulu-Projekten mit
Google reCAPTCHA schützt. Es entsteht als eigenes Repository in diesem Verzeichnis
(`~/Sites/sulu-recaptcha-bundle`) und wird wie die anderen Agentur-Bundles gebaut:
`~/Sites/sulu-erecht24-bundle` ist das Strukturvorbild (composer.json, Tooling,
README-Stil), `~/Sites/sulu-indexnow-bundle` ein zweites Beispiel.

Vorgeschlagener Composer-Name: `kreativsoehne/sulu-recaptcha-bundle`, MIT-Lizenz,
Autor Kreativ&Söhne GmbH — alles analog zum eRecht24-Bundle.

## Herkunft und Zusammenhang

Das Bundle war „Paket 3" der technischen Übergabe der SN+ Marketingseite. Die
Originalspezifikation liegt in `~/Sites/sn-plus/docs/uebergabe/03-recaptcha-bundle.md`
und bleibt maßgeblich (Abweichung siehe „Rechtlicher Rahmen").

Am 15.08.2026 wurde entschieden: **SN+ geht ohne reCAPTCHA live.** Das
Kontaktformular dort bekommt Honigtopf, Zeitfalle und Ratenbegrenzung, die
Domainsuche trägt ihre Schutzmaßnahmen ohnehin serverseitig
(`~/Sites/sn-plus/docs/domainsuche.md`). Das Bundle blockiert also **keinen
Livegang** und hat keinen Termindruck. Es entsteht als Agenturprodukt für
mehrere Kundenprojekte; SN+ kann es später optional nachrüsten.

## Verbindliche Anforderungen (aus der Originalspezifikation)

1. **Laden nur wo nötig.** reCAPTCHA v3 lädt sonst auf jeder Seite und läuft
   dauerhaft mit. Das Bundle lädt es nur auf Seiten mit geschütztem Formular und
   dort erst bei der ersten Interaktion mit dem Formular.
2. **Kein harter Score-Schwellwert.** Im Grenzbereich Rückfall auf die
   v2-Checkbox statt Ablehnung. Ein reiner Schwellwert blockiert echte
   Interessenten, und niemand merkt es.
3. **Prüfung ausschließlich serverseitig.** Dem Client wird nichts geglaubt.
4. **Schwellwert je Formular konfigurierbar.** Ein Kontaktformular und eine
   Domainsuche brauchen unterschiedliche Toleranz.
5. **Graceful Degradation.** Lädt das Skript nicht (Blocker, Ausfall, kein
   Consent), bleibt das Formular benutzbar. Die dahinterliegende Absicherung des
   Projekts (Ratenbegrenzung) trägt. Das heißt auch: Ist Googles
   `siteverify`-Endpunkt nicht erreichbar, wird durchgelassen, nicht abgelehnt
   (fail-open als Standard).
6. **Symfony Form Type und Constraint**, damit die Einbindung deklarativ ist und
   nicht in jedem Controller wiederholt wird.

**Nicht bauen (aus der Originalspezifikation):** keine Speicherung von Scores
oder Nutzersignalen über den Prüfvorgang hinaus. Betriebslogs ohne Personenbezug
sind davon nicht gemeint, siehe „Beobachtbarkeit" im technischen Rahmen.

**Eigene Ergänzung vom 15.08.2026, steht nicht in der Spezifikation:** kein
reCAPTCHA Enterprise, nur die klassischen Dienste v3 und v2.

## Festgelegtes Verhalten des v2-Rückfalls

Die Originalspezifikation lässt offen, wie der Rückfall genau arbeitet. Damit
das Herzstück nicht zweimal gebaut wird, gilt Folgendes (Festlegung vom
15.08.2026; bei Widerspruch zur Praxis melden, nicht stillschweigend ändern):

- **Ein Schwellwert je Formular, keine zwei.** Score darüber: durch. Score
  darunter: v2-Checkbox, niemals direkte Ablehnung. Abgelehnt wird eine
  Einsendung nur, wenn die verlangte v2-Prüfung fehlt oder scheitert.
- **Zustandslos über den Submit-Zyklus.** Der Server merkt sich nichts: Liegt
  der Einsendung eine v2-Antwort bei, wird sie geprüft; liegt keine bei und
  reicht der v3-Score nicht, wird das Formular mit eingebettetem v2-Widget
  erneut gerendert — der normale Symfony-Ablauf bei einer
  Constraint-Verletzung. Keine Session nötig, nichts, was ein Client
  manipulieren könnte: beide Antworten werden serverseitig gegen ihr
  jeweiliges Secret geprüft.
- **Eine Constraint, ein Validator.** Der Zustand „nicht ungültig, aber v2
  nötig" ist eine Violation mit eigenem Fehlercode; der Form Type erkennt
  diesen Code und rendert das v2-Widget beim erneuten Anzeigen mit.

## Rechtlicher Rahmen — bewusste Abweichung von der Originalspezifikation

Die Originalspezifikation stellt reCAPTCHA auf berechtigtes Interesse (Art. 6
Abs. 1 lit. f DSGVO) und will es ohne Einwilligung laden. Diese Einschätzung ist
optimistischer als die Rechtslage: Die Datenschutzkonferenz sieht reCAPTCHA
kritisch, die französische Aufsicht CNIL hat es als einwilligungspflichtig
eingestuft.

Konsequenz für das Bundle (am 15.08.2026 mit Alexander besprochen): **Der
rechtliche Standpunkt wird nicht im Bundle verdrahtet, sondern je Projekt
entschieden.** Das Ladeverhalten ist deshalb konfigurierbar, mindestens:

- `on_interaction` (Standard): laden bei der ersten Interaktion mit dem Formular,
  Rechtsgrundlage berechtigtes Interesse — das Verhalten der Originalspezifikation.
- `on_consent`: laden erst nach Einwilligung, mit einem dokumentierten Hook, den
  das Projekt an seine Consent-Lösung bindet (bei SN+ wäre das consentmanager).
  Ohne Einwilligung greift Graceful Degradation, das Formular bleibt benutzbar.

## Technischer Rahmen

- Versionsspannen wie beim eRecht24-Bundle: Sulu `^2.6 || ^3.0`, PHP `^8.2`,
  Symfony `^5.4 || ^6.4 || ^7.0` (so tragen es dort die Symfony-Kernkomponenten;
  Contracts-Pakete folgen wie üblich ihrer eigenen Versionierung). Das Bundle
  muss in Sulu 2.6- und Sulu 3-Projekten laufen.
- Der Kern (Form Type, Constraint, Verifikation, Twig-Helfer) ist reines
  Symfony und funktioniert in jedem Symfony-Formular — genau so wird SN+ es
  einsetzen. „Sulu" im Namen heißt konkret: getestet und dokumentiert für den
  Website-Kontext von Sulu 2.6 und 3, mehr Sulu-Spezifisches gibt es zunächst
  nicht. Eine Anbindung an das Sulu-Formular-Bundle war offene Entscheidung 2;
  sie liegt seit 1.2.0 im Bundle.
- Verifikation gegen `https://www.google.com/recaptcha/api/siteverify` über den
  Symfony HttpClient, mit hartem Timeout und Fehlerbehandlung nach Punkt 5.
- **Schlüssel:** v3 und v2 sind bei Google getrennte Site-Registrierungen, das
  Bundle braucht also **zwei Schlüsselpaare** (v3 Site-Key und Secret, v2
  Site-Key und Secret), je Projekt in `.env.local`, niemals im Repository. Die
  Secrets verlassen den Server nie; die Site-Keys sind öffentlich.
- **Testen ohne echte Schlüssel:** Googles öffentlich dokumentiertes
  Testschlüsselpaar existiert nur für die v2-Checkbox (besteht immer). Für v3
  gibt es keine offiziellen Testschlüssel; der v3-Pfad und die
  Grenzbereichslogik werden mit gemocktem HttpClient getestet, das
  End-to-End-Verhalten mit echten Schlüsseln des jeweiligen Projekts. Beides
  im README festhalten.
- **JavaScript-Auslieferung:** ein einzelnes, abhängigkeitsfreies Skript als
  Bundle-Asset (`Resources/public`, installiert über `assets:install`), vom
  Twig-Helfer mit `defer` eingebunden. Kein Build-Schritt im Kundenprojekt,
  gleicher Weg in Sulu 2.6 und 3.
- **Consent-Hook:** im Modus `on_consent` wartet das Skript auf ein
  DOM-Ereignis (CustomEvent auf `document`, Name im README dokumentiert,
  Vorschlag `sulu-recaptcha:consent`). Die Consent-Lösung des Projekts feuert
  es aus ihrem Callback — bei SN+ wäre das consentmanager.
- **Beobachtbarkeit:** Rückfall- und Fehlerfälle werden über Monolog
  protokolliert (Formularname, Score, Ausgang), ohne IP und ohne
  Nutzerkennungen. Ohne diese Logzeilen ließe sich der Schwellwert je Formular
  nie begründet einstellen. Das Speicherverbot der Spezifikation meint
  dauerhafte Score-Speicher und Nutzerprofile, nicht dieses Betriebslog.
- Tooling wie beim eRecht24-Bundle: PHPStan (mit Doctrine- und
  PHPUnit-Erweiterungen), PHP-CS-Fixer, Rector, PHPUnit.

## Konventionen der Agentur

- **Bezeichner englisch:** Dateinamen, Klassen, Methoden, Variablen, Testnamen,
  Config-Schlüssel. Deutsch bleibt, was ein Mensch liest: README, Kommentare,
  Commit-Botschaften, Backend-Beschriftungen. Nutzertexte duzen, nie siezen.
- **Keine Co-Autor-Hinweise** in Commits. Fließtexte mit wenig Bindestrichen.
- **Vor jeder Veröffentlichung alle Branches auf Geheimnisse prüfen**, nicht nur
  main. Beim eRecht24-Bundle stand ein Entwickler-Schlüssel 45 Minuten offen,
  weil nur main geprüft wurde.
- Gemergte Branches ohne Nachfrage löschen. Nie ungefragt nach main mergen.
- Standardmechanismen von Symfony/Sulu nutzen; Sonderlösungen nur nach Rückfrage.

## Erste Einsatzstellen (Ausblick, nicht Teil dieses Auftrags)

- **SN+ Kontaktformular:** läuft zunächst mit Honigtopf, Zeitfalle und
  Ratenbegrenzung. Das Bundle käme nur dazu, falls nach dem Livegang nennenswert
  Spam durchkommt.
- **SN+ Domainsuche:** bleibt ohne reCAPTCHA betriebsfähig (so dokumentiert);
  das Bundle wäre reiner Zusatz und ersetzt keine der zehn Schutzmaßnahmen.
- Weitere Kundenprojekte der Agentur mit Sulu 2.6 und 3.

## Offene Entscheidungen für Alexander

1. Endgültiger Paketname (Vorschlag oben) und ob das Bundle öffentlich auf
   Packagist erscheint oder privat bleibt.
2. ~~Ob eine Integration in das Sulu-Formular-Bundle (`sulu/form-bundle`) gebraucht
   wird.~~ Entschieden mit 1.2.0 am 13.12.2026: Sie wird gebraucht und liegt jetzt
   im Bundle. Neun Projekte arbeiten mit beidem zusammen, SN+ inzwischen auch, und
   die neun selbst geschriebenen Adapter waren der Weg, auf dem ein Captcha drei
   Monate lang wirkungslos lief. Siehe CHANGELOG und den Abschnitt „Dynamische
   Formulare aus `sulu/form-bundle`" im README.

## Quellen

| Ort | Inhalt |
|---|---|
| `~/Sites/sn-plus/docs/uebergabe/03-recaptcha-bundle.md` | Originalspezifikation (Paket 3) |
| `~/Sites/sulu-erecht24-bundle` | Strukturvorbild: composer.json, Tooling, README-Stil, Testaufbau |
| `~/Sites/sn-plus/CLAUDE.md` | Konventionen des SN+ Projekts (Sprache, Bezeichner) |
| `~/Sites/sn-plus/docs/domainsuche.md` | Warum die Domainsuche ohne reCAPTCHA trägt |

## Sinnvoller Einstieg

1. Repository hier anlegen (git init, composer.json nach Vorbild, Bundle-Klasse,
   Tooling-Konfiguration übernehmen und anpassen).
2. Kern testgetrieben: Verifikations-Client gegen `siteverify` (mit Testschlüsseln
   und gemocktem HttpClient), dann Constraint und Form Type.
3. Skript-Lader (Twig-Helfer, Laden bei Interaktion, Consent-Hook).
4. v2-Fallback im Grenzbereich.
5. README nach dem Muster des eRecht24-Bundles, inklusive Installation für
   Sulu 2.6 und Sulu 3.
