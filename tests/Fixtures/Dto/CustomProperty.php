<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Dto;

use ChamberOrchestra\OpenApiDocBundle\Attribute\Property;

#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class CustomProperty extends Property
{
}
