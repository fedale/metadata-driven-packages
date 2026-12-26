# fedale/airports: building its seed

The records of `fedale/airports` come from [OurAirports](https://ourairports.com/data/), public domain:
the open airports with scheduled flights and an IATA code. Their key is OurAirports' id, since an IATA
code can move to another airport (`IST`, in 2019).

## A new version

```bash
curl -fL -o /tmp/airports.csv https://davidmegginson.github.io/ourairports-data/airports.csv
# cities500.txt: see tools/geo-world/README.md
php -d memory_limit=1G tools/airports/build-seeds.php /tmp/airports.csv /tmp/geonames/cities500.txt \
  packages/fedale/geo-world/<latest version>/seeds \
  packages/fedale/airports/<new version>/seeds packages/fedale/airports/<previous version>/seeds
```

**Always give the previous version's seeds**, so that an airport that closed keeps its row: the seed is
managed, and an upgrade deletes the records whose code is gone.

When an airport is in a city `fedale/geo-world` does not have, the script stops and lists the lines
to add to `tools/geo-world/extra-cities.csv`. Publish that version of `geo-world` first, and require
it here: a pull request cannot hold both.

## The city of an airport

OurAirports names it (`municipality`): the script looks for that name among those of the places within
70 km, else takes the nearest place within 10 km, else leaves the city empty. `overrides.csv` wins over
both: `airport` is OurAirports' id, `city` GeoNames' id, `-` for no city, `x` to leave the airport out.
It holds the main airports OurAirports puts in the village they are in (Malpensa in Ferno).
