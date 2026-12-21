<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Integrational;

use ChamberOrchestra\OpenApiDocBundle\Builder\DocumentBuilder;
use ChamberOrchestra\OpenApiDocBundle\Command\OpenApiDocGenerator;
use ChamberOrchestra\OpenApiDocBundle\Describer\ComponentDescriber;
use ChamberOrchestra\OpenApiDocBundle\Describer\OperationDescriber;
use ChamberOrchestra\OpenApiDocBundle\Exception\ShortNameCollisionException;
use ChamberOrchestra\OpenApiDocBundle\JsonSchema\DtoSchemaDescriber;
use ChamberOrchestra\OpenApiDocBundle\Model\Component;
use ChamberOrchestra\OpenApiDocBundle\Registry\ComponentRegistry;
use ChamberOrchestra\OpenApiDocBundle\Serializer\OpenApiSerializer;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Form\SimpleFormType;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema\Actions\JsonSchemaQueryAction;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema\Actions\JsonSchemaWriteAction;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema\EmptySchemaDto;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema\GroupedSchemaDto;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema\NestedSchemaDto;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema\OptInSchemaDto;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema\UnionSchemaDto;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema\UnmarkedSchemaDto;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\View\NullableView;
use ChamberOrchestra\OpenApiDocBundle\Tests\Support\JsonSchemaTestKernel;
use ChamberOrchestra\OpenApiDocBundle\Tests\Support\SchemaValidator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\JsonSchema\Configuration;
use Symfony\Component\JsonSchema\Dialect;
use Symfony\Component\JsonSchema\Direction;
use Symfony\Component\JsonSchema\JsonSchemaBundle;
use Symfony\Component\JsonSchema\SchemaGeneratorInterface;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\Yaml\Yaml;

final class JsonSchemaIntegrationTest extends TestCase
{
    private JsonSchemaTestKernel $kernel;

    protected function setUp(): void
    {
        $this->kernel = new JsonSchemaTestKernel('test', true);
        $this->kernel->boot();
    }

    protected function tearDown(): void
    {
        $this->kernel->shutdown();
    }

    public function testOptInRunsThroughRealBundleAndOperationGeneration(): void
    {
        $container = $this->kernel->getContainer();
        $container->get('test.'.OperationDescriber::class)->describe(JsonSchemaWriteAction::class);
        $document = $container->get('test.'.DocumentBuilder::class)->build();
        $requestRef = $document['paths']['/schema-dto']['post']['requestBody']['content']['application/json']['schema']['$ref'];
        $name = \substr($requestRef, \strlen('#/components/schemas/'));
        $input = $document['components']['schemas'][$name];

        self::assertArrayHasKey('book_title', $input['properties']);
        self::assertArrayNotHasKey('ignored', $input['properties']);
        self::assertSame(3, $input['properties']['book_title']['minLength']);
        self::assertSame('A title', $input['properties']['book_title']['description']);
        self::assertContains('book_title', $input['required']);
        self::assertArrayNotHasKey('secret', $input['properties']);

        $responseRef = $document['paths']['/schema-dto']['post']['responses'][200]['content']['application/json']['schema']['properties']['data']['$ref'];
        self::assertNotSame($requestRef, $responseRef);
        $output = $document['components']['schemas'][\substr($responseRef, \strlen('#/components/schemas/'))];
        self::assertArrayHasKey('secret', $output['properties']);
    }

    public function testFrameworkLoadsJsonSchemaBundleWithoutExplicitRegistration(): void
    {
        self::assertSame(\dirname((new \ReflectionClass(JsonSchemaBundle::class))->getFileName()), $this->kernel->getBundle('JsonSchemaBundle')->getPath());
    }

    public function testNativeJsonSchemaConsumersAreNotChangedByTheBundle(): void
    {
        $container = $this->kernel->getContainer();
        $generator = $container->get('test.'.SchemaGeneratorInterface::class);
        foreach ([Dialect::jsonSchema202012(), Dialect::openApi30()] as $dialect) {
            $schema = $generator->generate(Type::object(NullableView::class), new Configuration(dialect: $dialect));
            self::assertSame($dialect->refPath.'NullableView', $schema->getRoot()['$ref']);
            self::assertArrayHasKey('NullableView', $schema->getDefinitions());
        }
        $schema = $generator->generate(Type::object(OptInSchemaDto::class));
        self::assertArrayNotHasKey('description', $schema->getDefinitions()['OptInSchemaDto']['properties']['book_title']);
        self::assertSame([], $container->get('test.'.ComponentRegistry::class)->getAll());
    }

    public function testMissingGeneratorFailsWithAnActionableMessage(): void
    {
        $describer = new DtoSchemaDescriber(new ComponentRegistry());
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Register Symfony\\Component\\JsonSchema\\JsonSchemaBundle');
        $describer->describe(new \ReflectionClass(OptInSchemaDto::class), Direction::Input);
    }

    public function testLegacyNameCollisionCannotSilentlyDiscardGeneratedSchemas(): void
    {
        $container = $this->kernel->getContainer();
        $existing = new Component();
        $existing->id = 'OptInSchemaDto-output';
        $container->get('test.'.ComponentRegistry::class)->register($existing);
        $this->expectException(ShortNameCollisionException::class);
        $container->get('test.'.ComponentDescriber::class)->describe(OptInSchemaDto::class);
    }

    public function testClassAliasesAndCaseShareOneDefinition(): void
    {
        $alias = __NAMESPACE__.'\\OptInSchemaDtoAlias';
        if (!\class_exists($alias, false)) {
            \class_alias(OptInSchemaDto::class, $alias);
        }
        $describer = $this->kernel->getContainer()->get('test.'.ComponentDescriber::class);
        $component = $describer->describe(OptInSchemaDto::class);

        self::assertSame($component, $describer->describe($alias));
        self::assertSame($component, $describer->describe(\strtolower('\\'.OptInSchemaDto::class)));
    }

    public function testUnmarkedDtoKeepsTheExistingParser(): void
    {
        $container = $this->kernel->getContainer();
        $component = $container->get('test.'.ComponentDescriber::class)->describe(UnmarkedSchemaDto::class);
        $schemas = $container->get('test.'.OpenApiSerializer::class)->serializeComponents($container->get('test.'.ComponentRegistry::class)->getAll())['schemas'];

        self::assertSame('UnmarkedSchemaDto', $component->id);
        self::assertArrayHasKey('title', $schemas[$component->id]['properties']);
        self::assertArrayNotHasKey('book_title', $schemas[$component->id]['properties']);
    }

    public function testGetExpandsRawPropertiesAndKeepsReferencedInputDefinition(): void
    {
        $container = $this->kernel->getContainer();
        $describer = $container->get('test.'.OperationDescriber::class);
        $describer->describe(JsonSchemaQueryAction::class);
        $describer->describe(JsonSchemaWriteAction::class);
        $document = $container->get('test.'.DocumentBuilder::class)->build();
        $parameters = \array_column($document['paths']['/schema-query']['get']['parameters'], null, 'name');

        self::assertTrue($parameters['book_title']['required']);
        self::assertSame(3, $parameters['book_title']['schema']['minLength']);
        $ref = $document['paths']['/schema-dto']['post']['requestBody']['content']['application/json']['schema']['$ref'];
        self::assertArrayHasKey(\substr($ref, \strlen('#/components/schemas/')), $document['components']['schemas']);
    }

    public function testLegacyQuerySchemaRemainsAvailableWhenAJsonSchemaDtoReferencesIt(): void
    {
        $container = $this->kernel->getContainer();
        $describer = $container->get('test.'.ComponentDescriber::class);
        $operation = new \ChamberOrchestra\OpenApiDocBundle\Model\Operation();
        $operation->id = 'hybrid-query';
        $operation->path = '/hybrid-query';
        $operation->method = 'GET';
        $operation->request = $describer->describe(SimpleFormType::class);
        $operation->responses[200] = $describer->describe(NestedSchemaDto::class);
        $serializer = $container->get('test.'.OpenApiSerializer::class);
        [, $excluded] = $serializer->serializePaths([$operation], null);
        $schemas = $serializer->serializeComponents($container->get('test.'.ComponentRegistry::class)->getAll(), $excluded)['schemas'];

        self::assertArrayHasKey('SimpleFormType', $schemas);
        self::assertSame('#/components/schemas/SimpleFormType', $schemas[$operation->responses[200]->id]['properties']['form']['$ref']);
    }

    public function testCompletedDefinitionsAreReusedAcrossOtherDtosAndRepeatedDescriptions(): void
    {
        $describer = $this->kernel->getContainer()->get('test.'.ComponentDescriber::class);
        $component = $describer->describe(EmptySchemaDto::class);
        $payload = $component->schema['properties']['payload'];
        $describer->describe(OptInSchemaDto::class);
        self::assertSame($payload, $component->schema['properties']['payload']);
        $describer->describe(EmptySchemaDto::class);
        self::assertSame($payload, $component->schema['properties']['payload']);
    }

    public function testNestedDtosRecursionAndLegacyContractsArePreserved(): void
    {
        $container = $this->kernel->getContainer();
        $component = $container->get('test.'.ComponentDescriber::class)->describe(NestedSchemaDto::class);
        $schemas = $container->get('test.'.OpenApiSerializer::class)->serializeComponents($container->get('test.'.ComponentRegistry::class)->getAll())['schemas'];
        $schema = $schemas[$component->id];

        self::assertSame('nested', $schema['x-owner']);
        self::assertSame('A child', $schema['properties']['child']['description']);
        self::assertTrue((new SchemaValidator($schemas))->isValid(null, $schema['properties']['child']));
        self::assertSame('#/components/schemas/NullableView', $schema['properties']['view']['$ref']);
        self::assertNotContains('count', $schemas['NullableView']['required']);
        self::assertArrayNotHasKey('nullable', $schemas['NullableView']['properties']['count']);
        self::assertSame('#/components/schemas/SimpleFormType', $schema['properties']['form']['$ref']);
        self::assertArrayHasKey('name', $schemas['SimpleFormType']['properties']);
        self::assertStringContainsString($component->id, $schema['properties']['next']['anyOf'][0]['allOf'][0]['$ref']);
        $itemsRef = $schema['properties']['children']['items']['$ref'];
        self::assertArrayHasKey(\substr($itemsRef, \strlen('#/components/schemas/')), $schemas);
        self::assertArrayNotHasKey('$defs', $schema);
    }

    public function testGroupsAndValidationGroupsProduceSeparateDefinitions(): void
    {
        $container = $this->kernel->getContainer();
        $describer = $container->get('test.'.ComponentDescriber::class);
        $input = $describer->describeFor(GroupedSchemaDto::class, Direction::Input);
        $output = $describer->describeFor(GroupedSchemaDto::class, Direction::Output);
        $all = $describer->describeFor(GroupedSchemaDto::class, Direction::Input, []);
        $schemas = $container->get('test.'.OpenApiSerializer::class)->serializeComponents($container->get('test.'.ComponentRegistry::class)->getAll())['schemas'];

        self::assertNotSame($input->id, $output->id);
        self::assertNotSame($input->id, $all->id);
        self::assertSame(['title'], \array_keys($schemas[$input->id]['properties']));
        self::assertSame(['id'], \array_keys($schemas[$output->id]['properties']));
        self::assertSame(5, $schemas[$input->id]['properties']['title']['minLength']);
        self::assertContains('title', $schemas[$input->id]['required']);
        self::assertCount(2, $schemas[$all->id]['properties']);
    }

    public function testEndpointGroupsOverrideDtoDefaultsIncludingInferredResponses(): void
    {
        $container = $this->kernel->getContainer();
        $container->get('test.'.OperationDescriber::class)->describe(\ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema\Actions\GroupedSchemaAction::class);
        $document = $container->get('test.'.DocumentBuilder::class)->build();
        $operation = $document['paths']['/schema-groups']['post'];
        $request = \substr($operation['requestBody']['content']['application/json']['schema']['$ref'], \strlen('#/components/schemas/'));
        $response = \substr($operation['responses'][200]['content']['application/json']['schema']['properties']['data']['$ref'], \strlen('#/components/schemas/'));

        self::assertSame(['id'], \array_keys($document['components']['schemas'][$request]['properties']));
        self::assertSame(['title'], \array_keys($document['components']['schemas'][$response]['properties']));
    }

    public function testConsoleGenerationPreservesEmptySchemaObjectsInYaml(): void
    {
        $output = \tempnam(\sys_get_temp_dir(), 'chamber-schema-');
        try {
            $command = $this->kernel->getContainer()->get('test.'.OpenApiDocGenerator::class);
            $tester = new CommandTester($command);
            self::assertSame(0, $tester->execute([
                '--src' => __DIR__.'/../Fixtures/JsonSchema/Actions',
                '--output' => $output,
                '--proto' => $output.'.missing',
            ]));
            $document = Yaml::parseFile($output, Yaml::PARSE_OBJECT_FOR_MAP);
            $schema = $document->components->schemas->{'EmptySchemaDto-output'};
            self::assertInstanceOf(\stdClass::class, $schema->properties->payload);
            self::assertSame([], \get_object_vars($schema->properties->payload));
        } finally {
            \unlink($output);
        }
    }

    public function testOpenApi30NullableReferencesAndUnionsAcceptNull(): void
    {
        $container = $this->kernel->getContainer();
        $component = $container->get('test.'.ComponentDescriber::class)->describe(UnionSchemaDto::class);
        $schemas = $container->get('test.'.OpenApiSerializer::class)->serializeComponents($container->get('test.'.ComponentRegistry::class)->getAll())['schemas'];
        $validator = new SchemaValidator($schemas);

        self::assertTrue($validator->isValid(null, $schemas[$component->id]['properties']['child']));
        self::assertTrue($validator->isValid(null, $schemas[$component->id]['properties']['choice']));
        self::assertTrue($validator->isValid(false, $schemas[$component->id]['properties']['literal']));
        self::assertTrue($validator->isValid(null, $schemas[$component->id]['properties']['literal']));
        self::assertFalse($validator->isValid(true, $schemas[$component->id]['properties']['literal']));
    }
}
