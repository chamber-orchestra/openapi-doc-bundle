<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Unit\Serializer;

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
}
