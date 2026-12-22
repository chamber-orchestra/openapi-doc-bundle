<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Unit\Builder;

use ChamberOrchestra\OpenApiDocBundle\Builder\DocumentBuilder;
use ChamberOrchestra\OpenApiDocBundle\Model\Component;
use ChamberOrchestra\OpenApiDocBundle\Model\Operation;
use ChamberOrchestra\OpenApiDocBundle\Model\Property;
use ChamberOrchestra\OpenApiDocBundle\Registry\ComponentRegistry;
use ChamberOrchestra\OpenApiDocBundle\Registry\OperationRegistry;
use ChamberOrchestra\OpenApiDocBundle\Serializer\OpenApiSerializer;
use PHPUnit\Framework\TestCase;

final class ProtoSchemaReferencesTest extends TestCase
{
    public function testOnlyQuerySchemasUsedByMergedComponentsSurvive(): void
    {
        $operations = new OperationRegistry();
        $components = new ComponentRegistry();
        foreach (['Filter', 'Search', 'Nested', 'Unused', 'Override'] as $name) {
            $component = new Component();
            $component->id = $name;
            $component->properties = [Property::factory('text', 'string')];
            $components->register($component);
            $op = new Operation();
            $op->id = 'get'.$name;
            $op->path = '/'.$name;
            $op->method = 'GET';
            $op->request = $component;
            $operations->register($op);
        }

        $builder = new DocumentBuilder($operations, $components, new OpenApiSerializer());
        $proto = [
            'schemas' => [
                'Envelope' => [
                    'type' => 'object',
                    'properties' => [
                        'filter' => ['$ref' => '#/components/schemas/Filter'],
                        'label' => ['$ref' => '#/components/schemas/Nested/properties/text'],
                        'override' => ['$ref' => '#/components/schemas/Override'],
                    ],
                ],
                'Override' => ['type' => 'integer'],
            ],
            'responses' => ['Shared' => [
                'description' => 'Search result',
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Search']]],
            ]],
        ];

        $output = $builder->build(['components' => $proto]);
        $schemas = $output['components']['schemas'];
        self::assertArrayHasKey('Filter', $schemas);
        self::assertArrayHasKey('Search', $schemas);
        self::assertArrayHasKey('Nested', $schemas);
        self::assertArrayNotHasKey('Unused', $schemas);
        self::assertSame($proto['schemas']['Override'], $schemas['Override']);
        self::assertSame($proto['responses'], $output['components']['responses']);
        self::assertSame([], $builder->build()['components']['schemas']);
    }
}
