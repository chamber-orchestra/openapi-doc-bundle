<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema\Actions;

use ChamberOrchestra\OpenApiDocBundle\Attribute\Operation;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema\EmptySchemaDto;
use Symfony\Component\Routing\Attribute\Route;

#[Operation(request: EmptySchemaDto::class, responses: [200 => EmptySchemaDto::class])]
#[Route('/empty-json-schema', methods: ['POST'])]
final class EmptySchemaAction
{
    public function __invoke(): EmptySchemaDto
    {
        return new EmptySchemaDto();
    }
}
