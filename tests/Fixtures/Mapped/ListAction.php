<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Mapped;

use ChamberOrchestra\OpenApiDocBundle\Attribute\Operation;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema\GroupedSchemaDto;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestHeader;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Routing\Attribute\Route;

#[RateLimit('writes', methods: ['PUT', 'POST'])]
#[Operation(requestGroups: ['write'])]
#[Route('/batch', methods: ['PUT'])]
final class ListAction
{
    public function __invoke(
        #[MapRequestPayload(
            acceptFormat: ['json', 'xml'],
            serializationContext: ['groups' => ['read']],
            type: GroupedSchemaDto::class,
        )] array $items,
        #[MapQueryString(serializationContext: ['groups' => ['read']])] GroupedSchemaDto $filters,
        #[MapRequestHeader('X-Selection')] array $selection,
        #[MapRequestHeader('X-Token')] string $token = 'private-default',
    ): void {
    }
}
