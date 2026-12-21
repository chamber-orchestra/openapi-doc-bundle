<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema\Actions;

use ChamberOrchestra\OpenApiDocBundle\Attribute\Operation;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema\GroupedSchemaDto;
use Symfony\Component\Routing\Attribute\Route;

#[Operation(request: GroupedSchemaDto::class, requestGroups: ['read'], responseGroups: ['write'])]
#[Route('/schema-groups', methods: ['POST'])]
final class GroupedSchemaAction
{
    public function __invoke(): GroupedSchemaDto
    {
        return new GroupedSchemaDto();
    }
}
