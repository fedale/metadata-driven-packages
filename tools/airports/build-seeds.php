#!/usr/bin/env php
<?php

declare(strict_types=1);

namespace Fedale\PackageCatalog\Tools\Airports;

/*
 * Writes the seed of fedale/airports (airport.csv) from OurAirports' airports.csv
 * (https://ourairports.com/data/, public domain), each airport in its city of fedale/geo-world.
 *
 *   php tools/airports/build-seeds.php <airports.csv> <cities500.txt> <geo-world>/seeds \
 *       <package>/seeds [<previous version>/seeds]
 *
 * The airports: open, with scheduled flights and an IATA code.
 *
 * The city is the one OurAirports names, looked for by its GeoNames names around the airport, else
 * the nearest place. overrides.csv, next to this script, wins over both: OurAirports' id => the
 * GeoNames id of the city; "-" for no city, "x" to leave the airport out. The script stops, and
 * lists them, when cities are missing from geo-world: add them to
 * tools/geo-world/extra-cities.csv and publish a new version of fedale/geo-world first.
 *
 * With the seeds of the previous version, no code ever disappears: an airport that closed, or lost
 * its flights, keeps its row. The seed is managed, and a code missing from a new version would
 * delete a record that others may point at.
 *
 * The output is sorted by code: the same sources always give the same bytes.
 */

const HEADER = ['code', 'iata_code', 'icao_code', 'name', 'type', 'country', 'subdivision', 'city', 'latitude', 'longitude', 'elevation', 'website', 'other_names'];

const COLUMNS = ['id', 'type', 'name', 'latitude_deg', 'longitude_deg', 'elevation_ft', 'iso_country', 'iso_region', 'municipality', 'scheduled_service', 'icao_code', 'iata_code', 'home_link', 'keywords'];

const TYPES = ['large_airport', 'medium_airport', 'small_airport', 'heliport', 'seaplane_base'];

/** Parts of a city, and places that are no more. */
const NOT_CITIES = ['PPLX', 'PPLH', 'PPLQ', 'PPLW', 'PPLCH'];

/** How far a city of the name OurAirports gives may be, in km; the nearest place, whatever its name. */
const NAMED_WITHIN = 70;
const NEAREST_WITHIN = 10;

/** A city found by another of its names only counts as this much farther, in km. */
const OTHER_NAME = 20;

function fail(string $message): never
{
    fwrite(\STDERR, $message."\n");
    exit(1);
}

/**
 * @return \Generator<array<string, string>> the rows of a CSV file with a header
 */
function csv_rows(string $file): \Generator
{
    $handle = is_file($file) ? fopen($file, 'r') : false;
    if (false === $handle) {
        fail(sprintf('%s cannot be read.', $file));
    }
    $header = array_map(strval(...), fgetcsv($handle, null, ',', '"', '') ?: []);
    while (false !== ($row = fgetcsv($handle, null, ',', '"', ''))) {
        if (count($row) !== count($header)) {
            fail(sprintf('%s: a row has %d columns, not %d.', $file, count($row), count($header)));
        }
        yield array_combine($header, array_map(static fn (?string $value): string => trim((string) $value), $row));
    }
    fclose($handle);
}

/** "Sta. Cruz de Tenerife" => "stacruzdetenerife" */
function key_of(string $name): string
{
    /** @var \Transliterator|null $transliterator */
    static $transliterator = null;
    $transliterator ??= \Transliterator::create('Any-Latin; Latin-ASCII; Lower()') ?? fail('The intl extension cannot transliterate.');
    /** @var array<string, string> $keys the places around an airport are around its neighbours too */
    static $keys = [];

    return $keys[$name] ??= (string) preg_replace('~[^a-z0-9]+~', '', (string) $transliterator->transliterate($name));
}

function km(float $latitude, float $longitude, float $toLatitude, float $toLongitude): float
{
    $a = sin(deg2rad($toLatitude - $latitude) / 2) ** 2
        + cos(deg2rad($latitude)) * cos(deg2rad($toLatitude)) * sin(deg2rad($toLongitude - $longitude) / 2) ** 2;

    return 12742 * asin(min(1.0, sqrt($a)));
}

/**
 * Labels as a tags field takes them: no comma, 50 characters at most, not twice ignoring case.
 *
 * @param list<string> $labels
 */
function tags(array $labels, string $name): string
{
    $kept = [];
    foreach ($labels as $label) {
        $label = trim($label);
        if ('' !== $label && false === strpbrk($label, ',|') && mb_strlen($label) <= 50 && mb_strtolower($label) !== mb_strtolower($name)) {
            $kept[mb_strtolower($label)] ??= $label;
        }
    }

    return implode('|', $kept);
}

/**
 * @param list<array{id: string, name: string, subdivision: string, latitude: float, longitude: float, names: string}> $places those of the airport's country
 *
 * @return array{id: string, name: string, subdivision: string}|null
 */
function city_of(string $municipality, float $latitude, float $longitude, array $places): ?array
{
    // "Milan (MI)", "Paris (Orly, Val-de-Marne)", "Cincinnati / Covington": the first name with a city wins.
    $wanted = array_values(array_unique(array_filter(array_map(key_of(...), [$municipality, ...(preg_split('~[/,()]~', $municipality) ?: [])]))));
    /** @var array<int, array{float, array{id: string, name: string, subdivision: string}}> $named by the position of the name in $wanted */
    $named = [];
    $nearest = null;
    foreach ($places as $place) {
        // A degree of latitude is 111 km: most places are out at once.
        if (abs($place['latitude'] - $latitude) > NAMED_WITHIN / 111) {
            continue;
        }
        $km = km($latitude, $longitude, $place['latitude'], $place['longitude']);
        if ($km <= NEAREST_WITHIN && (null === $nearest || $km < $nearest[0])) {
            $nearest = [$km, $place];
        }
        if ($km > NAMED_WITHIN || [] === $wanted) {
            continue;
        }
        $name = key_of($place['name']);
        $names = array_map(key_of(...), explode(',', $place['names']));
        foreach ($wanted as $i => $one) {
            if ($one !== $name && !in_array($one, $names, true)) {
                continue;
            }
            $score = $km + ($one === $name ? 0 : OTHER_NAME);
            if (!isset($named[$i]) || $score < $named[$i][0]) {
                $named[$i] = [$score, $place];
            }
        }
    }
    ksort($named);

    return (reset($named) ?: $nearest)[1] ?? null;
}

[, $source, $gazetteer, $geo, $output, $previous] = $argv + [null, null, null, null, null, null];
if (!is_string($source) || !is_string($gazetteer) || !is_string($geo) || !is_string($output)) {
    fail('Usage: php tools/airports/build-seeds.php <airports.csv> <cities500.txt> <geo-world>/seeds <package>/seeds [<previous version>/seeds]');
}
if (!is_dir($output)) {
    fail(sprintf('%s is not a directory.', $output));
}

$countries = [];
foreach (csv_rows($geo.'/country.csv') as $row) {
    $countries[$row['code'] ?? ''] = true;
}
$cities = [];
foreach (csv_rows($geo.'/city.csv') as $row) {
    $cities[$row['code'] ?? ''] = $row['subdivision'] ?? '';
}
$overrides = [];
foreach (csv_rows(__DIR__.'/overrides.csv') as $row) {
    $overrides[$row['airport'] ?? ''] = $row['city'] ?? '';
}

$airports = [];
$used = [];
foreach (csv_rows($source) as $row) {
    foreach (COLUMNS as $column) {
        $row[$column] ?? fail(sprintf('No column "%s": OurAirports changed the file.', $column));
    }
    if ('yes' !== $row['scheduled_service'] || 'closed' === $row['type'] || 1 !== preg_match('~^[A-Z]{3}$~', $row['iata_code']) || 'x' === ($overrides[$row['id']] ?? null)) {
        continue;
    }
    if (!in_array($row['type'], TYPES, true)) {
        fail(sprintf('%s: unknown type "%s".', $row['iata_code'], $row['type']));
    }
    if (!isset($countries[$row['iso_country']])) {
        fail(sprintf('%s: the country "%s" is not in geo-world.', $row['iata_code'], $row['iso_country']));
    }
    if (isset($used[$row['iata_code']])) {
        fail(sprintf('%s is the code of two airports, %s and %s: leave one out in overrides.csv.', $row['iata_code'], $used[$row['iata_code']], $row['id']));
    }
    $used[$row['iata_code']] = $row['id'];
    $airports[$row['id']] = $row;
}

$places = [];
$byId = [];
$handle = is_file($gazetteer) ? fopen($gazetteer, 'r') : false;
if (false === $handle) {
    fail(sprintf('%s cannot be read.', $gazetteer));
}
while (false !== ($line = fgets($handle))) {
    $row = explode("\t", $line);
    if (count($row) < 19) {
        fail('cities500.txt: a row has less than 19 columns: GeoNames changed the file.');
    }
    if (!in_array($row[7], NOT_CITIES, true) || isset($cities[$row[0]])) {
        $place = ['id' => $row[0], 'name' => $row[1], 'subdivision' => $row[8].'.'.$row[10], 'latitude' => (float) $row[4], 'longitude' => (float) $row[5], 'names' => $row[2].','.$row[3]];
        $places[$row[8]][] = $place;
        $byId[$row[0]] = $place;
    }
}
fclose($handle);

$records = [];
$missing = [];
$without = [];
/** @var array<string, array<string, int>> $regions OurAirports' region => the subdivisions its airports are in */
$regions = [];
foreach ($airports as $id => $row) {
    $override = $overrides[$id] ?? null;
    $city = match (true) {
        '-' === $override => null,
        null !== $override => $byId[$override] ?? fail(sprintf('overrides.csv: %s is not in cities500.txt.', $override)),
        default => city_of($row['municipality'], (float) $row['latitude_deg'], (float) $row['longitude_deg'], $places[$row['iso_country']] ?? []),
    };
    $subdivision = '';
    if (null === $city) {
        $without[] = $id;
    } elseif (!isset($cities[$city['id']])) {
        $missing[$city['id']] = $city['name'];
    } else {
        $subdivision = $cities[$city['id']];
        $regions[$row['iso_region']][$subdivision] = ($regions[$row['iso_region']][$subdivision] ?? 0) + 1;
    }
    $icao = 1 === preg_match('~^[A-Z]{4}$~', $row['icao_code']) ? $row['icao_code'] : '';
    $records[$id] = [
        'code' => (string) $id,
        'iata_code' => $row['iata_code'],
        'icao_code' => $icao,
        'name' => $row['name'],
        'type' => $row['type'],
        'country' => $row['iso_country'],
        'subdivision' => $subdivision,
        'city' => $city['id'] ?? '',
        'latitude' => (string) round((float) $row['latitude_deg'], 5),
        'longitude' => (string) round((float) $row['longitude_deg'], 5),
        'elevation' => $row['elevation_ft'],
        'website' => false !== filter_var($row['home_link'], \FILTER_VALIDATE_URL) ? $row['home_link'] : '',
        'other_names' => tags(explode(',', $row['keywords']), $row['name']),
    ];
}
if ([] !== $missing) {
    ksort($missing);
    fwrite(\STDERR, sprintf("%d cities are not in geo-world. For tools/geo-world/extra-cities.csv:\n", count($missing)));
    foreach ($missing as $id => $name) {
        fputcsv(\STDERR, [(string) $id, $name], ',', '"', '');
    }
    exit(1);
}
// Without a city, the subdivision all the airports of the same region are in.
foreach ($without as $id) {
    $known = $regions[$airports[$id]['iso_region']] ?? [];
    if (1 === count($known)) {
        $records[$id]['subdivision'] = (string) array_key_first($known);
    }
}

$kept = 0;
if (is_string($previous)) {
    foreach (csv_rows($previous.'/airport.csv') as $row) {
        $id = $row['code'] ?? fail('The previous version has no column "code".');
        if (isset($records[$id])) {
            continue;
        }
        // Its IATA code may be another airport's by now.
        if (isset($used[$row['iata_code'] ?? ''])) {
            $row['iata_code'] = '';
        }
        $records[$id] = $row;
        ++$kept;
    }
}

ksort($records, \SORT_NUMERIC);
$handle = fopen($output.'/airport.csv', 'w');
if (false === $handle) {
    fail(sprintf('%s/airport.csv cannot be written.', $output));
}
fputcsv($handle, HEADER, ',', '"', '');
foreach ($records as $record) {
    fputcsv($handle, array_map(static fn (string $column): string => $record[$column] ?? '', HEADER), ',', '"', '');
}
fclose($handle);
printf("airport: %d records, %d without a city%s\n", count($records), count($without), is_string($previous) ? sprintf(', %d kept from the previous version', $kept) : '');
