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
use Symfony\Component\JsonSchema\Dialect;
use Symfony\Component\JsonSchema\Direction;
use Symfony\Component\JsonSchema\Schema;
use Symfony\Component\JsonSchema\SchemaDocument;
use Symfony\Component\JsonSchema\SchemaGenerator;
use Symfony\Component\JsonSchema\SchemaGeneratorInterface;
use Symfony\Component\TypeInfo\Type\GenericType;
use Symfony\Component\TypeInfo\Type\ObjectType;

final class DtoSchemaDescriberTest extends TestCase
{
    public function testCompletedDefaultsSkipAttributeDiscoveryAndRemainScopedToDirectionAndDocument(): void
    {
        $class = new class(OptInSchemaDto::class) extends \ReflectionClass {
            public int $reads = 0;

            public function getAttributes(?string $name = null, int $flags = 0): array
            {
                ++$this->reads;

                return parent::getAttributes($name, $flags);
            }
        };
        $generator = $this->createMock(SchemaGeneratorInterface::class);
        $generator->expects(self::exactly(3))->method('generate')->willReturnCallback(
            static function (mixed $type, Configuration $config): Schema {
                $id = 'Record'.$config->direction->name;

                return new Schema(['$ref' => '#/components/schemas/'.$id], [$id => ['type' => 'object']], Dialect::openApi30());
            },
        );
        $first = new DtoSchemaDescriber(new ComponentRegistry(), $generator);
        $input = $first->describe($class, Direction::Input);
        $output = $first->describe($class, Direction::Output);
        self::assertNotSame($input, $output);
        self::assertSame($input, $first->describe($class, Direction::Input));
        self::assertSame($output, $first->describe($class, Direction::Output));
        self::assertSame(2, $class->reads);
        $second = new DtoSchemaDescriber(new ComponentRegistry(), $generator);
        self::assertNotSame($input, $second->describe($class, Direction::Input));
    }

    public function testRepeatedRootsAreGeneratedOncePerEffectiveShape(): void
    {
        $generator = $this->createMock(SchemaGeneratorInterface::class);
        $calls = 0;
        $generator->expects(self::exactly(6))->method('generate')->willReturnCallback(
            static function () use (&$calls): Schema {
                $id = 'Shape'.++$calls;

                return new Schema(['$ref' => '#/components/schemas/'.$id], [$id => ['type' => 'object']], Dialect::openApi30());
            },
        );
        $describer = new DtoSchemaDescriber(new ComponentRegistry(), $generator);
        $class = new \ReflectionClass(OptInSchemaDto::class);
        $input = $describer->describe($class, Direction::Input);
        self::assertSame($input, $describer->describe($class, Direction::Input, []));
        self::assertNotSame($input, $describer->describe($class, Direction::Output));
        $grouped = $describer->describe($class, Direction::Input, ['write', 'public']);
        self::assertNotSame($input, $grouped);
        self::assertSame($grouped, $describer->describe($class, Direction::Input, ['public', 'write', 'public']));
        self::assertNotSame($input, $describer->describe($class, Direction::Input, validationGroups: ['new']));
        self::assertNotSame($input, $describer->describe($class, Direction::Input, serializationContext: ['attributes' => ['title']]));
        self::assertNotSame($input, $describer->describe($class, Direction::Input, serializationContext: ['ignored_attributes' => ['title']]));
        self::assertSame($input, $describer->describe($class, Direction::Input));
    }

    public function testIncompleteAndInlineRootsRemainRevisitable(): void
    {
        $generator = $this->createMock(SchemaGeneratorInterface::class);
        $ref = ['$ref' => '#/components/schemas/Book'];
        $dialect = Dialect::openApi30();
        $generator->expects(self::exactly(4))->method('generate')->willReturn(
            new Schema(['type' => 'string'], [], $dialect),
            new Schema(['type' => 'integer'], [], $dialect),
            new Schema($ref, ['Book' => []], $dialect),
            new Schema($ref, ['Book' => ['type' => 'object']], $dialect),
        );
        $describer = new DtoSchemaDescriber(new ComponentRegistry(), $generator);
        $class = new \ReflectionClass(OptInSchemaDto::class);
        self::assertSame(['type' => 'string'], $describer->describe($class, Direction::Input)->schema);
        self::assertSame(['type' => 'integer'], $describer->describe($class, Direction::Input)->schema);
        $pending = $describer->describe($class, Direction::Input);
        self::assertSame($pending, $describer->describe($class, Direction::Input));
        self::assertSame(['type' => 'object'], $pending->schema);
    }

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

            public function resolve(ObjectType|GenericType $type, Configuration $config, SchemaDocument $document, ?DefinitionParent $parent = null): array
            {
                return $this->schema;
            }
        };

        return SchemaGenerator::create(classSchemaResolvers: [$resolver]);
    }
}
