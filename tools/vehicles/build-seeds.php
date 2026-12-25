#!/usr/bin/env php
<?php

declare(strict_types=1);

namespace Fedale\PackageCatalog\Tools\Vehicles;

/*
 * Writes the seeds of fedale/vehicles (vehicle_type.csv, vehicle_make.csv, vehicle_line.csv,
 * vehicle_model.csv) from two open datasets:
 *
 *   - VehiclesDB (https://github.com/vehiclesdb/vehiclesdb): makes and models of six kinds of
 *     vehicle, read from its catalog/ directory;
 *   - ACI's Autoritratto (https://aci.gov.it/attivita-e-progetti/studi-e-ricerche/open-data/): the
 *     cars on the Italian register by "fabbrica", "tipo" and "serie", with how many there are, read
 *     from Circolante_FTS_Autovetture_<year>.ods. Italy is not one of VehiclesDB's sources.
 *
 *   php tools/vehicles/build-seeds.php <vehiclesdb>/catalog <Circolante_FTS_Autovetture.ods> \
 *       <package>/seeds [<previous version>/seeds]
 *
 * ACI's names are matched with VehiclesDB's by name, alias, slug or former id. The two tables next
 * to this script hold what that does not find: aci-makes.csv and aci-models.csv (a "tipo" ending
 * in "*" is a prefix; the model "-" leaves the "tipo" out; a model VehiclesDB does not have carries
 * its name). The script stops when a "tipo" with REVIEW_FROM cars or more is neither matched nor
 * listed there.
 *
 * With the seeds of the previous version, no code ever disappears: a model VehiclesDB renamed keeps
 * its first code, and one it dropped keeps its row. The seeds are managed, and a code missing from
 * a new version would delete a record that vehicles may point at.
 *
 * The output is sorted by code: the same sources always give the same bytes.
 */

const KINDS = [
    'car' => 'Car',
    'motorcycle' => 'Motorcycle',
    'moped' => 'Moped',
    'van' => 'Van',
    'truck' => 'Truck',
    'bus' => 'Bus',
];

const REVIEW_FROM = 1000;

/** "Tipi" that name no model. */
const UNNAMED = ['', 'ALTRI', 'ALTRI TIPI'];
const UNNAMED_MAKES = ['NON DEFINITO', 'ALTRE FABBRICHE', 'TOTALE NAZIONALE'];

/** What ACI adds after a model's name for its drive or its use. */
const VARIANT = '~ (2WD|4WD|2W|FWD|4X2|4X4|4MOTIO|4MOTION|VAN|XAD)$~';

const HEADERS = [
    'vehicle_type' => ['code', 'name', 'position'],
    'vehicle_make' => ['code', 'name', 'country', 'aliases'],
    'vehicle_line' => ['code', 'name', 'type', 'make'],
    'vehicle_model' => ['code', 'name', 'type', 'line', 'body_types', 'countries', 'popularity', 'first_registered', 'last_registered', 'italian_fleet', 'aliases'],
];

const TABLE_NS = 'urn:oasis:names:tc:opendocument:xmlns:table:1.0';
const TEXT_NS = 'urn:oasis:names:tc:opendocument:xmlns:text:1.0';

function fail(string $message): never
{
    fwrite(\STDERR, $message."\n");
    exit(1);
}

function text(mixed $value): string
{
    return is_scalar($value) ? trim((string) $value) : '';
}

/**
 * @return list<string>
 */
function texts(mixed $value): array
{
    return is_array($value) ? array_values(array_filter(array_map(text(...), $value), static fn (string $text): bool => '' !== $text)) : [];
}

/**
 * @return array<mixed>
 */
function record(mixed $value): array
{
    return is_array($value) ? $value : [];
}

/**
 * Labels as a tags field takes them: no comma, 50 characters at most, not twice ignoring case.
 *
 * @param list<string> $labels
 */
function tags(array $labels): string
{
    $kept = [];
    foreach ($labels as $label) {
        if (false === strpbrk($label, ',|') && mb_strlen($label) <= 50) {
            $kept[mb_strtolower($label)] ??= $label;
        }
    }

    return implode('|', $kept);
}

/** "Citroën C3 Aircross" => "citroenc3aircross" */
function key_of(string $name): string
{
    $ascii = \Transliterator::create('Any-Latin; Latin-ASCII; Lower()') ?? fail('The intl extension cannot transliterate.');

    return (string) preg_replace('~[^a-z0-9]+~', '', (string) $ascii->transliterate($name));
}

/**
 * ACI's spreadsheets turn a name such as "9-3" into the date of 9 March of the year they are made,
 * then into its number (45725 in 2025, 46090 in 2026).
 */
function undated(string $tipo): string
{
    if (1 !== preg_match('~^4\d{4}$~', $tipo)) {
        return $tipo;
    }

    return (new \DateTimeImmutable('1899-12-30'))->modify('+'.$tipo.' days')->format('j-n');
}

/**
 * @return list<array<mixed>>
 */
function json_list(string $file): array
{
    $content = is_file($file) ? file_get_contents($file) : false;
    if (false === $content) {
        fail(sprintf('%s cannot be read.', $file));
    }
    $list = json_decode($content, true);
    if (!is_array($list) || [] === $list) {
        fail(sprintf('%s holds no list.', $file));
    }

    return array_values(array_map(record(...), $list));
}

/**
 * @param list<string> $header
 *
 * @return list<array<string, string>> rows by column name
 */
function csv_rows(string $file, array $header): array
{
    $handle = is_file($file) ? fopen($file, 'r') : false;
    if (false === $handle) {
        fail(sprintf('%s cannot be read.', $file));
    }
    if (fgetcsv($handle, null, ',', '"', '') !== $header) {
        fail(sprintf('%s: the columns are not %s.', $file, implode(', ', $header)));
    }
    $rows = [];
    while (false !== ($row = fgetcsv($handle, null, ',', '"', ''))) {
        if (count($row) !== count($header)) {
            fail(sprintf('%s: a row has %d columns, not %d: %s', $file, count($row), count($header), implode(',', $row)));
        }
        $rows[] = array_combine($header, array_map(text(...), $row));
    }

    return $rows;
}

/**
 * The cars of each "fabbrica" and "tipo", from the national sheet.
 *
 * @return array<string, array<string, int>>
 */
function italian_fleet(string $file): array
{
    $reader = new \XMLReader();
    if (!is_file($file) || !$reader->open('zip://'.$file.'#content.xml')) {
        fail(sprintf('%s is not an .ods file.', $file));
    }
    $fleet = [];
    $total = $sum = 0;
    $header = $inside = false;
    while ($reader->read()) {
        if (\XMLReader::ELEMENT !== $reader->nodeType || TABLE_NS !== $reader->namespaceURI) {
            continue;
        }
        if ('table' === $reader->localName) {
            if ($inside) {
                break;
            }
            $inside = str_contains((string) $reader->getAttribute('table:name'), 'Riepilogo_Nazionale');
        }
        if (!$inside || 'table-row' !== $reader->localName) {
            continue;
        }
        $row = $reader->expand();
        $cells = [];
        foreach ($row instanceof \DOMElement ? $row->childNodes : [] as $cell) {
            if ($cell instanceof \DOMElement && TABLE_NS === $cell->namespaceURI && count($cells) < 4) {
                $paragraphs = [];
                foreach ($cell->getElementsByTagNameNS(TEXT_NS, 'p') as $paragraph) {
                    $paragraphs[] = $paragraph->textContent;
                }
                $repeated = max(1, (int) $cell->getAttributeNS(TABLE_NS, 'number-columns-repeated'));
                array_push($cells, ...array_fill(0, min(4, $repeated), trim(implode(' ', $paragraphs))));
            }
        }
        [$make, $type, , $count] = array_pad($cells, 4, '');
        if (!$header) {
            $header = ['Fabbrica', 'Tipo', 'Serie', 'Totale Veicoli'] === array_slice($cells, 0, 4);
            continue;
        }
        if ('' === $make) {
            continue;
        }
        if (1 !== preg_match('~^\d{1,3}(\.?\d{3})*$~', $count)) {
            fail(sprintf('%s, %s: "%s" is not a number of cars.', $make, $type, $count));
        }
        $cars = (int) str_replace('.', '', $count);
        if ('TOTALE NAZIONALE' === $make) {
            $total = $cars;
            continue;
        }
        $type = undated($type);
        $fleet[$make][$type] = ($fleet[$make][$type] ?? 0) + $cars;
        $sum += $cars;
    }
    if (!$header || 0 === $sum || $sum !== $total) {
        fail(sprintf('%s: the national sheet adds up to %d cars, not to its total of %d: ACI changed the file.', $file, $sum, $total));
    }

    return $fleet;
}

/**
 * @param array<int|string, array<string, string>> $rows by code ("212" is an integer as a key)
 */
function write(string $directory, string $name, array $rows): void
{
    uksort($rows, static fn (int|string $a, int|string $b): int => strcmp((string) $a, (string) $b));
    $lines = [HEADERS[$name]];
    foreach ($rows as $row) {
        $lines[] = array_map(static fn (string $column): string => $row[$column], HEADERS[$name]);
    }
    $csv = '';
    foreach ($lines as $line) {
        $csv .= implode(',', array_map(
            static fn (string $field): string => false === strpbrk($field, ",\"\r\n") ? $field : '"'.str_replace('"', '""', $field).'"',
            $line,
        ))."\n";
    }
    if (false === file_put_contents($directory.'/'.$name.'.csv', $csv)) {
        fail(sprintf('%s/%s.csv cannot be written.', $directory, $name));
    }
    printf("%s: %d records\n", $name, count($rows));
}

[, $catalog, $aci, $output, $previous] = $argv + [null, null, null, null, null];
if (!is_string($catalog) || !is_string($aci) || !is_string($output)) {
    fail('Usage: php tools/vehicles/build-seeds.php <vehiclesdb>/catalog <Circolante_FTS_Autovetture.ods> <package>/seeds [<previous version>/seeds]');
}
if (!is_dir($output)) {
    fail(sprintf('%s is not a directory.', $output));
}

// 1. VehiclesDB.
$types = $makes = $lines = $models = $former = $found = $foundMakes = [];
foreach (array_keys(KINDS) as $position => $kind) {
    $types[$kind] = ['code' => $kind, 'name' => KINDS[$kind], 'position' => (string) ($position + 1)];
    foreach (json_list($catalog.'/'.$kind.'/makes.json') as $make) {
        $id = text($make['id'] ?? null);
        $name = text($make['name'] ?? null);
        $aliases = texts($make['aliases'] ?? null);
        if ('' === $id || '' === $name) {
            fail(sprintf('%s: a make has no id or no name.', $kind));
        }
        $makes[$id] ??= ['code' => $id, 'name' => $name, 'country' => strtoupper(text($make['country'] ?? null)), 'aliases' => tags($aliases)];
        $lines[$kind.'/'.$id] = ['code' => $kind.'/'.$id, 'name' => $name, 'type' => $kind, 'make' => $id];
        foreach ([$name, $id, ...$aliases, ...texts($make['former_slugs'] ?? null)] as $known) {
            $foundMakes[key_of($known)] ??= $id;
        }
    }

    $list = json_list($catalog.'/'.$kind.'/models.json');
    // Of two models with the same key, the more common one is what ACI means.
    $decile = static fn (array $model): int => (int) text(record($model['popularity'] ?? null)['mass_decile'] ?? 11);
    usort($list, static fn (array $a, array $b): int => [$decile($a), text($a['id'] ?? null)] <=> [$decile($b), text($b['id'] ?? null)]);
    $keys = [[], [], []];
    foreach ($list as $model) {
        $code = $kind.'/'.text($model['id'] ?? null);
        $make = text($model['make_id'] ?? null);
        if (!isset($lines[$kind.'/'.$make]) || '' === text($model['name'] ?? null) || isset($models[$code])) {
            fail(sprintf('%s: its make is unknown, it has no name, or it comes twice.', $code));
        }
        $countries = array_map(static fn (mixed $entry): string => strtoupper(text(record($entry)['country'] ?? null)), record($model['availability'] ?? null));
        sort($countries);
        $years = record($model['registration_years'] ?? null);
        $aliases = texts($model['aliases'] ?? null);
        $models[$code] = [
            'code' => $code,
            'name' => text($model['name'] ?? null),
            'type' => $kind,
            'line' => $kind.'/'.$make,
            'body_types' => tags(texts($model['body_types'] ?? null)),
            'countries' => tags($countries),
            'popularity' => text(record($model['popularity'] ?? null)['mass_decile'] ?? null),
            'first_registered' => text($years['first'] ?? null),
            'last_registered' => text($years['last'] ?? null),
            'italian_fleet' => '',
            'aliases' => tags($aliases),
        ];
        $formerNames = [];
        foreach (texts($model['former_ids'] ?? null) as $id) {
            $former[$id] = $code;
            if (str_starts_with($id, $kind.'/'.$make.'/')) {
                $formerNames[] = basename($id);
            }
        }
        foreach ([[$models[$code]['name'], text($model['slug'] ?? null)], $aliases, $formerNames] as $rank => $names) {
            foreach ($names as $name) {
                $keys[$rank][$make][key_of($name)] ??= $code;
            }
        }
    }
    // A car's name wins over its aliases, and a car over a van: ACI counts vans registered as cars.
    if ('car' === $kind || 'van' === $kind) {
        foreach ($keys as $byMake) {
            foreach ($byMake as $make => $codes) {
                $found[$make] = ($found[$make] ?? []) + $codes;
            }
        }
    }
}

// 2. ACI: how many of each car are on the Italian register.
$makeTable = array_column(csv_rows(__DIR__.'/aci-makes.csv', ['fabbrica', 'make', 'name', 'country']), null, 'fabbrica');
$modelTable = [];
foreach (csv_rows(__DIR__.'/aci-models.csv', ['fabbrica', 'tipo', 'model', 'name']) as $row) {
    $modelTable[$row['fabbrica']][$row['tipo']] = $row;
}
$fleet = italian_fleet($aci);
$review = $counts = $added = [];
$cars = $matched = 0;
foreach ($fleet as $fabbrica => $tipi) {
    $fabbrica = (string) $fabbrica;
    foreach ($tipi as $tipo => $count) {
        $tipo = (string) $tipo;
        $cars += $count;
        if (in_array($tipo, UNNAMED, true) || in_array($fabbrica, UNNAMED_MAKES, true)) {
            continue;
        }
        $plain = (string) preg_replace(VARIANT, '', $tipo);
        $row = $modelTable[$fabbrica][$tipo] ?? $modelTable[$fabbrica][$plain] ?? null;
        foreach (null === $row ? $modelTable[$fabbrica] ?? [] : [] as $pattern => $candidate) {
            if (str_ends_with((string) $pattern, '*') && str_starts_with($tipo, substr((string) $pattern, 0, -1))) {
                $row = $candidate;
                break;
            }
        }
        $make = $makeTable[$fabbrica]['make'] ?? $foundMakes[key_of($fabbrica)] ?? null;
        $code = $row['model'] ?? $found[$make][key_of($tipo)] ?? $found[$make][key_of($plain)] ?? null;
        if (null === $code) {
            if ($count >= REVIEW_FROM) {
                $review[] = sprintf('%s,%s: %d cars', $fabbrica, $tipo, $count);
            }
            continue;
        }
        if ('-' === $code) {
            continue;
        }
        if (!isset($models[$code])) {
            $name = $row['name'] ?? '';
            [$kind, $make] = explode('/', $code) + ['', ''];
            if ('' === $name || !isset(KINDS[$kind])) {
                fail(sprintf('aci-models.csv: VehiclesDB has no model "%s", and %s,%s gives no name for it.', $code, $fabbrica, $tipo));
            }
            if (!isset($makes[$make])) {
                $new = $makeTable[$fabbrica] ?? fail(sprintf('aci-makes.csv: no make "%s".', $make));
                $makes[$make] = ['code' => $make, 'name' => $new['name'], 'country' => $new['country'], 'aliases' => ''];
            }
            $lines[$kind.'/'.$make] ??= ['code' => $kind.'/'.$make, 'name' => $makes[$make]['name'], 'type' => $kind, 'make' => $make];
            $models[$code] = ['code' => $code, 'name' => $name, 'type' => $kind, 'line' => $kind.'/'.$make] + array_fill_keys(HEADERS['vehicle_model'], '');
            $added[] = $code;
        }
        $counts[$code] = ($counts[$code] ?? 0) + $count;
        $matched += $count;
    }
}
if ([] !== $review) {
    fail("ACI's \"tipi\" below match no model: list them in tools/vehicles/aci-models.csv.\n".implode("\n", $review));
}
foreach ($counts as $code => $count) {
    $countries = '' === $models[$code]['countries'] ? [] : explode('|', $models[$code]['countries']);
    $countries[] = 'IT';
    sort($countries);
    $models[$code]['countries'] = tags($countries);
    $models[$code]['italian_fleet'] = (string) $count;
}

// 3. The previous version: its codes stay.
$renamed = $kept = 0;
if (is_string($previous)) {
    $old = [];
    foreach (['vehicle_make', 'vehicle_line', 'vehicle_model'] as $name) {
        $old[$name] = array_column(csv_rows($previous.'/'.$name.'.csv', HEADERS[$name]), null, 'code');
    }
    foreach ($old['vehicle_model'] as $code => $row) {
        if (isset($models[$code])) {
            continue;
        }
        $now = $former[$code] ?? null;
        if (null !== $now && isset($models[$now]) && !isset($old['vehicle_model'][$now])) {
            $models[$code] = ['code' => (string) $code] + $models[$now];
            unset($models[$now]);
            ++$renamed;
        } else {
            $models[$code] = $row;
            ++$kept;
        }
    }
    $lines += $old['vehicle_line'];
    $makes += $old['vehicle_make'];
}

// 4. What the package's objects ask of the records.
foreach ($models as $code => $model) {
    if (!isset($lines[$model['line']]) || mb_strlen((string) $code) > 100 || mb_strlen($model['name']) > 100) {
        fail(sprintf('%s: its line is missing, or its code or name is over 100 characters.', $code));
    }
}

write($output, 'vehicle_type', $types);
write($output, 'vehicle_make', $makes);
write($output, 'vehicle_line', $lines);
write($output, 'vehicle_model', $models);
printf("Italian cars matched: %d of %d (%.1f%%), %d models; %d models VehiclesDB does not have\n", $matched, $cars, 100 * $matched / max(1, $cars), count($counts), count($added));
if (is_string($previous)) {
    printf("Codes kept from the previous version: %d renamed, %d dropped by VehiclesDB\n", $renamed, $kept);
}
