# Multischool

Eén Laravel-codebase, één gedeelde MariaDB-databank. Scholen.id is de tenant-identiteit. Bestaande schoolid/school_id behouden. Een school-ID uit de browser is nooit autorisatie.

## Fase 1
SchoolContext per request, serverbeheerde hostmapping, OAuth-state en sessie gebonden aan school. Secundaire schoolhost geeft altijd 503 totdat de volledige audit is afgerond. Geen tweede schoolgegevens importeren in productie. Nieuwe rolrechtentabel voorbereid, school 1 behoudt voorlopig de legacy-matrix.

## Volgende fasen
1. Schema-audit: repository bevat niet alle oorspronkelijke migraties. Inventariseer tabelstructuren, indexen, relaties op een geïsoleerde testdatabank. Voeg school-ID toe aan alle ongescopete hoofdtabellen, backfill alleen bewezen school 1-records. Onzekere records apart beoordelen.
2. Schoolgebonden Smartschool OAuth/SOAP-configuratie, platformbeheer, schoolbeheerders, modulekeuze en branding.
3. Schoolscoping van elke lees-, schrijf-, zoek-, export-, bulk- en downloadactie in personeel, leerlingen, klassen, LVS, bibliotheek, EMA, instellingen, rechten en logs.
4. Scheduler/queue: expliciete schoolcontext, locks, caches, verzendhistorie, bestanden en back-ups per school. Externe verzending standaard uit voor nieuwe scholen.
5. Tests met twee fictieve scholen, identieke usernames, ISBN's, klasnamen en EMA-reeksen. Test beide richtingen, ID-manipulatie, sessie, preview, bestanden, exports, achtergrondtaken en rechten. Fake Smartschool/mail. Pas na bewijs van gegevensscheiding en regressietests de secundaire schoolblokkering verwijderen.

Productie blijft op main. Geen migraties uitvoeren op productie. Lokale tests uitsluitend op een geïsoleerde omgeving.

## Uitbreiding fase 1
EMA-aanvragen, nummerreeksen, settings, vakgroepen, personeelsfuncties, centrale autorisatie en personeelsbeheer gebruiken de schoolcontext. Previewtargets zijn schoolgebonden. Platformbeheer heeft een read-only scholenlijst (expliciete lokale ICT-ID via PORTAL_PLATFORM_ADMIN_IDS). Branding voor de huidige instantie is configureerbaar. Volledige schoolregistratie, per-school OAuth/SOAP, modulebeheer, auditlogisolatie en de rest van de moduleaudit zijn nog niet klaar.

`php artisan portal:school-schema` geeft alleen MariaDB/MySQL-metadata (kolommen, indexen, relaties), geen persoonsgegevens, tabelrijen, wachtwoorden of configuratie-inhoud. Uitvoeren op een geïsoleerde kopie met alleen benodigde leesrechten; schema controleren voor delen. Gebruik deze inventaris als basis voor de nog ontbrekende migraties. `php artisan test --filter=SchoolContextTest` voor de toegevoegde unittests, daarna regressietests. Geen nieuwe school activeren of migreren zolang de gate aanwezig is.

## Schoolconfiguratie
Nieuwe `school_portal_settings` en `school_portal_audit`: afzonderlijke schoolidentiteit, host, gewenste modules, Smartschool OAuth/SOAP-configuratie; geheimen versleuteld met Laravel Crypt, niet getoond of geflasht naar formulieren. Instellen van bestaande schoolrecords >1 via Platformbeheer; school 1 behoudt de bestaande configuratie. Schoolregistratie in de legacy `scholen`-tabel vereist schema-audit. Geen netwerkverificatie of externe verzending uitgevoerd. Secundaire schoolhosts en externe schrijfacties blijven geblokkeerd. Controleer het echte WSDL-pad van de nieuwe school voordat de koppeling wordt vrijgegeven.

## Bibliotheek: eerste schema- en querybasis
Nieuwe `SchoolData`-helper met expliciete schoolfilters en school-ID bij inserts, plus schoolscope op LibraryBook/LibraryCopy. Migratie 2026_12_08_020000 bereidt eigendom, samengestelde ISBN/barcode-indexen en schoolgebonden primaire sleutels voor. Vereist een geïsoleerde MariaDB-testkopie en expliciete bevestiging `PORTAL_LEGACY_LIBRARY_SCHOOL_VERIFIED=true`; stopt bij onbevestigde ontleners, ontbrekende tabellen, verweesde relaties of onverwachte sleutels. De aanpassing is niet op productie uitgevoerd. Verwijder de overgangsdefault school_id=1 pas nadat alle schrijfacties en jobs zijn aangepast. Bibliotheekcontrollers en achtergrondtaken moeten de helper nog consequent gebruiken; de secundaire-schoolgate blijft verplicht.

Bibliotheekcontrollers, persoonlijke bibliotheek, catalogus/voorraadexport, dashboards, catalogushistoriek, instellingen, reserveringen, herinneringsqueries en ISBN-importjob gebruiken de schoolgebonden queryhelper. De importjob draagt het school-ID expliciet; secundaire imports en verzending blijven geblokkeerd tot vrijgave. Legacy school 1 kan de oude tabellen nog gebruiken wanneer tenancy uit staat. Controleer alle querypaden, samengestelde relaties en achtergrondscheduler met twee scholen; de runtime- en datamigratietests zijn nog niet uitgevoerd.

LVS: voorbereid eigendom van meldingen, meldingscategorieën/soorten, opvolgregels en -historiek, kalenderafsluitingen en rechtenaudit. Migratie 2026_12_08_030000 vereist afzonderlijke expliciete eigendomsbevestiging `PORTAL_LEGACY_LVS_SCHOOL_VERIFIED=true`; stopt bij meldingen van andere scholen, ontbrekende relaties en onverwachte globale unieke taxonomiesleutels. De echte legacy-schemainventaris en eventueel een specifieke dataconversie blijven vereist. De schoolscope op Eloquent-meldingen en taxonomie is toegevoegd; geen migraties uitgevoerd.

Schoolkalender, rechtenaudit, meldingscategorieën, -soorten, opvolgregels en LVS-rapportage zijn aangesloten op SchoolData. Modulekeuze wordt ook gecontroleerd bij centrale personeels- en leerlingrechten. De legacy-school blijft alle bestaande module-instellingen gebruiken; aanvullende schoolhosts blijven geblokkeerd. Route-voor-route controle blijft nodig voordat modulekeuze volledig kan worden gegarandeerd.

## Eerste isolatietests
`php artisan test --filter=SchoolDataIsolationTest` gebruikt uitsluitend een eigen SQLite-databank in het geheugen. Fictieve school-ID's 1 en 2 testen dubbele ISBN/barcodes, Eloquent-relaties, queryfilters, validatie, instellingen, geweigerde writes, onbekende hosts, de vrijgavegate en sessie-isolatie. De test is toegevoegd maar nog niet uitgevoerd. Dit is geen vervanging voor MariaDB-migratie- en integratietests van alle routes, exports, achtergrondtaken en koppelingen. Geen productie- of leerlinggegevens gebruiken.

## Audit- en taakisolatie
Nieuwe auditregistraties voor verzonden items en geplande taken bevatten het actieve school-ID. Historische rijen zonder aantoonbaar school-ID blijven NULL; alleen het bestaande portaal zonder tenancy toont de ongescopeerde oude historiek. Login/beheerslogs worden per school opgeslagen. Ruwe serverlogs, algemene back-ups en systeemprestaties zijn bij tenancy uitsluitend zichtbaar voor expliciete platformbeheerders. `monitor:scheduled --schoolid=1 <taak>` bindt expliciet schoolcontext; andere scholen blijven geblokkeerd. Geen migratie uitgevoerd.

## Smartschool-synchronisaties
Groepen, minimumaantallen, klascodes, leerlingmaildomein en technische accounts voor bijkomende scholen staan in `school_sync_settings` en zijn via Platformbeheer instelbaar. Legacy school 1 behoudt zijn bestaande waarden. Personeelsmatching gebeurt uitsluitend binnen het gekozen school-ID, dubbele identiteiten stoppen de sync, onbewezen NULL-schoolrecords worden niet geadopteerd. Leerlingensync van nieuwe scholen vereist een gecontroleerde lijst klascodes die volledig en uniek in de respons voorkomt. Wachtrijpayloads dragen school-ID en claimen uitsluitend een bijbehorende run. Dezelfde vrijgavegate geldt bij directe CLI-syncs. Nog geen echte sync uitgevoerd; globale unieke legacy-indexen op gebruikersnamen/klascodes en werkelijke responsstructuur moeten nog in een geïsoleerde omgeving gecontroleerd worden.

## Achtergrondtaken
Alle zeven gemonitorde taken en de EMA-outbox accepteren expliciet `--schoolid`. De context wordt gebonden vóór opvraging, het school-ID wordt doorgegeven aan de onderliggende commandos en EMA-locks en wachtrijqueries zijn schoolgebonden. De EMA-links worden opgebouwd vanaf de vertrouwde schoolhost/APP_URL. Verjaardagen, 18-jarigen en secretariaatsherinneringen selecteren enkel de huidige school; de gewone 18-jarigenpreview opent geen SOAP-verbinding. School 2 blijft op alle echte commandopaden geblokkeerd. Geen berichten of synchronisaties uitgevoerd.

## Verdere voorbereidingen (7 december 2026)

- Schoolgebonden Smartschool synchronisatieconfiguratie, school-ID in wachtrijopdrachten en geplande taken.
- Audit- en verzendhistorie gescheiden; globale serverlogs en back-ups blijven platformbeheer. Oude auditregels zonder school-ID worden niet automatisch overgenomen.
- Verjaardagsinstellingen, 18-jarigenprivacy en secretariaatsbezoeken per school. Nieuwe school begint zonder automatische verzendingen of accountdeactivatie.
- Module- en rechtenchecks, schoolgebonden voorvertoningen en ontvangers.
- Platformbeheer: logo-upload (PNG, PHP GD vereist) en planning per school. De zeven bestaande nachtelijke jobs en EMA-outbox blijven alleen voor school 1 ingepland; nieuwe planningen zijn voorbereiding en voeren niets uit. School 1 behoudt de bestaande instellingen.
- Een nieuwe school registreren/activeren blijft afhankelijk van de legacy schema-audit en integratietests. Geen migraties uitvoeren op productie voor die controle.

## Registratie van bijkomende scholen
Platformbeheer heeft een registratieformulier dat de werkelijke MariaDB-metadata controleert en één nieuwe, geblokkeerde `scholen`-rij met aparte configuratie en audit in één InnoDB-transactie aanmaakt. Onbekende verplichte legacy-velden, ontbrekende auto-increment-ID, te lange waarden of conflicterende hostnamen stoppen de registratie. Geen overname van legacy-geheimen, leerlingen, personeel of rechten; modules en verzending beginnen uitgeschakeld. De echte `scholen`-structuur moet nog gecontroleerd worden. Registratie blijft los van technische vrijgave.

## Scheduler
De scheduler wordt opgebouwd vanuit SchoolTaskPlan voor de expliciete vrijgavelijst in SchoolContext. School 1 behoudt alle acht bestaande tijdstippen en logbestanden; geplande taken voor een niet-vrijgegeven school worden niet geregistreerd. De taakcommandos controleren tevens de ingeschakelde planning. De vrijgavelijst blijft `[1]`; het opslaan van een school of planning activeert geen andere school. Een geïsoleerde integratietest moet aantonen dat de nieuwe context ook tijdens alle echte achtergrondtaken behouden blijft.

## Personeelsbeheer en privilegegrenzen
Gedelegeerd personeelsbeheer mag geen schoolrollen wijzigen of de login van een ICT-coördinator aanpassen. Alleen een echte ICT-coördinator van de huidige school mag die acties uitvoeren. Voorvertoning blokkeert deze wijzigingen; gedelegeerde loginwijzigingen voor gewone medewerkers blijven toegestaan via het bestaande beheerrecht. Globale rol-ID's moeten eenduidig zijn. Deze beleidskeuze staat alleen op de multischoolbranch en moet voor vrijgave worden bevestigd.
