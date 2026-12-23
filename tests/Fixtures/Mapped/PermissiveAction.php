<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Mapped;

use ChamberOrchestra\OpenApiDocBundle\Attribute\Operation;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Operation(responses: [200 => SearchInput::class])]
#[Route('/permissive', methods: ['POST'])]
final class PermissiveAction
{
    public function __invoke(
        #[MapRequestPayload] StrictInput $input,
        #[MapQueryString(key: 'filter')] StrictInput $filter,
    ): void {
    }
}
