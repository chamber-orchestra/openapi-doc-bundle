<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Mapped;

use ChamberOrchestra\OpenApiDocBundle\Attribute\Operation;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema\UnmarkedSchemaDto;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestHeader;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Routing\Attribute\Route;

#[Operation(
    request: 'CustomBody',
    responses: [429 => 'CustomThrottle'],
    queryParameters: ['book_title' => ['description' => 'Custom title']],
    headerParameters: ['X-ID' => ['description' => 'Custom header']],
)]
#[Route('/overrides', methods: ['POST'])]
#[RateLimit('write', exposeHeaders: true)]
final class OverridesAction
{
    public function __invoke(
        #[MapRequestPayload] UnmarkedSchemaDto $body,
        #[MapQueryString] UnmarkedSchemaDto $query,
        #[MapRequestHeader('x-id')] string $id,
    ): void {
    }
}
