<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Registry;

use ChamberOrchestra\OpenApiDocBundle\Model\Component;

class ComponentRegistry extends Registry
{
    public function find(string $id): ?Component
    {
        return $this->models[$id] ?? null;
    }

    /** @return Component[] */
    public function getAll(): array
    {
        return \array_values($this->models);
    }
}
