<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Unit\Serializer;

use ChamberOrchestra\OpenApiDocBundle\Attribute\ResponseShape;
use ChamberOrchestra\OpenApiDocBundle\Model\Component;
use ChamberOrchestra\OpenApiDocBundle\Model\Operation;
use ChamberOrchestra\OpenApiDocBundle\Model\Property;
use ChamberOrchestra\OpenApiDocBundle\Serializer\OpenApiSerializer;
use PHPUnit\Framework\TestCase;

final class SerializerProjectionTest extends TestCase
{
    public function testKeyedQueriesKeepTheirRequiredFlagComponentAndPrecedence(): void
    {
        $operations = [];
        foreach (['first', 'second', 'optional', 'other', 'explicit'] as $name) {
            $op = new Operation();
            $op->path = '/'.$name;
            $op->method = 'GET';
            $component = new Component();
            $component->id = 'other' === $name ? 'Search' : 'Filter';
            $op->mappedQueries[] = ['component' => $component, 'key' => 'q', 'required' => 'optional' !== $name];
            $op->mappedQueries[] = ['component' => $component, 'key' => 'q', 'required' => true];
            $operations[$name] = $op;
        }
        $operations['explicit']->queryParameters = ['q' => ['schema' => ['type' => 'number']]];
        $serializer = new OpenApiSerializer();
        [$paths] = $serializer->serializePaths($operations, null);
        $paths['/first']['get']['parameters'][0]['schema']['$ref'] = 'changed';
        self::assertSame('#/components/schemas/Filter', $paths['/second']['get']['parameters'][0]['schema']['$ref']);
        self::assertTrue($paths['/second']['get']['parameters'][0]['required']);
        self::assertCount(1, $paths['/optional']['get']['parameters']);
        self::assertFalse($paths['/optional']['get']['parameters'][0]['required']);
        self::assertSame('#/components/schemas/Search', $paths['/other']['get']['parameters'][0]['schema']['$ref']);
        self::assertCount(1, $paths['/explicit']['get']['parameters']);
        self::assertSame(['type' => 'number'], $paths['/explicit']['get']['parameters'][0]['schema']);
    }
}
