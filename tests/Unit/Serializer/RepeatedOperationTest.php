<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Unit\Serializer;

use ChamberOrchestra\OpenApiDocBundle\Model\Operation;
use ChamberOrchestra\OpenApiDocBundle\Serializer\OpenApiSerializer;
use PHPUnit\Framework\TestCase;

final class RepeatedOperationTest extends TestCase
{
    private function operation(string $path): Operation
    {
        $operation = new Operation();
        $operation->path = $path;
        $operation->method = 'GET';

        return $operation;
    }

    public function testDefaultIsAlsoAValidSecuritySchemeName(): void
    {
        $first = $this->operation('/private');
        $first->security = ['default' => []];
        $scoped = $this->operation('/scoped');
        $scoped->security = ['default' => ['write'], 'key' => []];
        [$paths] = (new OpenApiSerializer())->serializePaths([$first, $scoped], 'default', [401 => 'Unauthorized']);
        self::assertSame([['default' => []]], $paths['/private']['get']['security']);
        self::assertSame([['default' => ['write'], 'key' => []]], $paths['/scoped']['get']['security']);
        self::assertSame(['$ref' => '#/components/responses/Unauthorized'], $paths['/private']['get']['responses'][401]);
    }

    public function testDefaultRequirementsDoNotLeakAcrossOperationsOrDocuments(): void
    {
        $first = $this->operation('/first');
        $second = $this->operation('/second');
        $first->security = $second->security = ['default' => []];
        $scoped = $this->operation('/third');
        $scoped->security = ['default' => ['read']];
        $serializer = new OpenApiSerializer();
        [$paths] = $serializer->serializePaths([$first, $second, $scoped], 'oauth');
        $paths['/first']['get']['security'][0]['oauth'][] = 'write';
        self::assertSame([['oauth' => []]], $paths['/second']['get']['security']);
        self::assertSame([['oauth' => ['read']]], $paths['/third']['get']['security']);
        [$next] = $serializer->serializePaths([$first], 'bearer');
        self::assertSame([['bearer' => []]], $next['/first']['get']['security']);
    }
}
