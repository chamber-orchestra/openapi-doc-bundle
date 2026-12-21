<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema;

use ChamberOrchestra\OpenApiDocBundle\Attribute\JsonSchema;

#[JsonSchema]
final class EmptySchemaDto
{
    public mixed $payload;
}
