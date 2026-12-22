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

    public function testDefaultPaginationValidationBelongsToOneDocumentAndStartsAtTheFirstComponent(): void
    {
        $operations = [];
        foreach (['NoEntity', 'Products', 'Offers'] as $name) {
            $op = new Operation();
            $op->path = '/'.$name;
            $op->method = 'GET';
            $op->id = 'list'.$name;
            $op->responseShape = ResponseShape::PAGINATED_LIST;
            if ('NoEntity' !== $name) {
                $entity = new Component();
                $entity->id = $name;
                $op->responses[200] = $entity;
            }
            $operations[] = $op;
        }
        $serializer = new OpenApiSerializer();
        [$paths] = $serializer->serializePaths($operations, null, [], ['Other', 'PaginationMetadata']);
        foreach (['Products', 'Offers'] as $name) {
            $schema = $paths['/'.$name]['get']['responses'][200]['content']['application/json']['schema'];
            self::assertSame('#/components/schemas/'.$name, $schema['properties']['data']['items']['$ref']);
            self::assertSame('#/components/schemas/PaginationMetadata', $schema['properties']['metadata']['$ref']);
        }

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('listProducts');
        $serializer->serializePaths($operations, null, [], ['Other']);
    }

    public function testExplicitMetadataVariesByEntityAndCannotBypassValidationOfDefault(): void
    {
        $operations = [];
        foreach ([['A', 'Meta'], ['A', 'Other'], ['B', 'Meta'], ['A', 'Meta'], ['A', 'PaginationMetadata']] as $i => [$entity, $metadata]) {
            $op = new Operation();
            $op->method = 'GET';
            $op->path = '/list'.$i;
            $op->responseShape = ResponseShape::PAGINATED_LIST;
            $component = new Component();
            $component->id = $entity;
            $op->responses = [200 => $component];
            $op->metadataSchema = (object) ['id' => $metadata];
            $operations[] = $op;
        }
        $serializer = new OpenApiSerializer();
        [$paths] = $serializer->serializePaths($operations, null);
        $paths['/list0']['get']['responses'][200]['content']['application/json']['schema']['properties']['metadata']['$ref'] = 'mutated';
        foreach ([1 => ['A', 'Other'], 2 => ['B', 'Meta'], 3 => ['A', 'Meta'], 4 => ['A', 'PaginationMetadata']] as $i => [$entity, $metadata]) {
            $properties = $paths['/list'.$i]['get']['responses'][200]['content']['application/json']['schema']['properties'];
            self::assertSame('#/components/schemas/'.$entity, $properties['data']['items']['$ref']);
            self::assertSame('#/components/schemas/'.$metadata, $properties['metadata']['$ref']);
        }

        $default = clone $operations[4];
        $default->id = 'implicit';
        $default->path = '/default';
        $default->metadataSchema = null;
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Operation "implicit"');
        $serializer->serializePaths([...$operations, $default], null);
    }

    public function testOnlyQueryCursorSuppressesPaginationParameter(): void
    {
        $op = new Operation();
        $op->method = 'GET';
        $op->path = '/list/{cursor}';
        $op->responseShape = ResponseShape::PAGINATED_LIST;
        $op->parameters = [
            ['in' => 'path', 'name' => 'cursor', 'required' => true],
            ['in' => 'header', 'name' => 'cursor'],
        ];
        $serializer = new OpenApiSerializer();
        [$paths] = $serializer->serializePaths([$op], null);
        self::assertSame(['path', 'header', 'query'], \array_column($paths[$op->path]['get']['parameters'], 'in'));

        $op->parameters[] = ['in' => 'query', 'name' => 'cursor', 'required' => true];
        [$paths] = $serializer->serializePaths([$op], null);
        self::assertSame($op->parameters, $paths[$op->path]['get']['parameters']);

        $op->parameters = [$op->parameters[2], $op->parameters[0], $op->parameters[1]];
        [$paths] = $serializer->serializePaths([$op], null);
        self::assertSame($op->parameters, $paths[$op->path]['get']['parameters']);

        $op->parameters = [2 => $op->parameters[0]];
        [$paths] = $serializer->serializePaths([$op], null);
        self::assertSame($op->parameters, $paths[$op->path]['get']['parameters']);
    }

    public function testFormattedStringsRespectNullableAndFieldSpecificConstraints(): void
    {
        $serializer = new OpenApiSerializer();
        $field = Property::factory('value', 'string');
        foreach (['date', 'date-time', 'email', 'uuid', 'binary', 'custom'] as $format) {
            $field->format = $format;
            $field->nullable = false;
            $field->attributes = ['format' => 'ignored', 'example' => 'example'];
            self::assertSame(['type' => 'string', 'format' => $format, 'example' => 'example'], $serializer->propertyToArray($field));
            $field->attributes = [];
            self::assertSame(['type' => 'string', 'format' => $format], $serializer->propertyToArray($field));
            $field->nullable = true;
            self::assertSame(['type' => 'string', 'nullable' => true, 'format' => $format], $serializer->propertyToArray($field));
        }

        $field->nullable = false;
        $field->format = 'uuid';
        $field->ref = new Component();
        $field->ref->id = 'Id';
        self::assertSame(['$ref' => '#/components/schemas/Id', 'format' => 'uuid'], $serializer->propertyToArray($field));
        $field->ref = null;
        $field->oneOf = [Property::factory('x', 'string')];
        self::assertSame(['oneOf' => [['type' => 'string']], 'format' => 'uuid'], $serializer->propertyToArray($field));
    }
}
