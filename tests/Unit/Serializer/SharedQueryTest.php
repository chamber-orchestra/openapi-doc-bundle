<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Unit\Serializer;

use ChamberOrchestra\OpenApiDocBundle\Model\Component;
use ChamberOrchestra\OpenApiDocBundle\Model\Operation;
use ChamberOrchestra\OpenApiDocBundle\Serializer\OpenApiSerializer;
use PHPUnit\Framework\TestCase;

final class SharedQueryTest extends TestCase
{
    public function testQueryExpansionIsSharedOnlyWithinOneBuildAndPreservesOperationOverrides(): void
    {
        $properties = new class(['q' => ['type' => 'string']]) extends \ArrayObject {
            public int $iterations = 0;

            public function getIterator(): \Iterator
            {
                ++$this->iterations;

                return parent::getIterator();
            }
        };
        $filters = new Component();
        $filters->id = 'Filters';
        $filters->schema = ['type' => 'object', 'properties' => $properties, 'required' => ['q']];
        $get = new Operation();
        $get->path = '/search';
        $get->method = 'GET';
        $get->request = $filters;

        $post = new Operation();
        $post->path = '/search';
        $post->method = 'POST';
        $post->mappedQueries = [['component' => $filters, 'key' => null, 'required' => false]];

        $serializer = new OpenApiSerializer();
        [$paths] = $serializer->serializePaths([$post, $get], null);
        self::assertFalse($paths['/search']['post']['parameters'][0]['required']);
        self::assertTrue($paths['/search']['get']['parameters'][0]['required']);
        self::assertSame(1, $properties->iterations);

        $properties['page'] = ['type' => 'integer'];
        [$paths] = $serializer->serializePaths([$get], null);
        self::assertSame('page', $paths['/search']['get']['parameters'][1]['name']);
        self::assertSame(2, $properties->iterations);
    }
}
