# Konzept: Mathetrainer × Bloom

Stand: 29.11.2026 · Status: Weg über die Bloom-Projektdatei fertig und geprüft, Pilot in Bloom angelegt.

## Idee in einem Satz

Der **Mathetrainer erzeugt** Aufgaben mit Fehlerdiagnose, **Bloom macht daraus Lernpakete**, die
Lehrkräfte ohne Programmierung anpassen, **Moodle liefert sie aus**, und die Ergebnisse sollen in die
Auswertung des Mathetrainers zurückfließen.

## Wer macht was

| | Aufgabe | Wer arbeitet damit |
|---|---|---|
| **Mathetrainer** (dieses Repo, Moodle-Plugin) | Aufgaben erzeugen (unbegrenzt viele korrekte Varianten), typische Fehler berechnen, Lehrplanbezug (KMK/Länder), adaptives Üben als Moodle-Aktivität, Auswertung | Fachdidaktik (Generatoren), Lehrkraft |
| **Bloom** (Autorenwerkzeug) | Didaktische Hülle: Einstieg, Erklärungen, Reihenfolge, Gestaltung, Prüfen; Export nach Moodle | Lehrkraft, Fachschaft, Mediengestaltung |
| **Moodle** | Auslieferung an Klassen, Tests, Gradebook | Lernende, Lehrkraft |

Der Mathetrainer bleibt als Moodle-Aktivität bestehen (Üben mit immer neuen Zahlen). Bloom-Pakete sind
die **gestaltete** Variante: eine feste Aufgabenfolge mit Erklärungen, die eine Lehrkraft für ihre
Klasse zusammenstellt.

## Der Kern: Fehlvorstellungen werden zu Distraktoren

Jede Mathetrainer-Aufgabe kennt die typischen falschen Ergebnisse und warum sie entstehen. Bloom-
Multiple-Choice gibt pro Antwortoption eine Rückmeldung. Zusammen ergibt das Aufgaben, bei denen jede
falsche Antwort eine gezielte Erklärung auslöst:

> **Berechne 7/10 + (−6/5)**
> - −1/2 ✔ „Richtig!“
> - 1/15 ✘ „Du hast Zähler und Nenner einzeln addiert. Bringe die Brüche zuerst auf einen gemeinsamen Nenner.“
> - 1/2 ✘ „Der Betrag stimmt, aber das Vorzeichen ist falsch.“

## Die Kette und ihr Stand

```
 Mathetrainer ──(1)──▶ Bloom ──(2)──▶ Moodle ──(3)──▶ Mathetrainer-Bericht
 erzeugt Paket         Lehrkraft       Test / SCORM      Fehleranalyse,
 (Projektdatei)        passt an        Ergebnisse        Lernstand je Kompetenz
```

| Strecke | Stand |
|---|---|
| **(1) Mathetrainer → Bloom** | ✅ Mathetrainer erzeugt eine **Bloom-Projektdatei**; die Lehrkraft öffnet sie in Bloom mit „Projekt importieren“ |
| **(2) Bloom → Moodle** | ✅ Bloom exportiert **Moodle-XML** (Fragen für einen Test, mit Rückmeldung pro Antwort) oder **SCORM** (ganze Lerneinheit) |
| **(3) Ergebnisse → Mathetrainer** | ⏳ braucht eine Kennung an den exportierten Fragen (siehe unten) |

### (1) Bloom-Projektdatei

- Erzeugt von `classes/bloom/project_file.php` aus dem Paket von `classes/bloom/package_builder.php`.
- In der Aktivität: Seite „Bloom-Lernpaket“, Format „Bloom-Projektdatei“ (Vorgabe); per CLI:
  ```
  php mod/mathetrainer/cli/bloom_package.php --topic='Brüche' --grade=6 --count=10 -o=brueche.bloom.zip
  ```
- Geprüft durch Import in Bloom: Datei wird angenommen, Bloom's „Prüfen“ ohne Befund, alle Grafiken
  übernommen. Dabei gefunden und behoben: Wiederholte sich ein Zahlenstrahl in einem Paket, teilten sich
  zwei Bilder eine Datei.
- Jede Folie hat Kennungen, Eingabefolien einen Namen, Folien sind Lernzielen und Kernaussagen
  zugeordnet; Zahlenstrahle haben **beschreibende Alternativtexte** (Einteilung, Beschriftung, Lage des
  Punkts), damit die Aufgaben auch mit Screenreader lösbar sind – in Bloom und in der Aktivität.

### (2) Bloom → Moodle

Bloom's Moodle-XML aus einem Mathetrainer-Paket wurde in einem Test-Moodle in die Fragensammlung
importiert, als Test angelegt und mit typischen Fehlantworten durchgespielt:

- Multiple Choice und Kurzantworten werden übernommen, Zahlenstrahle als eingebettete Grafik.
- Wählt ein Schüler eine Fehlvorstellung, **speichert Moodle die gewählte Option und zeigt die passende
  Erklärung**.
- Bei Kurzantworten ist jede Schreibweise (−3/4, -3/4, −0,75) eine akzeptierte Antwort.

Für Fehleranalyse ist **Moodle-XML** der richtige Weg (Moodle speichert jede Antwort). SCORM eignet sich
für die gestaltete Lerneinheit mit Erklärfolien.

### (3) Rückweg der Ergebnisse

Moodle hat alle Daten (gewählte Option je Frage). Es fehlt die Zuordnung „diese Frage stammt aus
Generator X mit Seed Y“. Jede Aufgabenfolie trägt dafür das Feld `mathetrainer: {templateid, seed}`;
Bloom behält es, gibt es beim Export aber noch nicht weiter.

Benötigt wird: Bloom schreibt bei Folien mit `mathetrainer` eine Kennung in die exportierte Frage, z. B.
`<idnumber>mathetrainer:<templateid>:<seed></idnumber>`. Dann kann der Mathetrainer Moodle-Tests aus
seinen Paketen finden, die Aufgabe samt Fehlerarten neu berechnen und jede Antwort einer Fehlerart
zuordnen – auch wenn die Lehrkraft Texte angepasst hat. Bis dahin lässt sich die Fehlerart am
Rückmeldetext erkennen, solange dieser nicht umgeschrieben wurde.

## Pilot (26.11.2026)

In Bloom wurden zwei Pakete angelegt (Entwurf): „Brüche am Zahlenstrahl und vergleichen (Klasse 6)“
(10 Folien) und „Rechnen mit negativen Zahlen (Klasse 7)“ (11 Folien), Bloom-Prüfung ohne Befund.
Ergebnisse: Bloom behält das Feld `mathetrainer` an Folien und nimmt SVG-Grafiken an.

Noch offen: Anpassen durch eine Lehrkraft, Darstellung im Bloom-Player, Einsatz mit echten Schülern.

## Offene Punkte

1. Kennung an exportierten Fragen in Bloom (siehe (3)); danach Auswertung von Moodle-Tests im
   Mathetrainer-Bericht.
2. Bloom stellt keine Formeln dar. Für die heutigen Aufgabentypen reicht „3/4“; für Brüche in
   Gleichungen, Potenzen oder Wurzeln wäre Formelsatz nötig.
3. Datenschutz: Zu Bloom fließen nur Aufgaben und Texte, keine Schülerdaten. Ergebnisse bleiben in Moodle.

## Paketformat (intern)

`package_builder` erzeugt ein Zwischenformat (`mathetrainer-bloom-package`, Version 1: `project`,
`concept`, `slides`, `assets`, `source`), aus dem `project_file` die Bloom-Projektdatei baut. Jede
Aufgabenfolie trägt `mathetrainer: {templateid, seed}`.
