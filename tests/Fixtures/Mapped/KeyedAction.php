<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Mapped;

use ChamberOrchestra\OpenApiDocBundle\Attribute\Operation;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema\GroupedSchemaDto;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Routing\Attribute\Route;

#[Operation]
#[Route('/keyed', methods: ['GET'])]
#[RateLimit('post', methods: 'POST')]
#[RateLimit('disabled', if: false)]
final class KeyedAction
{
    public function __invoke(
        #[MapQueryString(serializationContext: ['groups' => ['read']], key: 'filter')] ?GroupedSchemaDto $filters = null,
    ): void {
    }
}
