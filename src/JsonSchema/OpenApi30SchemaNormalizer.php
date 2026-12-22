<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\JsonSchema;

/** Applies the OpenAPI 3.0 rules for null alternatives and Reference Object siblings. */
final class OpenApi30SchemaNormalizer
{
    private const array ANNOTATIONS = [
        'title' => true, 'description' => true, 'default' => true, 'example' => true,
        'deprecated' => true, 'readOnly' => true, 'writeOnly' => true,
    ];

    public function normalize(array|\ArrayObject $schema): array|\ArrayObject
    {
        if ($schema instanceof \ArrayObject || (1 === \count($schema) && (isset($schema['type']) || isset($schema['$ref'])))) {
            return $schema;
        }

        // Only write changed children: assigning the same value would copy the
        // entire surrounding map, including untouched definitions and siblings.
        foreach (['properties', 'definitions', '$defs', 'allOf', 'anyOf', 'oneOf'] as $key) {
            if (!isset($schema[$key])) {
                continue;
            }
            foreach ($schema[$key] as $name => $child) {
                $normalized = $this->normalize($child);
                if ($normalized !== $child) {
                    $schema[$key][$name] = $normalized;
                }
            }
        }
        foreach (['items', 'additionalProperties', 'not'] as $key) {
            if (isset($schema[$key]) && (\is_array($schema[$key]) || $schema[$key] instanceof \ArrayObject)) {
                $normalized = $this->normalize($schema[$key]);
                if ($normalized !== $schema[$key]) {
                    $schema[$key] = $normalized;
                }
            }
        }

        if (isset($schema['$ref']) && \count($schema) > 1) {
            $ref = $schema['$ref'];
            unset($schema['$ref']);
            $schema['allOf'] = [['$ref' => $ref], ...($schema['allOf'] ?? [])];
        }

        if (($schema['nullable'] ?? false) !== true) {
            return $schema;
        }
        if (isset($schema['type']) && !isset($schema['allOf']) && !isset($schema['anyOf']) && !isset($schema['oneOf'])) {
            if (isset($schema['enum']) && !\in_array(null, $schema['enum'], true)) {
                $schema['enum'][] = null;
            }

            return $schema;
        }

        // nullable has an effect only alongside an explicit type in the same Schema
        // Object. In particular it cannot make the target of $ref or allOf nullable.
        unset($schema['nullable']);
        $annotations = \array_intersect_key($schema, self::ANNOTATIONS);
        $schema = \array_diff_key($schema, $annotations);

        return [
            'anyOf' => [$schema, ['type' => 'string', 'nullable' => true, 'enum' => [null]]],
            ...$annotations,
        ];
    }
}
