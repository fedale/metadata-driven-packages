#!/usr/bin/env php
<?php

declare(strict_types=1);

namespace Fedale\PackageCatalog\Tools\GeoWorld;

/*
 * Writes the seeds of fedale/geo-world (country.csv, subdivision.csv, city.csv) from GeoNames
 * (https://www.geonames.org, CC BY 4.0): countryInfo.txt, admin1CodesASCII.txt, cities500.txt and
 * alternateNamesV2.txt of https://download.geonames.org/export/dump/, in one directory.
 *
 *   php tools/geo-world/build-seeds.php <geonames directory> <package>/seeds [<previous version>/seeds]
 *
 * A city is a place of CITY_FROM inhabitants or more, the capital of a country or of a subdivision,
 * or one listed in extra-cities.csv, next to this script (small places with an airport).
 *
 * With the seeds of the previous version, no code ever disappears: a record GeoNames dropped, or a
 * city that shrank, keeps its row. The seeds are managed, and a code missing from a new version
 * would delete a record that others may point at.
 *
 * The output is sorted by code: the same sources always give the same bytes.
 */

const CITY_FROM = 15000;

/** Parts of a city, and places that are no more. */
const NOT_CITIES = ['PPLX', 'PPLH', 'PPLQ', 'PPLW', 'PPLCH'];

/** Countries that are no more, still in countryInfo.txt: Netherlands Antilles, Serbia and Montenegro. */
const DISSOLVED = ['AN', 'CS'];

const CONTINENTS = ['AF' => 'africa', 'AN' => 'antarctica', 'AS' => 'asia', 'EU' => 'europe', 'NA' => 'north_america', 'OC' => 'oceania', 'SA' => 'south_america'];

/** Besides Italian, how many of a country's languages its places are also named in. */
const LOCAL_LANGUAGES = 2;

const HEADERS = [
    'country' => ['code', 'name', 'iso3', 'continent', 'currency', 'other_names'],
    'subdivision' => ['code', 'name', 'country', 'other_names'],
    'city' => ['code', 'name', 'country', 'subdivision', 'capital', 'population', 'latitude', 'longitude', 'timezone', 'other_names'],
];

function fail(string $message): never
{
    fwrite(\STDERR, $message."\n");
    exit(1);
}

/**
 * @return \Generator<list<string>> the rows of one of GeoNames' files, of $columns columns at least
 */
function rows(string $file, int $columns): \Generator
{
    $handle = is_file($file) ? fopen($file, 'r') : false;
    if (false === $handle) {
        fail(sprintf('%s cannot be read.', $file));
    }
    while (false !== ($line = fgets($handle))) {
        $line = rtrim($line, "\r\n");
        if ('' === $line || '#' === $line[0]) {
            continue;
        }
        $row = explode("\t", $line);
        if (count($row) < $columns) {
            fail(sprintf('%s: a row has %d columns, not %d: GeoNames changed the file. %s', $file, count($row), $columns, $line));
        }
        yield $row;
    }
    fclose($handle);
}

/**
 * @return array<string, array<string, string>> the rows of a CSV file with a header, by code
 */
function csv_rows(string $file): array
{
    $handle = is_file($file) ? fopen($file, 'r') : false;
    if (false === $handle) {
        fail(sprintf('%s cannot be read.', $file));
    }
    $header = array_map(strval(...), fgetcsv($handle, null, ',', '"', '') ?: []);
    $rows = [];
    while (false !== ($row = fgetcsv($handle, null, ',', '"', ''))) {
        if (count($row) !== count($header)) {
            fail(sprintf('%s: a row has %d columns, not %d.', $file, count($row), count($header)));
        }
        $values = array_combine($header, array_map(strval(...), $row));
        $rows[$values['code'] ?? fail(sprintf('%s has no column "code".', $file))] = $values;
    }
    fclose($handle);

    return $rows;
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
 * @param array<int|string, array<string, string>> $records by code
 * @param array<string, array<string, string>>     $before  those of the previous version
 */
function write(string $directory, string $name, array $records, array $before): void
{
    $dropped = array_diff_key($before, $records);
    $records += $dropped;
    ksort($records, \SORT_STRING);
    $handle = fopen($directory.'/'.$name.'.csv', 'w');
    if (false === $handle) {
        fail(sprintf('%s/%s.csv cannot be written.', $directory, $name));
    }
    fputcsv($handle, HEADERS[$name], ',', '"', '');
    foreach ($records as $record) {
        fputcsv($handle, array_map(static fn (string $column): string => $record[$column] ?? '', HEADERS[$name]), ',', '"', '');
    }
    fclose($handle);
    printf("%s: %d records%s\n", $name, count($records), [] === $before ? '' : sprintf(', %d kept from the previous version', count($dropped)));
}

[, $source, $output, $previous] = $argv + [null, null, null, null];
if (!is_string($source) || !is_string($output)) {
    fail('Usage: php tools/geo-world/build-seeds.php <geonames directory> <package>/seeds [<previous version>/seeds]');
}
if (!is_dir($output)) {
    fail(sprintf('%s is not a directory.', $output));
}
$before = [];
foreach (array_keys(HEADERS) as $seed) {
    $before[$seed] = is_string($previous) ? csv_rows($previous.'/'.$seed.'.csv') : [];
}

$countries = [];
$languages = [];
/** @var array<int, array{string, string}> $wanted GeoNames id => the country, and the name, of a record */
$wanted = [];
foreach (rows($source.'/countryInfo.txt', 17) as $row) {
    if (in_array($row[0], DISSOLVED, true)) {
        continue;
    }
    $countries[$row[0]] = [
        'code' => $row[0],
        'name' => $row[4],
        'iso3' => $row[1],
        'continent' => CONTINENTS[$row[8]] ?? fail(sprintf('%s: unknown continent "%s".', $row[0], $row[8])),
        'currency' => $row[10],
        'geonameid' => $row[16],
    ];
    $local = array_map(static fn (string $language): string => explode('-', $language)[0], explode(',', $row[15]));
    $languages[$row[0]] = ['it', ...array_slice(array_values(array_diff($local, ['en', 'it', ''])), 0, LOCAL_LANGUAGES)];
    if (in_array('it', $local, true)) {
        $languages[$row[0]] = array_values(array_unique($languages[$row[0]]));
    }
    $wanted[(int) $row[16]] = [$row[0], $row[4]];
}

$subdivisions = [];
foreach (rows($source.'/admin1CodesASCII.txt', 4) as $row) {
    $country = explode('.', $row[0])[0];
    if (isset($countries[$country])) {
        $subdivisions[$row[0]] = ['code' => $row[0], 'name' => $row[1], 'country' => $country, 'ascii' => $row[2], 'geonameid' => $row[3]];
        $wanted[(int) $row[3]] = [$country, $row[1]];
    }
}

$extra = csv_rows(__DIR__.'/extra-cities.csv');
$cities = [];
foreach (rows($source.'/cities500.txt', 19) as $row) {
    [$id, $name, $ascii, , $latitude, $longitude, , $feature, $country, , $admin1] = $row;
    $capital = match ($feature) {
        'PPLC' => 'country',
        'PPLA' => 'subdivision',
        default => '',
    };
    if (!isset($countries[$country]) || (!isset($extra[$id]) && (in_array($feature, NOT_CITIES, true) || ((int) $row[14] < CITY_FROM && '' === $capital)))) {
        continue;
    }
    $subdivision = $country.'.'.$admin1;
    if (!isset($subdivisions[$subdivision])) {
        // A country GeoNames does not divide (Monaco), or a city it puts in no division: one for the
        // whole country, so that a city is always chosen the same way.
        $subdivision = $country.'.00';
        $subdivisions[$subdivision] ??= ['code' => $subdivision, 'name' => $countries[$country]['name'], 'country' => $country, 'ascii' => '', 'geonameid' => $countries[$country]['geonameid']];
    }
    $cities[$id] = [
        'code' => $id,
        'name' => $name,
        'country' => $country,
        'subdivision' => $subdivision,
        'capital' => $capital,
        // GeoNames writes 0 for a population it does not know.
        'population' => '0' === $row[14] ? '' : $row[14],
        'latitude' => $latitude,
        'longitude' => $longitude,
        'timezone' => $row[17],
        'ascii' => $ascii,
        'geonameid' => $id,
    ];
    $wanted[(int) $id] = [$country, $name];
}
$missing = array_diff_key($extra, $cities);
if ([] !== $missing) {
    fail(sprintf('extra-cities.csv: not in cities500.txt: %s.', implode(', ', array_keys($missing))));
}

/** @var array<int, array<string, array{int, string}>> $names GeoNames id => language => rank, name */
$names = [];
foreach (rows($source.'/alternateNamesV2.txt', 4) as $row) {
    $id = (int) $row[1];
    if (!isset($wanted[$id]) || !in_array($row[2], $languages[$wanted[$id][0]], true)) {
        continue;
    }
    // Colloquial and historic names left out; the preferred one first, a short one last.
    if ('1' === ($row[6] ?? '') || '1' === ($row[7] ?? '')) {
        continue;
    }
    $rank = ('1' === ($row[4] ?? '') ? 0 : 2) + ('1' === ($row[5] ?? '') ? 1 : 0);
    if (!isset($names[$id][$row[2]]) || $rank < $names[$id][$row[2]][0]) {
        $names[$id][$row[2]] = [$rank, $row[3]];
    }
}

$records = ['country' => $countries, 'subdivision' => $subdivisions, 'city' => $cities];
foreach ($records as $seed => $list) {
    foreach ($list as $code => $record) {
        $labels = [];
        foreach ($languages[$record['country'] ?? $record['code']] as $language) {
            $labels[] = $names[(int) $record['geonameid']][$language][1] ?? '';
        }
        $list[$code]['other_names'] = tags([...$labels, $record['ascii'] ?? ''], $record['name']);
    }
    write($output, $seed, $list, $before[$seed]);
}
