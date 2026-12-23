<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Compatibility\Actions;

use ChamberOrchestra\FormBundle\Attribute\ApiQuery;
use ChamberOrchestra\OpenApiDocBundle\Attribute\Operation;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Mapped\SearchInput;
use Symfony\Component\Routing\Attribute\Route;

#[Operation(responses: [200 => SearchInput::class])]
#[Route('/search', methods: ['GET'])]
final class SearchAction
{
    public function __invoke(#[ApiQuery] SearchInput $input): void
    {
    }
}
