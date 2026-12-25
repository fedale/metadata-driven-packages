<?php

declare(strict_types=1);

namespace Fedale\PackageCatalog\Tests\Tools;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * tools/vehicles/build-seeds.php, on a small VehiclesDB catalog and a small ACI spreadsheet.
 */
final class VehiclesSeedsTest extends TestCase
{
    private const string SCRIPT = __DIR__.'/../../tools/vehicles/build-seeds.php';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/vehicles-seeds-'.bin2hex(random_bytes(6));
        mkdir($this->directory.'/seeds', 0o777, true);
        mkdir($this->directory.'/next');
        foreach (['car', 'motorcycle', 'moped', 'van', 'truck', 'bus'] as $kind) {
            $this->catalog($kind, ['honda' => 'Honda'], [['honda/'.$kind.'-one', 'One']]);
        }
        $this->catalog('car', ['honda' => 'Honda', 'fiat' => 'Fiat', 'mercedes-benz' => 'Mercedes-Benz'], [
            ['honda/civic', 'Civic', ['availability' => [['country' => 'nl'], ['country' => 'gb']], 'body_types' => ['hatchback'], 'popularity' => ['mass_decile' => 1], 'registration_years' => ['first' => 1973, 'last' => 2026]]],
            ['fiat/panda', 'Panda'],
            ['mercedes-benz/a-class', 'A-Class'],
        ]);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testAMakeHasOneLineForEachTypeItIsIn(): void
    {
        $this->build([['FIAT', 'PANDA', '1.2', '10']]);

        self::assertSame(['fiat', 'honda', 'mercedes-benz'], array_keys($this->rows('vehicle_make')));
        $lines = $this->rows('vehicle_line');
        self::assertSame(['code' => 'motorcycle/honda', 'name' => 'Honda', 'type' => 'motorcycle', 'make' => 'honda'], $lines['motorcycle/honda']);
        self::assertCount(8, $lines);
        self::assertSame([
            'code' => 'car/honda/civic', 'name' => 'Civic', 'type' => 'car', 'line' => 'car/honda', 'body_types' => 'hatchback', 'countries' => 'GB|NL',
            'popularity' => '1', 'first_registered' => '1973', 'last_registered' => '2026', 'italian_fleet' => '', 'aliases' => '',
        ], $this->rows('vehicle_model')['car/honda/civic']);
    }

    public function testTheItalianFleetIsAddedUpUnderTheModels(): void
    {
        $output = $this->build([
            ['FIAT', 'PANDA', '1.2 5P', '1.180'],
            ['FIAT', 'PANDA', '1.1', '20'],
            ['FIAT', 'PANDA 4X4', '', '3'],
            ['FIAT', 'ALTRI TIPI', '', '7'],
            // Named by aci-models.csv: a model VehiclesDB has, one it does not have.
            ['MERCEDES', 'CLASSE A', '', '5'],
            ['EMC', 'WAVE 3', '', '2.020'],
        ]);

        $models = $this->rows('vehicle_model');
        self::assertSame('1203', $models['car/fiat/panda']['italian_fleet']);
        self::assertSame('IT', $models['car/fiat/panda']['countries']);
        self::assertSame('5', $models['car/mercedes-benz/a-class']['italian_fleet']);
        self::assertSame(['Wave 3', 'car/emc', '2020'], [$models['car/emc/wave-3']['name'], $models['car/emc/wave-3']['line'], $models['car/emc/wave-3']['italian_fleet']]);
        self::assertSame('EMC', $this->rows('vehicle_make')['emc']['name']);
        self::assertStringContainsString('Italian cars matched: 3228 of 3235', $output);
    }

    public function testANameTurnedIntoADateIsReadBack(): void
    {
        $this->catalog('car', ['saab' => 'Saab', 'fiat' => 'Fiat'], [['saab/9-3', '9-3'], ['saab/9-5', '9-5']]);

        // 9 March 2025, 9 March 2026, 9 May 2026.
        $this->build([['SAAB', '45725', '', '1'], ['SAAB', '46090', '', '2'], ['SAAB', '46151', '', '4']]);

        $models = $this->rows('vehicle_model');
        self::assertSame(['3', '4'], [$models['car/saab/9-3']['italian_fleet'], $models['car/saab/9-5']['italian_fleet']]);
    }

    public function testACommonCarMatchingNoModelIsAskedAbout(): void
    {
        $process = $this->process([['FIAT', 'PANDA', '', '10'], ['FIAT', 'NOVITA', '', '1.000'], ['FIAT', 'RARA', '', '999']]);

        self::assertSame(1, $process->run());
        self::assertStringContainsString('FIAT,NOVITA: 1000 cars', $process->getErrorOutput());
        self::assertStringNotContainsString('RARA', $process->getErrorOutput());
        self::assertFileDoesNotExist($this->directory.'/seeds/vehicle_model.csv');
    }

    public function testASheetNotAddingUpToItsTotalIsRefused(): void
    {
        $process = $this->process([['FIAT', 'PANDA', '', '10']], total: '11');

        self::assertSame(1, $process->run());
        self::assertStringContainsString('ACI changed the file', $process->getErrorOutput());
    }

    public function testNoCodeOfThePreviousVersionDisappears(): void
    {
        $this->build([['FIAT', 'PANDA', '', '10']]);

        // The Civic is renamed, the A-Class dropped with its make.
        $this->catalog('car', ['honda' => 'Honda', 'fiat' => 'Fiat'], [
            ['honda/civic-new', 'Civic New', ['former_ids' => ['car/honda/civic']]],
            ['fiat/panda', 'Panda'],
        ]);
        $output = $this->build([['FIAT', 'PANDA', '', '12']], 'next', 'seeds');

        $models = $this->rows('vehicle_model', 'next');
        self::assertSame('Civic New', $models['car/honda/civic']['name']);
        self::assertArrayNotHasKey('car/honda/civic-new', $models);
        self::assertSame('A-Class', $models['car/mercedes-benz/a-class']['name']);
        self::assertArrayHasKey('car/mercedes-benz', $this->rows('vehicle_line', 'next'));
        self::assertArrayHasKey('mercedes-benz', $this->rows('vehicle_make', 'next'));
        self::assertStringContainsString('1 renamed, 1 dropped', $output);

        // And again from that version: the first code is still the one.
        mkdir($this->directory.'/third');
        $this->build([['FIAT', 'PANDA', '', '12']], 'third', 'next');
        self::assertFileEquals($this->directory.'/next/vehicle_model.csv', $this->directory.'/third/vehicle_model.csv');
    }

    /**
     * @param array<string, string>                                       $makes  id => name
     * @param list<array{0: string, 1: string, 2?: array<string, mixed>}> $models id, name, the rest
     */
    private function catalog(string $kind, array $makes, array $models): void
    {
        $filesystem = new Filesystem();
        $filesystem->dumpFile($this->directory.'/catalog/'.$kind.'/makes.json', json_encode(array_map(
            static fn (string $id, string $name): array => ['id' => $id, 'slug' => $id, 'name' => $name],
            array_keys($makes),
            $makes,
        ), \JSON_THROW_ON_ERROR));
        $filesystem->dumpFile($this->directory.'/catalog/'.$kind.'/models.json', json_encode(array_map(
            static fn (array $model): array => ['id' => $model[0], 'make_id' => \dirname($model[0]), 'slug' => basename($model[0]), 'name' => $model[1]] + ($model[2] ?? []),
            $models,
        ), \JSON_THROW_ON_ERROR));
    }

    /**
     * @param list<array{string, string, string, string}> $fleet fabbrica, tipo, serie, cars
     */
    private function build(array $fleet, string $output = 'seeds', ?string $previous = null): string
    {
        return $this->process($fleet, $output, $previous)->mustRun()->getOutput();
    }

    /**
     * @param list<array{string, string, string, string}> $fleet
     */
    private function process(array $fleet, string $output = 'seeds', ?string $previous = null, ?string $total = null): Process
    {
        $total ??= (string) array_sum(array_map(static fn (array $row): int => (int) str_replace('.', '', $row[3]), $fleet));
        $rows = '';
        foreach ([['Parco veicolare', '', '', ''], ['Fabbrica', 'Tipo', 'Serie', 'Totale Veicoli'], ...$fleet, ['TOTALE NAZIONALE', '', '', $total]] as $row) {
            $rows .= '<table:table-row>'.implode('', array_map(static fn (string $cell): string => '' === $cell ? '<table:table-cell/>' : '<table:table-cell><text:p>'.htmlspecialchars($cell, \ENT_XML1).'</text:p></table:table-cell>', $row)).'</table:table-row>';
        }
        $ods = $this->directory.'/fleet.ods';
        $zip = new \ZipArchive();
        $zip->open($ods, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('content.xml', '<?xml version="1.0"?><office:document-content xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0" xmlns:table="urn:oasis:names:tc:opendocument:xmlns:table:1.0" xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0"><table:table table:name="Indice"/><table:table table:name="1_Riepilogo_Nazionale">'.$rows.'</table:table></office:document-content>');
        $zip->close();

        return new Process(array_filter([\PHP_BINARY, self::SCRIPT, $this->directory.'/catalog', $ods, $this->directory.'/'.$output, null === $previous ? null : $this->directory.'/'.$previous], is_string(...)));
    }

    /**
     * @return array<string, array<string, string>> by code
     */
    private function rows(string $seed, string $directory = 'seeds'): array
    {
        $handle = fopen($this->directory.'/'.$directory.'/'.$seed.'.csv', 'r');
        self::assertIsResource($handle);
        $header = array_map(strval(...), fgetcsv($handle, null, ',', '"', '') ?: []);
        $rows = [];
        while (false !== ($row = fgetcsv($handle, null, ',', '"', ''))) {
            $values = array_combine($header, array_map(strval(...), $row));
            $rows[$values['code']] = $values;
        }

        return $rows;
    }
}
