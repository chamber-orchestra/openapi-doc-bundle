<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Unit\Serializer;

use ChamberOrchestra\OpenApiDocBundle\Model\Component;
use ChamberOrchestra\OpenApiDocBundle\Model\Operation;
use ChamberOrchestra\OpenApiDocBundle\Model\Property;
use ChamberOrchestra\OpenApiDocBundle\Serializer\OpenApiSerializer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReferencedSchemasTest extends TestCase
{
    private OpenApiSerializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = new OpenApiSerializer();
    }

    #[DataProvider('pathReferenceRoles')]
    public function testQueryComponentIsRetainedWhenReferencedFromAnotherPath(string $role): void
    {
        $shared = new Component();
        $shared->id = 'SharedForm';
        $shared->properties = [Property::factory('name', 'string')];
        $get = new Operation();
        $get->id = 'get';
        $get->path = '/get';
        $get->method = 'GET';
        $get->request = $shared;

        $consumer = new Operation();
        $consumer->id = 'consumer';
        $consumer->path = '/consumer';
        $consumer->method = 'POST';
        if ('body' === $role) {
            $consumer->request = $shared;
        } elseif ('response' === $role) {
            $consumer->responses[200] = $shared;
        } elseif ('metadata' === $role) {
            $entity = new Component();
            $entity->id = 'Entity';
            $consumer->responses[200] = $entity;
            $consumer->metadataSchema = $shared;
            $consumer->responseShape = \ChamberOrchestra\OpenApiDocBundle\Attribute\ResponseShape::PAGINATED_LIST;
        } else {
            $consumer->queryParameters = ['nested' => ['schema' => ['$ref' => '#/components/schemas/SharedForm']]];
        }
        [, $excluded] = $this->serializer->serializePaths([$get, $consumer], null);

        self::assertNotContains('SharedForm', $excluded);
        self::assertArrayHasKey('SharedForm', $this->serializer->serializeComponents([$shared], $excluded)['schemas']);
    }

    public static function pathReferenceRoles(): iterable
    {
        yield 'request body' => ['body'];
        yield 'response body' => ['response'];
        yield 'pagination metadata' => ['metadata'];
        yield 'explicit query reference' => ['query'];
    }
}
