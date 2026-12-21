<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema;

use Symfony\Component\Serializer\Attribute\SerializedName;

final class UnmarkedSchemaDto
{
    #[SerializedName('book_title')]
    public string $title;
}
