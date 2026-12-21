<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema\Actions;

use ChamberOrchestra\OpenApiDocBundle\Attribute\Operation;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema\OptInSchemaDto;
use Symfony\Component\Routing\Attribute\Route;

#[Operation(request: OptInSchemaDto::class, responses: [200 => OptInSchemaDto::class])]
#[Route('/schema-dto', methods: ['POST'])]
final class JsonSchemaWriteAction
{
    public function __invoke(): OptInSchemaDto
    {
        return new OptInSchemaDto();
    }
}
