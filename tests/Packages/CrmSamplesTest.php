<?php

declare(strict_types=1);

namespace Fedale\PackageCatalog\Tests\Packages;

use Fedale\PackageFormat\DocumentCodec;
use Fedale\PackageFormat\DocumentKind;
use Fedale\PackageFormat\Package;
use Fedale\PackageFormat\PackageDirectory;
use Fedale\PackageFormat\RelativeDate;
use Fedale\PackageFormat\SeedRecords;
use PHPUnit\Framework\TestCase;

/**
 * The sample records of fedale/crm, in its newest version. No workflow runs on a sample, so what the
 * workflows of the package would write or refuse has to hold in the records as they are written.
 */
final class CrmSamplesTest extends TestCase
{
    private const string PACKAGE = __DIR__.'/../../packages/fedale/crm';
    private const array PROBABILITIES = ['new' => 10, 'screening' => 20, 'meeting' => 40, 'proposal' => 60, 'won' => 100, 'lost' => 0];
    private const array CLOSED = ['won', 'lost'];

    /** @var array<string, array<string, array<string, mixed>>> object => key => record */
    private array $records = [];

    /** The day the samples are loaded: any will do. */
    private \DateTimeImmutable $today;

    protected function setUp(): void
    {
        $this->today = new \DateTimeImmutable('2027-03-15 00:00');
        $package = self::newest();
        $seeds = new SeedRecords();
        foreach ($package->documentsOf(DocumentKind::Seed) as $seed) {
            self::assertTrue(SeedRecords::isSample($seed), $seed->path.': the CRM needs no records of its own.');
            $object = $seed->spec['object'];
            self::assertIsString($object);
            foreach ($seeds->of($package, $seed) as $record) {
                $this->records[substr($object, \strlen('fedale.'))][self::text($record, SeedRecords::SAMPLE_KEY)] = $record;
            }
        }
    }

    public function testThereIsEnoughToFillThePipelineAndItsDashboard(): void
    {
        self::assertCount(6, $this->records['member']);
        self::assertCount(15, $this->records['company']);
        self::assertCount(30, $this->records['person']);
        self::assertCount(25, $this->records['opportunity']);

        $open = $won = $reasons = [];
        foreach ($this->records['opportunity'] as $opportunity) {
            $stage = self::text($opportunity, 'stage');
            $currency = self::text($opportunity, 'currency');
            $open[$stage][$currency] = true;
            if ('won' === $stage) {
                $won[$currency] = true;
            }
            $reasons[self::text($opportunity, 'lost_reason')] = true;
        }
        foreach (['new', 'screening', 'meeting', 'proposal'] as $stage) {
            self::assertArrayHasKey('EUR', $open[$stage]);
            self::assertArrayHasKey('USD', $open[$stage]);
        }
        self::assertEqualsCanonicalizing(['EUR', 'USD', 'GBP'], array_keys($won));
        self::assertGreaterThan(3, \count(array_filter(array_keys($reasons))));
    }

    public function testTheRulesOfTheOpportunitiesHold(): void
    {
        foreach ($this->records['opportunity'] as $key => $opportunity) {
            $stage = self::text($opportunity, 'stage');
            self::assertSame(self::PROBABILITIES[$stage] ?? null, $opportunity['probability'] ?? null, $key);
            self::assertSame('lost' === $stage, isset($opportunity['lost_reason']), $key);
            self::assertSame(\in_array($stage, self::CLOSED, true), isset($opportunity['closed_at']), $key);
            self::assertSame(isset($opportunity['amount']), isset($opportunity['currency']), $key);
        }
    }

    public function testTheHistoryOfEachOpportunityEndsAtItsStage(): void
    {
        $histories = [];
        foreach ($this->records['stage_history'] as $line) {
            $histories[self::text($line, 'opportunity')][] = $line;
        }
        self::assertEqualsCanonicalizing(array_keys($this->records['opportunity']), array_keys($histories));

        foreach ($histories as $key => $lines) {
            $opportunity = $this->records['opportunity'][$key];
            $stage = $at = null;
            foreach ($lines as $line) {
                self::assertSame($stage, $line['from_stage'] ?? null, $key);
                $changed = $this->date($line, 'changed_at');
                self::assertGreaterThan($at, $changed, $key);
                [$stage, $at] = [self::text($line, 'to_stage'), $changed];
            }
            self::assertSame($opportunity['stage'], $stage, $key);
            if (isset($opportunity['closed_at'])) {
                self::assertEquals($this->date($opportunity, 'closed_at'), $at, $key);
            }
        }
    }

    public function testAnOpportunityHasOnePrimaryContactAndNoPersonTwice(): void
    {
        $primary = $seen = [];
        foreach ($this->records['opportunity_contact'] as $key => $contact) {
            $opportunity = self::text($contact, 'opportunity');
            $pair = $opportunity.' '.self::text($contact, 'person');
            self::assertArrayNotHasKey($pair, $seen, $key);
            $seen[$pair] = true;
            if (true === ($contact['is_primary'] ?? false)) {
                self::assertArrayNotHasKey($opportunity, $primary, $key);
                $primary[$opportunity] = true;
            }
        }
        self::assertCount(\count($this->records['opportunity']), $primary);
    }

    public function testAConsentGivenOrDeniedHasItsDate(): void
    {
        foreach ($this->records['person'] as $key => $person) {
            $answered = \in_array($person['marketing_consent'] ?? null, ['granted', 'denied'], true);
            self::assertSame($answered, isset($person['marketing_consent_at']), $key);
        }
    }

    public function testNoCompanyNorPersonIsADuplicateAndNoAddressIsReal(): void
    {
        $domains = array_map(static fn (array $company): string => (string) preg_replace('/^www\./', '', strtolower(self::text($company, 'domain'))), $this->records['company']);
        self::assertSame($domains, array_unique($domains));
        $emails = array_map(static fn (array $record): string => strtolower(trim(self::text($record, 'email'))), $this->records['person']);
        self::assertSame($emails, array_unique($emails));

        $members = array_map(static fn (array $member): string => self::text($member, 'email'), array_values($this->records['member']));
        foreach ([...array_values($domains), ...array_values($emails), ...$members] as $address) {
            // The names RFC 2606 keeps for examples.
            self::assertMatchesRegularExpression('/(\.example|[@.]example\.(com|net|org))$/', $address);
        }
    }

    public function testNothingThatHappenedIsInTheFuture(): void
    {
        foreach (['activity' => 'occurred_at', 'stage_history' => 'changed_at', 'person' => 'marketing_consent_at', 'opportunity' => 'closed_at'] as $object => $field) {
            foreach ($this->records[$object] as $key => $record) {
                if (isset($record[$field])) {
                    self::assertLessThan($this->today, $this->date($record, $field), $key);
                }
            }
        }
    }

    /**
     * The people of an opportunity, an activity, a task or a note are of the company it is about.
     */
    public function testThePeopleBelongToTheCompanyTheyAreWith(): void
    {
        foreach ($this->records['opportunity_contact'] as $key => $contact) {
            $opportunity = $this->records['opportunity'][self::text($contact, 'opportunity')];
            self::assertSame($opportunity['company'] ?? null, $this->records['person'][self::text($contact, 'person')]['company'] ?? null, $key);
        }
        foreach (['activity', 'task', 'note'] as $object) {
            foreach ($this->records[$object] as $key => $record) {
                $companies = SeedRecords::list($record['companies'] ?? null);
                foreach (['people' => 'person', 'opportunities' => 'opportunity'] as $field => $target) {
                    foreach (SeedRecords::list($record[$field] ?? null) as $linked) {
                        self::assertContains($this->records[$target][$linked]['company'] ?? null, $companies, $key);
                    }
                }
            }
        }
    }

    private static function newest(): Package
    {
        $versions = array_map(basename(...), glob(self::PACKAGE.'/*', \GLOB_ONLYDIR) ?: []);
        usort($versions, static fn (string $a, string $b): int => version_compare($a, $b));

        return new PackageDirectory(new DocumentCodec())->read(self::PACKAGE.'/'.end($versions));
    }

    /**
     * @param array<string, mixed> $record
     */
    private function date(array $record, string $field): \DateTimeImmutable
    {
        $date = RelativeDate::parse(self::text($record, $field));
        self::assertNotNull($date, $field.': a fixed date is soon long past.');

        return $date->from($this->today);
    }

    /**
     * @param array<string, mixed> $record
     */
    private static function text(array $record, string $field): string
    {
        $value = $record[$field] ?? '';
        self::assertIsString($value, $field);

        return $value;
    }
}
