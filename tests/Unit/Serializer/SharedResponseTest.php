<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Unit\Serializer;

use ChamberOrchestra\OpenApiDocBundle\Attribute\ResponseShape;
use ChamberOrchestra\OpenApiDocBundle\Model\Component;
use ChamberOrchestra\OpenApiDocBundle\Model\Operation;
use ChamberOrchestra\OpenApiDocBundle\Serializer\OpenApiSerializer;
use PHPUnit\Framework\TestCase;

final class SharedResponseTest extends TestCase
{
    public function testExplicitResponsesKeepTheirOwnNamesAndDoNotShareLaterMutations(): void
    {
        $first = new Operation();
        $first->id = 'first';
        $first->method = 'GET';
        $first->path = '/first';
        $first->responses = [400 => 'A', 409 => 'A', 'default' => 'Unexpected'];
        $first->rateLimited = $first->exposeRateLimitHeaders = true;
        $second = clone $first;
        $second->path = '/second';
        $second->responses[400] = 'B';
        [$paths] = (new OpenApiSerializer())->serializePaths([$first, $second], null);
        $paths['/first']['get']['responses'][400]['$ref'] = 'changed';
        self::assertSame(['$ref' => '#/components/responses/A'], $paths['/first']['get']['responses'][409]);
        self::assertSame(['$ref' => '#/components/responses/B'], $paths['/second']['get']['responses'][400]);
        self::assertSame(['$ref' => '#/components/responses/A'], $paths['/second']['get']['responses'][409]);
        self::assertSame(['$ref' => '#/components/responses/Unexpected'], $paths['/second']['get']['responses']['default']);
    }

    public function testSharedResponseKeepsEachEnvelopeAndValidatesDefaultMetadataOnEveryBuild(): void
    {
        $book = new Component();
        $book->id = 'Book';
        $operations = [];
        foreach (['single' => null, 'list' => ResponseShape::LIST, 'custom' => ResponseShape::PAGINATED_LIST, 'default' => ResponseShape::PAGINATED_LIST] as $name => $shape) {
            $operation = new Operation();
            $operation->id = $name;
            $operation->method = 'GET';
            $operation->path = '/'.$name;
            $operation->responseShape = $shape;
            $operation->responses = [200 => $book];
            $operations[$name] = $operation;
        }
        $operations['custom']->metadataSchema = (object) ['id' => 'BookMetadata'];

        $serializer = new OpenApiSerializer();
        [$paths] = $serializer->serializePaths($operations, null, [], ['PaginationMetadata']);
        $properties = static fn (string $path): array => $paths[$path]['get']['responses'][200]['content']['application/json']['schema']['properties'];

        self::assertSame('#/components/schemas/Book', $properties('/single')['data']['$ref']);
        self::assertSame('#/components/schemas/Book', $properties('/list')['data']['items']['$ref']);
        self::assertArrayNotHasKey('metadata', $properties('/list'));
        self::assertSame('#/components/schemas/BookMetadata', $properties('/custom')['metadata']['$ref']);
        self::assertSame('#/components/schemas/PaginationMetadata', $properties('/default')['metadata']['$ref']);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Operation "default"');
        $serializer->serializePaths($operations, null);
    }
}
