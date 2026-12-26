# Airports

The airports of the world with scheduled flights, each with the country, the region and the city it
serves.

| Object | Records | |
|---|---:|---|
| Airport | 4,134 | in 234 countries and territories |

- **IATA and ICAO codes**, type and size, position, elevation in feet, website.
- **Chosen by code or by name**: an airport shows as `FCO · Rome–Fiumicino Leonardo da Vinci
  International Airport`, so the menu of a form finds it by either.
- **The city is the one it serves** (Malpensa: Milan) when OurAirports says it, else the place it is
  in. 551 airports, most of them in villages of less than 500 inhabitants, have none.
- Labels are in English, with an Italian translation.

It requires **`fedale/geo-world`**, whose countries, regions and cities it points at: installing it
from the catalog installs that one too.

**Not here**: airports without scheduled flights, airfields, private heliports, and the few with
flights but no IATA code. You can add one by hand: a record of yours, which upgrades leave alone.

## Data

[OurAirports](https://ourairports.com/data/), public domain, as downloaded on 2026-12-26. The cities
were matched by name and distance, with those of the main airports checked by hand. **Not for
navigation**: the data is kept by volunteers and comes without any warranty.
