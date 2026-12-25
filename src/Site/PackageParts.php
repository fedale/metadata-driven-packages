<?php

declare(strict_types=1);

namespace Fedale\PackageCatalog\Site;

use Fedale\PackageFormat\DocumentKind;
use Fedale\PackageFormat\Package;

/**
 * What a package adds around its objects and forms, for its page: dashboards, navigation
 * sections, workflows and roles.
 *
 * The documents name each other by id: the page shows labels instead. What belongs to a package
 * this one requires keeps its id, as a relation's target does. All of it is text of the
 * authors, which the page escapes.
 */
final readonly class PackageParts
{
    /**
     * @param list<array{name: string, label: string, description: string, tiles: list<string>, roles: list<string>}>                                                                                                                         $dashboards roles: who sees it, empty for every member
     * @param list<array{label: string, items: list<array{kind: string, label: string}>}>                                                                                                                                                     $sections   in the order of the home page
     * @param list<array{name: string, description: string, on: string, object: ?string}>                                                                                                                                                     $workflows
     * @param list<array{name: string, label: string, description: string, records: list<array{on: string, actions: list<string>}>, fields: list<array{on: string, actions: list<string>}>, workflows: list<string>, includes: list<string>}> $roles
     */
    private function __construct(
        public array $dashboards,
        public array $sections,
        public array $workflows,
        public array $roles,
    ) {
    }

    public static function of(Package $package): self
    {
        $labels = self::labels($package);
        $label = static fn (mixed $id): string => \is_string($id) ? $labels[$id] ?? $id : '';

        $dashboards = [];
        foreach ($package->documentsOf(DocumentKind::Dashboard) as $document) {
            $definition = self::map($document->spec['definition'] ?? null);
            $dashboards[] = [
                'name' => self::text($document->spec['name'] ?? null),
                'label' => self::text($definition['label'] ?? null),
                'description' => self::text($definition['description'] ?? null),
                'tiles' => array_map(static fn (array $tile): string => self::text($tile['label'] ?? null), self::maps($definition['tiles'] ?? null)),
                'roles' => array_map($label, self::items($definition['roles'] ?? null)),
            ];
        }

        $sections = [];
        foreach ($package->documentsOf(DocumentKind::Navigation) as $document) {
            foreach (self::maps($document->spec['sections'] ?? null) as $section) {
                $items = [];
                foreach (self::maps($section['items'] ?? null) as $item) {
                    // One key per item: its kind, with the id as its value.
                    foreach ($item as $kind => $id) {
                        $items[] = ['kind' => (string) $kind, 'label' => $label($id)];
                    }
                }
                $sections[] = ['label' => self::text($section['label'] ?? null), 'items' => $items];
            }
        }

        $workflows = [];
        foreach ($package->documentsOf(DocumentKind::Workflow) as $document) {
            $trigger = self::map(self::map($document->spec['definition'] ?? null)['trigger'] ?? null);
            $workflows[] = [
                'name' => self::text($document->spec['name'] ?? null),
                'description' => self::text($document->spec['description'] ?? null),
                'on' => self::text($trigger['on'] ?? null),
                'object' => isset($trigger['object']) ? $label($trigger['object']) : null,
            ];
        }

        $rights = static fn (mixed $list, string $key): array => array_map(static fn (array $right): array => [
            'on' => $label($right[$key] ?? null),
            'actions' => array_map(self::text(...), self::items($right['actions'] ?? null)),
        ], self::maps($list));
        $roles = [];
        foreach ($package->documentsOf(DocumentKind::Role) as $document) {
            $roles[] = [
                'name' => self::text($document->spec['name'] ?? null),
                'label' => self::text($document->spec['label'] ?? null),
                'description' => self::text($document->spec['description'] ?? null),
                'records' => $rights($document->spec['records'] ?? null, 'object'),
                'fields' => $rights($document->spec['fields'] ?? null, 'field'),
                'workflows' => array_map($label, self::items($document->spec['workflows'] ?? null)),
                'includes' => array_map($label, self::items($document->spec['includes'] ?? null)),
            ];
        }

        return new self($dashboards, $sections, $workflows, $roles);
    }

    /**
     * How the page calls each thing another document may name.
     *
     * @return array<string, string> by id
     */
    private static function labels(Package $package): array
    {
        $labels = [];
        foreach ($package->documentsOf(DocumentKind::Object) as $document) {
            $plural = self::text($document->spec['plural'] ?? null, self::text($document->spec['name'] ?? null));
            $labels[$document->id] = $plural;
            foreach (self::maps($document->spec['fields'] ?? null) as $field) {
                if (\is_string($field['id'] ?? null)) {
                    $labels[$field['id']] = $plural.': '.self::text($field['label'] ?? null, self::text($field['name'] ?? null));
                }
            }
        }
        foreach ($package->documentsOf(DocumentKind::View) as $document) {
            $object = self::text($document->spec['object'] ?? null);
            $labels[$document->id] = ($labels[$object] ?? $object).': '.self::text($document->spec['name'] ?? null);
        }
        foreach ([DocumentKind::Form, DocumentKind::Dashboard] as $kind) {
            foreach ($package->documentsOf($kind) as $document) {
                $labels[$document->id] = self::text(self::map($document->spec['definition'] ?? null)['label'] ?? null, self::text($document->spec['name'] ?? null));
            }
        }
        foreach ($package->documentsOf(DocumentKind::Role) as $document) {
            $labels[$document->id] = self::text($document->spec['label'] ?? null);
        }
        foreach ($package->documentsOf(DocumentKind::Workflow) as $document) {
            $labels[$document->id] = self::text($document->spec['name'] ?? null);
        }

        return $labels;
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function map(mixed $value): array
    {
        return \is_array($value) ? $value : [];
    }

    /**
     * @return list<mixed>
     */
    private static function items(mixed $value): array
    {
        return array_values(self::map($value));
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private static function maps(mixed $value): array
    {
        return array_values(array_filter(self::map($value), \is_array(...)));
    }

    private static function text(mixed $value, string $default = ''): string
    {
        return \is_string($value) && '' !== $value ? $value : $default;
    }
}
