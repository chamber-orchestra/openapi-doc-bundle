<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Unit\JsonSchema;

use ChamberOrchestra\OpenApiDocBundle\JsonSchema\OpenApi30SchemaNormalizer;
use PHPUnit\Framework\TestCase;

final class OpenApi30SchemaNormalizerTest extends TestCase
{
    public function testSparseChangesAreAppliedAcrossNestedSchemaKeywords(): void
    {
        $scalar = ['type' => 'integer', 'nullable' => true, 'enum' => [1]];
        $neutral = new \ArrayObject();
        $input = [
            '$defs' => ['static' => ['type' => 'string'], 'free' => $neutral],
            'properties' => [
                'rows' => ['items' => ['oneOf' => [$scalar, ['type' => 'boolean']]]],
                'extras' => ['additionalProperties' => ['not' => $scalar]],
            ],
        ];
        $expected = $input;
        $expected['properties']['rows']['items']['oneOf'][0]['enum'][] = null;
        $expected['properties']['extras']['additionalProperties']['not']['enum'][] = null;
        $normalizer = new OpenApi30SchemaNormalizer();
        self::assertSame($expected, $normalizer->normalize($input));
        self::assertSame([1], $input['properties']['rows']['items']['oneOf'][0]['enum']);
        self::assertSame($expected, $normalizer->normalize($expected));
    }

    public function testReferenceAnnotationsAreRetainedWithoutDroppingOtherConstraints(): void
    {
        $schema = (new OpenApi30SchemaNormalizer())->normalize([
            '$ref' => '#/components/schemas/Child',
            'description' => 'A child',
            'allOf' => [['type' => 'object', 'maxProperties' => 2]],
        ]);

        self::assertSame('#/components/schemas/Child', $schema['allOf'][0]['$ref']);
        self::assertSame(2, $schema['allOf'][1]['maxProperties']);
        self::assertSame('A child', $schema['description']);
    }

    public function testLiteralExamplesAndExtensionsAreNeverInterpretedAsSchemas(): void
    {
        $schema = ['type' => 'object', 'example' => ['nullable' => true, '$ref' => 'literal'], 'x-data' => ['nullable' => true]];
        self::assertSame($schema, (new OpenApi30SchemaNormalizer())->normalize($schema));
    }

    public function testDecoratedLeavesDoNotHideNestedNullableReferences(): void
    {
        $leaf = ['type' => 'string', 'nullable' => true, 'enum' => ['x'], 'title' => 'Code'];
        $ref = ['$ref' => '#/components/schemas/Child', 'nullable' => true, 'example' => null, 'readOnly' => true];
        $normalizer = new OpenApi30SchemaNormalizer();
        foreach (['properties', 'definitions', '$defs', 'anyOf', 'allOf', 'oneOf'] as $keyword) {
            $input = ['type' => 'object', 'description' => 'root', $keyword => [$leaf, $ref]];
            $out = $normalizer->normalize($input);
            self::assertSame(['x', null], $out[$keyword][0]['enum']);
            self::assertSame(['x'], $input[$keyword][0]['enum']);
            self::assertSame(['anyOf', 'example', 'readOnly'], \array_keys($out[$keyword][1]));
            self::assertSame('#/components/schemas/Child', $out[$keyword][1]['anyOf'][0]['allOf'][0]['$ref']);
        }
        foreach (['items', 'additionalProperties', 'not'] as $keyword) {
            $out = $normalizer->normalize(['type' => 'array', $keyword => $leaf]);
            self::assertSame(['x', null], $out[$keyword]['enum']);
        }
    }
}
