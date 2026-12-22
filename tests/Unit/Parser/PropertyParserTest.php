<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Unit\Parser;

use ChamberOrchestra\OpenApiDocBundle\Model\Property;
use ChamberOrchestra\OpenApiDocBundle\Parser\PropertyParser;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Dto\CustomProperty;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Dto\UnrelatedAttribute;
use PHPUnit\Framework\TestCase;

final class PropertyParserTest extends TestCase
{
    public function testOnlyOpenApiPropertyAttributesAreConstructed(): void
    {
        $dto = new class {
            #[UnrelatedAttribute]
            #[CustomProperty(required: true, attr: ['example' => 'Paris'])]
            public string $city;
        };

        $reflection = new \ReflectionProperty($dto, 'city');
        $property = (new PropertyParser())->parse(Property::factory('city'), $reflection);

        self::assertTrue($property->required);
        self::assertSame(['example' => 'Paris'], $property->attributes);
    }
}
