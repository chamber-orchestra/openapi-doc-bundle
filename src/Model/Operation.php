<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Model;

use ChamberOrchestra\OpenApiDocBundle\Attribute\ResponseShape;

class Operation extends Model
{
    /** @var list<string>|null Serializer groups for opted-in response DTOs. */
    public ?array $responseGroups = null;

    public string $path = '';
    public string $method = '';
    public array $parameters = [];

    public ?string $description = '';
    public ?object $request = null;
    public array $security = [];
    public array $responses = [];

    /** Override for requestBody content type (multipart/form-data, etc.). Null = application/json. */
    public ?string $requestContentType = null;

    /** Override for success response content type (text/csv, application/pdf, etc.). Null = application/json. */
    public ?string $responseContentType = null;

    /** Transport shape of the 2xx success payload. Null = ITEM (single entity in {"data": ...}). */
    public ?ResponseShape $responseShape = null;

    /** @var array<string, array<string, mixed>> Explicit query parameters read directly from Request (no form). */
    public array $queryParameters = [];

    /** @var array<string, array<string, mixed>> Explicit request headers, rendered as `in: header` parameters. */
    public array $headerParameters = [];

    /**
     * Schema for the `metadata` sibling under {@see ResponseShape::PAGINATED_LIST}.
     *
     * Null falls back to the shared `PaginationMetadata` from proto.yaml. Resolved the
     * same way as `request`: a view class becomes a described component, anything else is
     * taken as the name of a proto.yaml schema.
     */
    public ?object $metadataSchema = null;
}
