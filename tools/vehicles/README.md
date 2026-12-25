# fedale/vehicles: building its seeds

The records of `fedale/vehicles` (types, makes, makes within a type, models) come from two open
datasets, both CC BY 4.0:

- [VehiclesDB](https://github.com/vehiclesdb/vehiclesdb), its `catalog/` directory: makes and
  models of cars, motorcycles, mopeds, vans, trucks and buses, from the registers of 18 countries.
  Italy is not one of them.
- [ACI, Autoritratto](https://aci.gov.it/attivita-e-progetti/studi-e-ricerche/open-data/): every
  car on the Italian register by *fabbrica*, *tipo* and *serie*. It fills that gap: `IT` among a
  model's countries, how many there are in Italy (`italian_fleet`), and the models sold here that
  VehiclesDB does not have (Autobianchi, most of DR, EMC, Fiat Duna…).

ACI publishes no such list for motorcycles, mopeds, trucks and buses (only totals, or the
largest makes): for those, `IT` missing from a model's countries says nothing.

| Seed | One record for each | Key |
|---|---|---|
| `vehicle_type.csv` | type of vehicle | `car` |
| `vehicle_make.csv` | make | `honda` |
| `vehicle_line.csv` | make within a type: what a type → make → model cascade chooses among, since a make can be in several types | `car/honda` |
| `vehicle_model.csv` | model | `car/honda/civic` |

`popularity` is VehiclesDB's `mass_decile`: 1 for the tenth of its type with the most vehicles in
the countries it covers, 10 for the last one.

## A new version

```bash
git -C ../vehiclesdb pull
# ACI's archive holds Circolante_FTS_Autovetture_<year>.ods; the 2025 one is a .rar file (unrar)
php tools/vehicles/build-seeds.php ../vehiclesdb/catalog /path/to/Circolante_FTS_Autovetture_2025.ods \
  packages/fedale/vehicles/<new version>/seeds packages/fedale/vehicles/<previous version>/seeds
```

**Always give the previous version's seeds.** The seeds are managed: an upgrade deletes the
records whose code is gone, and vehicles may point at them. With them, a model VehiclesDB renamed
keeps the code it was first published under, and one it dropped keeps its row.

Version 1.0.0 was built from VehiclesDB 2026.12.2 and ACI's Autoritratto 2025 (cars on the
register on 2025-12-31): 41,357,302 of its 41,795,962 cars, 99.0%, are under a model.

## Matching ACI's names

A *tipo* is matched by the names, aliases, slugs and former ids of the make's cars, then of its
vans, with or without its drive (`2WD`, `4X4`). What that does not find is in two tables:

- `aci-makes.csv`: ACI's name of a make → its code, and its name when VehiclesDB does not have it;
- `aci-models.csv`: ACI's make and *tipo* → the code of a model. A *tipo* ending in `*` is a prefix;
  `-` leaves it out (it names no model for sure); a model VehiclesDB does not have carries a name.
  The table wins over the names.

ACI's spreadsheets hold "9-3" (Saab) as a date turned into a number, another one every year: the
script reads it back.

The script stops, and lists them, when a *tipo* of 1,000 cars or more is matched by neither; the
rarer ones are left out. It also stops when the national sheet does not add up to its own total.
