# EMA – installatie en praktijktest

## Installatie
- Uitsluitend voor school 1 en bestaande Smartschool-personeelsaccounts.
- Maak eerst een gecontroleerde databankback-up. Draai uitsluitend de nieuwe migratie:
  php artisan migrate --path=database/migrations/2026_12_04_160000_create_ema_tables.php --force
- Bouw config-, route- en viewcache opnieuw op. Geen nieuwe Composer-afhankelijkheden.
- Rechten via Beheer → Rollen en rechten. Geef leerkrachten ema.view en ema.create; beoordelaars ema.view en ema.approve; secretariaat ema.view en ema.plan, eventueel ema.all.view; ICT heeft de geregistreerde rechten automatisch.
- Ontvangers van automatische berichten hebben ema.view nodig. Gebruik bestaande rollen of selecteer afzonderlijke medewerkers. Geen nieuwe schoolrollen of standaardtoekenningen.
- EMA → Workflow & ontvangers: vul vakgroepindeling en minstens één verantwoordelijke per stap in. Stel een algemene terugvalregel in voor vakken zonder specifieke toewijzing. De voorgestelde ontvangersregels zijn aanpasbaar en moeten worden gecontroleerd. De aanvrager mag nooit de eigen aanvraag goedkeuren.
- De automatische Smartschool-verzending staat standaard uit. Activeer pas na controle van rechten, regels, afzender en sjablonen. De bestaande Laravel-scheduler moet elke minuut draaien. Controleer met php artisan schedule:list. De worker behandelt maximaal 25 berichten per uitvoering. Onzekere verzendingen worden niet automatisch herhaald.
- Privébijlagen worden opgeslagen op de lokale private Laravel-disk. Het bestaande databaseback-upproces omvat geen bijlagebestanden. Controleer afzonderlijke bestandsback-up indien deze documenten bewaard moeten worden.
- Geen gedeelde drive-koppeling. Het definitieve document en het vervoersformulier zijn afzonderlijke A4-afdrukweergaven via de browser; afdrukken of opslaan als PDF gebeurt via het printdialoogvenster.

## Functionele test (afzonderlijke testomgeving, verzending UIT)
1. Geef een fictieve medewerker de aanvraagrechten en twee andere fictieve medewerkers beoordelingsrechten.
2. Stel twee stappen in, met een specifieke vakgroepregel en algemene fallback. Maak een concept, voeg een PDF-bijlage toe en dien in. Controleer automatisch ingevulde aanvrager, klasnamen, groepsindeling en deelnemers.
3. Controleer dat niet-toegewezen medewerkers de aanvraag niet kunnen openen/beoordelen, en dat de aanvrager niet zelf kan goedkeuren.
4. Keur af met een reden, pas aan en dien opnieuw in. Controleer nieuwe revisie en oude historiek. Keur beide stappen goed.
5. Controleer outbox, één bericht per ontvanger per gebeurtenis, aanvullende ontvangers bij bus/trein en eigen vervoer. Test dat gewijzigde workflow-instellingen geen bestaande beoordelingsketen wijzigen.
6. Plan via secretariaat, bekijk kalender, druk A4-aanvraag en vervoersformulier af. Controleer bijlagen en mogelijke overlappingen.
7. Annuleer en controleer de auditgegevens. Controleer dat oude openstaande beoordelingsberichten bij verwerking worden overgeslagen.
8. Test uitsluitend met uitdrukkelijke toestemming de daadwerkelijke Smartschool-verzending naar gecontroleerde ontvangers. Controleer ontvangst en deeplinks na opnieuw aanmelden. Test nooit met echte, onbedoelde ontvangers.

## Afbakening
De school heeft nog geen definitieve lijst met vakgroepen, beoordelaars en ontvangers opgegeven; die wordt in de instellingen ingevuld. Het vervoersformulier is een generiek intern ondertekenformulier, geen vastgesteld juridisch of verzekeringsformulier. Er is geen automatische integratie met Untis, gedeelde drive of externe ticketboekingen; planning en ticketopvolging gebeuren door de verantwoordelijke medewerkers.

## EMA-categorieën en nummering
- Na de basismigratie ook de afzonderlijke migratie uitvoeren: php artisan migrate --path=database/migrations/2026_12_04_170000_add_ema_numbering.php --force.
- EMA → Workflow & ontvangers → EMA-nummering: stel per schooljaar en categorie (EMA IN, EMA UIT, EMA OP SCHOOL) het eerstvolgende vrije nummer in. Een nieuw schooljaar begint standaard bij 001. Een lager vrij nummer is toegestaan, eerder toegewezen nummers worden overgeslagen en nooit hergebruikt binnen dezelfde categorie en schooljaar. De eerste succesvolle indiening reserveert het nummer transactioneel; herindiening en annulering behouden het. Bestaande aanvragen zonder categorie worden niet automatisch ingedeeld; een bevoegd beheerder kan op de detailpagina een nummer toekennen. Technische ID's en deeplinks veranderen niet. {ema_code}, {ema_nummer}, {ema_categorie} en {schooljaar} zijn beschikbaar in berichten; eerder klaargezette of verstuurde berichten worden niet herschreven. Goedkeurings- en ontvangersregels kunnen optioneel filteren op EMA-categorie. De drie categorieën en aparte reeksen zijn voorlopig; definitieve afspraken volgen na overleg met het secretariaat. Bestaande nummers buiten het LVS worden niet geïmporteerd: stel de volgende nummers zelf in.

## Instellingen per tabblad
Workflow & ontvangers heeft zes afzonderlijke pagina's onder dezelfde route (`?tab=numbering|steps|groups|approvals|recipients|smartschool`), elk met eigen opslag. Wijzigingen aan een andere sectie worden niet meegeschreven. Bij herordening worden bestaande regels aan het oorspronkelijke stapnummer gekoppeld en automatisch hernummerd; een stap met gekoppelde regels kan pas worden verwijderd nadat die regels zijn verwijderd. Gebruikte vakgroepen kunnen niet zomaar worden verwijderd of hernoemd. Bij gelijktijdige wijzigingen wordt een verouderd formulier geweigerd. Geen schemawijziging.

## Officieel aanvraagformulier
De ligging bepaalt rechtstreeks de categorie en nummerreeks: in Sint-Truiden = EMA IN, buiten Sint-Truiden = EMA UIT, op school = EMA OP SCHOOL. Geen tweede keuzelijst of automatische adresgeocodering. Eerste indieningsdatum, leiding, lescontext, lokaal, externe begeleiders, vervoerder, busprijs, lessen per datum en lesuur 1–8, vaste vervangingen, studietaken en toezichten zijn opgenomen in de aanvraagdetails en het afdrukbare document. Vervangings- en toezichtsgegevens blijven manueel in te vullen; geen automatische Untis-koppeling. Bestaande aanvragen en snapshots blijven behouden. De extra velden worden opgeslagen in bestaande JSON-details; geen migratie nodig.

## Centraal vakgroepenbeheer
Na de aparte migratie `php artisan migrate --path=database/migrations/2026_12_04_180000_create_school_subject_groups.php --force` beheert de school vakgroepen via Beheer → Vakgroepenbeheer (`beheer.subject_groups.manage`). De migratie neemt de bestaande EMA-indeling over; er worden geen gegokte vakgroepen of vaknamen toegevoegd. De huidige Smartschool-klaskoppelingen leveren de selecteerbare vaknamen, met mogelijkheid om ontbrekende vaknamen toe te voegen. Eén vak behoort tot één vakgroep. EMA leest de centrale indeling, het tabblad Vakgroepen toont het overzicht en een link naar het centrale beheer. Hernoemen/verwijderen van vakgroepen die in EMA-regels gebruikt worden, wordt geweigerd. Bestaande EMA-revisies behouden hun snapshots. Instellingen vóór migratie blijven leesbaar.
