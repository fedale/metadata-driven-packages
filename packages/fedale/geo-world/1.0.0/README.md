# World, countries to cities

The countries of the world, the regions or states each is divided into, and their cities: to point
your own objects at, choosing one after the other (country, region, city).

| Object | Records | |
|---|---:|---|
| Country | 250 | countries and territories, with their ISO codes, continent and currency |
| Region or state | 3,831 | the first level below the country: Italy's regions, the states of the USA, Germany's *Länder* |
| City | 33,749 | with population, position and time zone |

- **The cities** are those of 15,000 inhabitants or more, the capitals of countries and of regions,
  and some 800 smaller places with an airport.
- **Names are in English** (*Rome*, *Munich*). *Other names* holds the Italian and the local ones
  (*Roma*, *Monaco di Baviera*, *München*): the search box of the lists finds them. The menu of a
  form searches the name only.
- **A country GeoNames does not divide** (Monaco, Malta) has one region with the name of the country,
  so that a city is always chosen the same way.
- Labels are in English, with an Italian translation.

A city that is not here can be added by hand: a record of yours, which upgrades leave alone. A
country, a region or a city in use cannot be deleted.

**For Italy only**, down to all of its 7,896 municipalities with their ISTAT and cadastral codes, see
`fedale/geo-italy`. The two are independent, and can be installed together: their records are not
linked.

The install writes some 37,800 records, which takes minutes: prefer the console
(`metadata:package:install fedale/geo-world`).

## Data

[GeoNames](https://www.geonames.org), as downloaded on 2026-12-26, licensed under
[Creative Commons Attribution 4.0](https://creativecommons.org/licenses/by/4.0/). Changes: part of
the places and of the fields left out, one other name kept for each language. **If you show the
data to others, keep the credit to GeoNames**:
the form of a city shows it.

Borders, names and the status of territories are GeoNames', not a position of this package.
