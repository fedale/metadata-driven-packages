<?php

declare(strict_types=1);

namespace Fedale\PackageCatalog\Tests\Tools;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * tools/airports/build-seeds.php, on a few airports written as OurAirports writes them.
 */
final class AirportsSeedsTest extends TestCase
{
    private const string TOOL = __DIR__.'/../../tools/airports';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/airports-seeds-'.bin2hex(random_bytes(6));
        foreach (['seeds', 'next', 'geo'] as $directory) {
            mkdir($this->directory.'/'.$directory, 0o777, true);
        }
        // A copy, with overrides of its own.
        copy(self::TOOL.'/build-seeds.php', $this->directory.'/build-seeds.php');
        $this->overrides('');
        $this->geo(['1', '2', '3']);
        // Paris at 48.85, 2.35; Roissy next to its airport; Lyon.
        $this->write('cities500.txt', implode('', [
            $this->place('1', 'Paris', 'Parigi', '48.85', '2.35'),
            $this->place('2', 'Roissy-en-France', '', '49.00', '2.52'),
            $this->place('3', 'Lyon', 'Lione', '45.75', '4.85'),
        ]));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testAnAirportIsInTheFirstCityItNames(): void
    {
        $this->build([$this->airport('10', 'CDG', '49.01', '2.55', 'Paris (Roissy-en-France)', ['icao_code' => 'LFPG', 'keywords' => 'PAR, Roissy'])]);

        self::assertSame([
            'code' => '10', 'iata_code' => 'CDG', 'icao_code' => 'LFPG', 'name' => 'CDG Airport', 'type' => 'large_airport', 'country' => 'FR',
            'subdivision' => 'FR.11', 'city' => '1', 'latitude' => '49.01', 'longitude' => '2.55', 'elevation' => '392', 'website' => '', 'other_names' => 'PAR|Roissy',
        ], $this->rows()['10']);
    }

    public function testACityIsFoundByAnotherNameElseTheNearestElseNone(): void
    {
        $this->build([
            $this->airport('10', 'AAA', '45.72', '5.08', 'Lione', ['iso_region' => 'FR-ARA']),
            $this->airport('11', 'BBB', '49.01', '2.55', 'Nowhere'),
            $this->airport('12', 'CCC', '47.00', '2.50', 'Nowhere'),
        ]);

        $rows = $this->rows();
        self::assertSame(['3', '2', ''], [$rows['10']['city'], $rows['11']['city'], $rows['12']['city']]);
        // The one of the other airports of its region.
        self::assertSame('FR.11', $rows['12']['subdivision']);
    }

    public function testOnlyOpenAirportsWithFlightsAndAnIataCode(): void
    {
        $this->build([
            $this->airport('10', 'AAA', '48.85', '2.35', 'Paris'),
            $this->airport('11', 'BBB', '48.85', '2.35', 'Paris', ['scheduled_service' => 'no']),
            $this->airport('12', 'CCC', '48.85', '2.35', 'Paris', ['type' => 'closed']),
            $this->airport('13', '', '48.85', '2.35', 'Paris'),
        ]);

        self::assertSame([10], array_keys($this->rows()));
    }

    public function testOverridesWin(): void
    {
        $this->overrides("10,3,Lyon\n11,-,none\n12,x,left out\n");
        $this->build([
            $this->airport('10', 'AAA', '48.85', '2.35', 'Paris'),
            $this->airport('11', 'BBB', '48.85', '2.35', 'Paris'),
            $this->airport('12', 'CCC', '48.85', '2.35', 'Paris'),
        ]);

        $rows = $this->rows();
        self::assertSame([10, 11], array_keys($rows));
        self::assertSame(['3', ''], [$rows['10']['city'], $rows['11']['city']]);
    }

    public function testACityMissingFromGeoWorldIsAskedFor(): void
    {
        $this->geo(['1']);
        $process = $this->process([$this->airport('10', 'AAA', '45.72', '5.08', 'Lyon')]);

        self::assertSame(1, $process->run());
        self::assertStringContainsString("extra-cities.csv:\n3,Lyon\n", $process->getErrorOutput());
        self::assertFileDoesNotExist($this->directory.'/seeds/airport.csv');
    }

    public function testTwoAirportsOfTheSameCodeAreRefused(): void
    {
        $process = $this->process([$this->airport('10', 'AAA', '48.85', '2.35', 'Paris'), $this->airport('11', 'AAA', '48.85', '2.35', 'Paris')]);

        self::assertSame(1, $process->run());
        self::assertStringContainsString('AAA is the code of two airports, 10 and 11', $process->getErrorOutput());
    }

    public function testAnAirportThatClosedIsKeptWithoutTheCodeItGaveAway(): void
    {
        $this->build([$this->airport('10', 'IST', '48.85', '2.35', 'Paris'), $this->airport('11', 'BBB', '48.85', '2.35', 'Paris')]);
        $output = $this->process([$this->airport('12', 'IST', '48.90', '2.35', 'Paris')], 'next', 'seeds')->mustRun()->getOutput();

        $rows = $this->rows('next');
        self::assertSame(['', 'BBB', 'IST'], array_column($rows, 'iata_code'));
        self::assertSame('IST Airport', $rows['10']['name']);
        self::assertStringContainsString('2 kept from the previous version', $output);
    }

    /**
     * @param list<string> $cities
     */
    private function geo(array $cities): void
    {
        $this->write('geo/country.csv', "code,name\nFR,France\n");
        $this->write('geo/city.csv', "code,subdivision\n".implode('', array_map(static fn (string $code): string => $code.','.('3' === $code ? 'FR.84' : 'FR.11')."\n", $cities)));
    }

    private function overrides(string $rows): void
    {
        $this->write('overrides.csv', "airport,city,note\n".$rows);
    }

    private function place(string $id, string $name, string $names, string $latitude, string $longitude): string
    {
        return implode("\t", [$id, $name, $name, $names, $latitude, $longitude, 'P', 'PPL', 'FR', '', '11', '', '', '', '1000', '', '', 'Europe/Paris', '2026-01-01'])."\n";
    }

    /**
     * @param array<string, string> $values
     *
     * @return array<string, string>
     */
    private function airport(string $id, string $iata, string $latitude, string $longitude, string $municipality, array $values = []): array
    {
        return $values + [
            'id' => $id, 'type' => 'large_airport', 'name' => $iata.' Airport', 'latitude_deg' => $latitude, 'longitude_deg' => $longitude, 'elevation_ft' => '392',
            'iso_country' => 'FR', 'iso_region' => 'FR-IDF', 'municipality' => $municipality, 'scheduled_service' => 'yes', 'icao_code' => '', 'iata_code' => $iata,
            'home_link' => '', 'keywords' => '',
        ];
    }

    /**
     * @param list<array<string, string>> $airports
     */
    private function build(array $airports): void
    {
        $this->process($airports)->mustRun();
    }

    /**
     * @param list<array<string, string>> $airports
     */
    private function process(array $airports, string $output = 'seeds', ?string $previous = null): Process
    {
        $columns = array_keys($this->airport('', '', '', '', ''));
        $handle = fopen($this->directory.'/airports.csv', 'w');
        self::assertIsResource($handle);
        fputcsv($handle, $columns, ',', '"', '');
        foreach ($airports as $airport) {
            fputcsv($handle, array_map(static fn (string $column): string => $airport[$column], $columns), ',', '"', '');
        }
        fclose($handle);

        return new Process([
            \PHP_BINARY, $this->directory.'/build-seeds.php', $this->directory.'/airports.csv', $this->directory.'/cities500.txt', $this->directory.'/geo',
            $this->directory.'/'.$output, ...(null === $previous ? [] : [$this->directory.'/'.$previous]),
        ]);
    }

    private function write(string $file, string $content): void
    {
        (new Filesystem())->dumpFile($this->directory.'/'.$file, $content);
    }

    /**
     * @return array<int|string, array<string, string>> by code (PHP turns a number into an integer)
     */
    private function rows(string $directory = 'seeds'): array
    {
        $handle = fopen($this->directory.'/'.$directory.'/airport.csv', 'r');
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
