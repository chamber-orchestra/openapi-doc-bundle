<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\JsonSchema;

use ChamberOrchestra\OpenApiDocBundle\Attribute\Extension;
use Symfony\Component\JsonSchema\Configuration;
use Symfony\Component\JsonSchema\DefinitionParent;
use Symfony\Component\JsonSchema\DefinitionProcessor\DefinitionProcessorInterface;
use Symfony\Component\JsonSchema\SchemaDocument;
use Symfony\Component\TypeInfo\Type\GenericType;
use Symfony\Component\TypeInfo\Type\ObjectType;

final class ExtensionDefinitionProcessor implements DefinitionProcessorInterface
{
    public function process(array $definition, ObjectType|GenericType $type, Configuration $config, SchemaDocument $document, ?DefinitionParent $parent): array
    {
        if (($config->context[DtoSchemaDescriber::CONTEXT_KEY] ?? false) !== true) {
            return $definition;
        }

        $class = ($type instanceof GenericType ? $type->getWrappedType() : $type)->getClassName();
        foreach ((new \ReflectionClass($class))->getAttributes(Extension::class) as $attribute) {
            $extension = $attribute->newInstance();
            $definition += [$extension->name => $extension->value];
        }

        return $definition;
    }
}
