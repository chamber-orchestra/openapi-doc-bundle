<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema;

use ChamberOrchestra\OpenApiDocBundle\Attribute\JsonSchema;

#[JsonSchema]
final class UnionSchemaDto
{
    public ?UnmarkedSchemaDto $child = null;
    public UnmarkedSchemaDto|string|null $choice = null;
    public string|false|null $literal = null;
}
