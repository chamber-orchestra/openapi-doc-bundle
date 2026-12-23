<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Mapped;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class StrictInput
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 120)]
        public string $name,
        #[Assert\Valid] public SearchInput $nested,
        public bool $active = true,
    ) {
    }
}
