<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Enum;

enum Code: int
{
    case None = 0;
    case Other = 42;
}
