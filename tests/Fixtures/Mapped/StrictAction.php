<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Mapped;

use ChamberOrchestra\OpenApiDocBundle\Attribute\Operation;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Operation(responses: [200 => SearchInput::class])]
#[Route('/strict', methods: ['POST'])]
final class StrictAction
{
    public function __invoke(
        #[MapRequestPayload(serializationContext: ['allow_extra_attributes' => false])] StrictInput $input,
        #[MapQueryString(key: 'filter')] SearchInput $filter,
    ): void {
    }
}
