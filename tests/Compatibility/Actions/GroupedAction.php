<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Compatibility\Actions;

use ChamberOrchestra\FormBundle\Attribute\ApiPayload;
use ChamberOrchestra\FormBundle\Attribute\ApiQuery;
use ChamberOrchestra\OpenApiDocBundle\Attribute\Operation;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema\GroupedSchemaDto;
use Symfony\Component\Routing\Attribute\Route;

#[Operation(responses: [201 => GroupedSchemaDto::class, 422 => 'CustomValidation'])]
#[Route('/publish', methods: ['POST'])]
final class GroupedAction
{
    public function __invoke(
        #[ApiPayload(serializationContext: ['groups' => ['write']], validationGroups: ['create'])] GroupedSchemaDto $input,
        #[ApiQuery(key: 'filter', serializationContext: ['groups' => ['read']])] ?GroupedSchemaDto $filter = null,
    ): void {
    }
}
