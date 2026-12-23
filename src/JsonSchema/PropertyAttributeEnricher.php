<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\JsonSchema;

use ChamberOrchestra\OpenApiDocBundle\Attribute\Property;
use Symfony\Component\JsonSchema\Configuration;
use Symfony\Component\JsonSchema\Direction;
use Symfony\Component\JsonSchema\PropertySchemaEnricher\PropertySchema;
use Symfony\Component\JsonSchema\PropertySchemaEnricher\PropertySchemaEnricherInterface;
use Symfony\Component\JsonSchema\SchemaDocument;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Mapping\ClassMetadataInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class PropertyAttributeEnricher implements PropertySchemaEnricherInterface
{
    public function __construct(private readonly ?ValidatorInterface $validator = null)
    {
    }

    public function enrich(PropertySchema $property, Configuration $config, SchemaDocument $document): PropertySchema
    {
        if (($config->context[DtoSchemaDescriber::CONTEXT_KEY] ?? false) !== true || !\property_exists($property->class, $property->property)) {
            return $property;
        }
        if (Direction::Input === $config->direction && 'string' === ($property->schema['type'] ?? null) && $this->rejectsTrimmedBlank($property, $config)) {
            // Symfony deliberately skips arbitrary normalizers. Model PHP trim's exact default character set.
            $schema = $property->schema;
            $schema['minLength'] = \max(1, $schema['minLength'] ?? 0);
            $pattern = '[^\x00\x09\x0A\x0B\x0D\x20]';
            if (isset($schema['pattern'])) {
                $schema['allOf'][] = ['pattern' => $pattern];
            } else {
                $schema['pattern'] = $pattern;
            }
            $property = $property->withSchema($schema);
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

    private function rejectsTrimmedBlank(PropertySchema $property, Configuration $config): bool
    {
        if (!$this->validator?->hasMetadataFor($property->class)) {
            return false;
        }
        $metadata = $this->validator->getMetadataFor($property->class);
        if (!$metadata instanceof ClassMetadataInterface) {
            return false;
        }
        $groups = $config->getValidationGroupNames() ?? [Constraint::DEFAULT_GROUP];
        foreach ($metadata->getPropertyMetadata($property->property) as $member) {
            foreach ($groups as $group) {
                foreach ($member->findConstraints($group) as $constraint) {
                    if ($constraint instanceof NotBlank && 'trim' === $constraint->normalizer) {
                        return true;
                    }
                }
            }
        }

        return false;
    }
}
