# fedale/geo-world: building its seeds

The records of `fedale/geo-world` (countries, regions and states, cities) come from
[GeoNames](https://www.geonames.org), CC BY 4.0.

| Seed | One record for each | Key |
|---|---|---|
| `country.csv` | country or territory | its ISO code, `IT` |
| `subdivision.csv` | first level division (`admin1`) | GeoNames' code, `IT.09`; `MC.00` for a country without any |
| `city.csv` | city | GeoNames' id, `3169070` |

A city is a place of 15,000 inhabitants or more, a capital (of a country or of a subdivision), or one
of `extra-cities.csv`: the small places with an airport of `fedale/airports`.

## A new version

```bash
mkdir /tmp/geonames && cd /tmp/geonames
for file in countryInfo.txt admin1CodesASCII.txt cities500.zip alternateNamesV2.zip; do
    curl -fLO https://download.geonames.org/export/dump/$file
done
unzip cities500.zip && unzip alternateNamesV2.zip     # 800 MB

php -d memory_limit=1G tools/geo-world/build-seeds.php /tmp/geonames \
  packages/fedale/geo-world/<new version>/seeds packages/fedale/geo-world/<previous version>/seeds
```

**Always give the previous version's seeds.** The seeds are managed: an upgrade deletes the records
whose code is gone, and others may point at them. With them, a city that shrank below 15,000
inhabitants, or that GeoNames dropped, keeps its row.

`other_names` holds the Italian name, then those in the first two languages of the country other than
English, then the name without accents.
