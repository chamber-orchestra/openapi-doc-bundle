<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Describer;

use ChamberOrchestra\OpenApiDocBundle\Attribute\Extension;
use ChamberOrchestra\OpenApiDocBundle\Exception\ShortNameCollisionException;
use ChamberOrchestra\OpenApiDocBundle\JsonSchema\DtoSchemaDescriber;
use ChamberOrchestra\OpenApiDocBundle\Model\Component;
use ChamberOrchestra\OpenApiDocBundle\Model\Model;
use ChamberOrchestra\OpenApiDocBundle\Registry\ComponentRegistry;
use ChamberOrchestra\OpenApiDocBundle\Registry\RegistryInterface;
use Symfony\Component\JsonSchema\Direction;

class ComponentDescriber extends AbstractDescriber implements ContextualDescriberInterface
{
    public function __construct(iterable $parsers, RegistryInterface $registry, private ?DtoSchemaDescriber $dtoSchemaDescriber = null)
    {
        parent::__construct($parsers, $registry);
    }

    public function describeFor(string $class, Direction $direction, ?array $groups = null): Model
    {
        if (self::class === static::class && isset($this->described[$class])) {
            return $this->described[$class];
        }

        $reflection = new \ReflectionClass($class);
        if ($this->dtoSchemaDescriber?->supports($reflection)) {
            return $this->dtoSchemaDescriber->describe($reflection, $direction, $groups);
        }

        return $this->describe($class);
    }

    /** @var array<string, Component> Classes currently being described (cycle guard) */
    private array $inProgress = [];

    /** @var array<string, Component> Completed schemas by FQCN: a class is parsed once per describer */
    private array $described = [];

    /** @var array<string, string> Component id (short class name) => FQCN that owns it */
    private array $owners = [];

    public function describe(string $class): Model
    {
        // Only completed legacy components enter this map. Contextual DTOs
        // still go through their schema provider for every direction and group.
        if (isset($this->described[$class])) {
            return $this->described[$class];
        }

        // Canonical spelling first: "\Foo", "foo" and class_alias names all resolve to one class,
        // so the cycle guard, memoization and name owners must key on getName(), not the input.
        $reflection = new \ReflectionClass($class);
        $class = $reflection->getName();

        if ($this->dtoSchemaDescriber?->supports($reflection)) {
            return $this->dtoSchemaDescriber->describe($reflection, Direction::Output);
        }

        if (isset($this->inProgress[$class])) {
            return $this->inProgress[$class];
        }

        if (isset($this->described[$class])) {
            return $this->described[$class];
        }

        $stub = new Component();
        $stub->id = $reflection->getShortName();
        $this->inProgress[$class] = $stub;

        try {
            $model = parent::describe($class);
        } finally {
            unset($this->inProgress[$class]);
        }
        if (!$model instanceof Component) {
            throw new \LogicException(\sprintf('Expected a component when describing "%s", got "%s".', $class, $model::class));
        }

        // Collected here (not in the parsers) so #[Extension] works uniformly for
        // forms, views and plain DTOs regardless of which component parser matched.
        foreach ($reflection->getAttributes(Extension::class) as $attribute) {
            $instance = $attribute->newInstance();
            $model->extensions[$instance->name] = $instance->value;
        }

        return $this->described[$class] = $model;
    }

    protected function beforeRegister(Model $model, string $class): void
    {
        if ($this->registry instanceof ComponentRegistry) {
            $existing = $this->registry->find($model->id);
        } else {
            // Keep custom RegistryInterface implementations compatible: find() is an
            // optional capability of the built-in component registry, not a new contract.
            $existing = null;
            foreach ($this->registry->getAll() as $registered) {
                if ($registered->id === $model->id) {
                    $existing = $registered;
                    break;
                }
            }
        }
        if ($existing instanceof Component && null !== $existing->schema) {
            throw new ShortNameCollisionException(\sprintf('Component "%s" conflicts with a JsonSchema definition.', $model->id));
        }
        $owner = $this->owners[$model->id] ?? $class;
        if ($owner !== $class) {
            throw new ShortNameCollisionException(\sprintf('Classes "%s" and "%s" share the schema name "%s"; rename one of them.', $owner, $class, $model->id));
        }
        $this->owners[$model->id] = $class;
    }

    protected function getItemsToParse(string $class): iterable
    {
        return [new \ReflectionClass($class)];
    }

    protected function getModel(): string
    {
        return Component::class;
    }
}
