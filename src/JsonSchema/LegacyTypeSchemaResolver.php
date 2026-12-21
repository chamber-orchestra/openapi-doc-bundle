<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\JsonSchema;

use ChamberOrchestra\OpenApiDocBundle\Describer\DescriberInterface;
use ChamberOrchestra\ViewBundle\View\ViewInterface;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\JsonSchema\ClassSchemaResolver\ClassSchemaResolverInterface;
use Symfony\Component\JsonSchema\Configuration;
use Symfony\Component\JsonSchema\DefinitionParent;
use Symfony\Component\JsonSchema\SchemaDocument;
use Symfony\Component\TypeInfo\Type\GenericType;
use Symfony\Component\TypeInfo\Type\ObjectType;

/** Forms and Views describe wire contracts that differ from generic PHP object serialization. */
final class LegacyTypeSchemaResolver implements ClassSchemaResolverInterface
{
    /** @param \Closure(): DescriberInterface $describer Deferred to avoid a generator/describer construction cycle. */
    public function __construct(private \Closure $describer)
    {
    }

    public function resolve(ObjectType|GenericType $type, Configuration $config, SchemaDocument $document, ?DefinitionParent $parent = null): ?array
    {
        if (($config->context[DtoSchemaDescriber::CONTEXT_KEY] ?? false) !== true) {
            return null;
        }

        $class = ($type instanceof GenericType ? $type->getWrappedType() : $type)->getClassName();
        if (!\is_a($class, ViewInterface::class, true) && !\is_a($class, FormTypeInterface::class, true)) {
            return null;
        }
        $component = ($this->describer)()->describe($class);

        return ['$ref' => '#/components/schemas/'.$component->id];
    }
}
