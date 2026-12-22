<?php

declare(strict_types=1);

/*
 * This file is part of Contao Files Recycle Bin.
 *
 * (c) plakart GmbH & Co. KG (https://plakart.de)
 * author Jannik Nölke (https://jaynoe.de)
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

$GLOBALS['TL_LANG']['tl_settings']['filesRecycleBin'] = ['Papierkorb für Dateien aktivieren', 'Gelöschte Dateien und Ordner werden in einen Papierkorb verschoben und lassen sich unter "Wiederherstellen" zurückholen. Sie belegen bis zum Ablauf der Wiederherstellungsfrist weiter Speicherplatz.'];
$GLOBALS['TL_LANG']['tl_settings']['filesRecycleBinMaxSize'] = ['Höchstgröße für den Papierkorb (MB)', 'Größere Dateien und Ordner werden endgültig gelöscht. 0 = keine Begrenzung.'];
$GLOBALS['TL_LANG']['tl_settings']['files_recycle_bin_legend'] = 'Papierkorb für Dateien';
$GLOBALS['TL_LANG']['tl_settings']['filesRecycleBinPeriod'] = ['Aufbewahrungsfrist (Tage)', 'Nach dieser Zeit werden Einträge aus dem Papierkorb und aus "Wiederherstellen" entfernt. Sie kann nicht länger sein als die "Speicherzeit für Undo-Schritte" unter Speicherzeiten. 0 = nur diese Speicherzeit gilt.'];
$GLOBALS['TL_LANG']['tl_settings']['filesRecycleBinUsage'] = ['Belegter Speicher', 'Leeren entfernt alle Einträge endgültig, auch die anderer Benutzer.'];
