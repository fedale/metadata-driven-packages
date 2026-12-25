# Vehicles

Vehicles by **plate**, each with its type, make and model, chosen one after the other: pick
*Motorcycle* and the make's menu lists the makes of motorcycles; pick *Honda* and the model's
menu lists Honda's motorcycles. The server checks the choice too.

| Object | Records | |
|---|---:|---|
| Vehicle | none | yours: plate, type, make, model, year, notes |
| Vehicle type | 6 | car, motorcycle, moped, van, truck, bus |
| Make | 981 | with its country of origin, when known |
| Make within a type | 1,284 | Honda's cars, Honda's motorcycles…: what the make's menu lists |
| Model | 16,499 | with its body types, the countries it is found in, how common it is |

The menus show the first 20 names: type to find the others.

- **A form, Vehicle registration**, and a section of the home page, Vehicles.
- **A role, `ROLE_VEHICLE_REGISTRAR`**, installed assigned to no one: it keeps the vehicles and
  reads the catalogue.
- Labels are in English, with an Italian translation. The names of the types are records, in
  English: rename them as you like.

A model that is not in the catalogue can be added by hand: a record of yours, which upgrades leave
alone. A type, make or model with vehicles cannot be deleted.

**The catalogue is a list of names, not of specifications**: no versions, engines or power. The
Italian fleet covers cars only: for motorcycles, mopeds, trucks and buses, `IT` missing among the
countries says nothing.

The install writes some 18,800 records, which takes minutes: prefer the console
(`metadata:package:install fedale/vehicles`).

## Data

- [Vehicle data by VehiclesDB](https://vehiclesdb.com), release 2026.12.2, CC BY 4.0.
- ACI, [Autoritratto 2025](https://aci.gov.it/attivita-e-progetti/studi-e-ricerche/open-data/)
  (cars on the Italian register on 2025-12-31), CC BY 4.0: the Italian fleet, and the models
  VehiclesDB does not have.

Changes: records of both were matched by name, ACI's counts added up by model, and part of the
fields left out. **If you show the catalogue to others, keep the credit**: the form shows it
under its fields.

VehiclesDB is built from the official sources below, with the statement each one asks for.

### Argentine initial car registrations (DNRPA microdata)

- Source: https://datos.jus.gob.ar/dataset/inscripciones-iniciales-de-autos
- License: [Creative Commons Attribution 4.0](https://datos.gob.ar/acerca/seccion/marco-legal)
- Statement: Contains DNRPA vehicle registration data (Ministerio de Justicia, Argentina) from datos.jus.gob.ar, licensed under Creative Commons Attribution 4.0.

### Australian registered road vehicles by make and model (BITRE Road Vehicles Australia)

- Source: https://data.gov.au/data/dataset/road-vehicles-australia-january-2025
- License: [Creative Commons Attribution 3.0 Australia](https://creativecommons.org/licenses/by/3.0/au/)
- Statement: © Commonwealth of Australia 2025. Source: Bureau of Infrastructure and Transport Research Economics (BITRE), Road vehicles Australia, January 2025 (data.gov.au), licensed under Creative Commons Attribution 3.0 Australia (https://creativecommons.org/licenses/by/3.0/au/). VehiclesDB aggregated, normalised and reconciled these counts to its make/model records; this is not endorsed by BITRE or the Commonwealth.

### Canadian fuel consumption ratings (Natural Resources Canada)

- Source: https://open.canada.ca/data/en/dataset/98f1a129-f628-4ce4-b24d-6f16bf24dd64
- License: [Open Government Licence – Canada](https://open.canada.ca/en/open-government-licence-canada)
- Statement: Contains information licensed under the Open Government Licence – Canada (Natural Resources Canada fuel consumption ratings).

### Strassenverkehrsamt Kanton Thurgau — Fahrzeugbestand Kanton Thurgau am 01.01.2026

- Source: https://data.tg.ch/explore/dataset/djs-stv-7/
- License: [Creative Commons Attribution 4.0 International (CC BY 4.0)](https://creativecommons.org/licenses/by/4.0/)
- Statement: Contains data from the Strassenverkehrsamt Kanton Thurgau — "Fahrzeugbestand Kanton Thurgau am 01.01.2026" (data.tg.ch, dataset djs-stv-7; originally from the Open Data stock of the Swiss Federal Roads Office ASTRA), licensed CC BY 4.0. One canton only; aggregated, presence-only.

### German new car registrations by make and model series (KBA FZ10)

- Source: https://www.kba.de/DE/Statistik/Produktkatalog/produkte/Fahrzeuge/fz10/fz10_gentab.html
- License: [Datenlizenz Deutschland – Namensnennung – Version 2.0](https://www.govdata.de/dl-de/by-2-0)
- Statement: Datenquelle: Kraftfahrt-Bundesamt (KBA), Neuzulassungen von Personenkraftwagen nach Marken und Modellreihen (FZ 10); dl-de/by-2-0. Data reconciled/normalized by VehiclesDB (changes marked per license).

### German vehicle fleet and Lkw registrations by manufacturer and trade name (KBA FZ 2.2, FZ 2.8, FZ 4.8)

- Source: https://www.kba.de/DE/Statistik/Produktkatalog/produkte/Fahrzeuge/fz2_b_uebersicht.html
- License: [Datenlizenz Deutschland – Namensnennung – Version 2.0](https://www.govdata.de/dl-de/by-2-0)
- Statement: Datenquelle: Kraftfahrt-Bundesamt (KBA), Bestand an Personenkraftwagen (FZ 2.2) und an Nutzfahrzeugen (FZ 2.8) nach Herstellern und Handelsnamen sowie Neuzulassungen von Lastkraftwagen nach Herstellern und Handelsnamen (FZ 4.8); dl-de/by-2-0. Data reconciled/normalized by VehiclesDB (changes marked per license).

### Spanish vehicle registrations (DGT microdata, MATRABA)

- Source: https://www.dgt.es/menusecundario/dgt-en-cifras/matraba-listados/matriculaciones-automoviles-mensual.html
- License: [Spanish public-sector reuse terms (datos.gob.es aviso legal)](https://datos.gob.es/es/aviso-legal)
- Statement: Contains data from the Dirección General de Tráfico (DGT) vehicle registration microdata, reused under Spain's public sector information reuse terms (Ley 37/2007; datos.gob.es).

### Finnish vehicle register open data (Traficom)

- Source: https://tieto.traficom.fi/en/datatraficom/open-data
- License: [Creative Commons Attribution 4.0](https://tieto.traficom.fi/en/datatraficom/open-data)
- Statement: Contains Traficom's open vehicle register data (Finland), licensed under Creative Commons Attribution 4.0.

### Irish new private car licensing statistics (CSO table TEM20)

- Source: https://data.cso.ie/table/TEM20
- License: [Creative Commons Attribution 4.0](https://www.cso.ie/en/aboutus/whoweare/copyrightpolicy/)
- Statement: Contains Central Statistics Office (Ireland) data (table TEM20), licensed under Creative Commons Attribution 4.0 (© Government of Ireland).

### Israel Ministry of Transport — vehicle register (data.gov.il)

- Source: https://data.gov.il/dataset/degem-rechev-wltp
- License: [Facts with credit to data.gov.il, under the data.gov.il Terms of Use (רישיון שימוש; dataset license_id other-open) — not relicensed CC BY 4.0](https://data.gov.il/he/terms-of-use)
- Statement: Israel: aggregate vehicle counts derived from the vehicle register datasets of the Ministry of Transport and Road Safety (משרד התחבורה והבטיחות בדרכים), published on data.gov.il (Israel National Digital Agency). These counts are published as facts, with credit to data.gov.il, under the data.gov.il Terms of Use (https://data.gov.il/he/terms-of-use); they are not relicensed under CC BY 4.0.

### Luxembourg vehicle register operations (SNCA)

- Source: https://data.public.lu/en/datasets/operations-delta-des-vehicules-au-luxembourg/
- License: [Creative Commons Zero (CC0)](https://data.public.lu/en/datasets/operations-delta-des-vehicules-au-luxembourg/)
- Statement: Contains public data from the Luxembourg vehicle register (SNCA, CC0).

### Malaysian car registration transactions (JPJ via data.gov.my)

- Source: https://data.gov.my/data-catalogue/registration_transactions_car
- License: [Creative Commons Attribution 4.0](https://data.gov.my/data-catalogue/registration_transactions_car)
- Statement: Contains JPJ vehicle registration data from data.gov.my (Government of Malaysia), licensed under Creative Commons Attribution 4.0.

### Dutch vehicle register (RDW Open Data)

- Source: https://opendata.rdw.nl/Voertuigen/Open-Data-RDW-Gekentekende_voertuigen/m9d7-ebf2
- License: [Public Domain (CC0)](https://data.overheid.nl/dataset/11441-open-data-rdw--gekentekende-voertuigen)
- Statement: Contains public data from the Dutch vehicle register (CC0).

### Statens vegvesen — Periodisk kjøretøykontroll (PKK)

- Source: https://dataut.vegvesen.no/dataset/periodisk-kjoretoy-kontroll
- License: [Creative Commons Navngivelse 4.0 Internasjonal (CC BY 4.0)](https://creativecommons.org/licenses/by/4.0/deed.no)
- Statement: Contains data from Statens vegvesen — Periodisk kjøretøykontroll, licensed CC BY 4.0. Licence asserted by the publisher's own catalogue record (dataut.vegvesen.no) and mirrored by data.norge.no; the GitHub distribution itself carries no LICENSE file.

### New Zealand Motor Vehicle Register (Waka Kotahi NZTA open data)

- Source: https://opendata-nzta.opendata.arcgis.com/datasets/NZTA::motor-vehicle-register/about
- License: [Creative Commons Attribution 4.0](https://creativecommons.org/licenses/by/4.0/legalcode.en)
- Statement: Contains data from the New Zealand Motor Vehicle Register (Waka Kotahi NZ Transport Agency), licensed under Creative Commons Attribution 4.0.

### Thai new vehicle registrations by brand and model (DLT)

- Source: https://gdcatalog.dlt.go.th/dataset/59a045dc-3ec4-4908-b035-ba789101b7f5
- License: [Open Data Common (Thai government open data)](https://gdcatalog.dlt.go.th/dataset/59a045dc-3ec4-4908-b035-ba789101b7f5)
- Statement: Contains Thai Department of Land Transport first-registration statistics (gdcatalog.dlt.go.th), published as government open data ("Open Data Common").

### Ukrainian vehicle registration operations (MVS/HSC open data)

- Source: https://data.gov.ua/dataset/06779371-308f-42d7-895e-5a39833375f0
- License: [Creative Commons Attribution](https://data.gov.ua/dataset/06779371-308f-42d7-895e-5a39833375f0)
- Statement: Contains vehicle registration data from Ukraine's Ministry of Internal Affairs (data.gov.ua), licensed under Creative Commons Attribution.

### UK vehicle licensing statistics (DfT/DVLA table VEH0120)

- Source: https://www.gov.uk/government/statistical-data-sets/vehicle-licensing-statistics-data-files
- License: [Open Government Licence v3.0](https://www.nationalarchives.gov.uk/doc/open-government-licence/version/3/)
- Statement: Contains public sector information licensed under the Open Government Licence v3.0 (source: Department for Transport / DVLA, table VEH0120).

### US EPA/DOE fuel economy vehicle catalog (fueleconomy.gov)

- Source: https://www.fueleconomy.gov/feg/download.shtml
- License: [US Government public domain (17 USC §105)](https://www.energy.gov/web-policies)
- Statement: Contains US EPA/DOE fuel economy data (fueleconomy.gov), a US Government work in the public domain; DOE acknowledged as requested.

