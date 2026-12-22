<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Dto;

#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class UnrelatedAttribute
{
    public function __construct()
    {
        throw new \LogicException('Documentation generation must not construct unrelated attributes.');
    }
}
