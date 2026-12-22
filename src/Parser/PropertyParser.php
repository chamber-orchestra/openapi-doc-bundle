<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Parser;

use ChamberOrchestra\OpenApiDocBundle\Attribute\Property as PropertyAttribute;
use ChamberOrchestra\OpenApiDocBundle\Model\Property;

class PropertyParser
{
    public function parse(Property $property, \ReflectionProperty $reflection): Property
    {
        foreach ($reflection->getAttributes(PropertyAttribute::class, \ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
            $instance = $attribute->newInstance();
            $property->required = $instance->required;
            $property->attributes += $instance->attr;
        }

        return $property;
    }
}
