<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\JsonSchema;

use ChamberOrchestra\OpenApiDocBundle\Attribute\JsonSchema;
use ChamberOrchestra\OpenApiDocBundle\Exception\ShortNameCollisionException;
use ChamberOrchestra\OpenApiDocBundle\Model\Component;
use ChamberOrchestra\OpenApiDocBundle\Registry\ComponentRegistry;
use ChamberOrchestra\ViewBundle\View\ViewInterface;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\JsonSchema\Configuration;
use Symfony\Component\JsonSchema\Dialect;
use Symfony\Component\JsonSchema\Direction;
use Symfony\Component\JsonSchema\SchemaDocument;
use Symfony\Component\JsonSchema\SchemaGeneratorInterface;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\Validator\Constraints\GroupSequence;

/** Keeps one definition graph for all opted-in DTOs in this generation pipeline. */
final class DtoSchemaDescriber
{
    /** Context namespace shared by this bundle's JsonSchema extensions only. */
    public const string CONTEXT_KEY = 'chamber_orchestra.openapi_doc';

    private SchemaDocument $document;

    /** @var array<string, Component> */
    private array $components = [];

    /** @var array<string, true> Completed definitions are immutable within a SchemaDocument. */
    private array $completedDefinitions = [];

    /** @var array<string, Component> Fully materialized root schemas for this document only. */
    private array $roots = [];

    /** @var array<string, array<class-string, Component>> Completed default roots by direction and DTO. */
    private array $defaultRoots = [];

    public function __construct(
        private ComponentRegistry $registry,
        private ?SchemaGeneratorInterface $generator = null,
        private OpenApi30SchemaNormalizer $normalizer = new OpenApi30SchemaNormalizer(),
    ) {
        $this->document = new SchemaDocument();
    }

    public function supports(\ReflectionClass $class): bool
    {
        return !$class->implementsInterface(FormTypeInterface::class)
            && !$class->implementsInterface(ViewInterface::class)
            && [] !== $class->getAttributes(JsonSchema::class);
    }

    /** @param list<string>|null $groups */
    public function describe(
        \ReflectionClass $class,
        Direction $direction,
        ?array $groups = null,
        array|GroupSequence|null $validationGroups = null,
        array $serializationContext = [],
    ): Component {
        if (null === $this->generator) {
            throw new \LogicException('Register Symfony\\Component\\JsonSchema\\JsonSchemaBundle to describe #[JsonSchema] DTOs.');
        }

        // With no caller overrides, the effective groups come solely from the class attribute.
        $className = $class->getName();
        $defaults = null === $groups && null === $validationGroups && [] === $serializationContext;
        if ($defaults && isset($this->defaultRoots[$direction->name][$className])) {
            return $this->defaultRoots[$direction->name][$className];
        }

        // An explicit HTTP mapping opts the input into schema generation on its own.
        $attribute = $class->getAttributes(JsonSchema::class)[0] ?? null;
        $options = $attribute?->newInstance() ?? new JsonSchema();
        $config = new Configuration(
            dialect: Dialect::openApi30(),
            groups: $groups ?? (Direction::Input === $direction ? $options->inputGroups : $options->outputGroups),
            attributes: $serializationContext['attributes'] ?? null,
            ignoredAttributes: $serializationContext['ignored_attributes'] ?? [],
            allowExtraAttributes: $serializationContext['allow_extra_attributes'] ?? true,
            validationGroups: $validationGroups ?? $options->validationGroups,
            direction: $direction,
            context: [self::CONTEXT_KEY => true],
        );
        // Symfony reuses definitions, but generating a root still walks and encodes
        // its entire reachable graph. Use normalized options so e.g. group order
        // cannot multiply cache entries, and keep input and output shapes separate.
        $key = \serialize([
            $className, $direction, $config->groups, $config->validationGroups,
            $config->attributes, $config->ignoredAttributes, $config->allowExtraAttributes,
        ]);
        if (isset($this->roots[$key])) {
            if ($defaults) {
                $this->defaultRoots[$direction->name][$className] = $this->roots[$key];
            }

            return $this->roots[$key];
        }

        $schema = $this->generator->generate(Type::object($className), $config, $this->document);
        $root = $schema->getRoot();
        // Schema contains only the current root's reachable definitions. Reading the
        // entire document here repeatedly encoded every previous, unrelated graph.
        $definitions = $schema->getDefinitions();
        $inlineId = null;
        $rootDefinition = isset($root['$ref']) && \str_starts_with($root['$ref'], '#/components/schemas/')
            ? \substr($root['$ref'], \strlen('#/components/schemas/'))
            : null;
        if (1 === \count($root) && null !== $rootDefinition && isset($definitions[$rootDefinition])) {
            $id = $rootDefinition;
        } else {
            // Application resolvers may supply inline schemas instead of an object definition.
            $id = $class->getShortName().'-'.\strtolower($direction->name).'-'.\substr(\hash('sha256', \serialize([$className, $config])), 0, 12);
            $definitions[$id] = $root;
            $inlineId = $id;
        }
        $definitions = \array_diff_key($definitions, $this->completedDefinitions);

        // Check the entire graph before registering anything: the legacy registry keeps
        // the first model for a name and would otherwise silently discard a definition.
        foreach ($definitions as $name => $definition) {
            $existing = $this->registry->find($name);
            if (null !== $existing && ($this->components[$name] ?? null) !== $existing) {
                throw new ShortNameCollisionException(\sprintf('JsonSchema definition "%s" conflicts with an existing component.', $name));
            }
        }
        foreach ($definitions as $name => $definition) {
            $component = $this->components[$name] ?? new Component();
            $component->id = $name;
            $component->schema = $this->normalizer->normalize($definition);
            $registered = $this->registry->register($component);
            if (!$registered instanceof Component) {
                throw new \LogicException(\sprintf('The registry returned a non-component model for "%s".', $name));
            }
            $this->components[$name] = $registered;
            // A reentrant DTO -> View -> DTO traversal can see the reserved empty
            // placeholder before its outer build completes. Always revisit that node.
            // Inline application resolver results are not document definitions either.
            if ($name !== $inlineId && \is_array($definition) && [] !== $definition) {
                $this->completedDefinitions[$name] = true;
            }
        }

        // An inline resolver may return a fresh result on each call. Reentrant
        // builds also need another pass when a reachable node is still pending.
        if (null === $inlineId && [] === \array_diff_key($definitions, $this->completedDefinitions)) {
            $this->roots[$key] = $this->components[$id];
            if ($defaults) {
                $this->defaultRoots[$direction->name][$className] = $this->components[$id];
            }
        }

        return $this->components[$id];
    }
}
