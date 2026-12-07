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
