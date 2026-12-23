<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Parser;

use ChamberOrchestra\FormBundle\Attribute\ApiPayload;
use ChamberOrchestra\FormBundle\Attribute\ApiQuery;
use ChamberOrchestra\OpenApiDocBundle\JsonSchema\DtoSchemaDescriber;
use ChamberOrchestra\OpenApiDocBundle\JsonSchema\OpenApi30SchemaNormalizer;
use ChamberOrchestra\OpenApiDocBundle\Model\Model;
use ChamberOrchestra\OpenApiDocBundle\Model\Operation;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestHeader;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\JsonSchema\Configuration;
use Symfony\Component\JsonSchema\Dialect;
use Symfony\Component\JsonSchema\Direction;
use Symfony\Component\JsonSchema\SchemaGeneratorInterface;
use Symfony\Component\Validator\Constraints\GroupSequence;

/** Only explicitly mapped arguments belong to the HTTP contract. */
final readonly class MappedInputParser implements OperationParserInterface
{
    public function __construct(
        private DtoSchemaDescriber $schemas,
        private OpenApi30SchemaNormalizer $normalizer,
        private ?SchemaGeneratorInterface $generator = null,
    ) {
    }

    public function supports(object $attribute): bool
    {
        return $attribute instanceof \ReflectionMethod
            || ($attribute instanceof \ReflectionAttribute && \is_a($attribute->getName(), RateLimit::class, true));
    }

    public function parse(Model $model, object $attribute): Model
    {
        if (!$model instanceof Operation || !$this->supports($attribute)) {
            throw new \InvalidArgumentException('Expected an operation and a controller method or rate limit.');
        }

        if ($attribute instanceof \ReflectionAttribute) {
            $limit = $attribute->newInstance();
            if (false !== $limit->if && (!$limit->methods || \in_array(\strtoupper($model->method), $limit->methods, true))) {
                $model->rateLimited = true;
                $model->exposeRateLimitHeaders = $model->exposeRateLimitHeaders || $limit->exposeHeaders;
            }

            return $model;
        }

        $parameters = $attribute->getParameters();
        // A body and a query DTO can use different groups on the same endpoint,
        // regardless of the order in which the arguments are declared.
        $queryGroups = $model->requestGroups;
        if (null !== $queryGroups && (null !== $model->request || \array_any(
            $parameters,
            static fn (\ReflectionParameter $p): bool => [] !== $p->getAttributes(MapRequestPayload::class, \ReflectionAttribute::IS_INSTANCEOF),
        ))) {
            $queryGroups = null;
        }

        foreach ($parameters as $parameter) {
            foreach ($parameter->getAttributes() as $mapping) {
                if (MapRequestHeader::class === $mapping->getName()) {
                    $this->header($model, $parameter, $mapping->newInstance());
                } elseif (\is_a($mapping->getName(), MapRequestPayload::class, true) || \is_a($mapping->getName(), MapQueryString::class, true)) {
                    $this->input($model, $parameter, $mapping->newInstance(), $queryGroups);
                }
            }
        }

        return $model;
    }

    private function input(Operation $model, \ReflectionParameter $parameter, MapQueryString|MapRequestPayload $mapping, ?array $queryGroups): void
    {
        $model->validationStatuses[$mapping->validationFailedStatusCode] = true;
        $required = !$parameter->allowsNull() && !$parameter->isOptional() && !$mapping->mapWhenEmpty;
        // FormBundle is optional. ApiPayload checks the raw body even for nullable arguments.
        if (ApiPayload::class === $mapping::class) {
            $required = true;
            $model->mappedErrors = FormInputResponses::PAYLOAD + $model->mappedErrors;
        } elseif (ApiQuery::class === $mapping::class) {
            $model->mappedErrors += FormInputResponses::QUERY;
            if (null !== $mapping->key) {
                $model->mappedErrors[400] ??= ['description' => 'Malformed query JSON'];
            }
        }
        $type = $parameter->getType();
        $body = $mapping instanceof MapRequestPayload;
        if ($body && $mapping->acceptFormat && null === $model->requestContentType && (null !== $this->generator || null !== $model->request)) {
            foreach ((array) $mapping->acceptFormat as $format) {
                $types = Request::getMimeTypes($format);
                if (!$types) {
                    throw new \LogicException(\sprintf('Unknown request format "%s". Specify Operation(requestContentType: ...) to document it.', $format));
                }
                \array_push($model->mappedContentTypes, ...$types);
            }
        }
        if ($body && null !== $model->request) {
            $model->mappedBodyRequired ??= $required;

            return;
        }
        if (!$type instanceof \ReflectionNamedType) {
            return;
        }
        $list = $body && 'array' === $type->getName();
        $class = $list ? $mapping->type : $type->getName();
        if (null === $class || !\class_exists($class)) {
            return;
        }

        $reflection = new \ReflectionClass($class);
        if (null === $this->generator && !$this->schemas->supports($reflection)) {
            return;
        }

        $groups = ($body ? $model->requestGroups : $queryGroups) ?? $mapping->serializationContext['groups'] ?? null;
        $validation = $mapping->validationGroups;
        $component = $this->schemas->describe(
            $reflection,
            Direction::Input,
            \is_string($groups) ? [$groups] : $groups,
            match (true) {
                \is_string($validation) => [$validation],
                \is_array($validation), $validation instanceof GroupSequence => $validation,
                default => null, // Never evaluate a controller closure/expression during generation.
            },
            $mapping->serializationContext,
        );

        if ($body) {
            $model->request = $component;
            $model->mappedBodyRequired = $required;
            $model->mappedBodyIsList = $list;
        } else {
            // Symfony denormalizes an absent key from [] for a non-nullable argument.
            if (null !== $mapping->key && \is_array($component->schema) && isset($component->schema['properties']) && empty($component->schema['required'])) {
                $required = false;
            }
            $model->mappedQueries[] = ['component' => $component, 'key' => $mapping->key, 'required' => $required];
        }
    }

    private function header(Operation $model, \ReflectionParameter $parameter, MapRequestHeader $mapping): void
    {
        // Match RequestHeaderValueResolver's default header naming.
        $name = $mapping->name ?? \strtolower(\preg_replace('/[a-z]\K[A-Z]/', '-$0', $parameter->name));
        $type = $parameter->getType();
        $type = $type instanceof \ReflectionNamedType ? $type->getName() : null;
        $required = !$parameter->allowsNull() && !$parameter->isOptional() && 'array' !== $type;
        if ($required) {
            $model->validationStatuses[$mapping->validationFailedStatusCode] = true;
        }
        // OpenAPI 3.0 ignores these Parameter Objects. Never expose defaults from credentials.
        if (\in_array(\strtolower($name), ['authorization', 'content-type', 'accept'], true)
            || \array_key_exists(\strtolower($name), \array_change_key_case($model->headerParameters))) {
            return;
        }

        $schema = ['type' => 'string'];
        if ('array' === $type) {
            $schema = ['type' => 'array', 'items' => ['type' => 'string']];
        } elseif ('string' === $type && null !== $this->generator) {
            $config = new Configuration(dialect: Dialect::openApi30(), direction: Direction::Input);
            $root = $this->generator->generateForParameters([$parameter], $config)->getRoot();
            $schema = $this->normalizer->normalize($root['properties'][$parameter->name] ?? $schema);
            unset($schema['default']);
        }
        $model->headerParameters[$name] = ['required' => $required, 'schema' => $schema];
    }
}
