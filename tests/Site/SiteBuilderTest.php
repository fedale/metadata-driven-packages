<?php

declare(strict_types=1);

namespace Fedale\PackageCatalog\Tests\Site;

use Fedale\PackageCatalog\BuildFailed;
use Fedale\PackageCatalog\CatalogBuilder;
use Fedale\PackageCatalog\Site\SiteBuilder;
use Fedale\PackageCatalog\Tests\Support\TemporaryCatalog;
use Fedale\PackageFormat\Archive;
use Fedale\PackageFormat\DocumentCodec;
use Fedale\PackageFormat\FieldTypes\FieldTypeCatalog;
use Fedale\PackageFormat\PackageChecker;
use Fedale\PackageFormat\PackageDirectory;
use Fedale\PackageFormat\SchemaValidator;
use Fedale\PackageFormat\SeedRecords;
use Fedale\PackageFormat\Signature;
use PHPUnit\Framework\TestCase;

/**
 * The pages of the catalog, built with index.json from the sources of every version.
 */
final class SiteBuilderTest extends TestCase
{
    use TemporaryCatalog;

    /** @var array{public: string, secret: string} */
    private array $keys;

    protected function setUp(): void
    {
        $this->createCatalog();
        $this->keys = Signature::keyPair();
        file_put_contents($this->root.'/catalog.pub', $this->keys['public']."\n");
        $this->addVersion('1.0.0');
        $this->addVersion('1.1.0');
    }

    protected function tearDown(): void
    {
        $this->removeCatalog();
    }

    public function testAPageShowsWhatTheCurrentVersionHolds(): void
    {
        file_put_contents($this->root.'/yanked.yaml', "acme/shop: [1.1.0]\n");
        $page = $this->build()['packages/acme/shop/index.html'];

        // 1.1.0 is yanked: an install without a version takes 1.0.0, and so does the page.
        self::assertStringContainsString('<li class="badge">1.0.0</li>', $page);
        self::assertStringContainsString('metadata:package:install acme/shop', $page);
        self::assertStringContainsString('Products, their categories and their tags.', $page);
        self::assertStringContainsString('<li class="badge">MIT</li>', $page);
        // Objects and fields, a relation naming its target by its plural label.
        self::assertStringContainsString('Products <code>product</code>', $page);
        self::assertStringContainsString('relation → Categories', $page);
        self::assertStringContainsString('Catalogue entry <code>catalogue</code>', $page);
        // The records of each seed, inline or in a CSV file.
        self::assertMatchesRegularExpression('~<td>Categories</td>\s*<td>2</td>\s*<td>kept in line with new versions</td>~', $page);
        self::assertMatchesRegularExpression('~<td>Products</td>\s*<td>2</td>\s*<td>yours once installed</td>~', $page);
        // Every version, newest first, the yanked one flagged, with its archive.
        self::assertMatchesRegularExpression('~1\.1\.0 <span class="badge warn">yanked</span>.*1\.0\.0~s', $page);
        self::assertStringContainsString('href="../../../archives/acme/shop-1.0.0.tar.gz"', $page);
    }

    public function testAPageTellsTheSampleRecordsFromTheOthers(): void
    {
        self::assertStringNotContainsString('--with-samples', $this->build()['packages/acme/shop/index.html']);

        $this->addSamples('packages/acme/shop/1.1.0');
        $page = $this->build()['packages/acme/shop/index.html'];

        self::assertMatchesRegularExpression('~<td>Categories</td>\s*<td>2</td>\s*<td>kept in line with new versions</td>~', $page);
        self::assertMatchesRegularExpression('~<td>Categories</td>\s*<td>1</td>\s*<td>sample, only if you ask</td>~', $page);
        self::assertStringContainsString('<code>--with-samples</code>', $page);
    }

    public function testAPageShowsTheDashboardsNavigationWorkflowsAndRoles(): void
    {
        $this->addParts();
        $page = $this->build()['packages/acme/shop/index.html'];

        self::assertStringContainsString('The shop at a glance <code>overview</code>', $page);
        self::assertStringContainsString('<li>Shows: All products, By category</li>', $page);
        self::assertStringContainsString('<li>Seen by: Shop viewer</li>', $page);
        // The items by their labels, with what each opens, in order.
        self::assertMatchesRegularExpression('~<td>Catalogue</td>\s*<td>Categories <span class="kind">object</span><br>Catalogue entry <span class="kind">form</span><br>The shop at a glance <span class="kind">dashboard</span></td>~', $page);
        self::assertStringContainsString('Installed as drafts', $page);
        self::assertMatchesRegularExpression('~<td>Discontinue<div class="kind">Leaves no seats\.</div></td>\s*<td>by hand \(Products\)</td>~', $page);
        self::assertMatchesRegularExpression('~<td>Nightly</td>\s*<td>on a schedule</td>~', $page);
        self::assertStringContainsString('Shop clerk <code>ROLE_SHOP_CLERK</code>', $page);
        self::assertStringContainsString('<tr><td>Products</td><td>read, update</td></tr>', $page);
        self::assertStringContainsString('<p>Runs by hand: Discontinue.</p>', $page);
        self::assertStringContainsString('<p>Has the rights of: Shop viewer.</p>', $page);
        // Escaped, as all the authors write.
        self::assertStringContainsString('&lt;b&gt;Sells&lt;/b&gt;', $page);
        self::assertStringNotContainsString('<b>Sells</b>', $page);
    }

    public function testAPageLeavesOutWhatThePackageDoesNotHave(): void
    {
        $page = $this->build()['packages/acme/shop/index.html'];

        foreach (['Dashboards', 'Navigation', 'Workflows', 'Roles'] as $heading) {
            self::assertStringNotContainsString('<h2>'.$heading.'</h2>', $page);
        }
    }

    public function testAPageLinksThePackagesItRequiresAndThoseRequiringIt(): void
    {
        $this->addFixture('places', '1.2.0');
        $this->addFixture('people', '1.0.0');
        $site = $this->build(['packages/acme/places/index.html', 'packages/acme/people/index.html']);

        $people = $site['packages/acme/people/index.html'];
        self::assertStringContainsString('Requires <a href="../../../packages/acme/places/">acme/places</a> <code>^1.0</code>: an install brings what is missing along.', $people);
        // In the list of versions too, the format left as it is.
        self::assertStringContainsString('<code>format metadata-driven/v2</code><br><a href="../../../packages/acme/places/">acme/places</a> <code>^1.0</code>', $people);
        self::assertStringContainsString('Required by <a href="../../../packages/acme/people/">acme/people</a>.', $site['packages/acme/places/index.html']);
        self::assertStringNotContainsString('Required by', $people);
    }

    public function testTheHomePageListsThePackagesAndHowToUseTheCatalog(): void
    {
        $site = $this->build();

        self::assertStringContainsString('href="packages/acme/shop/"', $site['index.html']);
        self::assertStringContainsString('PACKAGE_CATALOG_URL=https://fedale.github.io/metadata-driven-packages/index.json', $site['index.html']);
        self::assertStringContainsString('PACKAGE_CATALOG_KEY='.$this->keys['public'], $site['index.html']);

        self::assertSame(['categories' => [], 'packages' => [[
            'name' => 'acme/shop',
            'label' => 'Shop',
            'description' => 'Products, their categories and their tags.',
            'version' => '1.1.0',
            'license' => 'MIT',
            'verified' => false,
            'category' => null,
            'tags' => [],
            'objects' => ['category', 'product', 'tag'],
            'url' => 'packages/acme/shop/',
        ]]], json_decode($site['search.json'], true));
    }

    public function testARemovedPackageKeepsItsPageOnly(): void
    {
        file_put_contents($this->root.'/yanked.yaml', "acme/shop: all\n");
        $site = $this->build();

        self::assertStringNotContainsString('packages/acme/shop/', $site['index.html']);
        self::assertSame(['categories' => [], 'packages' => []], json_decode($site['search.json'], true));
        self::assertStringContainsString('removed from the catalog', $site['packages/acme/shop/index.html']);
        // Installable by its exact version only: the command names one.
        self::assertStringContainsString('metadata:package:install acme/shop@1.1.0', $site['packages/acme/shop/index.html']);
    }

    public function testThePackagesAreFilteredByCategoryAndTag(): void
    {
        file_put_contents($this->root.'/categories.yaml', "categories: { commerce: Buying & selling, people: People }\npackages:\n  acme/shop: { category: commerce, tags: [orders, stock] }\n");
        $site = $this->build();

        self::assertStringContainsString('<button type="button" data-category="commerce" aria-pressed="false">Buying &amp; selling (1)</button>', $site['index.html']);
        // A category without packages is not offered.
        self::assertStringNotContainsString('data-category="people"', $site['index.html']);
        self::assertStringContainsString('data-category="commerce" data-tags="orders stock"', $site['index.html']);
        self::assertStringContainsString('Buying &amp; selling · #orders · #stock', $site['index.html']);
        self::assertStringContainsString('<a class="badge" href="../../../?category=commerce">Buying &amp; selling</a>', $site['packages/acme/shop/index.html']);
        self::assertStringContainsString('<a class="badge" href="../../../?tag=stock">#stock</a>', $site['packages/acme/shop/index.html']);

        $search = json_decode($site['search.json'], true);
        self::assertIsArray($search);
        self::assertSame(['commerce' => 'Buying & selling', 'people' => 'People'], $search['categories']);
        self::assertStringContainsString('"category": "commerce"', $site['search.json']);
    }

    public function testACategoryOfAPackageNotPublishedStopsTheBuild(): void
    {
        file_put_contents($this->root.'/categories.yaml', "categories: { commerce: Commerce }\npackages:\n  acme/other: { category: commerce }\n");

        try {
            $this->build();
            self::fail('Built.');
        } catch (BuildFailed $e) {
            self::assertSame(['categories.yaml: acme/other is not published.'], $e->problems);
        }
    }

    public function testAVerifiedVendorIsShown(): void
    {
        file_put_contents($this->root.'/vendors.yaml', "acme:\n  owners: [mario-rossi]\n  verified: true\n");
        $site = $this->build();

        self::assertStringContainsString('verified vendor', $site['packages/acme/shop/index.html']);
        self::assertStringContainsString('verified vendor', $site['index.html']);
        self::assertStringContainsString('"verified": true', $site['search.json']);
    }

    public function testWhatTheAuthorsWriteIsEscaped(): void
    {
        $manifest = $this->root.'/packages/acme/shop/1.1.0/package.yaml';
        file_put_contents($manifest, str_replace('description: Products, their categories and their tags.', 'description: \'<script>alert(1)</script>\'', (string) file_get_contents($manifest)));
        $site = $this->build();

        foreach (['index.html', 'packages/acme/shop/index.html'] as $file) {
            self::assertStringNotContainsString('<script>alert(1)</script>', $site[$file], $file);
            self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $site[$file], $file);
        }
    }

    public function testTheReadmeIsRenderedWithoutHtmlNorUnsafeLinks(): void
    {
        file_put_contents($this->root.'/packages/acme/shop/1.1.0/README.md', <<<'MARKDOWN'
            # A shop

            Chairs and *tables*.

            <script>alert(1)</script>

            [Docs](https://example.com/docs) and [a trap](javascript:alert(1)).
            MARKDOWN);
        $page = $this->build()['packages/acme/shop/index.html'];

        self::assertStringContainsString('<h1>A shop</h1>', $page);
        self::assertStringContainsString('<em>tables</em>', $page);
        self::assertStringContainsString('<a href="https://example.com/docs">Docs</a>', $page);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $page);
        self::assertStringNotContainsString('javascript:', $page);
    }

    public function testTheSameSourcesGiveTheSamePages(): void
    {
        $first = $this->build();
        touch($this->root.'/packages/acme/shop/1.0.0/package.yaml', time() - 3600);

        self::assertSame($first, $this->build());
    }

    /**
     * Adds to version 1.1.0 of the example a dashboard, a navigation, two workflows and two roles.
     */
    private function addParts(): void
    {
        $root = $this->root.'/packages/acme/shop/1.1.0';
        $manifest = (string) file_get_contents($root.'/package.yaml');
        file_put_contents($root.'/package.yaml', str_replace("    - seeds/*.yaml\n", "    - seeds/*.yaml\n    - parts/*.yaml\n", $manifest));
        mkdir($root.'/parts');
        foreach ([
            'dashboard' => <<<'YAML'
                kind: Dashboard
                id: acme.dashboard.overview
                spec:
                  name: overview
                  definition:
                    label: The shop at a glance
                    roles: [acme.role.viewer]
                    tiles:
                      - { type: number, label: All products, object: acme.product }
                      - { type: table, label: By category, object: acme.product, group_by: category.title }
                YAML,
            'navigation' => <<<'YAML'
                kind: Navigation
                id: acme.navigation
                spec:
                  sections:
                    - id: acme.navigation.catalogue
                      name: catalogue
                      label: Catalogue
                      items: [{ object: acme.category }, { form: acme.catalogue }, { dashboard: acme.dashboard.overview }]
                YAML,
            'discontinue' => <<<'YAML'
                kind: Workflow
                id: acme.workflow.discontinue
                spec:
                  name: Discontinue
                  description: Leaves no seats.
                  definition:
                    trigger: { on: manual, object: acme.product }
                    steps: [{ key: empty, type: update_record, object: acme.product, record: '{{ $trigger.record.id }}', values: { seats: 0 } }]
                YAML,
            'nightly' => <<<'YAML'
                kind: Workflow
                id: acme.workflow.nightly
                spec:
                  name: Nightly
                  definition:
                    trigger: { on: schedule, cron: '0 3 * * *' }
                    steps: [{ key: tag, type: create_record, object: acme.tag, values: { name: night } }]
                YAML,
            'viewer' => <<<'YAML'
                kind: Role
                id: acme.role.viewer
                spec:
                  name: ROLE_SHOP_VIEWER
                  label: Shop viewer
                  records: [{ object: acme.category, actions: [read] }]
                YAML,
            'clerk' => <<<'YAML'
                kind: Role
                id: acme.role.clerk
                spec:
                  name: ROLE_SHOP_CLERK
                  label: Shop clerk
                  description: <b>Sells</b>
                  records: [{ object: acme.product, actions: [read, update] }]
                  workflows: [acme.workflow.discontinue]
                  includes: [acme.role.viewer]
                YAML,
        ] as $name => $yaml) {
            file_put_contents($root.'/parts/'.$name.'.yaml', "format: metadata-driven/v2\n".$yaml."\n");
        }
    }

    /**
     * @param list<string> $pages other pages to read, by path in the site
     *
     * @return array<string, string> the pages and search.json, by path in the site
     */
    private function build(array $pages = []): array
    {
        $output = $this->root.'/site-'.bin2hex(random_bytes(4));
        (new CatalogBuilder(
            new PackageDirectory(new DocumentCodec()),
            new PackageChecker(new SchemaValidator(), new FieldTypeCatalog(), new SeedRecords()),
            new Archive(),
            new SiteBuilder(new SeedRecords()),
        ))->build($this->root, $output, $this->keys['secret']);

        $site = [];
        foreach (['index.html', 'search.json', 'packages/acme/shop/index.html', ...$pages] as $file) {
            self::assertFileExists($output.'/'.$file);
            $site[$file] = (string) file_get_contents($output.'/'.$file);
        }

        return $site;
    }
}
