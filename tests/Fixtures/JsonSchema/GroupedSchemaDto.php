<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema;

use ChamberOrchestra\OpenApiDocBundle\Attribute\JsonSchema;
use ChamberOrchestra\OpenApiDocBundle\Attribute\Property;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

#[JsonSchema(inputGroups: ['write'], outputGroups: ['read'], validationGroups: ['create'])]
final class GroupedSchemaDto
{
    #[Groups(['write'])]
    #[Assert\Length(min: 5, groups: ['create'])]
    #[Property(required: true)]
    public string $title;
    #[Groups(['read'])]
    public int $id = 1;
}
