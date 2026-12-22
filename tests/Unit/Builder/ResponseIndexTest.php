<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Unit\Builder;

use ChamberOrchestra\OpenApiDocBundle\Builder\DocumentBuilder;
use ChamberOrchestra\OpenApiDocBundle\Model\Operation;
use ChamberOrchestra\OpenApiDocBundle\Registry\ComponentRegistry;
use ChamberOrchestra\OpenApiDocBundle\Registry\OperationRegistry;
use ChamberOrchestra\OpenApiDocBundle\Serializer\OpenApiSerializer;
use PHPUnit\Framework\TestCase;

final class ResponseIndexTest extends TestCase
{
    public function testResponseLookupUsesExactNamesAndPreservesTheProto(): void
    {
        $operation = new Operation();
        $operation->id = 'test';
        $operation->method = 'GET';
        $operation->path = '/test/{id}';
        $operation->security = ['bearer' => []];
        $registry = new OperationRegistry();
        $registry->register($operation);
        $builder = new DocumentBuilder($registry, new ComponentRegistry(), new OpenApiSerializer());
        $shared = ['ForbiddenError' => [], 'UnauthorizedError' => null, 'notFoundError' => [], 404 => []];
        $doc = $builder->build(['components' => ['responses' => $shared]]);
        self::assertSame($shared, $doc['components']['responses']);
        self::assertSame([401, 403], \array_keys($doc['paths']['/test/{id}']['get']['responses']));
        self::assertSame([], $builder->build()['paths']['/test/{id}']['get']['responses']);
    }
}
