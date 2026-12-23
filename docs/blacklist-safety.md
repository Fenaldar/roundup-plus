# Schutzgrenzen der Blacklist-Analyse

## Domain-Grenzen

Die Offline-Datei [suffixes.dat](../sources/benchmark/suffixes.dat) enthält 9.740 Regeln der [Mozilla Public Suffix List](https://github.com/publicsuffix/list/blob/1cbd6e71a9b83620b1d0b11e49d3d9ff48c27e22/public_suffix_list.dat), Stand `1cbd6e71a9b83620b1d0b11e49d3d9ff48c27e22`. Quelle ist die lokal verfügbare Eclipse-Adoptium-Distribution JDK 21.0.6+7, Datei lib/security/public_suffix_list.dat, mit [Herkunftsnachweis und MPL 2.0](public_suffix.md). Die umformatierte Regelliste bleibt unter MPL 2.0. Keine weiteren externen Daten für diese Phase. Der vorhandene Markenkatalog bleibt separat.

Reproduzierbare Umwandlung außerhalb eines privaten Laufs aus genau diesem JDK, in einem leeren Wartungsverzeichnis mit PHP und ZIP-Erweiterung:

```sh
set -eu
set -C
php -r '
$z=new ZipArchive();
if ($z->open($argv[1],ZipArchive::RDONLY)!==true) exit(1);
$a=[];
for ($i=0;$i<$z->numFiles;$i++) {
    foreach (explode("\n",trim($z->getFromIndex($i),"\n")) as $r) {
        $a[]=ord($r[0])." ".str_replace("\r","",substr($r,1));
    }
}
sort($a,SORT_STRING);
$f=fopen("suffixes.dat","xb");
$data=implode("\n",$a)."\n";
if (!$f || fwrite($f,$data)!==strlen($data) || !fclose($f)) exit(1);
' "$JAVA_HOME/lib/security/public_suffix_list.dat"
sha256sum suffixes.dat
```

Erwartet wird `6a36149fea1b3de9be7b4bc59fedc661d3322d95b477cd41117e179056653a30`. Ein abweichender Hash stoppt die Analyse. Für Aktualisierungen die neue Quelle samt Lizenz und Revisionsangabe separat beschaffen, Herkunft und Regeldifferenz prüfen, Umwandlung wiederholen, Hash, Daten und Dokumentation gemeinsam versionieren und alle Tests erneut ausführen. Kein Online-Update, keine DNS- oder Reputationsabfrage.

0 markiert ICANN, 1 private Regeln. Die Engine verwendet dieselbe IDNA-Normalisierung wie die Absenderanalyse, die längste passende Regel, Wildcards und Ausnahmen. Hinzu kommt ausschließlich die synthetische Endung test. Für unbekannte Endungen und öffentliche Suffixe entfallen Host- und Baumkandidaten. Auch dort beobachtete Einzeladressen bleiben gesperrt für den Export als Kandidat. Private Suffixe schützen auch die zugehörigen Mandanten. Ein Baum, der eine tiefere Suffixgrenze einschließt, bleibt ausgeschlossen. Die Daten sind eine Momentaufnahme. Vor jeder fachlichen Entscheidung neue Anbieter und geänderte Grenzen prüfen.

## Schutzregeln

Der Umfang von address ist ein einzelner strikter Schlüssel, exact umfasst denselben Host mit beliebigem Lokalteil, tree auch alle echten Unterdomains. Ein Konflikt liegt vor, wenn eine Regel die andere enthält. Punkte begrenzen Labels. Zwei verschiedene Adressen kollidieren nicht allein wegen derselben Domain. Jede Freigabe sämtlicher geladener Postfächer, auch deaktivierter Listen und unbeobachteter Adressen, zählt. Hinzu kommen Markenhosts des vorhandenen Katalogs und der Profile, aktive Versuchsregeln und legitime From-Adressen. Die produktive Reihenfolge Sperre vor Freigabe bleibt bestehen.

Die statische Auswahl in `BlacklistAnalysis::SHARED` schützt unter anderem Freemailer, Versandplattformen, Hosting, Cloud, Banken und öffentliche Stellen. Sie kann weder alle Anbieter noch Eigentümer, Konzernzugehörigkeit, regionale Domains oder ausgelagerte Newsletter kennen. Vor dem Versuch alle eigenen Domains, Dienstleister, Behörden, Banken und freigegebenen Konzernhosts je Domain separat in einer privaten UTF-8-JSON-Datei `protected.list` ergänzen, etwa `["firma.test","partner.test"]`. Ein Eintrag schützt den gesamten Baum einschließlich einzelner Adressen und kollidierender Oberbäume. Er gewährt keinen Inbox-Zugang. Geschützte Einzeladressen sind nur als Beobachtung manuell prüfbar und gelangen auch mit `--selected` in keine neue Liste. Ein gefälschtes From kann einen unbeteiligten Absender belasten.

## Betriebsgrenzen

Private Unix-Pfade absolut, kanonisch und außerhalb des Checkouts und des Webroots verwenden. Verzeichnisse 0700, reguläre Dateien 0600, keine symbolischen oder mehrfach verlinkten Eingaben. Nur eigene abgeschlossene, während beider Lesedurchgänge unveränderte Bestände verwenden. Keine parallelen Änderungen. Konfiguration und Ergebnisse getrennt halten. Die bestehenden Grenzen von Samples gelten pro Bestand einschließlich 2.000 Einträgen, 64 ZIPs im Verzeichnis, 32 MiB pro Nachricht, 512 MiB dekomprimiert, 256 MiB je ZIP und Faktor 200. Keine Extraktion. CSV-Felder werden gegen Formelinjektion abgesichert. Große Überschneidungen können viel Zeit und Speicher kosten. Jeder CSV-Stream ist auf 256 MiB begrenzt. Bei Abbruch neuen Ausgabepfad verwenden. Die Berichte bleiben auch ohne Klartext wegen Zeitangaben, Kennungen und Fingerabdrücken privat.

## Festschreibung

Nur Entwicklungsdaten dürfen mit `--development` ausgewertet werden. Das Programm kennt keinen Validierungsmodus. Es erkennt den inhaltlichen Zweck eines falsch übergebenen Verzeichnisses nicht. Die 1.169 separaten Nachrichten räumlich getrennt und für das Entwicklungskonto möglichst unzugänglich halten. Keine automatische Suche, keine Nachoptimierung.

Vor späterer Validierung Auswahl, Baseline, Postfachregeln, Labels des Entwicklungsbestands, Schutzliste, Markenstrategie, Softwarestand und Manifest unveränderlich archivieren. `variants` enthält SHA-256 des mit PHP json_encode ohne Formatierung kodierten, nach SORT_STRING sortierten Arrays der Ergänzungen. `effective_central_sha256` umfasst je Postfach die deduplizierte zentrale Gesamtliste. Der Profilhash bindet auch lokale Regeln ein. Der Dateihash einer eingerückten JSON-Datei unterscheidet sich vom kanonischen Hash. Später ausschließlich zuvor festgeschriebene Regeln mit separatem Auswerter und überprüften Hashes messen. Jede nachträgliche Optimierung anhand der Validierung verbraucht diesen Bestand und erfordert eine neue unabhängige Validierung.
