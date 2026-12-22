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
}
