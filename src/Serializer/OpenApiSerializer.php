<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Serializer;

use ChamberOrchestra\OpenApiDocBundle\Attribute\ResponseShape;
use ChamberOrchestra\OpenApiDocBundle\Model\Component;
use ChamberOrchestra\OpenApiDocBundle\Model\Operation;
use ChamberOrchestra\OpenApiDocBundle\Model\Property;
use ChamberOrchestra\OpenApiDocBundle\Parser\SecurityParser;

/**
 * Converts internal model objects into OpenAPI 3.0.1 array structures.
 * Owns all serialization logic that was previously split across registries.
 */
class OpenApiSerializer
{
    /**
     * Schema name of the shared pagination metadata block. Must exist in `proto.yaml`
     * under `components.schemas` whenever an operation uses
     * {@see ResponseShape::PAGINATED_LIST}.
     */
    public const PAGINATION_METADATA_SCHEMA = 'PaginationMetadata';

    /**
     * Serialize operations into an OpenAPI `paths` structure.
     *
     * @param Operation[]              $operations
     * @param string|null              $firstSecurityScheme Name of the first proto.yaml securityScheme,
     *                                                      used to resolve the 'default' placeholder.
     * @param array<array-key, string> $autoResponses       Status code → proto response name. The
     *                                                      bundle auto-injects these refs:
     *                                                      401/403 for security-protected operations,
     *                                                      422 for operations with form bodies,
     *                                                      404 for operations with path parameters.
     *                                                      Existing explicit responses are never
     *                                                      overwritten.
     * @param string[]                 $protoSchemaNames    Names of schemas declared in proto.yaml.
     *                                                      Required to validate that operations using
     *                                                      PAGINATED_LIST have access to
     *                                                      `PaginationMetadata`.
     *
     * @return array{0: array, 1: string[]} [paths, excludedComponentIds]
     */
    public function serializePaths(
        array $operations,
        ?string $firstSecurityScheme,
        array $autoResponses = [],
        array $protoSchemaNames = [],
    ): array {
        $paths = [];
        $excludedIds = [];
        // Keep expansions local to this build: callers can mutate components between builds.
        $queryExpansions = [];
        $keyedQueries = [];
        $responseMedia = [];
        $componentResponses = [];
        $requestMedia = [];
        $requestBodies = [];
        $defaultSecurity = null;
        $defaultParameters = [];
        $explicitRefs = [];
        $autoRefs = [];
        foreach ($autoResponses as $status => $name) {
            $autoRefs[$status] = ['$ref' => '#/components/responses/'.$name];
        }

        foreach ($operations as $operation) {
            if ('' === $operation->path || '' === $operation->method) {
                throw new \LogicException(\sprintf('Operation "%s" is missing path or method.', $operation->id ?? '(unknown)'));
            }

            $pathData = [];
            if (null !== $operation->description) {
                $pathData['description'] = $operation->description;
            }
            $pathData['operationId'] = $operation->id;

            if (!empty($operation->parameters)) {
                $pathData['parameters'] = $operation->parameters;
            }

            $responses = [];
            $defaultResponseContent = $operation->responseContentType ?? 'application/json';
            foreach ($operation->responses as $status => $response) {
                if ($response instanceof Component) {
                    // An explicit status key (#[Operation(responses: [201 => View::class])]) wins over
                    // the view's own status; only list-style keys fall back to the component's.
                    $httpStatus = 1 === \preg_match('/^[1-5]\d\d$/', (string) $status)
                        ? (string) $status
                        : (string) ($response->status ?? 200);
                    $content = $response->headers['Content-Type'] ?? $defaultResponseContent;
                    // Only the first component for a status owns the complete response.
                    // Additional components can contribute other media to the same status.
                    $shape = $operation->responseShape ?? ResponseShape::ITEM;
                    $shared = null === $operation->metadataSchema && null !== $response->id && !isset($responses[$httpStatus]);
                    if ($shared && isset($componentResponses[$shape->value][$content][$response->id])) {
                        $responses[$httpStatus] = $componentResponses[$shape->value][$content][$response->id];
                        continue;
                    }
                    $responses[$httpStatus]['description'] = $response->id ?? 'Successful response';
                    $responses[$httpStatus]['content'][$content] = $this->buildResponseMedia(
                        $response,
                        $operation->responseShape,
                        $operation->id,
                        $protoSchemaNames,
                        $responseMedia,
                        $operation->metadataSchema,
                    );
                    if ($shared) {
                        $componentResponses[$shape->value][$content][$response->id] = $responses[$httpStatus];
                    }
                } elseif (\is_string($response) && !isset($responses[$status])) {
                    // Explicit references depend on the response name, not the HTTP status.
                    $responses[$status] = $explicitRefs[$response] ??= ['$ref' => '#/components/responses/'.$response];
                } else {
                    $responses[(string) $status]['$ref'] = '#/components/responses/'.$response;
                }
            }

            if (null !== $operation->request) {
                if (null === $operation->mappedBodyRequired && \in_array(\strtoupper($operation->method), ['GET', 'DELETE', 'HEAD'], true)) {
                    [$queryParams, $excludedId] = $queryExpansions[\spl_object_id($operation->request)] ??= $this->requestToQueryParams($operation->request);
                    if (null === $operation->request->schema) {
                        $excludedIds[] = $excludedId;
                    }
                    if (!empty($queryParams)) {
                        $pathData['parameters'] = isset($pathData['parameters']) ? \array_merge($pathData['parameters'], $queryParams) : $queryParams;
                    }
                } else {
                    $contentTypes = $operation->mappedContentTypes ?: [$operation->requestContentType ?? 'application/json'];
                    // The same input can be accepted as a single object or a list.
                    // Media types and the required flag are specific to the operation.
                    $requestId = (string) $operation->request->id;
                    $list = (int) $operation->mappedBodyIsList;
                    if (!isset($requestMedia[$list][$requestId])) {
                        $schema = ['$ref' => '#/components/schemas/'.$requestId];
                        $requestMedia[$list][$requestId] = [
                            'schema' => $list ? ['type' => 'array', 'items' => $schema] : $schema,
                        ];
                    }
                    $required = $operation->mappedBodyRequired;
                    $singleType = 1 === \count($contentTypes) ? \array_first($contentTypes) : null;
                    // Keep absent, false and true separate without concatenating arbitrary schema names.
                    $mode = null === $required ? 'implicit' : (int) $required;
                    if (null !== $singleType && isset($requestBodies[$list][$mode][$singleType][$requestId])) {
                        $pathData['requestBody'] = $requestBodies[$list][$mode][$singleType][$requestId];
                    } else {
                        $body = ['content' => \array_fill_keys($contentTypes, $requestMedia[$list][$requestId])];
                        if (null !== $required) {
                            $body['required'] = $required;
                        }
                        if (null !== $singleType) {
                            $requestBodies[$list][$mode][$singleType][$requestId] = $body;
                        }
                        $pathData['requestBody'] = $body;
                    }
                }
            }

            if ([] !== $operation->mappedQueries) {
                $this->appendMappedQueries($pathData, $operation, $queryExpansions, $keyedQueries);
            }

            // For cursor-paginated endpoints, auto-inject `cursor` if not already present.
            // `cursor` is part of the wire contract for ResponseShape::PAGINATED_LIST — without
            // it the schema is incomplete regardless of whether the action uses a form or not.
            // `limit` is NOT auto-injected: some actions hardcode the page size and ignore a
            // client-supplied limit; if the form already declares limit it will appear via the
            // query-params expansion above; otherwise documenting it would mislead clients.
            if (ResponseShape::PAGINATED_LIST === $operation->responseShape
                && !isset($operation->queryParameters['cursor'])
                && (!isset($pathData['parameters']) || !$this->hasQueryCursor($pathData['parameters']))) {
                $pathData['parameters'][] = [
                    'name' => 'cursor',
                    'in' => 'query',
                    'required' => false,
                    'description' => 'Pagination cursor from the previous response metadata.next. Omit to fetch the first page.',
                    'schema' => ['type' => 'string'],
                ];
            }

            if ([] !== $operation->queryParameters) {
                $this->appendExplicitParameters($pathData, $operation->queryParameters, 'query', $defaultParameters);
            }
            if ([] !== $operation->headerParameters) {
                $this->appendExplicitParameters($pathData, $operation->headerParameters, 'header', $defaultParameters);
            }

            $resolved = $operation->security;
            $isProtected = [] !== $resolved;
            if (!$isProtected) {
                // Explicitly opt out of any global requirement for public actions.
                $pathData['security'] = [];
            } elseif (null !== $firstSecurityScheme && [SecurityParser::SECURITY_PLACEHOLDER => []] === $resolved) {
                // The unscoped #[IsGranted] requirement is shared only within this document.
                $pathData['security'] = $defaultSecurity ??= [[$firstSecurityScheme => []]];
            } else {
                if (isset($resolved[SecurityParser::SECURITY_PLACEHOLDER])) {
                    if (null === $firstSecurityScheme) {
                        throw new \LogicException(\sprintf('Operation "%s" is protected (#[IsGranted]) but proto.yaml declares no components.securitySchemes; refusing to publish it as public.', $operation->id ?? '(unknown)'));
                    }
                    // A proto may itself declare a scheme named "default".
                    if (SecurityParser::SECURITY_PLACEHOLDER !== $firstSecurityScheme) {
                        $resolved[$firstSecurityScheme] = $resolved[SecurityParser::SECURITY_PLACEHOLDER];
                        unset($resolved[SecurityParser::SECURITY_PLACEHOLDER]);
                    }
                }
                $pathData['security'] = [$resolved];
            }

            // Auto-inject conventional 4xx response refs when proto.yaml defines them and the
            // operation hasn't already documented that status code explicitly.
            $this->injectAutoResponses($responses, $operation, $autoRefs, $isProtected);

            $responses += $operation->mappedErrors;
            foreach ($operation->validationStatuses as $status => $_) {
                $responses[$status] ??= ['description' => 'Request validation failed'];
            }
            if ($operation->rateLimited) {
                $this->addRateLimitResponses($responses, $operation->exposeRateLimitHeaders);
            }

            $pathData['responses'] = $responses;
            $paths[$operation->path][\strtolower($operation->method)] = $pathData;
        }

        return [$paths, $this->filterSchemaExclusions($paths, $excludedIds)];
    }

    /**
     * @internal
     *
     * @param string[] $excludedIds
     *
     * @return string[]
     */
    public function filterSchemaExclusions(array $data, array $excludedIds): array
    {
        if ([] === $excludedIds) {
            return [];
        }

        $referenced = $this->referencedComponentIds($data, $excludedIds);

        return \array_values(\array_filter($excludedIds, static fn (string $id): bool => !isset($referenced[$id])));
    }

    private function appendExplicitParameters(array &$pathData, array $parameters, string $location, array &$defaults): void
    {
        foreach ($parameters as $name => $spec) {
            if ([] === $spec) {
                $pathData['parameters'][] = $defaults[$location][$name] ??= [
                    'name' => $name, 'in' => $location, 'required' => false, 'schema' => ['type' => 'string'],
                ];
                continue;
            }

            $param = \array_merge(['name' => $name, 'in' => $location, 'required' => false], $spec);
            $param['schema'] ??= ['type' => 'string'];
            $pathData['parameters'][] = $param;
        }
    }

    private function hasQueryCursor(array $parameters): bool
    {
        if ('cursor' === ($parameters[0]['name'] ?? null) && 'query' === ($parameters[0]['in'] ?? null)) {
            return true;
        }

        $index = \array_search('cursor', \array_column($parameters, 'name'), true);
        if (false === $index) {
            return false;
        }
        if ('cursor' === ($parameters[$index]['name'] ?? null) && 'query' === ($parameters[$index]['in'] ?? null)) {
            return true;
        }

        // Reference-only entries, sparse keys or another location can mask the actual query cursor.
        foreach ($parameters as $parameter) {
            if ('cursor' === ($parameter['name'] ?? null) && 'query' === ($parameter['in'] ?? null)) {
                return true;
            }
        }

        return false;
    }

    private function appendMappedQueries(array &$pathData, Operation $operation, array &$queryExpansions, array &$keyedQueries): void
    {
        $existing = $operation->queryParameters;
        foreach ($pathData['parameters'] ?? [] as $parameter) {
            if ('query' === ($parameter['in'] ?? null)) {
                $existing[$parameter['name']] = true;
            }
        }

        foreach ($operation->mappedQueries as ['component' => $component, 'key' => $key, 'required' => $required]) {
            if (null !== $key) {
                if (!isset($existing[$key])) {
                    $existing[$key] = true;
                    $pathData['parameters'][] = $keyedQueries[(int) $required][(string) $component->id][$key] ??= [
                        'name' => $key, 'in' => 'query', 'required' => $required,
                        'style' => 'deepObject', 'explode' => true,
                        'schema' => ['$ref' => '#/components/schemas/'.$component->id],
                    ];
                }
                continue;
            }

            $id = \spl_object_id($component);
            [$params] = $queryExpansions[$id] ??= $this->requestToQueryParams($component);
            if (!$required) {
                // Derive the optional projection once without rereading the DTO or changing required endpoints.
                $params = $queryExpansions[$id]['optional'] ??= $this->optionalQueryParameters($params);
            }

            // An ordinary properties map already has unique keys. Share its
            // first parameter list and index names only if another mapping follows.
            if ([] === $existing && \array_is_list($pathData['parameters'] ?? [])
                && \is_array($component->schema) && \is_array($component->schema['properties'] ?? null)) {
                if ([] !== $params) {
                    $pathData['parameters'] = isset($pathData['parameters']) ? \array_merge($pathData['parameters'], $params) : $params;
                    if (1 === \count($operation->mappedQueries)) {
                        return;
                    }
                    $existing = \array_fill_keys(\array_keys($component->schema['properties']), true);
                }
                continue;
            }

            foreach ($params as $parameter) {
                if (!isset($existing[$parameter['name']])) {
                    $existing[$parameter['name']] = true;
                    $pathData['parameters'][] = $parameter;
                }
            }
        }
    }

    private function optionalQueryParameters(array $parameters): array
    {
        foreach ($parameters as $i => $parameter) {
            if ($parameter['required']) {
                $parameters[$i]['required'] = false;
            }
        }

        return $parameters;
    }

    private const array RATE_LIMIT_HEADERS = [
        'X-RateLimit-Limit' => ['schema' => ['type' => 'integer']],
        'X-RateLimit-Remaining' => ['schema' => ['type' => 'integer']],
        'X-RateLimit-Reset' => ['schema' => ['type' => 'integer']],
    ];

    private function addRateLimitResponses(array &$responses, bool $exposeHeaders): void
    {
        $responses[429] ??= [
            'description' => 'Too Many Requests',
            'headers' => ['Retry-After' => [
                'description' => 'Seconds before retrying',
                'schema' => ['type' => 'integer', 'minimum' => 0],
            ]],
        ];

        if (!$exposeHeaders) {
            return;
        }

        foreach ($responses as $status => $response) {
            // OpenAPI 3.0 forbids siblings of a Reference Object. Shared responses own their headers.
            if (isset($response['$ref'])) {
                continue;
            }
            $responses[$status]['headers'] = isset($response['headers'])
                ? $response['headers'] + self::RATE_LIMIT_HEADERS
                : self::RATE_LIMIT_HEADERS;
        }
    }

    /**
     * @param array<array-key, mixed>                 $responses     mutated in place
     * @param array<array-key, array{'$ref': string}> $autoResponses references shared by this document
     */
    private function injectAutoResponses(array &$responses, Operation $operation, array $autoResponses, bool $isProtected): void
    {
        if ([] === $autoResponses) {
            return;
        }

        $hasForm = null !== $operation->request && null === $operation->mappedBodyRequired;
        $hasPathParam = isset($autoResponses[404]) && \str_contains($operation->path, '{') && 1 === \preg_match('/\{[^}]+\}/', $operation->path);

        $needed = \array_keys($operation->validationStatuses + $operation->mappedErrors);
        if ($operation->rateLimited) {
            $needed[] = '429';
        }
        if ($isProtected) {
            $needed[] = '401';
            $needed[] = '403';
        }
        // 422 is injected whenever a form is present, regardless of HTTP verb.
        // GET/HEAD forms (query-param validation via GetWithFormAction) can also return 422
        // when the submitted query parameters fail form validation.
        if ($hasForm) {
            $needed[] = '422';
        }
        if ($hasPathParam) {
            $needed[] = '404';
        }

        foreach ($needed as $status) {
            if (isset($responses[$status]) || !isset($autoResponses[$status])) {
                continue;
            }
            $responses[$status] = $autoResponses[$status];
        }
    }

    /**
     * Build a reusable media entry for a 2xx success payload, applying the {@see ResponseShape}
     * envelope around the entity component.
     *
     * The project's view layer (chamber-orchestra/view-bundle) wraps every successful response
     * in `{"data": ...}`. The shape parameter picks the wrapper:
     *
     *  - ITEM (default)    → `{"data": {<entity>}}`
     *  - LIST              → `{"data": [<entity>, ...]}`
     *  - PAGINATED_LIST    → `{"data": [<entity>, ...], "metadata": {<PaginationMetadata>}}`
     *
     * The metadata schema is the shared one unless the operation names its own — see
     * `metadataSchema` on {@see \ChamberOrchestra\OpenApiDocBundle\Attribute\Operation}.
     *
     * @param string[] $protoSchemaNames Names of schemas declared in proto.yaml — used to
     *                                   verify that PAGINATED_LIST has access to the shared
     *                                   {@see self::PAGINATION_METADATA_SCHEMA} schema when
     *                                   it falls back to it.
     *
     * @return array<string, mixed>
     */
    private function buildResponseMedia(
        Component $entity,
        ?ResponseShape $shape,
        ?string $operationId,
        array $protoSchemaNames,
        array &$responseMedia,
        ?object $metadataSchema = null,
    ): array {
        $shape ??= ResponseShape::ITEM;
        $entityId = (string) $entity->id;
        if (ResponseShape::PAGINATED_LIST === $shape && null !== $metadataSchema) {
            // Even an explicit "PaginationMetadata" must not bypass validation of the implicit default.
            $metadataId = (string) ($metadataSchema->id ?? self::PAGINATION_METADATA_SCHEMA);

            return $responseMedia['custom'][$entityId][$metadataId] ??= ['schema' => $this->buildPaginatedSchema(
                ['$ref' => '#/components/schemas/'.$entityId],
                $metadataId,
            )];
        }

        if (isset($responseMedia[$shape->value][$entityId])) {
            return $responseMedia[$shape->value][$entityId];
        }

        // Only default pagination writes this bucket. Its first entry proves
        // the shared schema exists for this document, regardless of entity ID.
        if (ResponseShape::PAGINATED_LIST === $shape && !isset($responseMedia[$shape->value])
            && !\in_array(self::PAGINATION_METADATA_SCHEMA, $protoSchemaNames, true)) {
            throw new \LogicException(\sprintf('Operation "%s" declares ResponseShape::PAGINATED_LIST but proto.yaml does not define a `components.schemas.%s` schema. Add it to proto.yaml, name a schema of your own with `metadataSchema:`, or change the response shape.', $operationId ?? '(unknown)', self::PAGINATION_METADATA_SCHEMA));
        }

        $entityRef = ['$ref' => '#/components/schemas/'.$entityId];

        $schema = match ($shape) {
            ResponseShape::ITEM => [
                'type' => 'object',
                'properties' => ['data' => $entityRef],
                'required' => ['data'],
            ],
            ResponseShape::LIST => [
                'type' => 'object',
                'properties' => [
                    'data' => ['type' => 'array', 'items' => $entityRef],
                ],
                'required' => ['data'],
            ],
            ResponseShape::PAGINATED_LIST => $this->buildPaginatedSchema(
                $entityRef,
                self::PAGINATION_METADATA_SCHEMA,
            ),
        };

        return $responseMedia[$shape->value][$entityId] = ['schema' => $schema];
    }

    /**
     * @param array{'$ref': string} $entityRef
     *
     * @return array<string, mixed>
     */
    private function buildPaginatedSchema(
        array $entityRef,
        string $metadataId,
    ): array {
        return [
            'type' => 'object',
            'properties' => [
                'data' => ['type' => 'array', 'items' => $entityRef],
                'metadata' => ['$ref' => '#/components/schemas/'.$metadataId],
            ],
            'required' => ['data', 'metadata'],
        ];
    }

    /**
     * Serialize components into an OpenAPI `components.schemas` structure.
     *
     * @param Component[] $components
     * @param string[]    $excludedIds Component IDs to omit (e.g. GET-request form schemas).
     *
     * @return array{schemas: array}
     */
    public function serializeComponents(array $components, array $excludedIds = []): array
    {
        $data = [];

        foreach ($components as $component) {
            if (null !== $component->schema) {
                $componentData = $component->schema instanceof \ArrayObject ? clone $component->schema : $component->schema;
            } elseif ('array' === $component->type) {
                $componentData = ['type' => 'array'];
                if (null !== $component->items) {
                    $componentData['items'] = $this->propertyToArray($component->items);
                }
            } else {
                $componentData = ['type' => 'object', 'properties' => []];
                foreach ($component->properties as $property) {
                    $componentData['properties'][$property->name] = $this->propertyToArray($property);
                }
                if (!empty($component->required)) {
                    $componentData['required'] = $component->required;
                }
            }

            // Specification extensions (x-* keys, validated by the Extension attribute) —
            // appended last so they can never shadow structural keys.
            if ($componentData instanceof \ArrayObject) {
                // Direct lookups include null values. A snapshot pays off for wider extension sets.
                // Subclasses may override offsetExists or mutate other keys on assignment.
                $plain = \ArrayObject::class === $componentData::class;
                $existing = $plain && \count($component->extensions) > 8 ? $componentData->getArrayCopy() : null;
                foreach ($component->extensions as $name => $value) {
                    $defined = $plain && null === $existing
                        ? $componentData->offsetExists($name)
                        : \array_key_exists($name, $existing ?? $componentData->getArrayCopy());
                    if (!$defined) {
                        $componentData[$name] = $value;
                    }
                }
            } elseif ([] !== $component->extensions) {
                // Even a union with an empty array separates a shared DTO schema.
                $componentData += $component->extensions;
            }

            $data[$component->id] = $componentData;
        }

        if ([] === $excludedIds) {
            return ['schemas' => $data];
        }

        // A query-only request component may also be reached from another schema,
        // including a JsonSchema DTO that bridges a legacy Form/View contract.
        // Retain referenced definitions instead of publishing dangling references.
        $referenced = $this->referencedComponentIds($data, $excludedIds, schemas: true);
        foreach ($excludedIds as $id) {
            if (!isset($referenced[$id])) {
                unset($data[$id]);
            }
        }

        return ['schemas' => $data];
    }

    /**
     * @param string[] $excludedIds
     *
     * @return array<array-key, true>
     */
    private function referencedComponentIds(array $data, array $excludedIds, bool $schemas = false): array
    {
        // Keep the extra lookup bounded. Large query-only documents can have
        // thousands of candidates but almost no references to index.
        $wanted = null;
        if (\count($excludedIds) <= 128) {
            $wanted = [];
            foreach ($excludedIds as $id) {
                if (!$schemas || isset($data[$id])) {
                    $wanted[$id] = true;
                }
            }
            if ([] === $wanted) {
                return [];
            }
        }

        $referenced = [];
        $pending = [$data];
        while ([] !== $pending) {
            $schema = \array_pop($pending);
            foreach ($schema as $key => $value) {
                if ('$ref' === $key && \is_string($value) && \str_starts_with($value, '#/components/schemas/')) {
                    $id = \substr($value, \strlen('#/components/schemas/'));
                    // A JSON Pointer can continue into a property of the referenced schema.
                    if (false !== $slash = \strpos($id, '/')) {
                        $id = \substr($id, 0, $slash);
                    }
                    if (null === $wanted || isset($wanted[$id])) {
                        $referenced[$id] = true;
                        if (null !== $wanted && \count($referenced) === \count($wanted)) {
                            return $referenced;
                        }
                    }
                } elseif (\is_array($value) || $value instanceof \ArrayObject) {
                    if ('schema' === $key && \is_array($value) && 1 === \count($value) && \is_string($value['type'] ?? null)) {
                        continue;
                    }
                    $pending[] = $value;
                }
            }
        }

        return $referenced;
    }

    // PHP shares these constant arrays until a field adds its own constraints.
    private const array SCALAR_SCHEMAS = [
        'string' => ['type' => 'string'],
        'integer' => ['type' => 'integer'],
        'number' => ['type' => 'number'],
        'boolean' => ['type' => 'boolean'],
    ];

    private const array FORMATTED_STRINGS = [
        'date' => ['type' => 'string', 'format' => 'date'],
        'date-time' => ['type' => 'string', 'format' => 'date-time'],
        'email' => ['type' => 'string', 'format' => 'email'],
        'uuid' => ['type' => 'string', 'format' => 'uuid'],
        'binary' => ['type' => 'string', 'format' => 'binary'],
    ];

    private const array NULLABLE_SCALAR_SCHEMAS = [
        'string' => ['type' => 'string', 'nullable' => true],
        'integer' => ['type' => 'integer', 'nullable' => true],
        'number' => ['type' => 'number', 'nullable' => true],
        'boolean' => ['type' => 'boolean', 'nullable' => true],
    ];

    public function propertyToArray(Property $property): array
    {
        $data = [];

        // OpenAPI 3.0.x: `nullable` only has an effect next to an explicit `type` and is ignored beside
        // $ref, so null is its own alternative wherever the value has no plain `type`.
        $nullAlternative = ['type' => 'string', 'nullable' => true, 'enum' => [null]];

        if (null !== $ref = $property->ref) {
            $data['$ref'] = '#/components/schemas/'.$ref->id;
            if ($property->nullable) {
                $data = ['anyOf' => [$data, $nullAlternative]];
            }
        } elseif ([] !== $property->oneOf || [] !== $property->anyOf) {
            $key = [] !== $property->oneOf ? 'oneOf' : 'anyOf';
            $data[$key] = \array_map($this->propertyToArray(...), $property->{$key});
            if ($property->nullable) {
                $data[$key][] = $nullAlternative;
            }
        } elseif ('string' === $property->type && !$property->nullable && null !== $property->format && isset(self::FORMATTED_STRINGS[$property->format])) {
            $data = self::FORMATTED_STRINGS[$property->format];
        } else {
            $type = $property->type;
            $data = $property->nullable
                ? (self::NULLABLE_SCALAR_SCHEMAS[$type ?? ''] ?? ['type' => $type, 'nullable' => true])
                : (self::SCALAR_SCHEMAS[$type ?? ''] ?? ['type' => $type]);
        }

        if (null !== $property->format) {
            $data['format'] ??= $property->format;
        }

        if (!empty($property->items)) {
            $data['items'] = $this->propertyToArray($property->items);
        } elseif (($data['type'] ?? null) === 'array') {
            $data['items'] = ['type' => 'object'];
        }

        if (!empty($property->enum)) {
            // a nullable enum must list null, otherwise `nullable` alone still rejects it
            $data['enum'] = $property->nullable && isset($data['type']) ? [...$property->enum, null] : $property->enum;
        }

        if (!empty($property->properties)) {
            foreach ($property->properties as $subProperty) {
                $data['properties'][$subProperty->name] = $this->propertyToArray($subProperty);
            }
            if (!empty($property->requiredProperties)) {
                $data['required'] = $property->requiredProperties;
            }
        }

        if ([] !== $property->attributes) {
            $data += $property->attributes;
        }

        return $data;
    }

    /**
     * Index wider query contracts once. Keep strict comparison for non-string
     * names, including numeric JSON keys that PHP represents as integers.
     *
     * @return array<string, true>|null
     */
    private function indexRequiredNames(array $required): ?array
    {
        if (\count($required) < 16) {
            return null;
        }

        $index = [];
        foreach ($required as $name) {
            if (!\is_string($name)) {
                return null;
            }
            $index[$name] = true;
        }

        return $index;
    }

    /**
     * Convert a form Component's properties into OpenAPI query parameters.
     *
     * @return array{0: array, 1: string} [queryParams, excludedComponentId]
     */
    private function requestToQueryParams(Component $component): array
    {
        if (null !== $component->schema) {
            $schema = $component->schema;
            if (($schema['type'] ?? null) !== 'object' || isset($schema['allOf']) || isset($schema['anyOf']) || isset($schema['oneOf'])) {
                throw new \LogicException(\sprintf('JsonSchema component "%s" cannot be expanded into query parameters; use an object DTO or explicit queryParameters.', $component->id));
            }
            $parameters = [];
            $required = $schema['required'] ?? [];
            $index = $this->indexRequiredNames($required);
            foreach ($schema['properties'] ?? [] as $name => $property) {
                $parameters[] = [
                    'name' => $name,
                    'in' => 'query',
                    'required' => null !== $index && \is_string($name) ? isset($index[$name]) : \in_array($name, $required, true),
                    'schema' => $property,
                ];
            }

            return [$parameters, $component->id];
        }

        $params = [];
        $required = $component->required;
        $index = $this->indexRequiredNames($required);

        foreach ($component->properties as $property) {
            // Reuse simple field schemas, but preserve the full body contract
            // for constrained values, collections, nested objects and references.
            $schema = self::SCALAR_SCHEMAS[$property->type ?? ''] ?? null;
            if (null === $schema || null !== $property->ref || [] !== $property->oneOf || [] !== $property->anyOf
                || $property->nullable || null !== $property->format || [] !== $property->enum || [] !== $property->attributes
                || null !== $property->items || [] !== $property->properties) {
                $schema = $this->propertyToArray($property);
            }

            $params[] = [
                'name' => $property->name,
                'in' => 'query',
                'required' => null !== $index && null !== $property->name ? isset($index[$property->name]) : \in_array($property->name, $required, true),
                'schema' => $schema,
            ];
        }

        return [$params, $component->id];
    }
}
