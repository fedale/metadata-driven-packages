<?php

declare(strict_types=1);

namespace Fedale\PackageCatalog\Tests;

use Fedale\PackageCatalog\Categories;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CategoriesTest extends TestCase
{
    public function testReadsTheCategoriesAndThePackages(): void
    {
        $categories = Categories::fromYaml("categories: { people: People, commerce: Commerce }\npackages:\n  acme/shop: { category: commerce, tags: [orders, 3d-models] }\n  acme/crm: { category: people }\n");

        self::assertSame(['people' => 'People', 'commerce' => 'Commerce'], $categories->labels());
        self::assertSame('commerce', $categories->categoryOf('acme/shop'));
        self::assertSame(['orders', '3d-models'], $categories->tagsOf('acme/shop'));
        self::assertSame([], $categories->tagsOf('acme/crm'));
        self::assertNull($categories->categoryOf('acme/other'));
        self::assertSame(['acme/shop', 'acme/crm'], $categories->packages());
        self::assertSame([], Categories::fromYaml("# none\n")->packages());
    }

    public function testTellsWhatAChangeClassifiesAndWhetherTheListChanged(): void
    {
        $before = Categories::fromYaml("categories: { people: People }\npackages: { acme/a: { category: people }, acme/b: { category: people }, acme/c: { category: people } }\n");
        $after = Categories::fromYaml("categories: { people: People }\npackages: { acme/a: { category: people }, acme/b: { category: people, tags: [x] }, acme/d: { category: people } }\n");

        self::assertSame(['acme/b', 'acme/d', 'acme/c'], $after->differences($before));
        self::assertFalse($after->hasOtherCategoriesThan($before));
        self::assertTrue(Categories::fromYaml("categories: { people: Persons }\n")->hasOtherCategoriesThan($before));
    }

    #[DataProvider('invalid')]
    public function testRefusesAnInvalidFile(string $yaml, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        Categories::fromYaml($yaml);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalid(): iterable
    {
        yield 'another key' => ["tags: [x]\n", 'categories.yaml holds "categories"'];
        yield 'a category name' => ["categories: { Big Things: Big }\n", '"Big Things" is not the name of a category'];
        yield 'no label' => ["categories: { people: '' }\n", 'the category "people" needs a label'];
        yield 'no category' => ["categories: { people: People }\npackages: { acme/a: { tags: [x] } }\n", 'acme/a needs a category among: people'];
        yield 'a setting' => ["categories: { people: People }\npackages: { acme/a: { category: people, color: red } }\n", '"acme/a" is not a package name followed by its category and tags'];
        yield 'a tag' => ["categories: { people: People }\npackages: { acme/a: { category: people, tags: ['Two words'] } }\n", 'acme/a has a tag that is not'];
        yield 'a tag twice' => ["categories: { people: People }\npackages: { acme/a: { category: people, tags: [x, x] } }\n", 'acme/a has the tag "x" twice'];
        yield 'too many tags' => ["categories: { people: People }\npackages: { acme/a: { category: people, tags: [a, b, c, d, e, f, g, h, i, j, k] } }\n", 'tags is a list of 10 at most'];
    }
}
