# Contao Files Recycle Bin

Papierkorb für die Contao-Dateiverwaltung (Contao 5.7 und 6). Gelöschte Dateien und Ordner aus `files/` sind nicht mehr endgültig weg, sondern lassen sich im Core-Modul **System → Wiederherstellen** zurückholen. Sie behalten dabei ihre ursprüngliche UUID und alle Metadaten (Alt-Text, Bildausschnitt …), sodass Verweise in Inhaltselementen wieder funktionieren.

## Installation

```bash
composer require plakart/contao-files-recycle-bin
```

Der Papierkorb ist nach der Installation eingeschaltet.

## Einstellungen

Unter **System → Einstellungen → Papierkorb für Dateien**:

- **Papierkorb für Dateien aktivieren** (Standard: an). Ausgeschaltet löscht Contao wieder endgültig; was schon im Papierkorb liegt, bleibt bis zum Ablauf der Frist wiederherstellbar.
- **Höchstgröße für den Papierkorb (MB)** (Standard: 0 = keine Begrenzung). Größere Dateien und Ordner werden endgültig gelöscht, mit Hinweis im Backend.
- **Aufbewahrungsfrist (Tage)** (Standard: 30, wie Contaos „Speicherzeit für Undo-Schritte“). Danach verschwinden Einträge aus dem Papierkorb und aus „Wiederherstellen“. Länger als die Speicherzeit für Undo-Schritte geht nicht, weil Contao die `tl_undo`-Einträge dann selbst entfernt. 0 = nur diese Speicherzeit gilt.
- **Belegter Speicher** mit Schaltfläche **Papierkorb leeren**. Leeren entfernt alle Einträge aller Benutzer endgültig.

## Papierkorb leeren

Administratoren dürfen den Papierkorb immer leeren. Anderen Benutzern gibt man es unter **Benutzergruppen → Dateirechte → Papierkorb für Dateien → Papierkorb leeren** frei (oder direkt beim Benutzer, wenn er eigene Rechte hat). Sie sehen dann unter **System → Wiederherstellen** oben die Schaltfläche „Papierkorb leeren (Größe)“.


## Funktionsweise

- Beim Löschen (auch „Alle löschen“) verschiebt ein `ondelete_callback` von `tl_files` die Ressource nach `var/files-recycle-bin/<undo-id>/` und legt einen `tl_undo`-Eintrag mit allen `tl_files`-Zeilen an. Schlägt das Verschieben fehl, wird nichts gelöscht.
- Beim Wiederherstellen fügt der Core die Zeilen wieder ein; ein `onundo_callback` schiebt die Ressource zurück.
  - Ist der Pfad belegt, heißt sie danach `name_restored.ext` (bzw. `_restored_2` …).
  - Fehlende übergeordnete Ordner werden neu angelegt.
  - Öffentliche Ordner bekommen ihren Symlink in `public/` zurück.
- In der Liste „Wiederherstellen“ zeigt jeder Eintrag das Dateityp-Icon der Dateiverwaltung, bei Bildern (JPG, PNG, GIF, WebP, AVIF, SVG) zusätzlich ein kleines Vorschaubild. Es wird beim Löschen im Papierkorb abgelegt und als data-URI eingebettet; nichts davon landet öffentlich in `assets/images`.
- Ein stündlicher Cronjob entfernt abgelaufene Einträge (samt `tl_undo`-Datensatz) und Einträge, deren `tl_undo`-Datensatz Contao schon entfernt hat.

## Berechtigungen

- Redakteure sehen unter „Wiederherstellen“ nur ihre eigenen Einträge (Core).
- Wiederherstellen dürfen sie nur, wenn sie Zugriff auf die Dateiverwaltung haben, Dateien hochladen dürfen (Dateioperation „Dateien hochladen“) und der ursprüngliche Pfad in ihren Dateifreigaben liegt. Sonst ist die Schaltfläche deaktiviert.

## Grenzen

- Erfasst werden nur Löschungen in der Backend-Dateiverwaltung. Löschen per FTP, über die PHP-APIs (`File`, `Folder`, `VirtualFilesystem`) oder durch Überschreiben beim Upload wird nicht erfasst.
- Ressourcen, die nicht im DBAFS sind (z. B. in `.nosync`-Ordnern), werden wie bisher endgültig gelöscht: ohne `tl_files`-Zeile gibt es nichts, was die Wiederherstellung zuordnen könnte.
- Bei Deployments (z. B. Deployer) muss `var/files-recycle-bin` ein geteiltes Verzeichnis sein. Der Pfad lässt sich über den Parameter `plakart_files_recycle_bin.storage_dir` ändern.

## Entwicklung

```bash
composer install
composer test
```
