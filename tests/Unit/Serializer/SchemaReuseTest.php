<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Unit\Serializer;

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
        foreach (['integer', 'boolean', 'string', 'number', 'custom'] as $type) {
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
}
