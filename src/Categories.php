<?php

declare(strict_types=1);

namespace Fedale\PackageCatalog;

use Fedale\PackageFormat\Format;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * What each package is about (categories.yaml): one category of a list the maintainers decide, and
 * tags its owners choose. Out of the packages, whose published versions never change; a package
 * left out is listed without a category.
 */
final readonly class Categories
{
    /** The name of a category, and a tag: lowercase words joined by hyphens. */
    private const string NAME_PATTERN = '~^[a-z0-9]+(-[a-z0-9]+)*$~D';
    private const int MAX_NAME_LENGTH = 30;
    private const int MAX_LABEL_LENGTH = 50;
    public const int MAX_TAGS = 10;

    /**
     * @param array<string, string>                                      $labels   the categories, by name, in order
     * @param array<string, array{category: string, tags: list<string>}> $packages by package name
     */
    private function __construct(private array $labels, private array $packages)
    {
    }

    /**
     * @throws \InvalidArgumentException the file is not valid
     */
    public static function fromYaml(string $yaml): self
    {
        try {
            $data = Yaml::parse($yaml) ?? [];
        } catch (ParseException $e) {
            throw new \InvalidArgumentException(\sprintf('categories.yaml is not valid YAML: %s', $e->getMessage()), 0, $e);
        }
        $listed = \is_array($data) ? $data['categories'] ?? [] : null;
        $classified = \is_array($data) ? $data['packages'] ?? [] : null;
        if (!\is_array($data) || !\is_array($listed) || !\is_array($classified) || [] !== array_diff(array_keys($data), ['categories', 'packages'])) {
            throw new \InvalidArgumentException('categories.yaml holds "categories", each with its label, and "packages", each with its category and tags.');
        }

        $labels = [];
        foreach ($listed as $name => $label) {
            $name = (string) $name;
            // Not digits first: PHP would turn "2026" into a number.
            if (!self::isName($name) || ctype_digit($name[0])) {
                throw new \InvalidArgumentException(\sprintf('categories.yaml: "%s" is not the name of a category (lowercase letters, digits and hyphens, starting with a letter, %d characters at most).', $name, self::MAX_NAME_LENGTH));
            }
            if (!\is_string($label) || '' === trim($label) || mb_strlen($label) > self::MAX_LABEL_LENGTH) {
                throw new \InvalidArgumentException(\sprintf('categories.yaml: the category "%s" needs a label, of %d characters at most.', $name, self::MAX_LABEL_LENGTH));
            }
            $labels[$name] = $label;
        }

        $packages = [];
        foreach ($classified as $name => $entry) {
            $name = (string) $name;
            if (1 !== preg_match(Format::NAME_PATTERN, $name) || !\is_array($entry) || [] !== array_diff(array_keys($entry), ['category', 'tags'])) {
                throw new \InvalidArgumentException(\sprintf('categories.yaml: "%s" is not a package name followed by its category and tags.', $name));
            }
            $category = $entry['category'] ?? null;
            if (!\is_string($category) || !isset($labels[$category])) {
                throw new \InvalidArgumentException(\sprintf('categories.yaml: %s needs a category among: %s.', $name, implode(', ', array_keys($labels))));
            }
            $tags = $entry['tags'] ?? [];
            if (!\is_array($tags) || \count($tags) > self::MAX_TAGS) {
                throw new \InvalidArgumentException(\sprintf('categories.yaml: %s: tags is a list of %d at most.', $name, self::MAX_TAGS));
            }
            $kept = [];
            foreach ($tags as $tag) {
                if (!\is_string($tag) || !self::isName($tag)) {
                    throw new \InvalidArgumentException(\sprintf('categories.yaml: %s has a tag that is not lowercase letters, digits and hyphens, %d characters at most.', $name, self::MAX_NAME_LENGTH));
                }
                if (\in_array($tag, $kept, true)) {
                    throw new \InvalidArgumentException(\sprintf('categories.yaml: %s has the tag "%s" twice.', $name, $tag));
                }
                $kept[] = $tag;
            }
            $packages[$name] = ['category' => $category, 'tags' => $kept];
        }

        return new self($labels, $packages);
    }

    /**
     * @return array<string, string> the labels of the categories, by name, in the order of the file
     */
    public function labels(): array
    {
        return $this->labels;
    }

    /**
     * @return string|null the name of its category, null for a package not classified
     */
    public function categoryOf(string $package): ?string
    {
        return $this->packages[$package]['category'] ?? null;
    }

    /**
     * @return list<string>
     */
    public function tagsOf(string $package): array
    {
        return $this->packages[$package]['tags'] ?? [];
    }

    /**
     * @return list<string> the packages classified
     */
    public function packages(): array
    {
        return array_keys($this->packages);
    }

    /**
     * Whether the list of categories is another one: a name, a label or the order.
     */
    public function hasOtherCategoriesThan(self $other): bool
    {
        return $this->labels !== $other->labels;
    }

    /**
     * The packages classified differently in the two files, or in one of them only.
     *
     * @return list<string>
     */
    public function differences(self $other): array
    {
        $names = array_unique([...array_keys($this->packages), ...array_keys($other->packages)]);

        return array_values(array_filter($names, fn (string $name): bool => ($this->packages[$name] ?? null) !== ($other->packages[$name] ?? null)));
    }

    private static function isName(string $name): bool
    {
        return \strlen($name) <= self::MAX_NAME_LENGTH && 1 === preg_match(self::NAME_PATTERN, $name);
    }
}
