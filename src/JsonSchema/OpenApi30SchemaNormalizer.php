<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\JsonSchema;

/** Applies the OpenAPI 3.0 rules for null alternatives and Reference Object siblings. */
final class OpenApi30SchemaNormalizer
{
    public function normalize(array|\ArrayObject $schema): array|\ArrayObject
    {
        if ($schema instanceof \ArrayObject) {
            return $schema;
        }

        foreach (['properties', 'definitions', '$defs'] as $key) {
            foreach ($schema[$key] ?? [] as $name => $child) {
                $schema[$key][$name] = $this->normalize($child);
            }
        }
        foreach (['allOf', 'anyOf', 'oneOf'] as $key) {
            foreach ($schema[$key] ?? [] as $index => $child) {
                $schema[$key][$index] = $this->normalize($child);
            }
        }
        foreach (['items', 'additionalProperties', 'not'] as $key) {
            if (isset($schema[$key]) && (\is_array($schema[$key]) || $schema[$key] instanceof \ArrayObject)) {
                $schema[$key] = $this->normalize($schema[$key]);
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
        $annotations = \array_intersect_key($schema, \array_flip(['title', 'description', 'default', 'example', 'deprecated', 'readOnly', 'writeOnly']));
        $schema = \array_diff_key($schema, $annotations);

        return [
            'anyOf' => [$schema, ['type' => 'string', 'nullable' => true, 'enum' => [null]]],
            ...$annotations,
        ];
    }
}
