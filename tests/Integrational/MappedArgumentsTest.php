<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Integrational;

use ChamberOrchestra\OpenApiDocBundle\Builder\DocumentBuilder;
use ChamberOrchestra\OpenApiDocBundle\Describer\OperationDescriber;
use ChamberOrchestra\OpenApiDocBundle\JsonSchema\DtoSchemaDescriber;
use ChamberOrchestra\OpenApiDocBundle\JsonSchema\OpenApi30SchemaNormalizer;
use ChamberOrchestra\OpenApiDocBundle\Model\Operation;
use ChamberOrchestra\OpenApiDocBundle\Parser\MappedInputParser;
use ChamberOrchestra\OpenApiDocBundle\Registry\ComponentRegistry;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Mapped\KeyedAction;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Mapped\ListAction;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Mapped\MappedAction;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Mapped\OverridesAction;
use ChamberOrchestra\OpenApiDocBundle\Tests\Support\JsonSchemaTestKernel;
use PHPUnit\Framework\TestCase;

final class MappedArgumentsTest extends TestCase
{
    public function testSourcesGroupsValidationAndRateLimitHeaders(): void
    {
        $document = $this->document(MappedAction::class);
        $post = $document['paths']['/mapped']['post'];
        self::assertTrue($post['requestBody']['required']);
        $schema = $post['requestBody']['content']['application/json']['schema'];
        $body = $document['components']['schemas'][\basename($schema['$ref'])];
        self::assertSame(['title'], \array_keys($body['properties']));
        self::assertSame(5, $body['properties']['title']['minLength']);
        $params = \array_column($post['parameters'], null, 'name');
        self::assertCount(3, $params);
        self::assertSame('query', $params['book_title']['in']);
        self::assertSame('header', $params['x-trace-id']['in']);
        self::assertSame('Correlation ID', $params['x-trace-id']['schema']['description']);
        self::assertTrue($params['x-trace-id']['required']);
        self::assertFalse($params['X-Optional']['required']);
        self::assertStringNotContainsString('DateTimeInterface', \json_encode($document, JSON_THROW_ON_ERROR));
        self::assertArrayHasKey(400, $post['responses']);
        self::assertArrayHasKey(404, $post['responses']);
        self::assertArrayNotHasKey(422, $post['responses']);
        self::assertArrayHasKey('Retry-After', $post['responses'][429]['headers']);
        foreach (['Limit', 'Remaining', 'Reset'] as $suffix) {
            self::assertArrayHasKey('X-RateLimit-'.$suffix, $post['responses'][201]['headers']);
            self::assertArrayHasKey('X-RateLimit-'.$suffix, $post['responses'][429]['headers']);
        }
    }

    public function testExplicitDefinitionsWinWithoutDuplicates(): void
    {
        $post = $this->document(OverridesAction::class)['paths']['/overrides']['post'];
        self::assertSame('#/components/schemas/CustomBody', $post['requestBody']['content']['application/json']['schema']['$ref']);
        self::assertCount(2, $post['parameters']);
        $params = \array_column($post['parameters'], 'description', 'name');
        self::assertSame('Custom title', $params['book_title']);
        self::assertSame('Custom header', $params['X-ID']);
        self::assertSame(['$ref' => '#/components/responses/CustomThrottle'], $post['responses'][429]);
    }

    public function testKeyedQueryIsOptionalAndNonMatchingLimitsAreSkipped(): void
    {
        $document = $this->document(KeyedAction::class, ['NotFoundError' => ['description' => 'Missing']]);
        $get = $document['paths']['/keyed']['get'];
        self::assertArrayNotHasKey('requestBody', $get);
        self::assertArrayNotHasKey(429, $get['responses']);
        self::assertSame('#/components/responses/NotFoundError', $get['responses'][404]['$ref']);
        $parameter = $get['parameters'][0];
        self::assertSame('filter', $parameter['name']);
        self::assertSame('deepObject', $parameter['style']);
        self::assertFalse($parameter['required']);
        $schema = $document['components']['schemas'][\basename($parameter['schema']['$ref'])];
        self::assertSame(['id'], \array_keys($schema['properties']));
    }

    public function testListBodyHonoursExplicitGroupsAndConcealsHeaderDefaults(): void
    {
        $document = $this->document(ListAction::class);
        $put = $document['paths']['/batch']['put'];
        $body = $put['requestBody']['content']['application/json']['schema'];
        self::assertSame('array', $body['type']);
        self::assertSame($body, $put['requestBody']['content']['application/xml']['schema']);
        self::assertSame(['title'], \array_keys($document['components']['schemas'][\basename($body['items']['$ref'])]['properties']));
        self::assertArrayHasKey(422, $put['responses']);
        self::assertArrayNotHasKey(400, $put['responses']);
        self::assertSame(['Retry-After'], \array_keys($put['responses'][429]['headers']));
        self::assertStringNotContainsString('private-default', \json_encode($document, JSON_THROW_ON_ERROR));
        $params = \array_column($put['parameters'], null, 'name');
        self::assertArrayHasKey('id', $params);
        self::assertArrayNotHasKey('title', $params);
        self::assertFalse($params['X-Selection']['required']);
        self::assertSame('array', $params['X-Selection']['schema']['type']);
        self::assertFalse($params['X-Token']['required']);
    }

    public function testSharedThrottleResponseHasNoReferenceSiblings(): void
    {
        $document = $this->document(MappedAction::class, ['TooManyRequestsError' => ['description' => 'Rate limited']]);
        self::assertSame(['$ref' => '#/components/responses/TooManyRequestsError'], $document['paths']['/mapped']['post']['responses'][429]);
    }

    public function testLegacyKernelSkipsUnmarkedInputsAndRetainsExplicitHeadersWithoutGenerator(): void
    {
        $parser = new MappedInputParser(new DtoSchemaDescriber(new ComponentRegistry()), new OpenApi30SchemaNormalizer());
        $operation = new Operation();
        $operation->headerParameters = ['X-ID' => ['description' => 'custom']];
        $parser->parse($operation, new \ReflectionMethod(OverridesAction::class, '__invoke'));
        self::assertNull($operation->request);
        self::assertSame([], $operation->mappedQueries);
        self::assertSame(['X-ID' => ['description' => 'custom']], $operation->headerParameters);
    }

    public function testInputGroupsAreIsolatedInOneDocument(): void
    {
        $document = $this->document([MappedAction::class, KeyedAction::class]);
        $body = $document['paths']['/mapped']['post']['requestBody']['content']['application/json']['schema'];
        $query = $document['paths']['/keyed']['get']['parameters'][0]['schema'];
        self::assertNotSame($body, $query);
        self::assertSame(['title'], \array_keys($document['components']['schemas'][\basename($body['$ref'])]['properties']));
        self::assertSame(['id'], \array_keys($document['components']['schemas'][\basename($query['$ref'])]['properties']));
    }

    private function document(string|array $action, array $responses = []): array
    {
        $kernel = new JsonSchemaTestKernel('test', true);
        $kernel->boot();
        try {
            $container = $kernel->getContainer();
            foreach ((array) $action as $class) {
                $container->get('test.'.OperationDescriber::class)->describe($class);
            }

            return $container->get('test.'.DocumentBuilder::class)->build(['components' => ['responses' => $responses]]);
        } finally {
            $kernel->shutdown();
        }
    }
}
