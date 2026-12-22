<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Mapped;

use ChamberOrchestra\OpenApiDocBundle\Attribute\Operation;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema\GroupedSchemaDto;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema\UnmarkedSchemaDto;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestHeader;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Routing\Attribute\Route;

#[Operation(responses: [201 => GroupedSchemaDto::class])]
#[Route('/mapped', methods: ['POST'])]
#[RateLimit('read', methods: 'GET')]
final class MappedAction
{
    /** @param string $xTraceId Correlation ID */
    #[RateLimit('write', methods: 'POST', exposeHeaders: true)]
    public function __invoke(
        \DateTimeInterface $service,
        #[MapRequestPayload(validationFailedStatusCode: 400)] GroupedSchemaDto $body,
        #[MapQueryString] UnmarkedSchemaDto $filters,
        #[MapRequestHeader] string $xTraceId,
        #[MapRequestHeader('X-Optional')] ?string $optional = null,
        #[MapRequestHeader('Authorization')] ?string $credentials = null,
    ): void {
    }
}
