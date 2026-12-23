<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Compatibility\Actions;

use ChamberOrchestra\FormBundle\Attribute\ApiPayload;
use ChamberOrchestra\FormBundle\Attribute\ApiQuery;
use ChamberOrchestra\OpenApiDocBundle\Attribute\Operation;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Mapped\SearchInput;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Mapped\StrictInput;
use Symfony\Component\Routing\Attribute\Route;

#[Operation(responses: [200 => SearchInput::class])]
#[Route('/submit', methods: ['POST'])]
final class SubmitAction
{
    public function __invoke(
        #[ApiQuery(key: 'filter')] SearchInput $filter,
        #[ApiPayload] ?StrictInput $input = null,
    ): void {
    }
}
