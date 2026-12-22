<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Unit\Serializer;

use ChamberOrchestra\OpenApiDocBundle\Model\Component;
use ChamberOrchestra\OpenApiDocBundle\Model\Operation;
use ChamberOrchestra\OpenApiDocBundle\Model\Property;
use ChamberOrchestra\OpenApiDocBundle\Serializer\OpenApiSerializer;
use PHPUnit\Framework\TestCase;

final class SchemaReuseTest extends TestCase
{
    private OpenApiSerializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = new OpenApiSerializer();
    }

    public function testScalarTemplatesDoNotLeakPerFieldDetailsOrCallerMutations(): void
    {
        foreach (['integer', 'boolean', 'string', 'number', 'custom', null] as $type) {
            $property = Property::factory('field', $type);
            $property->attributes = ['type' => 'unexpected', 'description' => 'specific'];
            $field = $this->serializer->propertyToArray($property);
            self::assertSame(['type' => $type, 'description' => 'specific'], $field);
            $field['type'] = 'changed';
            $property->attributes = [];
            $property->nullable = true;
            self::assertSame(['type' => $type, 'nullable' => true], $this->serializer->propertyToArray($property));
            $property->nullable = false;
            self::assertSame(['type' => $type], $this->serializer->propertyToArray($property));
        }
    }

    public function testAutoResponseTemplatesAreLocalToTheBuildAndRespectExplicitResponses(): void
    {
        $protected = new Operation();
        $protected->id = 'lookup';
        $protected->path = '/lookup/{key}';
        $protected->method = 'POST';
        $protected->security = ['oauth' => ['read']];
        $protected->responses = [403 => 'Manual'];
        $protected->validationStatuses = [400 => true];
        $public = clone $protected;
        $public->path = '/plain';
        $public->security = [];
        $public->responses = [];
        $public->validationStatuses = [];
        $refs = [400 => 'Invalid', 401 => 'Auth', 403 => 'Deny', 404 => 'Missing'];

        [$paths] = $this->serializer->serializePaths([$protected, $public], null, $refs);
        $responses = $paths['/lookup/{key}']['post']['responses'];
        self::assertSame([403, 400, 401, 404], \array_keys($responses));
        self::assertSame('#/components/responses/Manual', $responses[403]['$ref']);
        self::assertSame([], $paths['/plain']['post']['responses']);
        [$next] = $this->serializer->serializePaths([$protected], null, [401 => 'Next']);
        self::assertSame('#/components/responses/Next', $next['/lookup/{key}']['post']['responses'][401]['$ref']);
    }

    public function testBodyShapeContentTypesAndRequiredFlagsRemainIndependent(): void
    {
        $component = new Component();
        $component->id = 'SharedInput';
        $single = new Operation();
        $single->path = '/single';
        $single->method = 'POST';
        $single->request = $component;
        $single->mappedBodyRequired = true;
        $batch = clone $single;
        $batch->path = '/batch';
        $batch->mappedBodyIsList = true;
        $batch->mappedContentTypes = ['application/json', 'application/xml'];
        $batch->mappedBodyRequired = false;
        $patch = clone $single;
        $patch->path = '/patch';
        $patch->requestContentType = 'multipart/form-data';
        $patch->mappedBodyRequired = null;

        [$paths] = $this->serializer->serializePaths([$single, $batch, $patch], null);
        $ref = ['$ref' => '#/components/schemas/SharedInput'];
        $body = $paths['/single']['post']['requestBody'];
        self::assertSame($ref, $body['content']['application/json']['schema']);
        self::assertTrue($body['required']);
        $body = $paths['/batch']['post']['requestBody'];
        self::assertFalse($body['required']);
        self::assertSame(['type' => 'array', 'items' => $ref], $body['content']['application/xml']['schema']);
        self::assertSame(['content' => ['multipart/form-data' => ['schema' => $ref]]], $paths['/patch']['post']['requestBody']);
    }

    public function testSharedRateHeadersRetainRetryAfterAndNeverAlterResponseReferences(): void
    {
        $component = new Component();
        $component->id = 'Book';
        $first = new Operation();
        $first->method = 'GET';
        $first->path = '/exposed';
        $first->responses = [200 => $component, 401 => 'Unauthorized'];
        $first->validationStatuses = [422 => true];
        $first->rateLimited = true;
        $first->exposeRateLimitHeaders = true;
        $second = clone $first;
        $second->path = '/hidden';
        $second->exposeRateLimitHeaders = false;

        [$paths] = $this->serializer->serializePaths([$first, $second], null);
        $responses = $paths['/exposed']['get']['responses'];
        self::assertSame(['X-RateLimit-Limit', 'X-RateLimit-Remaining', 'X-RateLimit-Reset'], \array_keys($responses[200]['headers']));
        self::assertSame($responses[200]['headers'], $responses[422]['headers']);
        self::assertSame(['$ref' => '#/components/responses/Unauthorized'], $responses[401]);
        self::assertSame(['Retry-After', ...\array_keys($responses[200]['headers'])], \array_keys($responses[429]['headers']));
        self::assertArrayNotHasKey('headers', $paths['/hidden']['get']['responses'][200]);
        self::assertSame(['Retry-After'], \array_keys($paths['/hidden']['get']['responses'][429]['headers']));
    }
}
