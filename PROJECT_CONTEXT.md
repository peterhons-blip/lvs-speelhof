# LVS Speelhof — technische projectcontext

> Actuele stand 27 november 2026, gebaseerd op de GitHub-wijzigingen, actuele routes en door ICT gerapporteerde productiecontroles. Geen nieuwe volledige code- of beveiligingsaudit. De eerdere analyse van 11 november is historisch en beschikbaar in Git-geschiedenis; oude bevindingen mogen niet zonder hercontrole als actuele bugs worden beschouwd.

## 1. Doel, omgeving en werkwijze

Intern schoolportaal voor GO! Atheneum Sint-Truiden, campus Speelhof, met voorbereiding op meerdere scholen. Omvat LVS, leerlingen- en personeelsbeheer, bibliotheek en technische/administratieve beheerfuncties.

- Repository: https://github.com/peterhons-blip/lvs-speelhof
- Standaard rechtstreeks naar main voor gevraagde wijzigingen; geen afzonderlijke mergebevestiging. Geen force-push. Productie-deploy blijft een afzonderlijke stap.
- Productie: https://lvs.atheneumsinttruidencampusspeelhof.be/
- SRV-WEB is de **lokale schoolserver**, niet een Azure-VM. Windows/XAMPP.
- Productiecheckout: C:\xampp\htdocs\lvs.atheneumsinttruidencampusspeelhof.be\public_html
- Lokale ontwikkelcheckout onder meer C:\xampp\htdocs\LVS; VS Code/Windows.
- Laravel 12, PHP 8.2, Blade, public/css/lvs.css en public/js/lvs.js. Eloquent/query builder.
- AGENTS.md bevat de ontwikkelafspraken. Controleer altijd de actuele relevante code en scheiding tussen test en productie.

## 2. Modules en architectuur

| Module | Belangrijkste aanknopingspunten | Status |
| --- | --- | --- |
| Dashboard | DashboardController, home, beheer.dashboard | Rolgebonden portaal en beheer |
| Aanmelding | Auth/SmartschoolController, EnsureSmartschoolAuthenticated | Smartschool OAuth; geen Google-login in gebruik |
| Rollen/rechten | LibraryAccess, RequirePortalPermission, portal_role_permissions, portal_user_permissions, portal_student_permissions | Bestaande rechten en individuele overrides; controleer per actie |
| Testen als gebruiker | PortalPreviewController, portal_preview | ICT kan medewerker/leerling/co-account simuleren; gecontroleerde opslag mogelijk; technische ICT-modules tijdens preview geblokkeerd |
| LVS | LeerlingenController, MeldingController, IncidentReleaseController | Dossiers, meldingen, vertrouwelijkheid, vrijgave en opvolging |
| Mijn klassen | class_staff_links, skore_student_teacher_links, class_staff_sync | Klaskoppelingen bestaan; functionele volledigheid nog toetsen |
| Leerlingenbeheer | StudentManagementController, StudentPhotoController | Filters, detail, bulkacties, portaalrechten, foto-import en upload, stamnummer/InternNr |
| Co-accountbeheer | CoAccountController, beheer.coaccounts.* | Actuele SOAP-gegevens, school 1, actief, afzonderlijke rechten, geen preview. Contactwaarschuwing met verplichte bevestiging. ICT kan vrije accountplaatsen registreren, e-mail wijzigen en wachtwoord resetten; Wachtwoordreset, e-mailwijziging en mailverzending door ICT op 4 december 2026 getest; overige uitbreidingen niet nodig. Resetmail bevat tijdelijk wachtwoord en gedeelde gebruikersnaam, optionele ICT-CC; geen wachtwoorden in LVS-historiek. Alleen directe SMTP-verzending. |
| Personeelsbeheer | SmartschoolStaffSyncController, beheer.users.* | Accounts, rollen, loginrechten en synchronisatie |
| Leerling-/ouderportaal | ExternalPortalController, ExternalLibraryWorkflowController, /mijn-portaal | Externe toegang, bibliotheekaanvragen, vrijgegeven LVS-informatie; rollen testen |
| Bibliotheek | LibraryBookController, LibraryLoanController, LibraryImportController, LibraryReportController, LibraryEscalationController | Boeken, exemplaren, ISBN/zoekdiensten, QR, import, uitleen, aanvragen, herinneringen, rapporten |
| Mijn bibliotheek | /mijn-bibliotheek | Persoonlijke uitleningen en aanvragen personeel |
| 18 jaar en secretariaat | adult_secretariat_visits, birthday_18_actions, birthday_18_privacy_audit | Privacy/co-accounts, uitnodigingen en bezoekopvolging |
| Verjaardagen | BirthdaySettingsController, birthday_deliveries | Instellingen en verzendregistratie |
| Schoolkalender | SchoolCalendarController, school_calendar_closures | Vakanties en sluitingen |
| Verzonden items | SentItemsController, portal_sent_items | Verzonden Smartschool-berichten/e-mail opvolgen |
| Geplande taken | ScheduledTasksController, scheduled_task_runs | Uitvoeringen en logs |
| Systeemprestaties | SystemPerformanceController, DatabaseIndexAudit, PerformanceLogReader, MeasureRequestPerformance, WindowsOperationsStatus | ICT-only diagnostiek |
| Back-ups | BackupDashboardController, WindowsOperationsStatus, ops/windows/Backup-LvsDatabase.ps1 | ICT-only status en historiek; onafhankelijke Windows-taak |

Routes in routes/web.php; geplande Artisan-taken in routes/console.php. Controleer autorisatie op serverniveau en schoolscoping; verborgen knoppen zijn geen toegangscontrole.

## 3. Databank en prestaties

- Productiedatabank speelhof_lvs is op 27 november van externe Azure MariaDB naar lokale XAMPP MariaDB 10.4.32 verhuisd. Verbinding via 127.0.0.1. Geen MariaDB-upgrade gewenst.
- Productiecontrole: 49 InnoDB-tabellen, 115 indexen na toevoeging van zeven kandidaat-indexen. De volledige zakelijke schemahistoriek is niet uitsluitend uit migraties reproduceerbaar.
- Kern: scholen, klassen, leerlingen, users, groups, meldingen, meldingscategorien, meldingssoorten; daarnaast bibliotheek, rechten, externe toegang, opvolgacties, klaskoppelingen, taak- en synchronisatiehistoriek.
- Toegevoegde indexen: idx_users_ss_login, idx_users_school_ss, idx_leerlingen_school_klas_active, idx_meldingen_leerling_datum, idx_meldingen_soort, idx_meldingen_created, idx_meldingssoorten_categorie. Aanwezigheid bevestigd; queryplan/snelheidswinst per index niet afzonderlijk bewezen. Handmatige productie-indexen zijn niet automatisch migraties. Dubbele unieke klassenindex niet verwijderd.
- SESSION_DRIVER=file, CACHE_STORE=file; queueconfiguratie database. OPcache actief. OAuth gebruikt config-cache-compatibele configuratie.
- Gemeten indicaties: DB-querylatentie van circa 19,56 ms naar 0,32 ms; dashboard circa 1039 naar 303 ms; leerlingfoto circa 400 naar 28 ms. Verschillende meetomstandigheden; geen gecontroleerde benchmark.
- Profiler configureerbaar via LVS_PERFORMANCE_ENABLED, LVS_PERFORMANCE_SLOW_MS en LVS_PERFORMANCE_QUERY_DETAILS. Geen SQL-tekst, bindings of persoonsgegevens in profilerlogs; optionele HMAC-fingerprints.
- Systeemprestaties (/beheer/systeemprestaties) toont routegemiddelden/P95, SQL, uurgrafiek, HTTP-status voor geregistreerde antwoorden, indexinventaris, tabelgrootte, disk, PHP, cache en Windows-status. Gelogde aanvragen zijn geen volledige verkeersstatistiek. Indexaudit is alleen-lezen.
- CPU/RAM: ops/windows/Measure-LvsServer.ps1, Windows-taak LVS - Systeemprestaties, iedere minuut, SYSTEM; statusbestand C:\LVS-Status\server-health.json. Taak getest. Beperk schrijfrechten op scripts/statusmap.
- Logrotatie: LOG_CHANNEL=daily en LOG_DAILY_DAYS=14 is de afgesproken configuratie; afzonderlijke taaklogs en oude laravel.log worden hierdoor niet automatisch verwijderd. Controleer actuele productieconfiguratie zonder secrets uit te lezen.

## 4. Smartschool, rollen en geplande taken

OAuth en SOAP zijn verschillende integraties. Controleer schoolid, schoolspecifieke afzenders/ontvangers, accountsoorten (hoofdaccount 0, co-accounts 1–6), rechten en externe bijwerkingen. Neem niet aan dat alle multi-schoolflows volledig gescheiden zijn zonder test. Bij incomplete SOAP-resultaten geen onterechte deactivatie. Controleer actuele commando-opties.

Actuele routes/console.php gebruikt monitor:scheduled, Europe/Brussels en withoutOverlapping:

| Tijd | Taaksleutel |
| --- | --- |
| 01:00 | becoming_18 |
| 02:00 | birthdays |
| 03:00 | student_sync |
| 04:00 | staff_sync |
| 05:00 | class_staff_sync |
| 08:00 | library_reminders |
| 08:15 | secretariat_reminders |

Bibliotheekverzending standaard uit totdat expliciet geactiveerd. Controleer daadwerkelijke instellingen en uitvoering bij praktijktests. Testopties zijn niet per definitie zonder externe effecten: leerlingen:check-18 --test-ss-overzicht verstuurt echte Smartschool-overzichten; geen live verzendtests zonder toestemming. Dry-run kan externe reads en logging veroorzaken.

## 5. Back-up en herstel

- Windows-taak LVS - Databank Backup draait ieder uur op lokale SRV-WEB, onafhankelijk van Laravel, onder het bestaande Windows-administratoraccount. Handmatige start via Taakplanner succesvol; LastTaskResult 0 en volgende uitvoering een uur later bevestigd.
- Script ops/windows/Backup-LvsDatabase.ps1 gebruikt een afzonderlijk lokaal MariaDB-back-upaccount, mysqldump --single-transaction, GnuPG en AzCopy. Geen schemawijzigingen tijdens export. Alle 49 tabellen gebruiken InnoDB.
- GnuPG: C:\Program Files\GnuPG\bin\gpg.exe. Publieke sleutel in C:\LVS-Backup\private\gnupg. Private decryptiesleutel buiten webserver bij ICT. Sleutel verloopt 27 november 2029.
- Lokale bestanden: C:\LVS-Backup\encrypted, formaat speelhof_lvs-<UTC-tijdstempel>.sql.gpg. Retentie 14 dagen, opruiming alleen na succesvolle externe upload. Private map en archive zijn afgeschermd voor Administrators/SYSTEM; webapplicatie krijgt geen toegang tot dumps.
- Azure: atheneumstlvsbackup, private container lvs-backups; lifecycle-regel 30 dagen, versie-/snapshotretentie ingesteld, soft delete voorzien. Geen aparte Azure-VM nodig voor back-up.
- Entra-app LVS-Backup-Service, containergebonden Storage Blob Data Contributor, certificaatauthenticatie SPN (geen Managed Identity op lokale schoolserver). PFX en DPAPI-wachtwoordbestand in beveiligde private map; DPAPI werkt alleen onder hetzelfde Windows-account op dezelfde computer. Certificaat tijdig vernieuwen. ICT heeft Blob Data Reader voor downloaden. Contributor kan ook verwijderen; verdere hardening optioneel.
- C:\LVS-Status\backup-status.json en backup-run-*.json bevatten uitsluitend metadata. Historiek 31 dagen, maximaal 800 records getoond. Waarschuwing na 90 minuten of mislukte status. /beheer/back-ups is ICT-only, alleen-lezen en geen live inventaris van blobbestanden.
- Eerste externe upload, volgende geplande uitvoering en download uit Azure + decryptie in Kleopatra + openen SQL bevestigd door ICT. **Volledige import in geïsoleerde testdatabank nog niet uitgevoerd**.
- Herstel: Azure Portal > Storage accounts > atheneumstlvsbackup > Containers > lvs-backups > Download. Ontsleutel met Kleopatra/private sleutel op vertrouwd toestel, importeer uitsluitend in geïsoleerde testdatabase voor test, schakel externe acties uit en verwijder onversleutelde testkopie veilig.
- Foto's, documenten en .env worden afzonderlijk bewaard door ICT. Geen extra automatische bestandsback-ups gevraagd. Houd .env inclusief APP_KEY actueel. Geen secrets, dumps, PFX, DPAPI of private sleutels in Git.
- Zie docs/WINDOWS_BACKUP_RECOVERY.md voor algemene instructies; actuele operationele stand in deze sectie heeft voorrang op oudere voorbereidingsinstructies.

## 6. Deploy en controles

Gebruik PowerShell op de correcte server/checkout. Git pull origin main. Composer install --no-dev --optimize-autoloader indien afhankelijkheden wijzigen. Bij routes: php artisan route:clear, php artisan route:cache, php artisan route:list --name=<route>. Bij config: php artisan config:cache; bij views: php artisan view:cache. Alleen migreren na expliciete toestemming en schema/back-upcontrole. Geen database-reset of productie-integratietests met echte bijwerkingen. Bij routefout na deploy eerst cache en actuele route controleren. Documentatiewijzigingen vereisen geen cacheverversing.

## 7. TODO per module

Status: [x] = afgewerkt/bevestigd binnen beschreven scope; [ ] = nog testen, verfijnen of ontwikkelen. De lijst is de werkplanning op 27 november; controleer eerst bestaande code. Nieuwe voorstellen zijn geen vastgelegde functionele eisen.

### Bibliotheek — hoge prioriteit, ingebruikname
- [x] Boeken/exemplaren, ISBN en zoeken op titel/naam, QR-labels, import, uitleen/inlevering, kalender, rapporten en aanvragen in code aanwezig.
- [ ] Praktijktest bibliotheekmedewerkers en feedback verwerken.
- [ ] Reserveringen versus verlengingsaanvragen verder verfijnen/onderscheiden; bestaande workflows eerst toetsen.
- [ ] Rechten voor personeel, leerlingen en co-accounts consistent controleren; Mijn bibliotheek en Mijn portaal testen.
- [ ] Herinneringen, herhalingsinterval, pauzeren en escalaties naar beleid in praktijk controleren; geen ongewenste echte berichten.
- [ ] ISBN-bronnen (Open Library, Google Books; aanvullende bronnen indien nodig), foutafhandeling, dubbel ISBN als extra exemplaar en QR-scan/wissen testen.
- [ ] Uitleen-/retourproces, snelle filters, rapporten en vakantie-inleverdata testen.
- Voorraadcontrole niet opnieuw als tegel toevoegen zonder vraag; eerdere verwijdering behouden.

### LVS en zichtbaarheid — hoge prioriteit
- [x] Meldingsvrijgave, vertrouwelijk-vink, externe portaalrechten en previewfunctionaliteit in code aanwezig.
- [ ] Volledige rechtenmatrix testen per rol, school en relatie met leerling (titularis/vakleerkracht/andere medewerker).
- [ ] Leerkracht kan altijd vertrouwelijke melding aanmaken; zichtbaarheid voor leerling/co-account uitsluitend volgens expliciete instelling. Controleer formuliertekst en server-side autorisatie.
- [ ] Vrijgegeven LVS-meldingen in leerling-/ouderportaal verder testen/verfijnen.
- [ ] Automatische opvolgacties en escalatie bij meldingen controleren; rapportering en nuttige dossieroverzichten verder uitwerken.
- [ ] Login als andere rol: correcte opslag van toegestane acties, duidelijke testbalk en uitsluiting van ICT-only technische functies.

### Mijn klassen / titularissen / vakleerkrachten — hoge prioriteit
- [x] Tabellen class_staff_links en skore_student_teacher_links en geplande class_staff_sync bestaan.
- [ ] Smartschool-klaskoppelingen, titularissen en vakleerkrachten valideren, schooljaar en schoolscoping controleren.
- [ ] Mijn klassen en relevante klas-/leerlingenoverzichten voor leerkrachten verder afwerken.
- [ ] LVS-informatie per klas met passende zichtbaarheid, filters en toegang tot dossiers.

### Leerlingenbeheer — normale prioriteit
- [x] Detail, foto-upload/ZIP, stamnummer en InformatInternNr, actief/klasfilter, bulkacties en individuele portaalrechten aanwezig.
- [ ] Uitgeschreven leerlingen en ontbrekende gegevens: procedure en opvolging verder uitwerken.
- [ ] Historiek klaswijzigingen onderzoeken als mogelijke uitbreiding.
- [ ] Zoeken/filters verfijnen op basis van praktijkfeedback; rechten en fototoegang testen.
- [ ] Sync testen bij ontbrekende klassen, onvolledige data en heractivering, zonder echte onbedoelde updates.

### Personeelsbeheer en rechten — normale prioriteit
- [x] Personeelssync, filters, loginrechten, rollen en beheerpagina's aanwezig.
- [ ] Synchronisatie, technische accounts en inactieve medewerkers opvolgen; toegangsrechten bij uitdiensttreding testen.
- [ ] Groeps- en individuele rechten, bulkacties, schoolgebonden toegang en beheerpagina's controleren.

### Leerling- en ouderportaal — hoge/normale prioriteit
- [ ] Smartschool-login leerling/co-account, accountkoppeling en toegangsbeperkingen volledig testen.
- [ ] Persoonlijke bibliotheek, reserveren/verlengen, status en vrijgegeven LVS-meldingen controleren; geen inzage in andere leerlingen.
- [ ] Gebruiksvriendelijkheid op smartphone beoordelen.

### 18 jaar, secretariaatsbezoeken en verjaardagen
- [x] Instellingen, bezoekopvolging, privacyacties en verzendhistoriek aanwezig.
- [ ] Uitnodiging, langs geweest, herinneringsinterval, weekend en vakanties in praktijk evalueren.
- [ ] Idempotentie, foutafhandeling, juiste afzenders/ontvangers en co-accountstatus controleren; geen dubbele berichten.

### Schoolkalender, geplande taken en verzonden items
- [x] Beheer schoolkalender, taakoverzicht en verzonden items aanwezig.
- [ ] Kalenderwerking in bibliotheek en secretariaatsherinneringen controleren; schooljaarwissel opvolgen.
- [ ] Werkelijke nachtelijke taakuitvoering, logstatus en foutmeldingen periodiek controleren.

### Rapportering en algemene portaalfuncties — toekomstige voorstellen
- [ ] LVS-rapportering en exports verder uitwerken na afstemming met beleid.
- [ ] Persoonlijk roldashboard, intern meldingscentrum, globale zoekfunctie, aanvullende auditlog, centrale instellingen, tegelvolgorde en mobiele UX onderzoeken. Eerst prioriteren; bestaande functies niet dupliceren.

### Technisch beheer — afgewerkt / lage prioriteit
- [x] Lokale DB, sessies/cache, OAuth-cachefix, foto-optimalisatie, indexen, Systeemprestaties, CPU/RAM, versleutelde lokale/externe databankback-up, back-updashboard en download/decryptie.
- [x] PROJECT_CONTEXT.md en AGENTS.md actualiseren (27 november 2026).
- [ ] Optioneel: AzCopy-logopschoning, apart Windows-serviceaccount, Azure-deletebescherming, volledige import-/hersteltest in geïsoleerde databank. Geen dringende nieuwe bouwopdracht; volledige hersteltest blijft aanbevolen.
- Geen MariaDB-upgrade; foto's/documenten/.env geen extra automatische back-up nodig volgens ICT.

## 8. Voorgestelde volgende werksessie

1. Bibliotheek: praktijkfeedback en operationele controles.
2. LVS-rechten/vertrouwelijkheid en zichtbaarheid.
3. Mijn klassen, titularissen en vakleerkrachten vanuit perspectief leerkracht.
4. Leerling-/ouderportaal en rapportering.
5. Overige uitbreidingen na prioritering.

Bewaar bestaande werkende flows. Actualiseer deze planning na wezenlijke wijzigingen en onderscheid code-aanwezigheid, functionele test, productiebevestiging en open voorstellen.

## 9. Logs (30 november 2026)

Afzonderlijke hoofdmodule /logs, geblokkeerd tijdens preview. Toegang voor unieke actieve personeelsaccounts van school 1 via logs.view plus het afzonderlijke logs.*.view recht per onderdeel. ICT behoudt automatische toegang. Geen rechten standaard aan andere rollen toegekend; rol- en individuele rechten via bestaande beheerpagina's. Bestaande rechten op de oude beheerpagina Verzonden items blijven onafhankelijk geldig. Acht onderdelen: aanmeldingen, beheersverzoeken, e-mail, Smartschool, synchronisaties, geplande taken, systeemfouten en bibliotheek. Hergebruik bestaande historiektabellen; nieuwe aanmeld-/beheersverzoekmetadata in dagelijkse portal-activity logs (30 dagen). Geen nieuwe migraties, geen requestinhoud, tokens, IP-adressen of ruwe exceptiontekst. Beheersverzoeken zijn geen volledige wijzigingsaudit; oude gegevens worden niet gereconstrueerd. Bestaande gedelegeerde toegang tot Verzonden items blijft behouden. TODO: functioneel testen, veldgerichte audit uitbreiden waar nodig, filters en privacyretentie evalueren. 


## 10. EMA – 4 december 2026

Nieuwe hoofdmodule /ema met bestaande dashboardtegel en eigen rechten via config/portal_permissions.php. Uitsluitend unieke actieve personeelsaccounts van school 1 via Smartschool, geen externe toegang of preview. Aanvragen bewaren als concept, indienen, opeenvolgende instelbare beoordelingsstappen (één of alle toegewezen beoordelaars), afkeuring met reden, herindiening, goedkeuring, planning en annulering. Bij indiening wordt de configuratie en beoordelaarslijst per versie vastgelegd. Vakgroepindeling en regels per vak, vakgroep, klas en vervoer; hergebruik class_staff_links. Geen zelfgoedkeuring. Ontvangers moeten ema.view hebben; beoordelaars ook ema.approve. Geen nieuwe schoolrollen of standaardtoekenningen: gebruik bestaande rol- en individuele rechten. Privébijlagen, A4-document en afzonderlijk vervoersformulier (browser Afdrukken / Opslaan als PDF). Geen gedeelde drive op verzoek ICT. Berichten uitsluitend via Smartschool; duurzame ema_notifications-outbox, verzending standaard uit, scheduler ema:send-notifications iedere minuut, onzekere verzendingen niet automatisch herhalen. Geen persoonsgegevens over individuele leerlingen opnemen in vrijetekstvelden.

Installatie: na gecontroleerde back-up uitsluitend php artisan migrate --path=database/migrations/2026_12_04_160000_create_ema_tables.php --force. Geen algemene migrate. Daarna config-, route- en viewcache. Configureer rollen, verantwoordelijken, ontvangers en sjablonen voordat Smartschool-verzending wordt aangezet. Geen productie- of SOAP-tests vanuit deze wijziging.

### EMA-categorieën en nummering
EMA IN, EMA UIT en EMA OP SCHOOL: afzonderlijke reeksen per schooljaar; ligging bepaalt de categorie (IN Sint-Truiden, UIT Sint-Truiden, OP SCHOOL), bevestigd door ICT. Toegekend bij eerste succesvolle indiening; stabiel bij herindiening, nooit hergebruik toegewezen nummers binnen categorie/jaar. Instelbaar eerstvolgend vrij nummer onder Workflow & ontvangers. Bestaande aanvragen blijven zonder categorie tot expliciet ingedeeld. Geen import van externe nummers. Nieuwe migratie database/migrations/2026_12_04_170000_add_ema_numbering.php, afzonderlijk uitvoeren na back-up. Categorie ook beschikbaar in routering, lijstfilter, kalender, document en Smartschool-sjablonen. Geen productie- of SOAP-tests uitgevoerd.

### EMA – officieel schoolformulier
Aanvraagdatum automatisch bij eerste indiening, leiding, externe begeleiding, lescontext, lokaal, vervoer besteld bij en busprijs, acht lesuren per dag met klas/studietaak/vaste vervanging, meerdere toezichten met tijdstip, plaats en overnemer. Opslag in bestaande details-JSON en revisies; zichtbaar op detail en afdrukdocument. Lesuren en toezichten handmatig, zonder Untis-koppeling. Eén liggingkeuze bepaalt de bestaande categorie en nummerreeks. Geen extra migratie voor deze formuliervelden.

### Centraal vakgroepenbeheer
Beheer → Vakgroepenbeheer, recht beheer.subject_groups.manage. School-scoped school_subject_groups-tabel met gedeelde groepsindeling, migratie neemt bestaande EMA-groepen over. Herbruikbare SchoolSubjectGroups-service, vaknamen uit huidige class_staff_links, selectie en aanvullende vaknamen; EMA-tabblad is een leesoverzicht met link. Geen gegokte schoolvakgroepen: de laatste screenshot met de officiële lijst was niet beschikbaar. Migratie 2026_12_04_180000_create_school_subject_groups.php afzonderlijk uitvoeren na back-up. Bescherming tegen gelijktijdige wijzigingen en verwijderen/hernoemen van in EMA-regels gebruikte groepen. Bestaande revisies ongewijzigd.

### Vakgroepen als personeelsgroepen – 7 december 2026
Centrale SchoolSubjectGroups-service gebruikt school_staff_groups (migratie 2026_12_07_210000_create_school_staff_groups.php). Oude school_subject_groups-data blijft behouden maar bepaalt geen lidmaatschap meer. 15 vakgroepen + 2 personeelsteams met lokaal/functietype uit aangeleverde overzicht; persoonsgegevens enkel via gecontroleerde Excel-import binnen LVS, niet in Git. Meerdere groepen per personeelslid, concrete verantwoordelijke (mag buiten groep), aparte rolmetadata, onbevestigde namen zichtbaar. EMA kiest eigen vakgroep op basis van personeels-ID; vaknaam is optioneel. Nieuwe targets group_responsible / group_members in regels; snapshots behouden oude ketens. Geen productie- of SOAP-tests.

### Personeelsfuncties en EMA-routing
Nieuwe afzonderlijke school_staff_functions-tabel (2026_12_07_220000_create_school_staff_functions.php), meerdere functies per medewerker los van autorisatie. Beheer → Personeelsbeheer → Personeelsfuncties, bewerken per medewerker of functie; generieke personeel:functies opdracht voor exacte unieke naamkoppeling met expliciete --apply. Geen namen in Git. EmaWorkflow neemt functies en effectieve vakgroepverantwoordelijken op in nieuwe snapshots, expliciete vakgroepverantwoordelijke heeft voorrang, anders unieke toegewezen functie. Standaard eerste stap group_responsible, tweede function/directeur. Bestaande aangepaste regels/revisies ongewijzigd. Ontvangers gegroepeerd per gebeurtenis en extra functie-target; geen live verzending of productiedatawijziging.

### Vakgroepenbeheer – vereenvoudigde interface
Overzicht en verantwoordelijken in twee tabs, aparte groepeditor, zoek/filter op leden. Geen web-import meer. Eenmalige `vakgroepen:invullen <source> [--apply]` voor een lokaal privé UTF-8 overzicht (schooljaar, groep|namen), alleen unieke actieve overeenkomsten, additief; onzekere namen zichtbaar bij groep. Geen schemawijziging. Personeelsnamen niet in Git. Globale library-button-stijlen opgeschoond met voldoende ruimte, nette secundaire knoppen en links.

## Multischool – ontwikkelbranch feature/multischool
Besluit ICT: één gedeelde databank met school-ID per school, één codebase. Eerste fundament: SchoolContext, expliciete hostmapping, schoolgebonden OAuth-sessie, voorbereide rolrechtentabel. School 1 blijft compatibiliteitsmodus, andere scholen zijn technisch geblokkeerd totdat de volledige audit, migratie en tests afgerond zijn. Geen productie- of migratieacties uitgevoerd.

Multischool vervolg: centrale EMA-, rechten- en personeelscontext, afgeschermde previewtargets, read-only Platformbeheer en schema-auditcommand toegevoegd op de ontwikkelbranch. Nog geen tweede school vrijgegeven; geen volledige moduleaudit of runtime-test uitgevoerd.

### Basis-migraties (08/12/2026)
De drie oorspronkelijke Laravel-migraties zijn in productie nog Pending; users/sessions/jobs bestaan, password_reset_tokens/cache/cache_locks/job_batches/failed_jobs ontbreken volgens de uitgelezen kolomnamen. De migraties valideren nu de vereiste kolomnamen van bestaande tabellen en maken enkel ontbrekende tabellen aan. Geen automatische rollback van deze basismigraties (bestaande legacy-tabellen moeten behouden blijven). Voer uitsluitend de drie afzonderlijke migratiepaden uit na toestemming, gecontroleerde back-up en geïsoleerde schema-/integratietest. Dit completeert niet de volledige legacy-schemahistoriek. File-cache, sessies en APP_KEY blijven ongewijzigd. Externe Open Library-verbindingsfouten zijn WARNING; overige fouten blijven report(). Geen productieacties of runtime-tests uitgevoerd vanuit de codewijziging.

## Multischool: centrale aanmelding (8 december 2026, feature/multischool)

- Opt-in `PORTAL_CENTRAL_LOGIN=true` naast `PORTAL_TENANCY_ENABLED=true`. Canonieke origin is `APP_URL` (HTTPS in productie), geen subdomein per school nodig. Oud hostgebaseerd ontwerp blijft beschikbaar wanneer centraal uit staat.
- Vaste schoollink `/s/{slug}/login` (zoals Artelynx). School 1 gebruikt `PORTAL_CENTRAL_PRIMARY_SLUG`; andere scholen hebben `school_portal_settings.portal_slug`, uniek en gevalideerd. Voor bestaande records zonder slug geldt `school-{id}`. Hostkolom is nu nullable, historische hosts blijven behouden.
- Eén centrale `SMARTSCHOOL_CLIENT_ID`, `SMARTSCHOOL_CLIENT_SECRET` en `SMARTSCHOOL_REDIRECT_URI` (`APP_URL/auth/smartschool/callback`). Smartschool moet de betrokken platforms en exacte callback goedkeuren. `SMARTSCHOOL_URL` blijft het specifieke Smartschoolplatform van school 1. SOAP blijft schoolspecifiek. Alle bestaande OAuth- en SOAP-geheimen blijven buiten Git.
- Schoolkeuze POST met CSRF; alleen een via OAuth bevestigd account of expliciet gekoppeld personeelsaccount wordt actief. OAuth-state wordt eenmalig geconsumeerd en verloopt na 10 minuten. Smartschoolplatform, accountsoort, lokale schoolgebonden gebruikersrecord en loginrechten worden gecontroleerd. Nooit automatisch koppelen op gebruikersnaam of e-mailadres tussen scholen. Sessiewissel roteert sessie-ID en CSRF-token; na migratie 2026_12_16_230000 koppelt de platformbeheerder gecontroleerde accounts via Platformbeheer → Scholen → Personeelsaccounts koppelen. Controleer bij elke wissel beide lokale accounts en de schoolvrijgave. Platformbeheer vereist een rechtstreeks geverifieerde ICT-aanmelding en een actief, expliciet gekoppeld ICT-account van school 1 met expliciete platformrechten (of de directe primaire ICT-aanmelding zelf). Platformbeheer → Platformbeheerders beheert aanvullende rechten via de tabel platform_admin_grants, met bevestiging, primaire auditactor en actuele ICT-rol/loginstatus. De bestaande PORTAL_PLATFORM_ADMIN_IDS blijven beschermde server-noodaccounts; eigen rechten en noodaccounts intrekken is niet mogelijk vanuit het portaal. Na een gewijzigde Smartschool-gebruikersnaam is een databasegrant niet geldig tot gecontroleerde intrekking en hertoekenning. Zonder migratie blijven bestaande noodaccounts functioneren. Migratie 2026_12_21_220000_create_platform_admin_grants.php uitsluitend na een herstelbare back-up; geen bestaande data wordt aangepast. Onafhankelijk van de aanmeldcampus worden de oorspronkelijke aanmelding, actieve lokale ICT-rol, actuele koppeling en primaire ICT-rol/allowlist opnieuw gecontroleerd. De actieve campus blijft behouden; alleen platformroutes gebruiken de primaire auditidentiteit. Een gekoppeld leerkrachtaccount, onbevoegd ICT-account of ingetrokken koppeling verleent geen globaal beheer. Dezelfde platformautorisatie geldt voor de alleen-lezen gedeelde Systeemprestaties en Back-ups, ongeacht aanmeldcampus. Alleen gevalideerde statusmetadata en technische statistieken zijn toegankelijk; geen back-upbestanden, sleutels of herstelacties. Andere lokale en globale operationele rechten blijven ongewijzigd. Lokale rechten blijven schoolgebonden. Een gekoppeld niet-ICT-account kan uitsluitend via de bestaande expliciete terugwissel naar diens rechtstreeks geverifieerde primaire beheeraccount. Instellingen voor synchronisaties gebruiken de expliciete doelschool. Maximaal 8 uur sinds verificatie, actuele loginrechten bij iedere aanvraag. Eén actieve school per browser; uitloggen wist alle geverifieerde accounts. Host-only sessiecookie en secure cookie in productie verplicht.
- Alleen school 1 is in productie codegewijs vrijgegeven. Lokale fictieve demo kan beide scholen tonen, op een uitsluitend lokale, gecontroleerde testdatabank. Smartschool en automatische taken blijven daar geblokkeerd. Geen live release door een UI-vinkje.
- Lokale demo (bestaande fixtures): `APP_URL=http://lvs-a.test:8001`, `PORTAL_CENTRAL_LOGIN=true`, `PORTAL_CENTRAL_PRIMARY_SLUG=testschool-a`, `PORTAL_LOCAL_DEMO=true`, `PORTAL_TENANCY_ENABLED=true`, `SESSION_DOMAIN=null`, `SESSION_SECURE_COOKIE=false`, bestaande testdatabase/account. Voer alleen op de gecontroleerde testdatabank de nieuwe slugmigratie uit. Link B is initieel `/s/school-2/login`; verander in Platformbeheer naar `testschool-b` indien gewenst. Geen nieuwe seed nodig. De hostmapping is niet meer van toepassing in centrale modus.
- Voor productie: test eerst daadwerkelijke Smartschool OAuth met de goedgekeurde client/callback en een geïsoleerde kopie van bestaande gegevens, valideer schoolgebonden rechten en writes, behoud een herstelbare back-up. Testen van fictieve data of gesimuleerde HTTP-responses zijn geen live OAuth-validatie.

### Productie en publieke schoollogin (8 december 2026)
De beheerder bevestigde de centrale login op Speelhof na de 10 productiemigraties (59 Ran), 147 personeelsleden, 907 leerlingen, 14 meldingen, 741 boektitels. De lokale migratierepetitie behield de recordaantallen van alle 64 bestaande tabellen. Nieuwe scholen blijven geblokkeerd. Historische logs hebben bewust geen automatisch toegekend school-ID: `portal:restore-legacy-audit` toont de aantallen, `--apply` koppelt alleen NULL-records aan school 1 op een gecontroleerde een-schooldatabank, na expliciete bevestiging van eigendom. `PORTAL_LEGACY_ACTIVITY_SCHOOL1_VERIFIED=true` ontsluit uitsluitend de geverifieerde oude aanmeld-/beheerbestanden voor school 1; nieuwe bestanden blijven schoolgebonden. Standaard publieke root verwijst naar de vrijgegeven school ingesteld met `PORTAL_CENTRAL_DEFAULT_SCHOOL` (standaard 1; 0 geeft het algemene portaal). Unieke schoollogin hergebruikt de oorspronkelijke aanmeldopmaak en schoolbranding; bestaande actieve sessies en OAuth-selectie blijven ongewijzigd.

### Instelbare startpagina en schoolkeuze
Platformbeheer > Scholen bevat Standaard aanmeldpagina. Nieuwe migratie `2026_12_08_080000_create_platform_login_settings.php` maakt één afzonderlijke platformtabel aan. Zonder opgeslagen rij blijft de oude .env-waarde de terugvalwaarde; een opgeslagen 0 kiest rechtstreeks het algemene schoolkeuzescherm. Alleen de expliciet bevoegde platformbeheerder van school 1 kan een beschikbare, unieke schoollink of de algemene keuze opslaan (POST + CSRF, audit). Een ontbrekende of niet-vrijgegeven standaardschool leidt naar het algemene schoolkeuzescherm, nooit naar een geblokkeerde school. De root-route met actieve sessie blijft het dashboard. Het schoolkeuzescherm gebruikt schoollogo's, campusnamen en duidelijke statussen, zonder extra bevoegdheden of authenticatiestappen.

### School 1 beheren in Platformbeheer
Bij centrale login kan de platformbeheerder ook Instellingen openen voor de bestaande school 1. De vier presentatievelden school_name, portal_name, campus en city worden in de bestaande school_portal_settings opgeslagen; zonder rij blijft de oude .env-branding gelden. De originele administratieve naam/instellingsnummer, school-ID, unieke schoollink, OAuth/SOAP, modules, sync en taakplanning worden niet gewijzigd. De bestaande veilige PNG-upload ondersteunt ook school 1; het oorspronkelijke logo blijft fallback, een upload wordt opgeslagen onder storage/app/private/school-brand/1/logo.png en moet in de afzonderlijke bestandsback-up worden opgenomen. Schoolwerking toont links naar bestaande beheerpagina's. POST-autorisatie blijft platformbeheerder op school 1, CSRF en audit. Geen nieuwe migratie of productieactie nodig voor deze codewijziging.

### Controle automatische taken
`portal:check-background` inspecteert de bestaande taakplanning, configuratie (zonder secrets), statusregistraties en geaggregeerde verzend-/syncstatussen van de afgelopen zeven dagen voor de vrijgegeven school 1. Optioneel `--preview` gebruikt uitsluitend de acht bestaande veilige previewmodi: leerlingensync --dry-run --skip-scancodes, personeels- en klaskoppelingensync zonder --apply, 18-jarigen/verjaardagen/bibliotheek/secretariaat --test, EMA --dry-run. Die previews lezen Smartschool waar nodig, kunnen tijdelijke locks en diagnostische logs schrijven, maar wijzigen geen bedrijfsgegevens of externe accounts en verzenden geen berichten. Nooit --test-ss-overzicht gebruiken voor deze controle. Daadwerkelijke levering vereist controle van de normale taakuitvoering. Statusregistratie van leerlingensync herkent nu de uitgebreide resultaatregel; mislukte verzendingen worden als waarschuwing zichtbaar. CI controleert de zeven monitor-dispatches met fictieve child command outputs en extra bestaande unit tests.

### Vakgroepverantwoordelijke los van EMA
Nieuw optioneel leader_id in bestaande schoolgebonden groepsconfiguratie; afzonderlijke keuze in groepeditor en overzicht. Bestaande responsible_id en responsible_role blijven uitsluitend EMA-routing bepalen. Geen migratie, automatische toewijzing of wijziging aan bestaande aanvragen. Praktijktest van goedkeuringsketen, documenten, ontvangers en echte verzending blijft open.

### Schedulerbewaking en inhalen
De laatste scheduler-callback registreert een tijdstip in de gedeelde cache. Een afzonderlijke Windows-taak voert iedere minuut portal:watch-scheduler uit. Bij meer dan vijf minuten zonder signaal volgt één waarschuwing per storing via de ingeschakelde rapportmail van school 1. Langdurige synchrone taken kunnen ook een waarschuwing veroorzaken. Uitval van de server, Taakplanner, gedeelde cache, Laravel of mailtransport vereist externe monitoring. Installatie op SRV-WEB via ops/windows/Install-LvsSchedulerWatch.ps1 na controle met -WhatIf. Herstel via de geëxporteerde XML en verwijder zo nodig de afzonderlijke bewakingstaak.
Nu uitvoeren gebruikt in productie de bestaande opdrachten, uitsluitend voor bevoegde ICT van school 1 buiten preview. Dagelijkse taken vanaf vijf minuten na planning, met gedeelde lock en maximaal één geregistreerde start per Belgische dag per taak via monitor:scheduled. Ook na een fout eerst de gevolgen onderzoeken. Losse onderliggende Artisan-opdrachten vallen buiten deze registratie. EMA verwerkt de wachtrij met eigen lock.

## Schoolkoppelingen 16 december 2026
Platformbeheer bewaart Smartschool en SMTP afzonderlijk per school in school_connections, versleuteld met APP_KEY. Bewaar de sleutel veilig buiten de databank. Migratie database/migrations/2026_12_16_190000_create_school_connections.php maakt enkel de tabel. Controleer een herstelbare back-up en behoud de bestaande configuratie tijdens de uitrol. Speelhof gebruikt per onderdeel de vorige configuratie tot de eerste opslag. Andere campussen hebben na migratie een eigen OAuth-configuratie nodig. Laat ze geblokkeerd tot de koppeling is getest. Controleer aanmelding in een tweede browsersessie, SOAP-preview en mailontvangst voor het opruimen van oude gegevens. Bij terugkeer naar de vorige versie zijn de oude instellingen nodig. Laat de nieuwe tabel staan.

- Afzonderlijke personeelsaccounts buiten de synchronisatiegroepen kunnen door de platformbeheerder via Personeelsaccounts koppelen rechtstreeks per campus worden opgezocht en toegevoegd (migratie 2026_12_16_234000). Alleen bevestigde actieve personeelsaccounts, expliciete rol voor nieuwe accounts; bestaande loginblokkeringen en rollen blijven behouden. De nachtelijke sync controleert ze afzonderlijk via getUserDetails; bij onzekere respons geen automatische deactivatie op basis van groepsafwezigheid. Toegang tot een afzonderlijk geïmporteerd account vereist een bevestiging in de laatste 36 uur.

- Platformbeheer → School beheren → Synchronisaties → Personeelsgroepen beheren ondersteunt per campus meerdere personeelsbronnen via de bestaande tabel school_staff_sync_sources. Voorstel, SOAP-preview en expliciete activatie zijn schoolgebonden; zowel de nachtelijke personeelssync als de ICT-keuzelijst gebruiken de actieve bronnen. Geen wijziging aan leerlingenklassen of externe berichten.


### Smartschool-aanmeldbrieven en geïntegreerd leerlingenbeheer (17 december 2026)

- Leerlingenbeheer groepeert leerlinggegevens, co-accounts, portaalrechten, foto, aanmeldbrieven en een AD-wachtwoordreset. Bestaande co-accountautorisatie blijft behouden, ook voor rollen zonder algemeen leerlingenbeheer.
- Per school: afdrukmailbox, ondertekening en registratie van nieuwe LVS-imports (standaard uit). `student_access_letters` bewaart de laatst bekende status en het aantal bevestigde wachtwoordwrites; tijdelijke codes worden apart met Crypt versleuteld in private storage bewaard, maximaal 14 dagen, nooit als plaintext of PDF. SMTP is aan de actieve school gebonden en vereist TLS.
- ICT kiest per campus optioneel automatische uitgifte op basis van een nieuw LVS-record na een volledige geslaagde uitgangssynchronisatie (17 december 2026). Smartschool getUserDetails levert geen bekende aanmaakdatum maar wel last_successful_login voor de leerling en beide co-accounts. Alleen drie actieve, nog nooit aangemelde accounts met expliciet lege aanmeldvelden en zonder indicaties van reeds geverifieerde e-mail/2FA komen in aanmerking. Bekende identiteiten (ook inactief of andere campus), eerdere briefstatussen, beperkte of incomplete imports, onbekende rollen en identificatieconflicten blijven ter controle. Nieuwe records na een veilige uitgangssynchronisatie worden duurzaam geregistreerd als queued; maximaal 10 pogingen per volledige sync, de rest wordt uit de wachtlijst opgepakt tijdens een volgende volledige sync. Bestaande leerlingen zonder briefhistoriek krijgen status existing (geen nieuwe brief nodig, geen bevestigde verzendhistorie). Geen herhaling bij onzekere uitkomst. Bij wijziging van de uitgangssituatie gaat een bestaande wachtlijst ter controle. Baseline per campus/configuratie in cache; bij cacheverlies opnieuw een volledige uitgangssynchronisatie zonder resets. Een nieuw LVS-record plus lege loginvelden is geen absoluut bewijs van een nieuwe Smartschool-inschrijving; de beheerder accepteert dit criterium bij activering. Handmatige uitgifte vereist ICT, bevestiging, actieve accounts en bij co-accounts een controle van de contactrechten. De PDF wordt niet bewaard; de versleutelde codes zijn alleen na bevestiging van alle geselecteerde resets via de ICT-dossieractie opnieuw af te drukken, met herhaalde contactrechtencontrole bij co-accounts. Een nieuwe reset vervangt of verwijdert de oude codes; wijzigingen rechtstreeks in Smartschool zijn niet automatisch detecteerbaar. Nachtelijke opruiming om 01:20 Belgische tijd; bij herstel van back-ups blijft de vervaldatum van toepassing.
- AD-reset gebruikt het bestaande schoolgebonden AD-wachtwoordsjabloon en vereist een unieke bestaande GUID-koppeling, preflight en tweede bevestiging. Nieuwe AD-accounts worden nog uitsluitend in de AD-module aangemaakt.

### Schoolkaarten en operationele vrijgaven (17 december 2026)

Platformbeheer toont bij centrale aanmelding voor elke geconfigureerde school dezelfde controles. Portaal openen gebruikt bij een gekoppeld account de bestaande sessiewissel. De beheercampus (school 1) blijft actief ongeacht de standaardaanmeldpagina. Zowel de controller als SchoolRelease weigeren een andere status voor die campus. De drie operationele opties gebruiken de bestaande school_releases-tabel. Zonder opgeslagen rij behoudt school 1 de oorspronkelijke toestemmingen. De eerste bevestigde opslag schrijft de opties en een auditregistratie. SchoolTaskPlan respecteert afzonderlijke vrijgaven voor automatische taken, synchronisaties en berichten. De school 1-controles houden rekening met de bestaande configuratie en de selectie van alle officiële klassen bij een lege codelijst. Een configuratiecontrole bewijst geen geslaagde verbinding.


### Conflicten leerlingensynchronisatie – 19 december 2026
- Bij administratieve identificatie- of QR-codeconflicten blijven de conflicterende registraties én bestaande eigenaars buiten automatische aanmeldbrieven; eerder wachtende conflicterende registraties gaan naar controle zonder reset. Bij een volledige plausibele import mogen andere nieuwe registraties volgens de bestaande baseline-, identiteit- en Smartschool-voorwaarden verder. Geen nieuwe of bijgewerkte dossiers voor conflicterende bronrecords; geen automatische samenvoeging, hernoeming of replay van review-dossiers.
- Bij conflicten worden uitschrijvingen uitgesteld; ontbrekende leerlingen worden niet automatisch verwerkt in de brievenwachtrij. De waarschuwing blijft zichtbaar. Alleen bij een volledige plausibele import met conflicten kan de nachtelijke AD-taak beperkt doorgaan: uitsluitend klascorrecties van reeds actieve LVS-leerlingen waarvan beide administratieve nummers overeenkomen met de eerdere lokale identiteit, zonder conflict, met unieke bestaande AD-GUID-koppeling in dezelfde campus en domein. De lijst is tijdelijk cachegebonden aan de exacte gemonitorde dagrun; verlies van cache, andere schrijvende leerlingensync of ontbrekende bevestiging blokkeert de beperkte modus. Geen automatische AD-aanmaak, heractivering, campusovergang, wachtwoordcorrectie, structuurwijziging of uitstroom bij deze waarschuwing. De bestaande AD-preflight en actielimiet blijven gelden.
- Taakrapport onderscheidt QR-codeconflicten, administratieve identificatieconflicten en uitgestelde uitschrijvingen. Een daadwerkelijke bronidentiteitsbotsing moet ICT onderzoeken; de bestaande productiegegevens worden niet automatisch gerepareerd.


### Gecontroleerd herstel gewijzigde Smartschool-gebruikersnaam
- CLI `leerlingen:herstel-gebruikersnaam <origineel-id> <nieuwe-login> --schoolid=<school> [--duplicaat=<id>]` is standaard alleen-lezen. Leest alle officiële klassen en het actieve Smartschoolaccount met schoolspecifieke SOAP-verbinding. Vereist unieke overeenkomende stam-/Informatnummers, QR-code, naam en geboortedatum, afwezigheid van oude login, unieke school/klas en geen andere bron- of lokale eigenaars. Geen automatisch herstel bij onzekerheid.
- Bij een eerder gemaakt duplicaat wordt uitsluitend een actief, identiteitstechnisch leeg duplicaat zonder onbekende leerlinggebonden relaties (gangbare kolomnamen / expliciete FK) geaccepteerd. Uitzondering: actuele SKORE-vakleerkrachtkoppelingen in dezelfde school, klas en schooljaar worden gecontroleerd overgezet; uitsluitend identieke dubbele relaties worden ontdubbeld, afwijkende/oude relaties blokkeren. Previewhash omvat de betrokken SKORE-rijen; klaskoppelingensync wordt tijdens herstel vergrendeld. Geen deletion: bij uitvoering wordt dat dossier inactief met unieke technische archiefnaam, onbehandelde briefstatus overgeslagen, origineel heractiveerd met nieuwe login en actuele klas. Historiek blijft op oorspronkelijk ID. Een bestaande unieke AD-GUID-koppeling blijft staan of wordt vanaf expliciet bevestigde duplicaatkoppeling naar origineel verplaatst; bij geconfigureerde AD zonder koppeling is uitvoering geblokkeerd. Geen AD-/Smartschoolwrites, geen brieven/wachtwoorden. Geen open uitstroomregistratie.
- Expliciete uitvoering uitsluitend in productie met `--apply --backup-bevestigd --bevestig=<preview-hash>` na gecontroleerde back-up en operatorcontrole. Herleest bron, verifieert hash, hercontroleert onder rij-/AD-/school-sync-locks, één lokale transactie. Geen automatische massareparatie, geen schedulerwijziging. Gebruik preview om ontbrekende/afwijkende gegevens of relaties te controleren. Vooraf aparte bestandsback-up indien nodig; bij wijzigingen in andere systemen geen automatische rollback.

### Automatisch herstel van bevestigde gebruikersnaamwijzigingen
- Tijdens de volledige plausibele leerlingensync wordt een kandidaat met twee administratieve identificatieconflicten én dezelfde unieke QR-code bij één bestaand actief dossier uitgesteld tot alle klassen verwerkt zijn. Ten hoogste vijf kandidaten per run; een tweede volledige officiële bronopvraging en actieve accountdetailbevestiging, dezelfde naam/geboortedatum, afwezigheid van oude login, unieke lokale eigenaars en doelklas zijn verplicht. Geen automatische samenvoeging van bestaande duplicaten of campusovergang. Geconfigureerde AD vereist een reeds bevestigde unieke GUID in het eigen domein; open uitstroom of onzekere aanmeldbriefactie blokkeert. School-, AD-, klaskoppeling- en co-accountlocks, bestaande transactionele herstelprocedure; geen externe writes, geen aanmeldbrieven of wachtwoordreset. Alleen werkelijk herstelde conflicten verdwijnen uit de waarschuwingsaantallen; het rapport vermeldt het aantal herstelde gebruikersnamen en toont deze bij bijgewerkte dossiers. Onzekerheid blijft op de bestaande controleprocedure aangewezen. Geen automatische actie bij dry-run, beperkte of onvolledige import.

### Nachtelijke rapportmails

De bestaande individuele synchronisatie- en dagrapportmails tonen compacte cijfers, aparte actieblokken en namen van gewijzigde leerlingen/personeelsaccounts. AD-naamdetails komen uitsluitend uit de in de betreffende run geregistreerde schoolgebonden nachtelijke auditacties (actor 0); niet-bevestigde acties worden apart weergegeven. Geen ruwe logs, wachtwoorden, identificatienummers of privacynotities in mails. De bestaande ontvangers, schoolvrijgave, mailfrequentie en verzendbeveiliging blijven ongewijzigd. Naamdetails zijn begrensd; volledige historiek blijft in het portaal.
