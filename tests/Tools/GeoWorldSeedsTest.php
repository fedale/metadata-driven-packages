<?php

declare(strict_types=1);

namespace Fedale\PackageCatalog\Tests\Tools;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * tools/geo-world/build-seeds.php, on a few places written as GeoNames writes them.
 */
final class GeoWorldSeedsTest extends TestCase
{
    private const string TOOL = __DIR__.'/../../tools/geo-world';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/geo-world-seeds-'.bin2hex(random_bytes(6));
        mkdir($this->directory.'/seeds', 0o777, true);
        mkdir($this->directory.'/next');
        // A copy, with a list of extra cities of its own.
        copy(self::TOOL.'/build-seeds.php', $this->directory.'/build-seeds.php');
        $this->extra([]);
        $this->file('countryInfo.txt', [
            ['#ISO', 'ISO3'],
            $this->country('IT', 'ITA', 'Italy', 'EU', 'EUR', 'it-IT,de-IT,fr-IT,sc', '100'),
            $this->country('MC', 'MCO', 'Monaco', 'EU', 'EUR', 'fr-MC,en,it', '200'),
            $this->country('AN', 'ANT', 'Netherlands Antilles', 'NA', 'ANG', 'nl-AN', '300'),
        ]);
        $this->file('admin1CodesASCII.txt', [['IT.07', 'Lazio', 'Lazio', '107'], ['AN.01', 'Gone', 'Gone', '301']]);
        $this->cities();
        $this->file('alternateNamesV2.txt', [
            ['1', '1', 'it', 'Roma', '1', '', '', ''],
            ['2', '1', 'it', 'Urbe', '', '', '', ''],
            ['3', '1', 'de', 'Rom', '', '', '', ''],
            ['4', '1', 'de', 'Altrom', '1', '', '', '1'],
            ['5', '1', 'es', 'Roma la Vieja', '', '', '', ''],
            ['6', '100', 'it', 'Italia', '', '', '', ''],
        ]);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testCountriesAndCitiesWithTheirOtherNames(): void
    {
        $this->process()->mustRun();

        $countries = $this->rows('country');
        self::assertSame(['IT', 'MC'], array_keys($countries), 'A dissolved country is left out.');
        self::assertSame(['code' => 'IT', 'name' => 'Italy', 'iso3' => 'ITA', 'continent' => 'europe', 'currency' => 'EUR', 'other_names' => 'Italia'], $countries['IT']);
        self::assertSame([
            'code' => '1', 'name' => 'Rome', 'country' => 'IT', 'subdivision' => 'IT.07', 'capital' => 'country', 'population' => '2318895',
            'latitude' => '41.89', 'longitude' => '12.51', 'timezone' => 'Europe/Rome', 'other_names' => 'Roma|Rom',
        ], $this->rows('city')['1']);
    }

    public function testSmallPlacesAndPartsOfCitiesAreLeftOut(): void
    {
        $this->process()->mustRun();

        // 3 is a village, 4 a neighbourhood; 5 a small capital of a subdivision.
        self::assertSame(['1', '2', '5'], array_map(strval(...), array_keys($this->rows('city'))));
        self::assertSame('', $this->rows('city')['5']['population']);
    }

    public function testAnExtraCityIsKeptWhateverItsSize(): void
    {
        $this->extra(['3']);
        $this->process()->mustRun();
        self::assertArrayHasKey('3', $this->rows('city'));

        $this->extra(['99']);
        $process = $this->process();
        self::assertSame(1, $process->run());
        self::assertStringContainsString('not in cities500.txt: 99', $process->getErrorOutput());
    }

    public function testACountryWithoutSubdivisionsHasOne(): void
    {
        $this->process()->mustRun();

        self::assertSame('MC.00', $this->rows('city')['2']['subdivision']);
        self::assertSame(['Monaco', 'MC'], [$this->rows('subdivision')['MC.00']['name'], $this->rows('subdivision')['MC.00']['country']]);
    }

    public function testNoCodeOfThePreviousVersionDisappears(): void
    {
        $this->process()->mustRun();
        $this->cities(monaco: '14999');
        $output = $this->process('next', 'seeds')->mustRun()->getOutput();

        self::assertSame($this->rows('city')['2'], $this->rows('city', 'next')['2']);
        self::assertArrayHasKey('MC.00', $this->rows('subdivision', 'next'));
        self::assertStringContainsString('city: 3 records, 1 kept from the previous version', $output);
    }

    private function cities(string $monaco = '32965'): void
    {
        $this->file('cities500.txt', [
            $this->city('1', 'Rome', 'PPLC', 'IT', '07', '2318895'),
            $this->city('2', 'Monte Carlo', 'PPL', 'MC', '', $monaco),
            $this->city('3', 'Village', 'PPL', 'IT', '07', '14999'),
            $this->city('4', 'Trastevere', 'PPLX', 'IT', '07', '50000'),
            $this->city('5', 'Small Capital', 'PPLA', 'IT', '07', '0'),
        ]);
    }

    /**
     * @param list<string> $codes
     */
    private function extra(array $codes): void
    {
        file_put_contents($this->directory.'/extra-cities.csv', "code,name\n".implode('', array_map(static fn (string $code): string => $code.",A city\n", $codes)));
    }

    /**
     * @return list<string>
     */
    private function country(string $code, string $iso3, string $name, string $continent, string $currency, string $languages, string $id): array
    {
        return [$code, $iso3, '', '', $name, '', '', '', $continent, '', $currency, '', '', '', '', $languages, $id, '', ''];
    }

    /**
     * @return list<string>
     */
    private function city(string $id, string $name, string $feature, string $country, string $admin1, string $population): array
    {
        return [$id, $name, $name, '', '41.89', '12.51', 'P', $feature, $country, '', $admin1, '', '', '', $population, '', '', 'Europe/Rome', '2026-01-01'];
    }

    /**
     * @param list<list<string>> $rows
     */
    private function file(string $name, array $rows): void
    {
        (new Filesystem())->dumpFile($this->directory.'/geonames/'.$name, implode('', array_map(static fn (array $row): string => implode("\t", $row)."\n", $rows)));
    }

    private function process(string $output = 'seeds', ?string $previous = null): Process
    {
        return new Process([\PHP_BINARY, $this->directory.'/build-seeds.php', $this->directory.'/geonames', $this->directory.'/'.$output, ...(null === $previous ? [] : [$this->directory.'/'.$previous])]);
    }

    /**
     * @return array<int|string, array<string, string>> by code (PHP turns a number into an integer)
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
