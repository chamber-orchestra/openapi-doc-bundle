<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Unit\Serializer;

use ChamberOrchestra\OpenApiDocBundle\Model\Component;
use ChamberOrchestra\OpenApiDocBundle\Model\Operation;
use ChamberOrchestra\OpenApiDocBundle\Model\Property;
use ChamberOrchestra\OpenApiDocBundle\Serializer\OpenApiSerializer;
use PHPUnit\Framework\TestCase;

final class SharedQueryTest extends TestCase
{
    public function testLegacyScalarsDoNotShareTheirFieldSpecificConstraints(): void
    {
        $component = new Component();
        $component->id = 'Filters';
        $date = Property::factory('date', 'string', 'date-time');
        $kind = Property::factory('kind', 'string');
        $kind->enum = ['A', 'B'];
        $component->properties = [$date, $kind, Property::factory('text', 'string'), Property::factory('unset')];
        $op = new Operation();
        $op->method = 'GET';
        $op->path = '/filters';
        $op->request = $component;
        [$paths] = (new OpenApiSerializer())->serializePaths([$op], null);
        $parameters = $paths['/filters']['get']['parameters'];
        self::assertSame([
            ['type' => 'string', 'format' => 'date-time'],
            ['type' => 'string', 'enum' => ['A', 'B']],
            ['type' => 'string'],
            ['type' => null],
        ], \array_column($parameters, 'schema'));
    }

    public function testWideFormsAndSchemasReadRequiredNamesOnceAndKeepStrictMatching(): void
    {
        $required = ['42'];
        $properties = [42 => ['type' => 'string']];
        $form = new Component();
        $form->id = 'Form';
        $form->properties[] = Property::factory('42', 'string');
        for ($i = 0; $i < 100; ++$i) {
            $name = 'field'.$i;
            $properties[$name] = ['type' => 'string'];
            $form->properties[] = Property::factory($name, 'string');
            if (0 === $i % 2) {
                $required[] = $name;
            }
        }
        $form->required = $required;

        $dto = new Component();
        $dto->id = 'Dto';
        $schema = new class(['type' => 'object', 'properties' => $properties, 'required' => $required]) extends \ArrayObject {
            public int $reads = 0;

            public function offsetGet(mixed $key): mixed
            {
                if ('required' === $key) {
                    ++$this->reads;
                }

                return parent::offsetGet($key);
            }
        };
        $dto->schema = $schema;
        $get = new Operation();
        $get->method = 'GET';
        $get->path = '/dto';
        $get->request = $dto;
        $search = clone $get;
        $search->path = '/form';
        $search->request = $form;
        [$paths] = (new OpenApiSerializer())->serializePaths([$get, $search], null);

        foreach (['/dto', '/form'] as $path) {
            $params = $paths[$path]['get']['parameters'];
            self::assertCount(101, $params);
            self::assertSame('/form' === $path, $params[0]['required']);
            self::assertTrue($params[99]['required']);
            self::assertFalse($params[100]['required']);
        }
        self::assertSame(1, $schema->reads);
    }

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
