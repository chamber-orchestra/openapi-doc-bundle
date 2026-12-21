<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\JsonSchema;

use ChamberOrchestra\OpenApiDocBundle\Attribute\Property;
use Symfony\Component\JsonSchema\Configuration;
use Symfony\Component\JsonSchema\PropertySchemaEnricher\PropertySchema;
use Symfony\Component\JsonSchema\PropertySchemaEnricher\PropertySchemaEnricherInterface;
use Symfony\Component\JsonSchema\SchemaDocument;

final class PropertyAttributeEnricher implements PropertySchemaEnricherInterface
{
    public function enrich(PropertySchema $property, Configuration $config, SchemaDocument $document): PropertySchema
    {
        if (($config->context[DtoSchemaDescriber::CONTEXT_KEY] ?? false) !== true || !\property_exists($property->class, $property->property)) {
            return $property;
        }
        foreach ((new \ReflectionProperty($property->class, $property->property))->getAttributes(Property::class) as $attribute) {
            $options = $attribute->newInstance();
            // Match the existing parser: structural/type/constraint keywords win over attr.
            $property = $property->withSchema($property->schema + $options->attr);
            if (null !== $options->required) {
                $property = $property->withRequired($options->required);
            }
        }

        return $property;
    }
}
