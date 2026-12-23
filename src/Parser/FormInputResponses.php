<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Parser;

/** Default responses emitted by FormBundle's ApiInputListener. */
final class FormInputResponses
{
    private const array VIOLATION = [
        'type' => 'object',
        'required' => ['id', 'title', 'propertyPath', 'parameters'],
        'properties' => [
            'id' => ['type' => 'string'],
            'title' => ['type' => 'string'],
            'propertyPath' => ['type' => 'string'],
            'type' => ['type' => 'string', 'nullable' => true],
            'parameters' => ['type' => 'array', 'items' => ['type' => 'string']],
        ],
    ];

    public const array QUERY = [
        422 => [
            'description' => 'Request validation failed',
            'content' => ['application/problem+json' => ['schema' => [
                'type' => 'object',
                'required' => ['title', 'type', 'detail', 'violations'],
                'properties' => [
                    'title' => ['type' => 'string'],
                    'type' => ['type' => 'string'],
                    'detail' => ['type' => 'string'],
                    'violations' => ['type' => 'array', 'items' => self::VIOLATION],
                ],
            ]]],
        ],
    ];

    public const array PAYLOAD = [
        400 => ['description' => 'Invalid JSON object or malformed query JSON'],
        413 => ['description' => 'Request body too large'],
        415 => ['description' => 'Expected a JSON media type'],
    ] + self::QUERY;
}
