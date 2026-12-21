<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Describer;

use ChamberOrchestra\OpenApiDocBundle\Model\Model;
use Symfony\Component\JsonSchema\Direction;

/** Optional capability; existing DescriberInterface implementations remain compatible. */
interface ContextualDescriberInterface extends DescriberInterface
{
    /** @param list<string>|null $groups Null uses the DTO's configured groups; [] selects all attributes. */
    public function describeFor(string $class, Direction $direction, ?array $groups = null): Model;
}
