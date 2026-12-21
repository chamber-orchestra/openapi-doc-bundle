<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Unit\JsonSchema;

use ChamberOrchestra\OpenApiDocBundle\JsonSchema\DtoSchemaDescriber;
use ChamberOrchestra\OpenApiDocBundle\Registry\ComponentRegistry;
use ChamberOrchestra\OpenApiDocBundle\Serializer\OpenApiSerializer;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema\OptInSchemaDto;
use PHPUnit\Framework\TestCase;
use Symfony\Component\JsonSchema\ClassSchemaResolver\ClassSchemaResolverInterface;
use Symfony\Component\JsonSchema\Configuration;
use Symfony\Component\JsonSchema\DefinitionParent;
use Symfony\Component\JsonSchema\Direction;
use Symfony\Component\JsonSchema\SchemaDocument;
use Symfony\Component\JsonSchema\SchemaGenerator;
use Symfony\Component\TypeInfo\Type\GenericType;
use Symfony\Component\TypeInfo\Type\ObjectType;

final class DtoSchemaDescriberTest extends TestCase
{
    public function testEmptyInlineSchemaFromApplicationResolverStaysAnObject(): void
    {
        $registry = new ComponentRegistry();
        $describer = new DtoSchemaDescriber($registry, $this->generator([]));
        $component = $describer->describe(new \ReflectionClass(OptInSchemaDto::class), Direction::Output);
        $schemas = (new OpenApiSerializer())->serializeComponents($registry->getAll())['schemas'];

        self::assertSame('{}', \json_encode($schemas[$component->id], JSON_THROW_ON_ERROR));
    }

    public function testApplicationResolverCanReferenceAProtoSchema(): void
    {
        $registry = new ComponentRegistry();
        $describer = new DtoSchemaDescriber($registry, $this->generator(['$ref' => '#/components/schemas/External']));
        $component = $describer->describe(new \ReflectionClass(OptInSchemaDto::class), Direction::Output);

        self::assertNotSame('External', $component->id);
        self::assertSame(['$ref' => '#/components/schemas/External'], $component->schema);
    }

    private function generator(array $schema): SchemaGenerator
    {
        $resolver = new class($schema) implements ClassSchemaResolverInterface {
            public function __construct(private array $schema)
            {
            }

            public function resolve(ObjectType|GenericType $type, Configuration $config, SchemaDocument $document, ?DefinitionParent $parent = null): ?array
            {
                return $this->schema;
            }
        };

        return SchemaGenerator::create(classSchemaResolvers: [$resolver]);
    }
}
