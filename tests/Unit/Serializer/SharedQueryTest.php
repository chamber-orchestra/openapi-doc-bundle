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
    public function testFormQueryFieldsKeepTheSameSchemaAsBodyProperties(): void
    {
        $tags = Property::factory('tags', 'array');
        $tags->items = Property::factory('tag', 'string');
        $tags->items->enum = ['red', 'green'];
        $tags->attributes = ['minItems' => 1];
        $range = Property::factory('range', 'object');
        $range->properties = [Property::factory('from', 'integer')];
        $range->requiredProperties = ['from'];
        $choice = Property::factory('choice', 'string');
        $choice->nullable = true;
        $choice->enum = ['open', 'closed'];
        $form = new Component();
        $form->id = 'SearchForm';
        $form->properties = [$tags, $range, $choice];
        $form->required = ['tags'];
        $serializer = new OpenApiSerializer();
        $properties = $serializer->serializeComponents([$form])['schemas']['SearchForm']['properties'];
        foreach (['GET', 'HEAD', 'DELETE'] as $method) {
            $op = new Operation();
            $op->path = '/search';
            $op->method = $method;
            $op->request = $form;
            [$paths] = $serializer->serializePaths([$op], null);
            $query = $paths['/search'][\strtolower($method)]['parameters'];
            self::assertSame($properties, \array_column($query, 'schema', 'name'));
            self::assertSame([true, false, false], \array_column($query, 'required'));
        }
    }

    public function testMappedQueryDoesNotReadLocationOfReferenceOnlyParameter(): void
    {
        $dto = new Component();
        $dto->id = 'Filter';
        $dto->schema = ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]];
        $op = new Operation();
        $op->method = 'GET';
        $op->path = '/search';
        $op->mappedQueries[] = ['component' => $dto, 'key' => null, 'required' => true];
        $op->parameters = [['$ref' => '#/components/parameters/Language']];
        [$paths] = (new OpenApiSerializer())->serializePaths([$op], null);
        $parameters = $paths['/search']['get']['parameters'];
        self::assertSame($op->parameters[0], $parameters[0]);
        self::assertSame('id', $parameters[1]['name']);
    }

    public function testMappedQueryKeepsExistingPathParametersAndTheirKeys(): void
    {
        $dto = new Component();
        $dto->id = 'Filter';
        $dto->schema = ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]];
        $op = new Operation();
        $op->path = '/item/{id}';
        $op->method = 'GET';
        $op->mappedQueries[] = ['component' => $dto, 'key' => null, 'required' => true];
        foreach ([0, 4] as $index) {
            $op->parameters = [$index => ['name' => 'id', 'in' => 'path', 'required' => true]];
            [$paths] = (new OpenApiSerializer())->serializePaths([$op], null);
            $params = $paths[$op->path]['get']['parameters'];
            self::assertSame([$index, $index + 1], \array_keys($params));
            self::assertSame(['path', 'query'], \array_column($params, 'in'));
        }
    }

    public function testOverlappingMappedQueriesRespectTheFirstFieldAndLaterUniqueKeys(): void
    {
        $left = new Component();
        $left->id = 'Left';
        $left->schema = ['type' => 'object', 'properties' => ['a' => ['type' => 'string'], 'b' => ['type' => 'boolean']]];
        $right = new Component();
        $right->id = 'Right';
        $right->schema = ['type' => 'object', 'properties' => ['b' => ['type' => 'integer'], 'c' => ['type' => 'number']], 'required' => ['b', 'c']];
        $op = new Operation();
        $op->path = '/mixed';
        $op->method = 'GET';
        $op->mappedQueries = [
            ['component' => $left, 'key' => null, 'required' => false],
            ['component' => $right, 'key' => null, 'required' => true],
            ['component' => $right, 'key' => 'a', 'required' => true],
        ];
        [$paths] = (new OpenApiSerializer())->serializePaths([$op], null);
        $params = $paths['/mixed']['get']['parameters'];
        self::assertSame(['a', 'b', 'c'], \array_column($params, 'name'));
        self::assertSame([false, false, true], \array_column($params, 'required'));
        self::assertSame('boolean', $params[1]['schema']['type']);
    }

    public function testMappedParametersAreIsolatedAndEmptyQueriesStayAbsent(): void
    {
        $dto = new Component();
        $dto->id = 'Filter';
        $dto->schema = ['type' => 'object', 'properties' => ['page' => ['type' => 'integer']], 'required' => ['page']];
        $op = new Operation();
        $op->path = '/one';
        $op->method = 'GET';
        $op->mappedQueries[] = ['component' => $dto, 'key' => null, 'required' => true];
        $other = clone $op;
        $other->path = '/two';
        $other->headerParameters['X-Language'] = [];
        $serializer = new OpenApiSerializer();
        [$paths] = $serializer->serializePaths([$op, $other], null);
        self::assertCount(1, $paths['/one']['get']['parameters']);
        self::assertCount(2, $paths['/two']['get']['parameters']);
        $paths['/one']['get']['parameters'][0]['required'] = false;
        self::assertTrue($paths['/two']['get']['parameters'][0]['required']);
        $dto->schema['properties'] = [];
        [$paths] = $serializer->serializePaths([$op], null);
        self::assertArrayNotHasKey('parameters', $paths['/one']['get']);
    }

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
