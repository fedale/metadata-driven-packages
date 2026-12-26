<?php

declare(strict_types=1);

namespace Fedale\PackageCatalog\Site;

use Fedale\PackageCatalog\BuildFailed;
use Fedale\PackageCatalog\Categories;
use Fedale\PackageCatalog\Vendors;
use Fedale\PackageFormat\IndexEntry;
use Fedale\PackageFormat\Package;
use Fedale\PackageFormat\SeedRecords;
use Twig\Environment;
use Twig\Error\Error as TwigError;
use Twig\Loader\FilesystemLoader;

/**
 * The pages of the catalog, beside index.json: the home page (every package, searched in the
 * browser), a page per package, and search.json, the same list for tools.
 *
 * Every link is relative: the site works wherever it is served (GitHub Pages serves it under
 * /metadata-driven-packages/). Nothing depends on the time of the build: the same sources
 * give the same pages.
 */
final readonly class SiteBuilder
{
    public const string SEARCH = 'search.json';

    private Environment $twig;

    public function __construct(private SeedRecords $records)
    {
        $this->twig = new Environment(new FilesystemLoader(\dirname(__DIR__, 2).'/resources/site'), [
            'autoescape' => 'html',
            'strict_variables' => true,
            'cache' => false,
        ]);
    }

    /**
     * @param array<string, Package> $packages   every version, by directory
     * @param list<IndexEntry>       $entries    their entries in the index, in the same order
     * @param string                 $siteUrl    where the site is served, ending with "/"
     * @param string|null            $publicKey  the catalog's public key; null for an unsigned build
     * @param list<string>           $removed    the packages removed from the catalog (yanked.yaml:
     *                                           all): their pages stay, the lists leave them out
     * @param Vendors|null           $vendors    which vendors the maintainers verified
     * @param Categories|null        $categories what each package is about
     *
     * @throws BuildFailed
     */
    public function build(array $packages, array $entries, string $output, string $siteUrl, ?string $publicKey, array $removed = [], ?Vendors $vendors = null, ?Categories $categories = null): void
    {
        $byName = [];
        foreach (array_values($packages) as $i => $package) {
            $byName[$package->name()][] = [$package, $entries[$i]];
        }
        ksort($byName);
        // What requires each package: the current versions of those listed, as an install takes them.
        $requiredBy = [];
        foreach ($byName as $name => $versions) {
            if (\in_array($name, $removed, true)) {
                continue;
            }
            foreach (array_keys(PackagePage::requirementsOf(PackagePage::current($versions)[1])) as $required) {
                $requiredBy[$required][] = $name;
            }
        }
        $pages = array_map(fn (array $versions): PackagePage => PackagePage::of(
            $versions,
            $this->records,
            \in_array($versions[0][0]->name(), $removed, true),
            $vendors?->isVerified(explode('/', $versions[0][0]->name())[0]) ?? false,
            $requiredBy[$versions[0][0]->name()] ?? [],
            $categories?->categoryOf($versions[0][0]->name()),
            $categories?->tagsOf($versions[0][0]->name()) ?? [],
        ), array_values($byName));
        $listed = array_values(array_filter($pages, static fn (PackagePage $page): bool => !$page->removed));
        $labels = $categories?->labels() ?? [];
        $used = array_count_values(array_filter(array_map(static fn (PackagePage $page): ?string => $page->category, $listed), is_string(...)));

        foreach ($pages as $page) {
            $this->write($output.'/'.$page->path().'index.html', $this->render('package.html.twig', [
                'root' => '../../../',
                'page' => $page,
                'title' => $page->label,
                // The packages with a page: a requirement links to its own.
                'names' => array_keys($byName),
                'categories' => $labels,
            ]));
        }
        $this->write($output.'/index.html', $this->render('home.html.twig', [
            'root' => '',
            'pages' => $listed,
            'categories' => $labels,
            // How many packages each category lists: an empty one is not offered.
            'used' => $used,
            'title' => null,
            'index_url' => $siteUrl.'index.json',
            'public_key' => $publicKey,
        ]));
        $this->write($output.'/'.self::SEARCH, json_encode([
            // An object even when empty, not a list.
            'categories' => (object) $labels,
            'packages' => array_map(static fn (PackagePage $page): array => [
                'name' => $page->name,
                'label' => $page->label,
                'description' => $page->description,
                'version' => $page->version,
                'license' => $page->license,
                'verified' => $page->verified,
                'category' => $page->category,
                'tags' => $page->tags,
                'objects' => array_map(static fn (array $object): string => $object['name'], $page->objects),
                'url' => $page->path(),
            ], $listed),
        ], \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR)."\n");
    }

    /**
     * @param array<string, mixed> $context
     *
     * @throws BuildFailed
     */
    private function render(string $package, array $context): string
    {
        try {
            return $this->twig->render($package, $context);
        } catch (TwigError $e) {
            throw new BuildFailed([\sprintf('%s: %s', $package, $e->getMessage())], $e);
        }
    }

    /**
     * @throws BuildFailed
     */
    private function write(string $file, string $content): void
    {
        if (!is_dir(\dirname($file)) && !mkdir(\dirname($file), 0o755, true)) {
            throw new BuildFailed([\sprintf('%s: The directory cannot be created.', \dirname($file))]);
        }
        if (false === file_put_contents($file, $content)) {
            throw new BuildFailed([\sprintf('%s: The file cannot be written.', $file)]);
        }
    }
}
