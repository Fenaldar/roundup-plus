# Markendomains für den Offline-Vergleich

Stand 22.12.2026 · [Einzelbelege als CSV](brand-domain-research.csv) · [Versuchsplan](phase-2.4.4b.md)

**Die 29 Marken sind Prüfkandidaten.** Die neun bisherigen Namen stehen zuerst. Die Auswahl ist international, aber keine vollständige Liste aller Landesgesellschaften, Versandwege oder Regionalinstitute. Der Name je Abschnitt ist die Bezeichnung für den Vergleich. Die Varianten sind Vorschläge für Anzeigenamen, keine Aussage über eingetragene Firmennamen. Volksbank und Raiffeisenbank bilden hier eine gemeinsame Testregel. Der Markenverbund hat keine nachgewiesene gemeinsame Absenderliste.

## Wie die Belege zu lesen sind

Für jede Domain enthält die CSV die geprüfte Region oder Funktion, Datum, Status, URL und den Grund für die Auswahl. Quellen sind öffentliche Herstellerangaben, Hilfetexte und ergänzende Warnungen. Teilweise waren nur indexierte Passagen verfügbar, insbesondere bei Amazon Seller Central. Die Links führen zum Nachweis, auch wenn der Webhost vom diskutierten Mailhost abweicht. Vor einer späteren Freigabe den Geltungsbereich erneut prüfen.

| Status | Anzahl | Bedeutung für den Versuch |
| --- | ---: | --- |
| bestätigt | 52 | Anbieter nennt Versand, Absender oder konkrete Benachrichtigungsadressen. Nur der genaue Host ist im Beispiel enthalten. |
| bestätigt, zurückgestellt | 31 | Versand für einen bestimmten Zweck belegt. Partner, geteilte Systeme, ältere oder besondere Kampagnen bleiben außen vor. |
| unbestätigt, Sekundärhinweis | 7 | Es gibt eine Zuordnung durch Dritte. Ein hinreichender öffentlicher Primärbeleg fehlt. Zwei isolierte Ausnahmen siehe unten. |
| unbestätigt | 30 | Zum Beispiel Website, Supporteingang, Meldestelle oder historischer Host. Keine Ausnahme. |

„Bestätigt“ beschreibt nur den dokumentierten Anwendungsfall zum Quellenstand. Die Zuordnung prüft weder eine konkrete E-Mail noch die Echtheit des From-Felds. Auch eine gefälschte Nachricht mit passendem From kann die Markenprüfung passieren. Ein fehlender Beleg ist kein Betrugsnachweis. Ein Beispiel für einen legitimen Versand ist keine Zusage, dass jeder Nutzer desselben Hosts für die Marke handeln darf. Die bestehende Regel kann weder ein einzelnes Postfach noch einen bestimmten Geschäftszweck erzwingen.

## Abgrenzungen

- Die [DKB](https://www.dkb.de/fragen-antworten/wie-erkenne-ich-ob-eine-e-mail-von-der-dkb-stammt) beschreibt Erkennungsmerkmale und eine Meldestelle. Das genügt nicht für eine allgemeine Hostfreigabe. Für ING ist die Watchlist separat belegt.
- [Amazon Spanien](https://www.aboutamazon.es/noticias/noticias-de-la-compania/alexa-para-compras-identificar-potenciales-estafas) bietet eine Verifikation an. Für die Auswahl zählt die Absenderliste von Seller Central. Deren Aussage bezieht sich auf Verkäuferpost. Die Regel kann diesen Umfang technisch nicht eingrenzen.
- [easybank](https://www.easybank.de/easybank-de/ueber-uns/newsroom/bawag-group-lanciert-easybank-in-deutschland) beschreibt den Wechsel des deutschen Verbrauchergeschäfts im Februar 2026. Britische Barclays-Kommunikation wird separat bewertet. Keine wechselseitige Freigabe.
- Hinweise zu Betrugsmaschen erläutern den Kontext. Einige Quellen beschreiben allgemeine Branchenrisiken oder andere Kanäle. Daraus entstehen keine neuen Filterregeln. Reine Links, Weiterleitungen, Return-Path, DKIM-Domain oder Adressen für eingehende Meldungen sind keine eigenständigen From-Belege.

## Belegarten

Die Tabelle behandelt nur öffentlich dokumentierte Versandhinweise und synthetische Testannahmen. Absender-, Antwort- und Transportrollen müssen unabhängig bewertet werden.

**54 exakte Testhosts** bestehen aus 52 öffentlich gestützten Vorschlägen und zwei ausdrücklich unbestätigten Hypothesen für synthetische Testfälle. Die Sekundärhinweise zu volkswagenbank.de und dkb.de reichen für eine Simulation der Hostprüfung, aber nicht für eine produktive Freigabe. Die [öffentliche Liste von Trade Republic](https://traderepublic.com/en-be/support) nennt Haupt- und News-Domain.

Für 2.4.4b ist proposed_host die Prüfauswahl. Die Spalten catalog_244a und host_244a halten ausschließlich den früheren synthetischen Teststand fest. Die frühere DSA-Korrespondenzangabe bei ALL-INKL wird jetzt vorsichtiger bewertet. Sie sagt zu wenig über das tatsächliche From der Servicepost aus. Die CSV enthält 120 öffentlich recherchierte Hosts.

## Nachprüfung und Grenzen

- **Volkswagen Bank.** Der [Kundenkontakt](https://www.volkswagenbank.de/kontakt-informationen.html) belegt eine erreichbare Bankadresse. Ein [Erfahrungsbericht](https://www.kritische-anleger.de/volkswagen-bank/plus-konto-topzins/dauer-der-eroeffnung-des-vw-bank-plus-konto-top-zins/) nennt eine automatische Antwort. Ein öffentlicher Primärbeleg für die Absenderadresse des Online-Postfachs fehlt. Das [Impressum](https://www.vwfs.de/metaseiten/impressum.html) ordnet der Dachmarke auch Leasing und Versicherungen zu. Die beiden Financial-Services-Namen sind daher Testvarianten mit breiterem Geltungsbereich. Über eine separate Regel ist vor Aktivierung zu entscheiden. VW allein bleibt ausgeschlossen.
- **DKB und ING.** Ein [Bericht über vorgetäuschte DKB-Post](https://borncity.com/blog/2024/10/12/achtung-phishing-mails-von-der-dkb-adresse-emails-dkb-de/) liefert keinen Versandnachweis. [Biallo](https://www.biallo.de/anbieter/ing/e-mail/) beschreibt früheren ING-Versand über info.ing.de. Eine dauerhafte Versandregel ergibt sich daraus nicht.
- **ADAC, PayPal und SumUp.** Kartenversand und Studienpost sind zweckgebunden. Der frühere Debitoor-Rechnungsweg reicht für eine heutige SumUp-Regel nicht. Die jeweiligen Haupt- und Landesdomains sind unten einzeln bewertet.
- **Regionale Institute.** Den Nachweis aus Traunstein nicht auf die [Hamburger Sparkasse](https://www.haspa.de/de/home/services-und-hilfe/die-top-links/ihr-kontakt-zu-uns.html) übertragen. Die [VR-Warnung](https://www.vr.de/privatkunden/themenwelten/finanzen/sicherheit/phishing-warnungen.html) und das [Schweizer Raiffeisen-Beispiel](https://www.raiffeisen.ch/content/dam/www/rch/pdf/raiffeisen-gruppe/secure-webmail/de/anleitung-secure-webmail.pdf#page=6) ergeben keine verbundweite Freigabe. Bei der [BZSt-Poststelle](https://online.portal.bzst.de/Webs/KTST/DE/Service/Impressum/impressum_node.html) bleibt die Richtung des ausgehenden Versands offen.
- **Region und Zweck.** Spanien und Deutschland bei Openbank getrennt betrachten. Keine Ableitung von deutschen Barclaycard-Produkten auf britische Barclays-Post. Für Lidl, Mercedes-Benz und AVIS sind lokale Kontakt-, Händler- oder Recruitingadressen keine allgemeine Berechtigung. Die [EDEKA-Anleitung](https://fragebogen.intern.edeka.de/download/file/Anwenderdokumentation.pdf?CID=CSF-846248EA-4779-4E0A-9696-A8408850D018#page=4) belegt ältere Lieferantenpost. [NinjaTrader](https://ninjatrader.com/careers/) nennt vier Recruiting-Domains. [Doctolib Frankreich](https://www.doctolib.fr/sante/tentatives-frauduleuses-phishing/) belegt neben Terminen drei Informations- und Marketinghosts. Diese drei Belege nicht auf deutsche Termine übertragen.

## Marken und Quellen

### ADAC

- Aliasvorschläge · Allgemeiner Deutscher Automobil-Club
- Öffentlich belegt, exakt vorgeschlagen · [adac-kreditkarte.de](https://www.adac.de/produkte/finanzdienstleistungen/kreditkarte/phishing/)
- Versand belegt, zurückgestellt · [solarisgroup.com](https://www.adac.de/produkte/finanzdienstleistungen/kreditkarte/phishing/), [mailing.solarisgroup.com](https://www.adac.de/produkte/finanzdienstleistungen/kreditkarte/phishing/), [info.solarisgroup.com](https://www.adac.de/produkte/finanzdienstleistungen/kreditkarte/phishing/)
- Öffentlich unbestätigt · [adac.de](https://www.browserdoktor.de/magazin/phishing-adac-notfallset-20260520/)
- [Betrugsmuster oder Risikohinweis](https://www.adac.de/der-adac/verein/corporate-news/trickbetrueger-adac/) · Gefälschte Umfragen mit Geschenk, kopierte Newsletter und Fahrzeugangebote
- Fehlalarmrisiko · Vereinsberichte und Pannenhilfe durch Partner.

### DHL

- Aliasvorschläge · DHL Express
- Öffentlich belegt, exakt vorgeschlagen · [dhl.de](https://www.dhl.com/us-en/home/footer/fraud-awareness.html), [dhl.fr](https://www.dhl.com/us-en/home/footer/fraud-awareness.html), [dhl.ae](https://www.dhl.com/us-en/home/footer/fraud-awareness.html), [dhl.com](https://www.dhl.com/us-en/home/footer/fraud-awareness.html), [del.dhl.com](https://www.dhl.com/us-en/home/footer/fraud-awareness.html), [express.dhl.com](https://www.dhl.com/us-en/home/footer/fraud-awareness.html), [dpdhl.com](https://www.dhl.com/us-en/home/footer/fraud-awareness.html), [dhl-news.com](https://www.dhl.com/us-en/home/footer/fraud-awareness.html)
- Versand belegt, zurückgestellt · —
- Öffentlich unbestätigt · —
- [Betrugsmuster oder Risikohinweis](https://www.dhl.de/sicherheitshinweise) · Falsche Sendungsnummer mit Link
- Fehlalarmrisiko · Händler nennen den Paketdienst.

### PayPal

- Aliasvorschläge · PayPal Europe
- Öffentlich belegt, exakt vorgeschlagen · [paypal.com](https://history.paypal.com/ad/cshelp/article/how-do-i-spot-a-fake-fraudulent-or-phishing-paypal-email-or-website---help164), [mail.paypal.com](https://payments-reports-migration.payflow.edge.paypal.com/us/cshelp/article/does-paypal-ask-its-customers-to-participate-in-surveys-and-research-studies%E2%80%AF--help334), [emails.paypal.com](https://payments-reports-migration.payflow.edge.paypal.com/us/cshelp/article/does-paypal-ask-its-customers-to-participate-in-surveys-and-research-studies%E2%80%AF--help334), [fastlane-mail.paypal.com](https://fastlane.paypal.com/fastlane/us/terms)
- Versand belegt, zurückgestellt · [paypal-experience.com](https://payments-reports-migration.payflow.edge.paypal.com/us/cshelp/article/does-paypal-ask-its-customers-to-participate-in-surveys-and-research-studies%E2%80%AF--help334), [paypal-brandsfeedback.com](https://payments-reports-migration.payflow.edge.paypal.com/us/cshelp/article/does-paypal-ask-its-customers-to-participate-in-surveys-and-research-studies%E2%80%AF--help334), [paypal-dscoutemail.com](https://payments-reports-migration.payflow.edge.paypal.com/us/cshelp/article/does-paypal-ask-its-customers-to-participate-in-surveys-and-research-studies%E2%80%AF--help334)
- Öffentlich unbestätigt · [paypal.de](https://www-cloudflare.paypal.com/de/security/report-suspicious-messages)
- [Betrugsmuster oder Risikohinweis](https://www.paypal.com/us/cshelp/article/how-do-i-spot-a-fake-fraudulent-or-phishing-paypal-email-or-website-help164) · Falsche Zahlungsaufforderung oder Anhang
- Fehlalarmrisiko · Händler nennen Zahlungsweg.

### Amazon

- Aliasvorschläge · Amazon Pay
- Öffentlich belegt, exakt vorgeschlagen · [amazon.de](https://sellercentral.amazon.es/help/hub/reference/external/G32261?locale=de_de), [amazon.es](https://sellercentral.amazon.es/help/hub/reference/external/G32261?locale=de_de), [amazon.com](https://sellercentral.amazon.es/help/hub/reference/external/G32261?locale=de_de), [amazon.co.uk](https://sellercentral.amazon.es/help/hub/reference/external/G32261?locale=de_de), [amazon.fr](https://sellercentral.amazon.es/help/hub/reference/external/G32261?locale=de_de), [amazon.it](https://sellercentral.amazon.es/help/hub/reference/external/G32261?locale=de_de), [amazon.lu](https://sellercentral.amazon.es/help/hub/reference/external/G32261?locale=de_de), [amazon.com.au](https://sellercentral.amazon.es/help/hub/reference/external/G32261?locale=de_de), [amazon.ae](https://sellercentral.amazon.es/help/hub/reference/external/G32261?locale=de_de), [amazon.sa](https://sellercentral.amazon.es/help/hub/reference/external/G32261?locale=de_de), [amazon.com.tr](https://sellercentral.amazon.es/help/hub/reference/external/G32261?locale=de_de)
- Versand belegt, zurückgestellt · [sell.amazon.com.au](https://sellercentral.amazon.es/help/hub/reference/external/G32261?locale=de_de), [sell.amazon.com](https://sellercentral.amazon.es/help/hub/reference/external/G32261?locale=de_de), [gs.amazon.cn](https://sellercentral.amazon.es/help/hub/reference/external/G32261?locale=de_de), [sell.amazon.ca](https://sellercentral.amazon.es/help/hub/reference/external/G32261?locale=de_de), [vender.amazon.com.mx](https://sellercentral.amazon.es/help/hub/reference/external/G32261?locale=de_de), [venda.amazon.com.br](https://sellercentral.amazon.es/help/hub/reference/external/G32261?locale=de_de), [sell.amazon.co.uk](https://sellercentral.amazon.es/help/hub/reference/external/G32261?locale=de_de), [sell.amazon.sg](https://sellercentral.amazon.es/help/hub/reference/external/G32261?locale=de_de), [satis.amazon.com.tr](https://sellercentral.amazon.es/help/hub/reference/external/G32261?locale=de_de), [amazonsellerservices.com](https://sellercentral.amazon.es/help/hub/reference/external/G32261?locale=de_de)
- Öffentlich unbestätigt · —
- [Betrugsmuster oder Risikohinweis](https://sellercentral.amazon.es/help/hub/reference/external/G32261?locale=de_de) · Gefälschte Verkäuferanmeldung und Abfrage von Kontodaten
- Fehlalarmrisiko · Marketplace-Händler und geografischer Begriff.

### DKB

- Aliasvorschläge · Deutsche Kreditbank
- Öffentlich belegt, exakt vorgeschlagen · —
- Versand belegt, zurückgestellt · —
- Öffentlich unbestätigt · [dkb.de](https://thomas-feil.de/dkb-phishing/), [emails.dkb.de](https://thomas-feil.de/dkb-phishing/)
- [Betrugsmuster oder Risikohinweis](https://thomas-feil.de/dkb-phishing/) · Falscher Bankabsender und Zugangsdatenabfrage
- Fehlalarmrisiko · Initialen und Partnerkarten.

### Trade Republic

- Aliasvorschläge · TradeRepublic
- Öffentlich belegt, exakt vorgeschlagen · [traderepublic.com](https://traderepublic.com/en-be/support), [news.traderepublic.com](https://traderepublic.com/en-be/support)
- Versand belegt, zurückgestellt · —
- Öffentlich unbestätigt · —
- [Betrugsmuster oder Risikohinweis](https://traderepublic.com/en-be/support) · Nachgebaute Anmeldeseite
- Fehlalarmrisiko · Finanzberichte und Vergleichsportale.

### Consorsbank

- Aliasvorschläge · Consors Bank
- Öffentlich belegt, exakt vorgeschlagen · [consorsbank.de](https://www.consorsbank.de/web/Wissen/FinanzCoach/Sicherheit/Phishing)
- Versand belegt, zurückgestellt · —
- Öffentlich unbestätigt · —
- [Betrugsmuster oder Risikohinweis](https://www.consorsbank.de/web/Wissen/FinanzCoach/Sicherheit/Phishing) · Tippfehler im Absender
- Fehlalarmrisiko · Consors allein kann andere Dienste meinen.

### Sparkasse

- Aliasvorschläge · Sparkassen-Finanzgruppe
- Öffentlich belegt, exakt vorgeschlagen · [sparkasse.de](https://www.haspa.de/de/home/service/betrugsversuche.html), [spk-ts.de](https://www.spk-ts.de/de/home/aktionen/neue-bedingungen.html?n=true)
- Versand belegt, zurückgestellt · —
- Öffentlich unbestätigt · [haspa.de](https://www.haspa.de/de/home/services-und-hilfe/die-top-links/ihr-kontakt-zu-uns.html)
- [Betrugsmuster oder Risikohinweis](https://www.haspa.de/de/home/service/betrugsversuche.html) · Nachgeahmte Institutsdomain
- Fehlalarmrisiko · Viele eigenständige Institute, auch Sparkassen als Gattungsbegriff.

### ING

- Aliasvorschläge · ING-DiBa
- Öffentlich belegt, exakt vorgeschlagen · [watchlistmailings.de](https://www.ing.de/wertpapiere/watchlist-funktionen/)
- Versand belegt, zurückgestellt · [ing.com](https://careers.ing.com/en/job/singapore/associate-data-governance-expert/3121/46155027200), [myworkday.com](https://careers.ing.com/en/job/singapore/associate-data-governance-expert/3121/46155027200)
- Öffentlich unbestätigt · [ing.de](https://www.ing.de/hilfe/sicherheit/betrug/), [ing.es](https://www.ing.es/seguridad-internet/evitar-phishing), [info.ing.de](https://www.biallo.de/anbieter/ing/e-mail/)
- [Betrugsmuster oder Risikohinweis](https://www.ing.de/hilfe/sicherheit/sicheres-banking/) · Abgriff von Zugangsdaten über Login-Link
- Fehlalarmrisiko · Ing. als Titel, Initialen und mehrdeutige Wortgrenzen.

### SumUp

- Aliasvorschläge · SumUp Payments
- Öffentlich belegt, exakt vorgeschlagen · —
- Versand belegt, zurückgestellt · [sumup.com](https://debitoor.com/blog/debitoor-subscription-billing-email-sumup)
- Öffentlich unbestätigt · [sumup.co.uk](https://static.sumup.com/docs/Sales_Consultant_Guidelines.pdf#page=16)
- [Betrugsmuster oder Risikohinweis](https://help.sumup.com/en-GB/articles/5Z7FkMGkgOfJNQLzeFRmwO-recognise-phishing-attacks) · Angebliche Bestätigung von Kontodaten
- Fehlalarmrisiko · Englisches sum up ausschließen.

### ALL-INKL

- Aliasvorschläge · ALL-INKL.COM, ALL INKL.COM
- Öffentlich belegt, exakt vorgeschlagen · —
- Versand belegt, zurückgestellt · —
- Öffentlich unbestätigt · [all-inkl.com](https://all-inkl.com/info/impressum)
- [Betrugsmuster oder Risikohinweis](https://all-inkl.com/wichtig/anleitungen/verwaltung/administration/sicherheitshinweise/achtung-vor-phishingmails-und-phishingwebseiten_533.html) · Drohende Domainlöschung mit Zahlungslink
- Fehlalarmrisiko · All inkl. als Reiseangebot, KAS zu kurz.

### Volksbank

- Aliasvorschläge · Raiffeisenbank, Volksbanken Raiffeisenbanken, VR-Bank, VR Bank
- Öffentlich belegt, exakt vorgeschlagen · —
- Versand belegt, zurückgestellt · —
- Öffentlich unbestätigt · [raiffeisen.ch](https://www.raiffeisen.ch/content/dam/www/rch/pdf/raiffeisen-gruppe/secure-webmail/de/anleitung-secure-webmail.pdf#page=6), [vr.de](https://www.vr.de/privatkunden/themenwelten/finanzen/sicherheit/phishing-warnungen.html), [berliner-volksbank.de](https://www.berliner-volksbank.de/privatkunden/banking-apps/sicherheit/phishing-meldungen.html)
- [Betrugsmuster oder Risikohinweis](https://www.vr.de/privatkunden/themenwelten/finanzen/sicherheit/phishing-warnung-bestaetigung-mobilfunknummer.html) · Bestätigung der Mobilfunknummer
- Fehlalarmrisiko · VR steht auch für Virtual Reality, unabhängige Regionalbanken.

### ELSTER

- Aliasvorschläge · Mein ELSTER
- Öffentlich belegt, exakt vorgeschlagen · [elster.de](https://www.elster.de/elsterweb/helpGlobal?themaGlobal=help_registrierung)
- Versand belegt, zurückgestellt · —
- Öffentlich unbestätigt · —
- [Betrugsmuster oder Risikohinweis](https://www.verbraucherzentrale.de/wissen/digitale-welt/phishingradar/phishingradar-aktuelle-warnungen-6059) · Vorgebliche Steuererstattung
- Fehlalarmrisiko · Vogel, Fluss und Ortsname.

### Bundeszentralamt für Steuern

- Aliasvorschläge · BZSt, BZStOnline-Portal
- Öffentlich belegt, exakt vorgeschlagen · —
- Versand belegt, zurückgestellt · —
- Öffentlich unbestätigt · [bzst.bund.de](https://www.uni-weimar.de/en/university/structure/central-university-facilities/scc-it-service/it-security/aktuell/), [bzst.de](https://bzst.de/)
- [Betrugsmuster oder Risikohinweis](https://www.elster.de/bportal/infoseite/sicherheit_%28allgemein%29) · Angeblicher Bescheid im Anhang, Warnung im BOP
- Fehlalarmrisiko · Steuerberater zitieren Behörde, BOP zu kurz.

### N26

- Aliasvorschläge · N26 Bank
- Öffentlich belegt, exakt vorgeschlagen · [n26.com](https://support.n26.com/en-eu/security/account-protection/how-will-n26-contact-you), [email.n26.com](https://support.n26.com/en-eu/security/account-protection/how-will-n26-contact-you), [emails.n26.com](https://support.n26.com/en-eu/security/account-protection/how-will-n26-contact-you)
- Versand belegt, zurückgestellt · —
- Öffentlich unbestätigt · —
- [Betrugsmuster oder Risikohinweis](https://support.n26.com/en-eu/security/account-protection/how-will-n26-contact-you) · Falscher Support fordert persönliche Daten
- Fehlalarmrisiko · Liniennummer, Modellcode und Bankvergleiche.

### easybank

- Aliasvorschläge · easybank Deutschland
- Öffentlich belegt, exakt vorgeschlagen · [easybank.de](https://www.easybank.de/easybank-de/onlinesicherheit), [info.easybank.de](https://www.easybank.de/easybank-de/onlinesicherheit), [service.easybank.de](https://www.easybank.de/easybank-de/onlinesicherheit), [rueckzahlung.easybank.de](https://www.easybank.de/easybank-de/onlinesicherheit)
- Versand belegt, zurückgestellt · [bawaggroup.com](https://www.easybank.de/easybank-de/onlinesicherheit)
- Öffentlich unbestätigt · [easybank.at](https://www.easybank.at/easybank/sicherheitsinformationen/aktuelle-sicherheitswarnungen/warnung-zwei-faktor-authentifizierung)
- [Betrugsmuster oder Risikohinweis](https://www.easybank.de/easybank-de/onlinesicherheit) · Nachgeahmte Bankmail mit Zugangsdatenabfrage
- Fehlalarmrisiko · Österreich und deutsche Markenmigration getrennt prüfen.

### Openbank

- Aliasvorschläge · Open Bank S.A.
- Öffentlich belegt, exakt vorgeschlagen · —
- Versand belegt, zurückgestellt · —
- Öffentlich unbestätigt · [openbank.de](https://www.openbank.de/facts/), [openbank.es](https://www.openbank.es/assets/static/precontract/Regalo_Experiencias_2022.PDF#page=2)
- [Betrugsmuster oder Risikohinweis](https://www.openbank.de/banking-und-service/digital-banking/digitale-sicherheit/onlinesicherheit/) · Falsche Bankseite und Anruferidentität
- Fehlalarmrisiko · Open Banking ist eine Fachbezeichnung.

### Stripe

- Aliasvorschläge · Stripe Payments
- Öffentlich belegt, exakt vorgeschlagen · [stripe.com](https://support.stripe.com/questions/not-receiving-email-sent-from-stripe?locale=en-GB), [e.stripe.com](https://support.stripe.com/questions/verified-stripe-domains?locale=en-GB), [growth.stripe.com](https://support.stripe.com/questions/verified-stripe-domains?locale=en-GB)
- Versand belegt, zurückgestellt · —
- Öffentlich unbestätigt · [stripe.events](https://support.stripe.com/questions/verified-stripe-domains?locale=en-GB), [info-link.stripe.com](https://support.stripe.com/questions/verified-stripe-domains?locale=en-GB), [go.stripe.global](https://support.stripe.com/questions/verified-stripe-domains?locale=en-GB)
- [Betrugsmuster oder Risikohinweis](https://support.stripe.com/questions/verified-stripe-domains?locale=en-GB) · Nachgeahmte Domain mit Buchstabendreher
- Fehlalarmrisiko · Englisches Wort für Streifen, Händlerbelege.

### Finom

- Aliasvorschläge · Finom Payments
- Öffentlich belegt, exakt vorgeschlagen · [finom.co](https://help.finom.co/de/articles/8601719-wie-finom-mit-ihnen-kommuniziert), [update.finom.co](https://help.finom.co/de/articles/8601719-wie-finom-mit-ihnen-kommuniziert), [alerts.finom.co](https://help.finom.co/de/articles/8601719-wie-finom-mit-ihnen-kommuniziert), [events.finom.co](https://help.finom.co/de/articles/8601719-wie-finom-mit-ihnen-kommuniziert), [legal.finom.co](https://help.finom.co/de/articles/8601719-wie-finom-mit-ihnen-kommuniziert), [product.finom.co](https://help.finom.co/de/articles/8601719-wie-finom-mit-ihnen-kommuniziert), [finom.money](https://help.finom.co/de/articles/8601719-wie-finom-mit-ihnen-kommuniziert), [finom.me](https://help.finom.co/de/articles/8601719-wie-finom-mit-ihnen-kommuniziert)
- Versand belegt, zurückgestellt · —
- Öffentlich unbestätigt · —
- [Betrugsmuster oder Risikohinweis](https://help.finom.co/de/articles/8601719-wie-finom-mit-ihnen-kommuniziert) · Angeblicher Sicherheitsdienst mit Rückrufnummer
- Fehlalarmrisiko · Ungarisches Adjektiv und fremde Firmennamen.

### myPOS

- Aliasvorschläge · myPOS Europe
- Öffentlich belegt, exakt vorgeschlagen · [mypos.com](https://www.mypos.com/en-gb/fraud-prevention)
- Versand belegt, zurückgestellt · —
- Öffentlich unbestätigt · [mypos.eu](https://merchant.mypos.com/en-gb/legal_docs/download/data%3AW251bGwsbnVsbCwiR1RDMDkyMDEiLG51bGwsbnVsbCwiIixbIlcyNTFiR3dzSWpBd01UQXhNVWRDVURBeUlpd2lJaXh1ZFd4c1hRPT0iXSwiZXJ6WHFKZkl2K1M5aHA2b3M3R3J4TG15dzRhdXVjeTZ1TmFwc3NPR3Jybk11cmpXcWJISmxxMjcxSkN6eHNMYnVaR3R2OE9TdHRLNnNjT0hucitydTZmWXV0UENsdz09Il0%3D#page=23)
- [Betrugsmuster oder Risikohinweis](https://www.mypos.com/en-gb/fraud-prevention) · Angeblich gesperrtes Händlerkonto
- Fehlalarmrisiko · My POS als allgemeine Kassensystembezeichnung.

### Doctolib

- Aliasvorschläge · Doctolib Patient
- Öffentlich belegt, exakt vorgeschlagen · [doctolib.fr](https://www.doctolib.fr/sante/tentatives-frauduleuses-phishing/)
- Versand belegt, zurückgestellt · [email.doctolib.com](https://www.doctolib.fr/sante/tentatives-frauduleuses-phishing/), [infos.doctolib.com](https://www.doctolib.fr/sante/tentatives-frauduleuses-phishing/), [news.doctolib.com](https://www.doctolib.fr/sante/tentatives-frauduleuses-phishing/)
- Öffentlich unbestätigt · [doctolib.de](https://www.gmx.net/magazine/ratgeber/finanzen-verbraucher/betrueger-whatsapp-nutzer-abgesehen-42461636)
- [Betrugsmuster oder Risikohinweis](https://www.doctolib.fr/sante/tentatives-frauduleuses-phishing/) · Nachgeahmte Terminnachricht oder SMS
- Fehlalarmrisiko · Praxen verschicken eigene Terminhinweise.

### EDEKA

- Aliasvorschläge · EDEKA App
- Öffentlich belegt, exakt vorgeschlagen · —
- Versand belegt, zurückgestellt · [edeka.de](https://fragebogen.intern.edeka.de/download/file/Anwenderdokumentation.pdf?CID=CSF-846248EA-4779-4E0A-9696-A8408850D018#page=4)
- Öffentlich unbestätigt · —
- [Betrugsmuster oder Risikohinweis](https://correctiv.org/faktencheck/2023/04/26/gefaelschtes-edeka-gewinnspiel-supermarktkette-verlost-keine-500-euro-gutscheine/) · Gutschein-Köder in sozialen Netzwerken
- Fehlalarmrisiko · Selbstständige Märkte und Regionalgesellschaften.

### Lidl

- Aliasvorschläge · Lidl Plus
- Öffentlich belegt, exakt vorgeschlagen · —
- Versand belegt, zurückgestellt · —
- Öffentlich unbestätigt · [lidl.de](https://borncity.com/news/lidl-warnt-vor-gefaelschter-heissluftfritteusen-umfrage/), [lidl-shop.de](https://www.lidl.de/c/impressum/s10005238)
- [Betrugsmuster oder Risikohinweis](https://www.mimikama.org/gefaelschte-lidl-mail-lebensmittelbox/) · Angeblich kostenlose Lebensmittelbox
- Fehlalarmrisiko · Nachname, Filialen und Hinweise Dritter.

### Mercedes-Benz

- Aliasvorschläge · Mercedes Benz, Mercedes-Benz Financial Services
- Öffentlich belegt, exakt vorgeschlagen · —
- Versand belegt, zurückgestellt · —
- Öffentlich unbestätigt · [cac.mercedes-benz.com](https://www.mercedes-benz.de/passengercars/services/mercedes-me-id.html), [mercedes-benz.com](https://www.mercedes-benz.co.uk/passengercars/finance/faqs.html)
- [Betrugsmuster oder Risikohinweis](https://www.mercedes-benz.de/passengercars/services/warning-scam.html) · Falsche Fahrzeugkataloge per Mail
- Fehlalarmrisiko · Vertragshändler, Vereine und Modellbezeichnungen.

### AVIS

- Aliasvorschläge · Avis Rent a Car, Avis Preferred
- Öffentlich belegt, exakt vorgeschlagen · —
- Versand belegt, zurückgestellt · [avisbudget.com](https://www.avisbudgetgroup.jobs/recruitment-fraud-alert), [abg.com](https://www.avisbudgetgroup.jobs/recruitment-fraud-alert), [zipcar.com](https://www.avisbudgetgroup.jobs/recruitment-fraud-alert)
- Öffentlich unbestätigt · [avis.com](https://www.avis.com/en/customer-service/faqs/usa/ai-faqs), [avis.de](https://faq.avis.de/?question=ich-habe-einen-fehler-auf-der-webseite-gefunden-wie-kann-ich-bescheid-geben)
- [Betrugsmuster oder Risikohinweis](https://www.avisbudgetgroup.jobs/recruitment-fraud-alert) · Vorgetäuschte Stellenangebote mit Abfrage sensibler Daten
- Fehlalarmrisiko · Französisch avis bedeutet Mitteilung oder Meinung, deutsch Zahlungsavis.

### Ayvens

- Aliasvorschläge · Ayvens Carmarket
- Öffentlich belegt, exakt vorgeschlagen · [ayvens.com](https://www.ayvens.com/bg-bg/uslugi/aktualizacia-email-domein-ayvens/)
- Versand belegt, zurückgestellt · —
- Öffentlich unbestätigt · [aldautomotive.com](https://www.ayvens.com/de-ch/wir-werden-ayvens-faq/)
- [Betrugsmuster oder Risikohinweis](https://www.ayvens.com/it-it/blog/conducenti/truffe-acquisto-auto-usate/) · Gebrauchtwagenbetrug als Branchenrisiko, keine konkrete Mailserie belegt
- Fehlalarmrisiko · Frühere Marken ALD Automotive und LeasePlan getrennt prüfen.

### NinjaTrader

- Aliasvorschläge · NinjaTrader Brokerage, Ninja Trader
- Öffentlich belegt, exakt vorgeschlagen · —
- Versand belegt, zurückgestellt · [ninjatrader.com](https://ninjatrader.com/careers/), [payward.com](https://ninjatrader.com/careers/), [kraken.com](https://ninjatrader.com/careers/), [ashbyhq.com](https://ninjatrader.com/careers/)
- Öffentlich unbestätigt · —
- [Betrugsmuster oder Risikohinweis](https://ninjatrader.com/futures/blogs/how-to-stay-safe-online-avoiding-financial-scams/) · Nachgeahmte Trading-Plattformen als Branchenrisiko
- Fehlalarmrisiko · Community, Drittanbieter und Foren.

### Barclays

- Aliasvorschläge · Barclays Bank, Barclays Consumer Bank Europe
- Öffentlich belegt, exakt vorgeschlagen · —
- Versand belegt, zurückgestellt · —
- Öffentlich unbestätigt · [barclays.com](https://www.barclays.co.uk/help/security-fraud/email-from-barclays/), [barclays.co.uk](https://www.barclaycard.co.uk/personal/customer/avoid-scams), [emails.barclays.co.uk](https://cloud.emails.barclays.co.uk/barclays/)
- [Betrugsmuster oder Risikohinweis](https://www.barclays.co.uk/help/security-fraud/email-from-barclays/) · Angebliche Kontoverifizierung per Mail
- Fehlalarmrisiko · Barclaycard und Wechsel zu easybank nicht pauschal gleichsetzen.

### Volkswagen Bank

- Aliasvorschläge · VW Bank, Volkswagen Financial Services, VW Financial Services
- Öffentlich belegt, exakt vorgeschlagen · —
- Versand belegt, zurückgestellt · —
- Öffentlich unbestätigt · [volkswagenbank.de](https://www.volkswagenbank.de/kontakt-informationen.html), [vwbank.de](https://find-and-update.company-information.service.gov.uk/company/FC025551/filing-history/MTE5MDI2OTA5YWRpcXprY3g/document#page=65), [vwfs.de](https://www.vwfs.de/metaseiten/impressum.html), [vwfs.com](https://www.vwfs.com/en/metaseiten/impressum.html)
- [Betrugsmuster oder Risikohinweis](https://www.volkswagenbank.de/wissen-anleitungen/online-banking/sicherheit.html) · Nachgeahmter Postfachhinweis als synthetisches Szenario, keine konkrete Kampagne behauptet
- Fehlalarmrisiko · VW allein bezeichnet auch Fahrzeuge, Händler oder Vereine.
