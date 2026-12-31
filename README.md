# Mein Überblick

Eine private Finanzverwaltung mit PHP, SQLite, HTML, CSS und JavaScript.

## Lokal mit XAMPP starten

1. Apache in XAMPP starten und `http://localhost/Buchhaltung/` öffnen. PHP 8.1 oder neuer und die Erweiterung `pdo_sqlite` werden benötigt.
2. Beim ersten Aufruf einen Benutzernamen und ein Passwort mit mindestens 12 Zeichen festlegen.
3. Unter Einstellungen das Guthaben **vor** den erfassten Buchungen eintragen.

Standardmäßig liegt die SQLite-Datenbank in `P:\xampp\buchhaltung-data`, wenn die Anwendung unter `P:\xampp\htdocs\Buchhaltung` liegt. Allgemein ist es das Verzeichnis `buchhaltung-data` zwei Ebenen oberhalb des Anwendungsverzeichnisses. Der PHP-Prozess benötigt dort Schreibrechte. Alternativ kann die Umgebungsvariable `BUCHHALTUNG_DATA_DIR` auf ein beschreibbares Verzeichnis **außerhalb des gesamten Webroots** gesetzt werden. Datenbank, SQLite-Journal und Backups dürfen nicht per Webserver abrufbar sein.

Diese Version ist für den lokalen Betrieb gedacht. Apache und die Anwendung nicht direkt ins Internet freigeben. Vor einem späteren Internetbetrieb sind insbesondere HTTPS, geeigneter Zugriffsschutz und eine Sicherheitsprüfung erforderlich. Den Einrichtungszugang bei der ersten Nutzung nicht unbeaufsichtigt lassen.

## Bedienung

- Einmalige Einnahmen und Ausgaben sind zunächst offen, sofern „bereits bezahlt“ nicht aktiviert wird. Erst bezahlte Buchungen verändern das Guthaben. Einmalige Buchungen lassen sich bearbeiten oder löschen.
- Monatliche Regeln buchen automatisch am Fälligkeitstag. Wenn der Rechner ausgeschaltet war, werden fällige Buchungen beim nächsten angemeldeten Seitenaufruf mit dem ursprünglichen Datum nachgeholt. Bei fehlendem Tag wird der letzte Tag des Monats verwendet. Eine beendete Regel erzeugt keine weiteren Buchungen; bereits erzeugte bleiben erhalten. Zum Ändern eine Regel beenden und eine neue anlegen.
- Das Dashboard berechnet offene Ausgaben für den gewählten Zeitraum, einschließlich künftiger Termine aktiver monatlicher Ausgaberegeln. Die Prognose zieht nur diese Ausgaben vom aktuellen Guthaben ab; künftige Einnahmen und Rückzahlungen sind nicht enthalten. Die Liste offener Rechnungen zeigt einmalig erfasste offene Ausgaben; künftige automatische Buchungen stehen in der Prognose.
- Monats-, Jahres- und Kategorieauswertungen beziehen sich auf das Zahlungsdatum bezahlter Buchungen. Die Monatsübersicht zeigt die letzten zwölf Monate mit Buchungen. Verliehenes Geld wird separat geführt und nicht als Ausgabe oder Einnahme in den Auswertungen gezählt.
- Verliehenes Geld reduziert das Guthaben; vollständige Rückzahlungen erhöhen es wieder. Löschen entfernt beide Auswirkungen.
- Das JSON-Backup enthält alle Finanzdaten und Kategorien, jedoch keinen Login. Beim Wiederherstellen werden die vorhandenen Finanzdaten ersetzt; der bestehende Login bleibt erhalten. Der CSV-Export enthält nur Buchungen und ist kein vollständiges Backup. Backup-Dateien sicher und außerhalb des Webroots aufbewahren.

Alle Beträge werden intern in Cent gespeichert. Die Anwendung greift nicht automatisch auf Bank oder PayPal zu.